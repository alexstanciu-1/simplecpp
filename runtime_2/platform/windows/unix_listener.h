#ifndef SCPP_WINDOWS_UNIX_LISTENER_H
#define SCPP_WINDOWS_UNIX_LISTENER_H
#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <windows.h>
#include <aclapi.h>
#include <afunix.h>
#include <limits.h>
#include <stdint.h>
#include <string.h>

_Static_assert(sizeof(SOCKET) == 8 && sizeof(((SOCKADDR_UN *)0)->sun_path) == 108, "Win64 Unix endpoint");
_Static_assert(sizeof(DWORD) == 4 && sizeof(int) == 4 && sizeof(long) == 4, "Winsock lengths");

static int address_for(const char *path, SOCKADDR_UN *address, WCHAR *name)
{
    size_t count = strlen(path);
    if (!count || count >= sizeof address->sun_path ||
        !MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, path, -1, name, 108)) return 0;
    address->sun_family = AF_UNIX;
    memcpy(address->sun_path, path, count + 1);
    return 1;
}

// Every published socket owns one startup reference, including accepted peers.
static int start(void)
{
    WSADATA data;
    int status = WSAStartup(MAKEWORD(2, 2), &data);
    if (status) WSASetLastError(status);
    return status == 0;
}

static void close_endpoint(int64_t fd)
{
    if (fd < 0) return;
    closesocket((SOCKET)fd);
    WSACleanup();
}

static SOCKET open_socket(void)
{
    if (!start()) return INVALID_SOCKET;
    SOCKET fd = WSASocketW(AF_UNIX, SOCK_STREAM, 0, NULL, 0, WSA_FLAG_OVERLAPPED | WSA_FLAG_NO_HANDLE_INHERIT);
    u_long active = 1;
    if (fd <= INT64_MAX && !ioctlsocket(fd, FIONBIO, &active)) return fd;
    int cause = fd != INVALID_SOCKET && fd > INT64_MAX ? WSAEINVAL : WSAGetLastError();
    if (fd != INVALID_SOCKET) closesocket(fd);
    WSACleanup();
    WSASetLastError(cause);
    return INVALID_SOCKET;
}

static HANDLE bound_entry(const WCHAR *name, DWORD access, BY_HANDLE_FILE_INFORMATION *info)
{
    HANDLE entry = CreateFileW(name, FILE_READ_ATTRIBUTES | DELETE | access,
                               FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                               OPEN_EXISTING, FILE_FLAG_OPEN_REPARSE_POINT, NULL);
    if (entry == INVALID_HANDLE_VALUE) return entry;
    FILE_ATTRIBUTE_TAG_INFO tag;
    if (GetFileInformationByHandleEx(entry, FileAttributeTagInfo, &tag, sizeof tag)) {
        if (tag.ReparseTag != IO_REPARSE_TAG_AF_UNIX) SetLastError(ERROR_REPARSE_TAG_MISMATCH);
        else if (GetFileInformationByHandle(entry, info)) return entry;
    }
    DWORD cause = GetLastError();
    CloseHandle(entry);
    SetLastError(cause);
    return INVALID_HANDLE_VALUE;
}

static uint64_t inode_of(const BY_HANDLE_FILE_INFORMATION *info)
{
    return ((uint64_t)info->nFileIndexHigh << 32) | info->nFileIndexLow;
}

static void remove_entry(HANDLE entry)
{
    FILE_DISPOSITION_INFO mark = {TRUE};
    (void)SetFileInformationByHandle(entry, FileDispositionInfo, &mark, sizeof mark);
}

// Protect the socket file before listen. Use the process user, even if a
// group owns the directory. A protected ACL prevents inherited grants.
static int restrict_access(HANDLE entry)
{
    HANDLE token;
    if (!OpenProcessToken(GetCurrentProcess(), TOKEN_QUERY, &token)) return 0;
    union { TOKEN_USER user; BYTE bytes[sizeof(TOKEN_USER) + SECURITY_MAX_SID_SIZE]; } identity;
    DWORD size;
    BOOL valid = GetTokenInformation(token, TokenUser, &identity, sizeof identity, &size);
    DWORD cause = valid ? ERROR_SUCCESS : GetLastError();
    CloseHandle(token);
    if (!valid) {
        SetLastError(cause);
        return 0;
    }
    union { ACL acl; BYTE bytes[sizeof(ACL) + sizeof(ACCESS_ALLOWED_ACE) + SECURITY_MAX_SID_SIZE]; } rules;
    if (!InitializeAcl(&rules.acl, sizeof rules, ACL_REVISION) ||
        !AddAccessAllowedAce(&rules.acl, ACL_REVISION, FILE_ALL_ACCESS, identity.user.User.Sid)) return 0;
    cause = SetSecurityInfo(entry, SE_FILE_OBJECT, DACL_SECURITY_INFORMATION | PROTECTED_DACL_SECURITY_INFORMATION,
                            NULL, NULL, &rules.acl, NULL);
    if (cause) SetLastError(cause);
    return cause == ERROR_SUCCESS;
}

static void unlink_endpoint(const char *path, uint64_t device, uint64_t inode)
{
    WCHAR name[108];
    if (!MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, path, -1, name, 108)) return;
    BY_HANDLE_FILE_INFORMATION info;
    HANDLE entry = bound_entry(name, 0, &info);
    if (entry == INVALID_HANDLE_VALUE) return;
    if (info.dwVolumeSerialNumber == device && inode_of(&info) == inode) remove_entry(entry);
    CloseHandle(entry);
}

// Negative statuses identify the failing operation for the FastCGI listener.
static int64_t listen_endpoint(const char *path, uint64_t *device, uint64_t *inode, int64_t *error)
{
    SOCKADDR_UN address = {0};
    WCHAR name[108];
    *error = 0;
    if (!address_for(path, &address, name)) return -1;
    SOCKET fd = open_socket();
    if (fd == INVALID_SOCKET) {
        *error = WSAGetLastError();
        return -3;
    }
    int64_t status;
    if (bind(fd, (struct sockaddr *)&address, sizeof address)) {
        *error = WSAGetLastError();
        status = -4;
    } else {
        BY_HANDLE_FILE_INFORMATION info;
        HANDLE entry = bound_entry(name, READ_CONTROL | WRITE_DAC, &info);
        if (entry == INVALID_HANDLE_VALUE) {
            *error = GetLastError();
            status = -5;
        } else {
            if (restrict_access(entry) && !listen(fd, SOMAXCONN)) {
                *device = info.dwVolumeSerialNumber;
                *inode = inode_of(&info);
                CloseHandle(entry);
                return (int64_t)fd;
            }
            *error = GetLastError();
            status = -6;
            remove_entry(entry);
            CloseHandle(entry);
        }
    }
    close_endpoint((int64_t)fd);
    return status;
}
#endif
