#ifndef SCPP_WEBVIEW_PROFILE_H
#define SCPP_WEBVIEW_PROFILE_H

// One UI owner shares a newly reserved browser data folder. Never adopt an
// existing directory or make an override supplied by the caller our own.
static _Thread_local WCHAR profile_path[MAX_PATH];
static _Thread_local HANDLE profile_owner;
static _Thread_local HANDLE profile_browser;
static _Thread_local BOOL profile_busy;

static HANDLE hold_directory(const WCHAR *path)
{
    HANDLE directory = CreateFileW(path, FILE_READ_ATTRIBUTES, FILE_SHARE_READ | FILE_SHARE_WRITE, NULL,
        OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS | FILE_FLAG_OPEN_REPARSE_POINT, NULL);
    if (directory == INVALID_HANDLE_VALUE) return NULL;
    BY_HANDLE_FILE_INFORMATION info;
    if (GetFileInformationByHandle(directory, &info) &&
        (info.dwFileAttributes & (FILE_ATTRIBUTE_DIRECTORY | FILE_ATTRIBUTE_REPARSE_POINT)) == FILE_ATTRIBUTE_DIRECTORY)
        return directory;
    CloseHandle(directory);
    return NULL;
}

static BOOL user_data_folder(const WCHAR **result)
{
    *result = NULL;
    if (GetEnvironmentVariableW(L"WEBVIEW2_USER_DATA_FOLDER", NULL, 0)) return TRUE;
    if (!profile_owner) {
        WCHAR id[40];
        GUID guid;
        DWORD size = GetTempPathW(MAX_PATH, profile_path);
        if (!size || size >= MAX_PATH || FAILED(CoCreateGuid(&guid)) || !StringFromGUID2(&guid, id, ARRAYSIZE(id))
            || size + ARRAYSIZE(id) + ARRAYSIZE(L"SimpleCpp-WebView2-") > MAX_PATH) return FALSE;
        swprintf_s(profile_path + size, MAX_PATH - size, L"SimpleCpp-WebView2-%ls", id);
        if (!CreateDirectoryW(profile_path, NULL)) return FALSE;
        profile_owner = hold_directory(profile_path);
        if (!profile_owner) return FALSE;
    }
    *result = profile_path;
    return TRUE;
}

static void remember_browser(ICoreWebView2 *view)
{
    if (!profile_owner || profile_busy) return;
    UINT32 pid;
    if (FAILED(view->lpVtbl->get_BrowserProcessId(view, &pid))) { profile_busy = TRUE; return; }
    if (profile_browser) {
        if (GetProcessId(profile_browser) == pid) return;
        if (WaitForSingleObject(profile_browser, 0) != WAIT_OBJECT_0) { profile_busy = TRUE; return; }
        CloseHandle(profile_browser);
    }
    profile_browser = OpenProcess(SYNCHRONIZE | PROCESS_QUERY_LIMITED_INFORMATION, FALSE, pid);
    if (!profile_browser) profile_busy = TRUE;
}

// Every ancestor is open without delete sharing while enumerating descendants.
// Skip reparse points, inaccessible entries and long paths instead of following them.
static void empty_profile(const WCHAR *root)
{
    WCHAR path[MAX_PATH];
    size_t base = wcslen(root);
    if (base + 3 > MAX_PATH) return;
    swprintf_s(path, MAX_PATH, L"%ls\\*", root);
    WIN32_FIND_DATAW entry;
    HANDLE scan = FindFirstFileW(path, &entry);
    if (scan == INVALID_HANDLE_VALUE) return;
    do {
        if (!wcscmp(entry.cFileName, L".") || !wcscmp(entry.cFileName, L"..")
            || (entry.dwFileAttributes & FILE_ATTRIBUTE_REPARSE_POINT)
            || base + 2 + wcslen(entry.cFileName) > MAX_PATH) continue;
        wcscpy_s(path + base + 1, MAX_PATH - base - 1, entry.cFileName);
        if (entry.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) {
            HANDLE directory = hold_directory(path);
            if (!directory) continue;
            empty_profile(path);
            CloseHandle(directory);
            RemoveDirectoryW(path);
        } else DeleteFileW(path);
    } while (FindNextFileW(scan, &entry));
    FindClose(scan);
}

static void retire_profile(void)
{
    if (!profile_owner) return;
    if (profile_browser) {
        if (WaitForSingleObject(profile_browser, 3000) != WAIT_OBJECT_0) profile_busy = TRUE;
        CloseHandle(profile_browser);
    }
    if (!profile_busy) empty_profile(profile_path);
    CloseHandle(profile_owner);
    if (!profile_busy) RemoveDirectoryW(profile_path);
}
#endif
