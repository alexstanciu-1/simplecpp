#define WIN32_LEAN_AND_MEAN
#define _CRT_RAND_S
#include <windows.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <errno.h>

enum { CAPTURE, CHANNEL, FRAGMENT };
enum { CHILD_STDERR = 1, CHILD_TEMP = 2, CHILD_STDIN = 3, CHILD_REWIND = 4,
       CHILD_PIPE = 5, CHILD_DUP = 6, CHILD_JOB = 8, CHILD_EXEC = 9 };

typedef struct {
    HANDLE process, job, out, err, input;
    ULONGLONG began;
    DWORD owner;
    int forced, backpressure;
    char *bytes;
} child_state;

static int crt_diagnostic(DWORD code)
{
    switch (code) {
        case ERROR_FILE_NOT_FOUND: case ERROR_PATH_NOT_FOUND: case ERROR_DIRECTORY: return ENOENT;
        case ERROR_INVALID_HANDLE: return EBADF;
        case ERROR_BAD_EXE_FORMAT: return ENOEXEC;
        case ERROR_NOT_ENOUGH_MEMORY: case ERROR_OUTOFMEMORY: return ENOMEM;
        case ERROR_ACCESS_DENIED: case ERROR_SHARING_VIOLATION: return EACCES;
        case ERROR_NO_UNICODE_TRANSLATION: return EILSEQ;
        case ERROR_INVALID_PARAMETER: case ERROR_INVALID_NAME: return EINVAL;
        case ERROR_DISK_FULL: return ENOSPC;
        case ERROR_BROKEN_PIPE: case ERROR_NO_DATA: return EPIPE;
        default: return EIO;
    }
}

// Keep synthetic statuses untagged. Only a failed native call contributes a DWORD.
static int64_t packed_error(DWORD code, int diagnostic)
{
    return ((int64_t)code << 16) | diagnostic;
}

static int64_t native_error(DWORD code)
{
    return packed_error(code, crt_diagnostic(code));
}

static WCHAR *wide(const char *text)
{
    int length = MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, text, -1, NULL, 0);
    if (!length) return NULL;
    WCHAR *out = malloc((size_t)length * sizeof *out);
    if (!out) { SetLastError(ERROR_NOT_ENOUGH_MEMORY); return NULL; }
    if (MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, text, -1, out, length)) return out;
    DWORD error = GetLastError();
    free(out);
    SetLastError(error);
    return NULL;
}

FILE *scpp_windows_pipe_open(const char *command, const char *mode)
{
    if (strcmp(mode, "rb")) return NULL;
    WCHAR *text = wide(command);
    if (!text) return NULL;
    FILE *stream = _wpopen(text, L"rb");
    free(text);
    return stream;
}

// Each argument is quoted. A run of n backslashes becomes 2n before
// the closing quote and 2n+1 before a literal quote inside the argument.
static char *quote(char *out, const char *text)
{
    *out++ = '"';
    while (*text) {
        const char *start = text;
        while (*text == '\\') ++text;
        size_t count = (size_t)(text - start);
        if (!*text || *text == '"') count *= 2;
        memset(out, '\\', count);
        out += count;
        if (!*text) break;
        if (*text == '"') *out++ = '\\';
        *out++ = *text++;
    }
    *out++ = '"';
    return out;
}

static WCHAR *command_line(const char *path, const char *wire, size_t size, int64_t argc)
{
    size_t length = strlen(path);
    if (argc < 0 || (uint64_t)argc > size || size > 3 * 32767 || length > 3 * 32767 || strchr(path, '"')) {
        SetLastError(ERROR_INVALID_PARAMETER);
        return NULL;
    }
    char *text = malloc(2 * (length + size) + 3 * (size_t)argc + 3);
    if (!text) { SetLastError(ERROR_NOT_ENOUGH_MEMORY); return NULL; }
    char *out = quote(text, path);
    size_t offset = 0;
    for (int64_t index = 0; index < argc; ++index) {
        const char *end = memchr(wire + offset, 0, size - offset);
        if (!end) { free(text); SetLastError(ERROR_INVALID_PARAMETER); return NULL; }
        *out++ = ' ';
        out = quote(out, wire + offset);
        offset = (size_t)(end - wire) + 1;
    }
    *out = 0;
    if (offset != size) { free(text); SetLastError(ERROR_INVALID_PARAMETER); return NULL; }
    WCHAR *result = wide(text);
    DWORD code = GetLastError();
    free(text);
    if (!result) SetLastError(code);
    return result;
}

static void release_handle(HANDLE *handle)
{
    if (*handle && *handle != INVALID_HANDLE_VALUE) CloseHandle(*handle);
    *handle = NULL;
}

static void release(child_state *child)
{
    release_handle(&child->job);
    release_handle(&child->process);
    release_handle(&child->input);
    release_handle(&child->out);
    release_handle(&child->err);
    free(child->bytes);
    free(child);
}

static HANDLE temporary(void)
{
    WCHAR path[MAX_PATH + 48];
    DWORD length = GetTempPathW(MAX_PATH + 1, path);
    if (!length || length > MAX_PATH) return INVALID_HANDLE_VALUE;
    unsigned a, b;
    if (rand_s(&a) || rand_s(&b)) { SetLastError(ERROR_GEN_FAILURE); return INVALID_HANDLE_VALUE; }
    swprintf_s(path + length, 48, L"scpp-%08x%08x.tmp", a, b);
    return CreateFileW(path, GENERIC_READ | GENERIC_WRITE, 0, NULL, CREATE_NEW,
                       FILE_ATTRIBUTE_TEMPORARY | FILE_FLAG_DELETE_ON_CLOSE, NULL);
}

static int duplicate(HANDLE source, HANDLE *target)
{
    return DuplicateHandle(GetCurrentProcess(), source, GetCurrentProcess(), target, 0, TRUE, DUPLICATE_SAME_ACCESS);
}

static int launch(child_state *child, WCHAR *program, WCHAR *line, WCHAR *cwd, HANDLE *handles)
{
    JOBOBJECT_EXTENDED_LIMIT_INFORMATION policy = {0};
    policy.BasicLimitInformation.LimitFlags = JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE;
    child->job = CreateJobObjectW(NULL, NULL);
    if (!child->job || !SetInformationJobObject(child->job, JobObjectExtendedLimitInformation, &policy, sizeof policy))
        return CHILD_JOB;
    STARTUPINFOEXW startup = {0};
    startup.StartupInfo.cb = sizeof startup;
    startup.StartupInfo.dwFlags = STARTF_USESTDHANDLES;
    startup.StartupInfo.hStdInput = handles[0];
    startup.StartupInfo.hStdOutput = handles[1];
    startup.StartupInfo.hStdError = handles[2];
    SIZE_T size = 0;
    InitializeProcThreadAttributeList(NULL, 2, 0, &size);
    startup.lpAttributeList = malloc(size);
    if (!startup.lpAttributeList) return -1;
    PROCESS_INFORMATION process = {0};
    int initialized = InitializeProcThreadAttributeList(startup.lpAttributeList, 2, 0, &size);
    int ok = initialized &&
        UpdateProcThreadAttribute(startup.lpAttributeList, 0, PROC_THREAD_ATTRIBUTE_HANDLE_LIST,
                                  handles, 3 * sizeof(HANDLE), NULL, NULL) &&
        UpdateProcThreadAttribute(startup.lpAttributeList, 0, PROC_THREAD_ATTRIBUTE_JOB_LIST,
                                  &child->job, sizeof child->job, NULL, NULL) &&
        CreateProcessW(program, line, NULL, NULL, TRUE, EXTENDED_STARTUPINFO_PRESENT, NULL,
                       cwd, &startup.StartupInfo, &process);
    DWORD code = GetLastError();
    if (initialized) DeleteProcThreadAttributeList(startup.lpAttributeList);
    free(startup.lpAttributeList);
    if (!ok) { SetLastError(code); return CHILD_EXEC; }
    CloseHandle(process.hThread);
    child->process = process.hProcess;
    child->began = GetTickCount64();
    return 0;
}

static int64_t start_child(const char *path, const char *cwd, const char *wire, size_t size, int64_t argc,
                           const char *input, size_t length, int64_t *token, int64_t *error, int mode)
{
    child_state *child = calloc(1, sizeof *child);
    if (!child) return -1;
    child->owner = GetCurrentProcessId();
    int stage = CHILD_EXEC;
    HANDLE handles[3] = {NULL}, read_end = NULL, write_end = NULL;
    WCHAR *program = wide(path), *directory = NULL, *line = NULL;
    if (!program || (*cwd && !(directory = wide(cwd))) || !(line = command_line(path, wire, size, argc))) goto done;

    stage = CHILD_STDERR;
    if (mode == CHANNEL) {
        if (!duplicate(GetStdHandle(STD_ERROR_HANDLE), &handles[2])) goto done;
    } else {
        child->err = temporary();
        if (child->err == INVALID_HANDLE_VALUE || !duplicate(child->err, &handles[2])) goto done;
    }
    if (mode == CAPTURE) {
        stage = CHILD_TEMP;
        read_end = temporary();
        if (read_end == INVALID_HANDLE_VALUE) goto done;
        child->out = temporary();
        if (child->out == INVALID_HANDLE_VALUE) goto done;
        stage = CHILD_STDIN;
        while (length) {
            DWORD written;
            if (!WriteFile(read_end, input, length > 1048576 ? 1048576 : (DWORD)length, &written, NULL) || !written) goto done;
            input += written;
            length -= written;
        }
        stage = CHILD_REWIND;
        if (!SetFilePointerEx(read_end, (LARGE_INTEGER){0}, NULL, FILE_BEGIN)) goto done;
        write_end = child->out;
    } else {
        child->bytes = malloc(65537);
        if (!child->bytes) { stage = -1; goto done; }
        stage = CHILD_PIPE;
        DWORD state = PIPE_NOWAIT;
        if (!CreatePipe(&read_end, &child->input, NULL, 65536) ||
            !SetNamedPipeHandleState(child->input, &state, NULL, NULL) ||
            !CreatePipe(&child->out, &write_end, NULL, 65536)) goto done;
    }
    stage = CHILD_DUP;
    if (!duplicate(read_end, &handles[0]) || !duplicate(write_end, &handles[1])) goto done;
    stage = launch(child, program, line, directory, handles);
done:
    *error = stage > 0 ? native_error(GetLastError()) : 0;
    for (int i = 0; i < 3; ++i) release_handle(&handles[i]);
    release_handle(&read_end);
    if (mode != CAPTURE) release_handle(&write_end);
    free(program);
    free(line);
    free(directory);
    if (stage) release(child);
    else *token = (intptr_t)child;
    return stage;
}

int64_t scpp_child_sigchld(void) { return 0; }

int64_t scpp_child_start(const char *path, const char *cwd, const char *args, size_t bytes, int64_t count,
                         const char *input, size_t length, int64_t *token, int64_t *error)
{
    return start_child(path, cwd, args, bytes, count, input, length, token, error, CAPTURE);
}

int64_t scpp_channel_start(const char *path, const char *cwd, const char *args, size_t bytes, int64_t count,
                           int64_t *token, int64_t *error)
{
    return start_child(path, cwd, args, bytes, count, NULL, 0, token, error, CHANNEL);
}

int64_t scpp_fragment_start(const char *path, const char *cwd, const char *args, size_t bytes, int64_t count,
                            int64_t *token, int64_t *error)
{
    return start_child(path, cwd, args, bytes, count, NULL, 0, token, error, FRAGMENT);
}

int64_t scpp_child_owned(const child_state *child) { return child->owner == GetCurrentProcessId(); }

int64_t scpp_child_observe(child_state *child, int64_t block)
{
    if (!child->process) return -10;
    DWORD result = WaitForSingleObject(child->process, block ? INFINITE : 0);
    if (result == WAIT_OBJECT_0) return 1;
    return result == WAIT_TIMEOUT ? 0 : -native_error(GetLastError());
}

// Retire descendants even when the leader exited normally. Only a leader
// terminated by this request reports the authored signal-9 observation.
#define FORCED_EXIT 0xE1454350UL
int64_t scpp_child_signal(child_state *child)
{
    if (!child->process) return 0;
    int64_t observed = scpp_child_observe(child, 0);
    if (observed < 0) return -observed;
    if (!TerminateJobObject(child->job, FORCED_EXIT)) return native_error(GetLastError());
    if (!observed) child->forced = 1;
    return 0;
}

int64_t scpp_child_reap(child_state *child, int64_t block, int64_t *exit_code, int64_t *signal)
{
    int64_t done = scpp_child_observe(child, block);
    if (done <= 0) return done;
    DWORD code;
    if (!GetExitCodeProcess(child->process, &code)) return -native_error(GetLastError());
    release_handle(&child->process);
    int forced = child->forced && code == FORCED_EXIT;
    *exit_code = forced ? -1 : (int64_t)code;
    *signal = forced ? 9 : 0;
    return 1;
}

int64_t scpp_child_elapsed(const child_state *child) { return (int64_t)(GetTickCount64() - child->began); }
void scpp_child_delay(void) { Sleep(1); }

static int64_t retire(child_state *child)
{
    if (!child->process) return 0;
    int64_t code = scpp_child_signal(child);
    if (code) return code;
    int64_t status, signal;
    int64_t done = scpp_child_reap(child, 1, &status, &signal);
    return done < 0 ? -done : 0;
}

int64_t scpp_child_close(child_state *child)
{
    int64_t status = retire(child);
    if (!status) release(child);
    return status;
}

void scpp_child_drop(child_state *child)
{
    DWORD saved = GetLastError();
    (void)retire(child);
    release(child);
    SetLastError(saved);
}

char *scpp_child_capture(const child_state *child, int64_t standard_error, size_t *bytes, int64_t *error)
{
    HANDLE file = standard_error ? child->err : child->out;
    *bytes = 0;
    *error = 0;
    LARGE_INTEGER size;
    if (!GetFileSizeEx(file, &size) || !SetFilePointerEx(file, (LARGE_INTEGER){0}, NULL, FILE_BEGIN)) {
        *error = native_error(GetLastError());
        return NULL;
    }
    if (!size.QuadPart) return NULL;
    if (size.QuadPart < 0 || size.QuadPart == INT64_MAX) { *error = EFBIG; return NULL; }
    size_t length = (size_t)size.QuadPart;
    char *copy = malloc(length + 1);
    if (!copy) { *error = -1; return NULL; }
    for (size_t offset = 0; offset < length;) {
        size_t left = length - offset;
        DWORD read;
        BOOL received = ReadFile(file, copy + offset, left > 1048576 ? 1048576 : (DWORD)left, &read, NULL);
        if (!received || !read) {
            // Capture historically reports EIO for both a failed read and an unexpected short EOF.
            *error = received ? EIO : packed_error(GetLastError(), EIO);
            free(copy);
            return NULL;
        }
        offset += read;
    }
    copy[length] = 0;
    *bytes = length;
    return copy;
}

int64_t scpp_channel_now(void)
{
    ULONGLONG ms = GetTickCount64();
    return ms > INT64_MAX / 1000000 ? INT64_MAX : (int64_t)ms * 1000000;
}

// A PIPE_NOWAIT write can transfer a prefix or zero. After a full pipe,
// yield before retrying and keep checking output to avoid duplex deadlock.
static int64_t ready(child_state *child, int reading, int writing, int64_t timeout)
{
    ULONGLONG start = GetTickCount64();
    for (;;) {
        int bits = 0;
        if (reading) {
            DWORD available;
            if (!PeekNamedPipe(child->out, NULL, 0, NULL, &available, NULL)) {
                DWORD code = GetLastError();
                if (code != ERROR_BROKEN_PIPE) return -native_error(code);
                bits |= 1;
            } else if (available) bits |= 1;
        }
        if (writing && !child->backpressure) bits |= 2;
        if (bits) return 8 | bits;
        if (timeout >= 0 && GetTickCount64() - start >= (ULONGLONG)timeout) return 0;
        Sleep(1);
        child->backpressure = 0;
    }
}

int64_t scpp_channel_ready(child_state *child, int64_t writing, int64_t timeout)
{
    return ready(child, 1, writing != 0, timeout);
}

int64_t scpp_fragment_ready(child_state *child, int64_t writing, int64_t timeout)
{
    return ready(child, !writing, writing != 0, timeout);
}

int64_t scpp_fragment_stderr(child_state *child)
{
    LARGE_INTEGER size;
    if (!GetFileSizeEx(child->err, &size)) return 0;
    DWORD read;
    size.QuadPart = size.QuadPart > 4096 ? size.QuadPart - 4096 : 0;
    if (!SetFilePointerEx(child->err, size, NULL, FILE_BEGIN) ||
        !ReadFile(child->err, child->bytes, 4096, &read, NULL)) return 0;
    child->bytes[read] = 0;
    return read;
}

static int64_t receive_error(DWORD code)
{
    return code == ERROR_BROKEN_PIPE ? 0 : -native_error(code);
}

int64_t scpp_channel_receive(child_state *child)
{
    DWORD available, read;
    if (!PeekNamedPipe(child->out, NULL, 0, NULL, &available, NULL))
        return receive_error(GetLastError());
    if (!available) return -11;
    if (!ReadFile(child->out, child->bytes, available > 65536 ? 65536 : available, &read, NULL))
        return receive_error(GetLastError());
    child->bytes[read] = 0;
    return read;
}

const char *scpp_channel_bytes(const child_state *child) { return child->bytes; }

int64_t scpp_channel_send(child_state *child, const char *wire, size_t bytes, int64_t sent)
{
    if (sent < 0 || (uint64_t)sent > bytes) return -EINVAL;
    size_t left = bytes - (size_t)sent;
    if (!left) return 0;
    DWORD written;
    if (!WriteFile(child->input, wire + sent, left > 65536 ? 65536 : (DWORD)left, &written, NULL))
        return -native_error(GetLastError());
    child->backpressure = !written;
    if (!written) return -11;
    return written;
}
