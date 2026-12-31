#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <windows.h>
#include <aclapi.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

int64_t scpp_unix_listen(const char *, uint64_t *, uint64_t *);
void scpp_unix_unlink_bound(const char *, uint64_t, uint64_t);
int64_t scpp_unix_connect(const char *);
int64_t scpp_unix_accept(int64_t, double);
int64_t scpp_unix_valid_seconds(double);
int64_t scpp_unix_receive(int64_t, char *, uint64_t);
int64_t scpp_unix_send(int64_t, const char *, uint64_t, uint64_t);
int64_t scpp_unix_set_timeout(int64_t, int64_t);
void scpp_unix_close(int64_t);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu)\n", __LINE__, #test, GetLastError()); return __LINE__; } } while (0)
static const char path[] = "\xc3\xa9.sock";
static const WCHAR name[] = L"\u00e9.sock";

static int private_acl(void)
{
    HANDLE file = CreateFileW(name, READ_CONTROL, 7, NULL, OPEN_EXISTING, FILE_FLAG_OPEN_REPARSE_POINT, NULL);
    CHECK(file != INVALID_HANDLE_VALUE);
    PSECURITY_DESCRIPTOR sd;
    PACL acl;
    CHECK(GetSecurityInfo(file, SE_FILE_OBJECT, DACL_SECURITY_INFORMATION, NULL, NULL, &acl, NULL, &sd) == ERROR_SUCCESS);
    SECURITY_DESCRIPTOR_CONTROL control;
    DWORD revision;
    CHECK(GetSecurityDescriptorControl(sd, &control, &revision) && (control & SE_DACL_PROTECTED));
    ACCESS_ALLOWED_ACE *ace;
    CHECK(acl && acl->AceCount == 1 && GetAce(acl, 0, (void **)&ace));
    CHECK(ace->Header.AceType == ACCESS_ALLOWED_ACE_TYPE && ace->Mask == FILE_ALL_ACCESS);
    HANDLE token;
    CHECK(OpenProcessToken(GetCurrentProcess(), TOKEN_QUERY, &token));
    union { TOKEN_USER user; BYTE bytes[sizeof(TOKEN_USER) + SECURITY_MAX_SID_SIZE]; } identity;
    DWORD size;
    CHECK(GetTokenInformation(token, TokenUser, &identity, sizeof identity, &size));
    CHECK(EqualSid(&ace->SidStart, identity.user.User.Sid));
    CHECK(CloseHandle(token) && CloseHandle(file) && !LocalFree(sd));
    return 0;
}

static int session(int timed)
{
    uint64_t device = 0, inode = 0, a = 1, b = 2;
    int64_t listener = scpp_unix_listen(path, &device, &inode);
    CHECK(listener >= 0);
    if (timed) CHECK(!private_acl());
    CHECK(scpp_unix_listen(path, &a, &b) == -1 && a == 1 && b == 2);
    CHECK(scpp_unix_accept(listener, 0) == -1);
    CHECK(scpp_unix_accept(listener, -0.5) == -1);
    if (timed) {
        uint64_t start = GetTickCount64();
        CHECK(scpp_unix_accept(listener, 0.05) == -1);
        CHECK(GetTickCount64() - start >= 30 && GetTickCount64() - start < 2000);
    }
    int64_t client = scpp_unix_connect(path);
    CHECK(client >= 0);
    int64_t peer = scpp_unix_accept(listener, 1);
    CHECK(peer >= 0);
    DWORD flags;
    CHECK(GetHandleInformation((HANDLE)peer, &flags) && !(flags & HANDLE_FLAG_INHERIT));
    CHECK(GetHandleInformation((HANDLE)client, &flags) && !(flags & HANDLE_FLAG_INHERIT));
    CHECK(GetHandleInformation((HANDLE)listener, &flags) && !(flags & HANDLE_FLAG_INHERIT));
    scpp_unix_unlink_bound(path, device, inode);
    scpp_unix_close(listener);
    CHECK(GetFileAttributesW(name) == INVALID_FILE_ATTRIBUTES);
    CHECK(!scpp_unix_set_timeout(peer, -1) && !scpp_unix_set_timeout(peer, INT64_MAX));
    CHECK(scpp_unix_set_timeout(peer, 1));
    char bytes[16];
    if (timed) {
        uint64_t start = GetTickCount64();
        CHECK(scpp_unix_receive(peer, bytes, 1) == -WSAETIMEDOUT);
        CHECK(GetTickCount64() - start >= 800 && GetTickCount64() - start < 4000);
    }
    CHECK(scpp_unix_set_timeout(peer, 0));
    CHECK(scpp_unix_send(client, "xxA\0B\n", 6, 2) == 4);
    CHECK(scpp_unix_receive(peer, bytes, sizeof bytes) == 4 && !memcmp(bytes, "A\0B\n", 4));
    CHECK(scpp_unix_send(peer, "xy", 2, 0) == 2);
    scpp_unix_close(peer);
    CHECK(scpp_unix_receive(client, bytes, sizeof bytes) == 2 && !memcmp(bytes, "xy", 2));
    CHECK(!scpp_unix_receive(client, bytes, sizeof bytes));
    scpp_unix_close(client);
    return 0;
}

int main(void)
{
    CHECK(!scpp_unix_valid_seconds(-1) && !scpp_unix_valid_seconds(__builtin_nan("")) &&
          !scpp_unix_valid_seconds(__builtin_inf()) && scpp_unix_valid_seconds(0));
    uint64_t device = 0, inode = 0;
    char large[109];
    memset(large, 'x', 108);
    large[108] = 0;
    CHECK(scpp_unix_listen(large, &device, &inode) == -1);
    CHECK(scpp_unix_listen("\xff", &device, &inode) == -1);
    CHECK(scpp_unix_connect(path) == -1);
    CHECK(!session(1));
    int64_t listener = scpp_unix_listen(path, &device, &inode);
    CHECK(listener >= 0 && MoveFileW(name, L"moved.sock"));
    HANDLE file = CreateFileW(name, GENERIC_WRITE, 0, NULL, CREATE_NEW, 0, NULL);
    CHECK(file != INVALID_HANDLE_VALUE && CloseHandle(file));
    scpp_unix_unlink_bound(path, device, inode);
    CHECK(GetFileAttributesW(name) != INVALID_FILE_ATTRIBUTES && DeleteFileW(name));
    uint64_t other_device, other_inode;
    int64_t other = scpp_unix_listen(path, &other_device, &other_inode);
    CHECK(other >= 0);
    scpp_unix_unlink_bound(path, device, inode);
    CHECK(GetFileAttributesW(name) != INVALID_FILE_ATTRIBUTES);
    scpp_unix_unlink_bound(path, other_device, other_inode);
    scpp_unix_close(other);
    scpp_unix_close(listener);
    CHECK(DeleteFileW(L"moved.sock"));
    DWORD before, after;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &before));
    for (int i = 0; i < 12; ++i) CHECK(!session(0));
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &after) && before == after);
    CHECK(socket(AF_UNIX, SOCK_STREAM, 0) == INVALID_SOCKET && WSAGetLastError() == WSANOTINITIALISED);
    puts("PASS AF_UNIX private ACL, alias replacement, timeout, UTF-8, binary, EOF, ownership");
    return 0;
}
