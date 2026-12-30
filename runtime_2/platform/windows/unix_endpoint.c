#include "unix_listener.h"

void scpp_unix_close(int64_t fd)
{
    close_endpoint(fd);
}

void scpp_unix_unlink_bound(const char *path, uint64_t device, uint64_t inode)
{
    unlink_endpoint(path, device, inode);
}

int64_t scpp_unix_listen(const char *path, uint64_t *device, uint64_t *inode)
{
    int64_t error;
    int64_t fd = listen_endpoint(path, device, inode, &error);
    return fd < 0 ? -1 : fd;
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
