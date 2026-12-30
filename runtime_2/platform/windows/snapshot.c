#include "file_handle.h"

#if __STDC_HOSTED__
#include <errno.h>
#include <fcntl.h>
#include <io.h>
#include <string.h>
#else
#define GENERIC_READ 0x80000000UL
#define ERROR_FILE_NOT_FOUND 2
#define ERROR_PATH_NOT_FOUND 3
#define ERROR_ACCESS_DENIED 5
#define ERROR_SHARING_VIOLATION 32
#define ERROR_HANDLE_EOF 38
#define ERROR_NO_UNICODE_TRANSLATION 1113
#define ERROR_CANT_ACCESS_FILE 1920
#define _O_RDONLY 0
#define _O_NOINHERIT 0x80
#define _O_BINARY 0x8000
#define ENOENT 2
#define EINTR 4
#define EIO 5
#define EACCES 13
#define ENOMEM 12
#define EINVAL 22
#define EILSEQ 42
#define ELOOP 114
#define EOVERFLOW 132
typedef struct { unsigned char Identifier[16]; } FILE_ID_128;
typedef struct { uint64_t VolumeSerialNumber; FILE_ID_128 FileId; } FILE_ID_INFO;
typedef struct { uintptr_t Internal, InternalHigh; DWORD Offset, OffsetHigh; HANDLE hEvent; } OVERLAPPED;
__declspec(dllimport) BOOL __stdcall ReadFile(HANDLE, void *, DWORD, DWORD *, OVERLAPPED *);
__declspec(dllimport) void __stdcall SetLastError(DWORD);
int _open_osfhandle(intptr_t, int);
intptr_t _get_osfhandle(int);
int *_errno(void);
#define errno (*_errno())
int _set_doserrno(unsigned long);
int _get_doserrno(unsigned long *);
int strerror_s(char *, size_t, int);
size_t strlen(const char *);
void *memcpy(void *, const void *, size_t);
#endif

typedef struct {
    uint32_t kind, reserved;
    int64_t mtime, size;
    uint64_t device, inode;
} file_observation;

_Static_assert(sizeof(file_observation) == 40 && _Alignof(file_observation) == 8 &&
               offsetof(file_observation, kind) == 0 && offsetof(file_observation, mtime) == 8 &&
               offsetof(file_observation, size) == 16 && offsetof(file_observation, device) == 24 &&
               offsetof(file_observation, inode) == 32, "snapshot record");
_Static_assert(FileIdInfo == 18 && sizeof(FILE_ID_INFO) == 24 && offsetof(FILE_ID_INFO, FileId) == 8 &&
               sizeof(OVERLAPPED) == 32 && offsetof(OVERLAPPED, Offset) == 16 &&
               offsetof(OVERLAPPED, OffsetHigh) == 20, "file identity and offset ABI");
_Static_assert(_O_RDONLY == 0 && _O_NOINHERIT == 128 && ENOENT == 2 && EINTR == 4, "pin status and open flags");

static int failure(int code, DWORD native)
{
    errno = code;
    _set_doserrno(native);
    SetLastError(native);
    return -1;
}

static int file_error(DWORD error)
{
    int code;
    switch (error) {
    case ERROR_FILE_NOT_FOUND:
    case ERROR_PATH_NOT_FOUND: code = ENOENT; break;
    case ERROR_ACCESS_DENIED:
    case ERROR_SHARING_VIOLATION: code = EACCES; break;
    case ERROR_NO_UNICODE_TRANSLATION: code = EILSEQ; break;
    case ERROR_INVALID_PARAMETER:
    case ERROR_INVALID_NAME: code = EINVAL; break;
    case ERROR_NOT_ENOUGH_MEMORY: code = ENOMEM; break;
    case ERROR_ARITHMETIC_OVERFLOW: code = EOVERFLOW; break;
    default: code = EIO;
    }
    return failure(code, error);
}

static DWORD open_entry(const char *path, DWORD access, HANDLE *entry)
{
    win_path name;
    DWORD error = win_path_prepare(&name, path, path ? strlen(path) : 0);
    if (!error) {
        *entry = CreateFileW(name.text, access, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                             OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS | FILE_FLAG_OPEN_REPARSE_POINT, NULL);
        if (*entry == INVALID_HANDLE_VALUE) error = GetLastError();
    }
    win_path_release(&name);
    return error;
}

static DWORD observe(HANDLE entry, file_observation *out)
{
    file_observation fresh = {0};
    DWORD error = win_file_measure(entry, 1, &fresh.kind, &fresh.mtime, &fresh.size);
    if (error) return error;
    FILE_ID_INFO identity;
    if (!GetFileInformationByHandleEx(entry, FileIdInfo, &identity, sizeof identity)) return GetLastError();
    // Never truncate an identity on a filesystem that needs the full 128 bits.
    uint64_t high;
    memcpy(&high, identity.FileId.Identifier + 8, 8);
    if (high) return ERROR_ARITHMETIC_OVERFLOW;
    fresh.device = identity.VolumeSerialNumber;
    memcpy(&fresh.inode, identity.FileId.Identifier, 8);
    *out = fresh;
    return 0;
}

int scpp_windows_snapshot_lstat(const char *path, file_observation *out)
{
    if (!out) return file_error(ERROR_INVALID_PARAMETER);
    HANDLE entry;
    DWORD error = open_entry(path, FILE_READ_ATTRIBUTES, &entry);
    if (error) return file_error(error);
    file_observation fresh;
    error = observe(entry, &fresh);
    if (!CloseHandle(entry) && !error) error = GetLastError();
    if (error) return file_error(error);
    *out = fresh;
    return 0;
}

int scpp_windows_snapshot_fstat(int fd, file_observation *out)
{
    if (!out || fd < 0) return file_error(ERROR_INVALID_PARAMETER);
    intptr_t raw = _get_osfhandle(fd);
    if (raw == -1) return -1;
    DWORD error = observe((HANDLE)raw, out);
    return error ? file_error(error) : 0;
}

int scpp_windows_snapshot_open(const char *path, int flags)
{
    if (flags != (_O_NOINHERIT | FILE_FLAG_OPEN_REPARSE_POINT)) return file_error(ERROR_INVALID_PARAMETER);
    HANDLE entry;
    DWORD error = open_entry(path, GENERIC_READ, &entry);
    if (error) return file_error(error);
    FILE_ATTRIBUTE_TAG_INFO info;
    if (!GetFileInformationByHandleEx(entry, FileAttributeTagInfo, &info, sizeof info)) {
        error = GetLastError();
        CloseHandle(entry);
        return file_error(error);
    }
    if ((info.FileAttributes & FILE_ATTRIBUTE_REPARSE_POINT) && info.ReparseTag == IO_REPARSE_TAG_SYMLINK) {
        CloseHandle(entry);
        return failure(ELOOP, ERROR_CANT_ACCESS_FILE);
    }
    // A successful transfer gives sole ownership to the caller's _close.
    _set_doserrno(0);
    int descriptor = _open_osfhandle((intptr_t)entry, _O_RDONLY | _O_BINARY | _O_NOINHERIT);
    if (descriptor >= 0) return descriptor;
    int code = errno;
    _get_doserrno(&error);
    CloseHandle(entry);
    return failure(code, error);
}

static int64_t read_bytes(int fd, void *out, uint64_t count, OVERLAPPED *position)
{
    if (fd < 0 || !out || count > UINT32_MAX) return file_error(ERROR_INVALID_PARAMETER);
    intptr_t raw = _get_osfhandle(fd);
    if (raw == -1) return -1;
    DWORD taken;
    if (ReadFile((HANDLE)raw, out, (DWORD)count, &taken, position)) return taken;
    DWORD error = GetLastError();
    return error == ERROR_HANDLE_EOF ? 0 : file_error(error);
}

int64_t scpp_windows_snapshot_read(int fd, void *out, uint64_t count)
{
    return read_bytes(fd, out, count, NULL);
}

// Pin reads always supply absolute offsets. They never depend on the shared file pointer.
int64_t scpp_windows_pin_pread(int fd, void *out, uint64_t count, int64_t offset)
{
    if (offset < 0) return file_error(ERROR_INVALID_PARAMETER);
    OVERLAPPED position = {0};
    position.Offset = (DWORD)offset;
    position.OffsetHigh = (DWORD)((uint64_t)offset >> 32);
    return read_bytes(fd, out, count, &position);
}

const char *scpp_windows_pin_strerror(int code, char *out, size_t capacity)
{
    if (!out || !capacity || strerror_s(out, capacity, code)) return "File operation failed";
    return out;
}
