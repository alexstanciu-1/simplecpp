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
    return WSAStartup(MAKEWORD(2, 2), &data) == 0;
}

void scpp_unix_close(int64_t fd)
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
    if (fd != INVALID_SOCKET) closesocket(fd);
    WSACleanup();
    return INVALID_SOCKET;
}

static HANDLE bound_entry(const WCHAR *name, DWORD access, BY_HANDLE_FILE_INFORMATION *info)
{
    HANDLE entry = CreateFileW(name, FILE_READ_ATTRIBUTES | DELETE | access,
                               FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL,
                               OPEN_EXISTING, FILE_FLAG_OPEN_REPARSE_POINT, NULL);
    if (entry == INVALID_HANDLE_VALUE) return entry;
    FILE_ATTRIBUTE_TAG_INFO tag;
    if (GetFileInformationByHandleEx(entry, FileAttributeTagInfo, &tag, sizeof tag) &&
        tag.ReparseTag == IO_REPARSE_TAG_AF_UNIX && GetFileInformationByHandle(entry, info)) return entry;
    CloseHandle(entry);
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
    CloseHandle(token);
    if (!valid) return 0;
    union { ACL acl; BYTE bytes[sizeof(ACL) + sizeof(ACCESS_ALLOWED_ACE) + SECURITY_MAX_SID_SIZE]; } rules;
    return InitializeAcl(&rules.acl, sizeof rules, ACL_REVISION) &&
           AddAccessAllowedAce(&rules.acl, ACL_REVISION, FILE_ALL_ACCESS, identity.user.User.Sid) &&
           SetSecurityInfo(entry, SE_FILE_OBJECT, DACL_SECURITY_INFORMATION | PROTECTED_DACL_SECURITY_INFORMATION,
                           NULL, NULL, &rules.acl, NULL) == ERROR_SUCCESS;
}

void scpp_unix_unlink_bound(const char *path, uint64_t device, uint64_t inode)
{
    WCHAR name[108];
    if (!MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, path, -1, name, 108)) return;
    BY_HANDLE_FILE_INFORMATION info;
    HANDLE entry = bound_entry(name, 0, &info);
    if (entry == INVALID_HANDLE_VALUE) return;
    if (info.dwVolumeSerialNumber == device && inode_of(&info) == inode) remove_entry(entry);
    CloseHandle(entry);
}

int64_t scpp_unix_listen(const char *path, uint64_t *device, uint64_t *inode)
{
    SOCKADDR_UN address = {0};
    WCHAR name[108];
    if (!address_for(path, &address, name)) return -1;
    SOCKET fd = open_socket();
    if (fd == INVALID_SOCKET) return -1;
    if (!bind(fd, (struct sockaddr *)&address, sizeof address)) {
        BY_HANDLE_FILE_INFORMATION info;
        HANDLE entry = bound_entry(name, READ_CONTROL | WRITE_DAC, &info);
        if (entry != INVALID_HANDLE_VALUE) {
            if (restrict_access(entry) && !listen(fd, SOMAXCONN)) {
                *device = info.dwVolumeSerialNumber;
                *inode = inode_of(&info);
                CloseHandle(entry);
                return (int64_t)fd;
            }
            remove_entry(entry);
            CloseHandle(entry);
        }
    }
    scpp_unix_close((int64_t)fd);
    return -1;
}

int64_t scpp_unix_valid_seconds(double seconds)
{
    return __builtin_isfinite(seconds) && seconds >= 0;
}

static int ready(SOCKET fd, int connecting, uint64_t deadline)
{
    for (;;) {
        uint64_t now = GetTickCount64();
        uint64_t left = deadline > now ? deadline - now : 0;
        if (left > INT_MAX) left = INT_MAX;
        struct timeval timeout = {(long)(left / 1000), (long)(left % 1000) * 1000};
        fd_set io, errors;
        FD_ZERO(&io);
        FD_ZERO(&errors);
        FD_SET(fd, &io);
        FD_SET(fd, &errors);
        int result = select(0, connecting ? NULL : &io, connecting ? &io : NULL, &errors, &timeout);
        if (result > 0) return io.fd_count && !errors.fd_count;
        if (result < 0 && WSAGetLastError() != WSAEINTR) return 0;
        if (GetTickCount64() >= deadline || (!result && left < INT_MAX)) return 0;
    }
}

int64_t scpp_unix_accept(int64_t fd, double seconds)
{
    if (fd < 0 || !scpp_unix_valid_seconds(seconds)) return -1;
    uint64_t now = GetTickCount64(), deadline = UINT64_MAX;
    double ms = seconds * 1000.0;
    if (ms < (double)INT64_MAX) {
        uint64_t whole = (uint64_t)ms;
        deadline = now + whole + ((double)whole < ms);
    }
    while (ready((SOCKET)fd, 0, deadline)) {
        SOCKET peer = accept((SOCKET)fd, NULL, NULL);
        if (peer != INVALID_SOCKET) {
            u_long active = 0;
            if (peer <= INT64_MAX && SetHandleInformation((HANDLE)peer, HANDLE_FLAG_INHERIT, 0) &&
                !ioctlsocket(peer, FIONBIO, &active) && start()) return (int64_t)peer;
            closesocket(peer);
            break;
        }
        int error = WSAGetLastError();
        if ((error != WSAEINTR && error != WSAEWOULDBLOCK) || GetTickCount64() >= deadline) break;
    }
    return -1;
}

int64_t scpp_unix_connect(const char *path)
{
    SOCKADDR_UN address = {0};
    WCHAR name[108];
    if (!address_for(path, &address, name)) return -1;
    SOCKET fd = open_socket();
    if (fd == INVALID_SOCKET) return -1;
    int connected = !connect(fd, (struct sockaddr *)&address, sizeof address);
    if (!connected && WSAGetLastError() == WSAEWOULDBLOCK && ready(fd, 1, GetTickCount64() + 200)) {
        int error = 0, size = sizeof error;
        connected = !getsockopt(fd, SOL_SOCKET, SO_ERROR, (char *)&error, &size) && !error;
    }
    u_long active = 0;
    if (connected && !ioctlsocket(fd, FIONBIO, &active)) return (int64_t)fd;
    scpp_unix_close((int64_t)fd);
    return -1;
}

static int64_t transfer(int result)
{
    if (result >= 0) return result;
    int error = WSAGetLastError();
    return error == WSAEINTR ? -4 : -(int64_t)error;
}

int64_t scpp_unix_receive(int64_t fd, char *bytes, uint64_t capacity)
{
    return transfer(recv((SOCKET)fd, bytes, capacity > INT_MAX ? INT_MAX : (int)capacity, 0));
}

int64_t scpp_unix_send(int64_t fd, const char *bytes, uint64_t size, uint64_t offset)
{
    if (offset > size) return -WSAEINVAL;
    uint64_t count = size - offset;
    return transfer(send((SOCKET)fd, bytes + offset, count > INT_MAX ? INT_MAX : (int)count, 0));
}

int64_t scpp_unix_set_timeout(int64_t fd, int64_t seconds)
{
    if (seconds < 0 || seconds > UINT32_MAX / 1000) return 0;
    DWORD timeout = (DWORD)seconds * 1000;
    return !setsockopt((SOCKET)fd, SOL_SOCKET, SO_RCVTIMEO, (const char *)&timeout, sizeof timeout) &&
           !setsockopt((SOCKET)fd, SOL_SOCKET, SO_SNDTIMEO, (const char *)&timeout, sizeof timeout);
}
