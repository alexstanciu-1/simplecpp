#ifndef SCPP_FCGI_WINDOWS_H
#define SCPP_FCGI_WINDOWS_H

#include "unix_listener.h"

static INIT_ONCE fcgi_once = INIT_ONCE_STATIC_INIT;
static int init_status = -1;

static BOOL CALLBACK initialize(PINIT_ONCE once, PVOID parameter, PVOID *context)
{
    (void)once;
    (void)parameter;
    (void)context;
    init_status = FCGX_Init();
    return TRUE;
}

int64_t scpp_fcgi_host_listen(const char *path, uint64_t *device, uint64_t *inode, int64_t *error)
{
    *error = 0;
    if (!InitOnceExecuteOnce(&fcgi_once, initialize, NULL, NULL) || init_status) return -2;
    return listen_endpoint(path, device, inode, error);
}

void scpp_fcgi_host_close(int64_t fd, const char *path, uint64_t device, uint64_t inode)
{
    close_endpoint(fd);
    unlink_endpoint(path, device, inode);
}

int64_t scpp_fcgi_host_ready(int64_t fd, int64_t idle_ms, int64_t *error)
{
    *error = 0;
    if (fd < 0 || idle_ms < 0 || idle_ms > INT_MAX) return -1;
    struct timeval timeout = {(long)(idle_ms / 1000), (long)(idle_ms % 1000) * 1000};
    fd_set input;
    FD_ZERO(&input);
    FD_SET((SOCKET)fd, &input);
    int status = select(0, &input, NULL, NULL, &timeout);
    if (status >= 0) return status;
    int cause = WSAGetLastError();
    if (cause == WSAEINTR) return 0;
    *error = cause;
    return -1;
}

const char *scpp_fcgi_host_error_text(int64_t error)
{
    static _Thread_local char bytes[2048];
    WCHAR message[512];
    DWORD size = FormatMessageW(FORMAT_MESSAGE_FROM_SYSTEM | FORMAT_MESSAGE_IGNORE_INSERTS,
                                NULL, (DWORD)error, 0, message, 512, NULL);
    while (size && (message[size - 1] == L'\r' || message[size - 1] == L'\n')) --size;
    message[size] = 0;
    if (size && WideCharToMultiByte(CP_UTF8, 0, message, -1, bytes, sizeof bytes, NULL, NULL)) return bytes;
    return "Windows FastCGI socket error";
}

// The synchronous fcgiapp.c engine needs an integer descriptor. The active
// request owns both the listener reference and the full-width accepted socket.
// Restore the borrowed thread-local context at each protocol call boundary.
struct fcgi_transport {
    SOCKET listener;
    SOCKET peer;
};

static _Thread_local struct fcgi_transport *active;
enum { FCGI_LISTENER = 1, FCGI_PEER = 2 };

int OS_LibInit(int stdio_fds[3]) { (void)stdio_fds; return 0; }
int OS_IsFcgi(int fd) { (void)fd; return 1; }
void OS_ShutdownPending(void) {}
int OS_CreateLocalIpcFd(const char *path, int backlog)
{
    (void)path;
    (void)backlog;
    SetLastError(ERROR_NOT_SUPPORTED);
    return -1;
}

int OS_Accept(int listener, int interrupt, const char *addresses)
{
    (void)interrupt;
    (void)addresses;
    if (!active || listener != FCGI_LISTENER || active->peer != INVALID_SOCKET) return -1;
    SOCKET peer = accept(active->listener, NULL, NULL);
    if (peer == INVALID_SOCKET) return -1;
    u_long nonblocking = 0;
    if (!SetHandleInformation((HANDLE)peer, HANDLE_FLAG_INHERIT, 0) || ioctlsocket(peer, FIONBIO, &nonblocking)) {
        DWORD error = GetLastError();
        closesocket(peer);
        SetLastError(error);
        return -1;
    }
    active->peer = peer;
    return FCGI_PEER;
}

int OS_Read(int fd, char *bytes, size_t count)
{
    if (!active || fd != FCGI_PEER) return -1;
    return recv(active->peer, bytes, count > INT_MAX ? INT_MAX : (int)count, 0);
}

int OS_Write(int fd, char *bytes, size_t count)
{
    if (!active || fd != FCGI_PEER) return -1;
    return send(active->peer, bytes, count > INT_MAX ? INT_MAX : (int)count, 0);
}

int OS_IpcClose(int fd, int shutdown_ok)
{
    if (!active || fd != FCGI_PEER || active->peer == INVALID_SOCKET) return 0;
    if (shutdown_ok) (void)shutdown(active->peer, SD_SEND);
    int result = closesocket(active->peer);
    active->peer = INVALID_SOCKET;
    return result;
}
#endif
