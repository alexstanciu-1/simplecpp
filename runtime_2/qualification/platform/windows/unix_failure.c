#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <windows.h>
#include <aclapi.h>
#include <stdio.h>

static int access_attempts;
#define SetSecurityInfo(handle, ...) ((void)(handle), ++access_attempts, ERROR_ACCESS_DENIED)
#include "unix_endpoint.c"

int main(void)
{
    uint64_t device = 7, inode = 8;
    if (scpp_unix_listen("denied.sock", &device, &inode) != -1 || device != 7 || inode != 8 ||
        access_attempts != 1 || GetFileAttributesW(L"denied.sock") != INVALID_FILE_ATTRIBUTES ||
        GetLastError() != ERROR_FILE_NOT_FOUND) return 1;
    int64_t error;
    if (listen_endpoint("denied.sock", &device, &inode, &error) != -6 || error != ERROR_ACCESS_DENIED ||
        device != 7 || inode != 8 || access_attempts != 2 || GetFileAttributesW(L"denied.sock") != INVALID_FILE_ATTRIBUTES) return 3;
    if (socket(AF_UNIX, SOCK_STREAM, 0) != INVALID_SOCKET || WSAGetLastError() != WSANOTINITIALISED) return 2;
    puts("PASS failed Unix socket DACL rolls back the path, outputs and startup reference");
    return 0;
}
