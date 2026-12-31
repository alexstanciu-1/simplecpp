#define WIN32_LEAN_AND_MEAN
#define _CRT_RAND_S
#include <windows.h>
#include <stdint.h>
#include <stdlib.h>

// Fail exactly one native operation on an otherwise live handle. Retry through the real API.
enum fault { NONE, WAIT, EXIT_CODE, KILL, FILE_SIZE, SEEK, READ, SHORT_READ, PEEK, WRITE, FULL, ALLOC };
static enum fault fault;
static DWORD failure;

static int inject(enum fault operation)
{
    if (fault != operation) return 0;
    fault = NONE;
    SetLastError(failure);
    return 1;
}

#define WaitForSingleObject(...) (inject(WAIT) ? WAIT_FAILED : WaitForSingleObject(__VA_ARGS__))
#define GetExitCodeProcess(...) (!inject(EXIT_CODE) && GetExitCodeProcess(__VA_ARGS__))
#define TerminateJobObject(...) (!inject(KILL) && TerminateJobObject(__VA_ARGS__))
#define GetFileSizeEx(...) (!inject(FILE_SIZE) && GetFileSizeEx(__VA_ARGS__))
#define SetFilePointerEx(...) (!inject(SEEK) && SetFilePointerEx(__VA_ARGS__))
#define PeekNamedPipe(...) (!inject(PEEK) && PeekNamedPipe(__VA_ARGS__))
#define ReadFile(file, data, size, bytes, overlap) \
    (!inject(READ) && (inject(SHORT_READ) ? (*(bytes) = 0, TRUE) : ReadFile(file, data, size, bytes, overlap)))
#define WriteFile(file, data, size, bytes, overlap) \
    (!inject(WRITE) && (inject(FULL) ? (*(bytes) = 0, TRUE) : WriteFile(file, data, size, bytes, overlap)))
#define malloc(bytes) (inject(ALLOC) ? NULL : malloc(bytes))
#include "child.c"

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)
#define ERROR_WORD(code, diagnostic) (((int64_t)(code) << 16) | (diagnostic))

int main(int argc, char **argv)
{
    (void)argv;
    if (argc == 2) { fputs("sample", stdout); return 17; }
    WCHAR path[1024];
    char program[4096];
    CHECK(GetModuleFileNameW(NULL, path, 1024) && WideCharToMultiByte(CP_UTF8, 0, path, -1, program, 4096, NULL, NULL));
    int64_t token, error, status = 31, signal = 37;
    CHECK(!scpp_child_start(program, "", "child", 6, 1, "", 0, &token, &error));
    child_state *child = (child_state *)(intptr_t)token;
    failure = 0x80000007u;
    fault = WAIT;
    CHECK(scpp_child_observe(child, 1) == -ERROR_WORD(failure, EIO));
    fault = WAIT;
    CHECK(scpp_child_signal(child) == ERROR_WORD(failure, EIO));
    CHECK(scpp_child_observe(child, 1) == 1);
    failure = ERROR_ACCESS_DENIED;
    fault = KILL;
    CHECK(scpp_child_close(child) == ERROR_WORD(failure, EACCES));
    CHECK(!scpp_child_signal(child));
    fault = EXIT_CODE;
    CHECK(scpp_child_reap(child, 1, &status, &signal) == -ERROR_WORD(failure, EACCES));
    CHECK(status == 31 && signal == 37);
    CHECK(scpp_child_reap(child, 1, &status, &signal) == 1 && status == 17 && !signal);
    CHECK(scpp_child_observe(child, 0) == -10);

    size_t bytes;
    const enum fault modes[] = {FILE_SIZE, SEEK, READ, SHORT_READ, ALLOC};
    const int64_t expected[] = {ERROR_WORD(ERROR_ACCESS_DENIED, EACCES), ERROR_WORD(ERROR_ACCESS_DENIED, EACCES),
                                ERROR_WORD(ERROR_ACCESS_DENIED, EIO), EIO, -1};
    for (unsigned i = 0; i < sizeof modes / sizeof *modes; ++i) {
        fault = modes[i];
        CHECK(!scpp_child_capture(child, 0, &bytes, &error) && !bytes && error == expected[i]);
        char *copy = scpp_child_capture(child, 0, &bytes, &error);
        CHECK(copy && bytes == 6 && !strcmp(copy, "sample") && !error);
        free(copy);
    }
    CHECK(!scpp_child_capture(child, 1, &bytes, &error) && !bytes && !error);
    CHECK(!scpp_child_close(child));

    char buffer[65537];
    child_state channel = {.bytes = buffer};
    CHECK(CreatePipe(&channel.out, &channel.input, NULL, 0));
    CHECK(scpp_channel_receive(&channel) == -11);
    fault = PEEK;
    CHECK(scpp_channel_ready(&channel, 0, 0) == -ERROR_WORD(failure, EACCES));
    fault = PEEK;
    CHECK(scpp_fragment_ready(&channel, 0, 0) == -ERROR_WORD(failure, EACCES));
    fault = PEEK;
    CHECK(scpp_channel_receive(&channel) == -ERROR_WORD(failure, EACCES));
    fault = WRITE;
    CHECK(scpp_channel_send(&channel, "x", 1, 0) == -ERROR_WORD(failure, EACCES));
    fault = FULL;
    CHECK(scpp_channel_send(&channel, "x", 1, 0) == -11 && channel.backpressure);
    CHECK(scpp_channel_send(&channel, "x", 1, 0) == 1 && !channel.backpressure);
    CHECK(scpp_fragment_ready(&channel, 0, 0) == 9);
    fault = READ;
    CHECK(scpp_channel_receive(&channel) == -ERROR_WORD(failure, EACCES));
    CHECK(scpp_channel_receive(&channel) == 1 && buffer[0] == 'x');
    CHECK(CloseHandle(channel.input));
    CHECK(scpp_channel_ready(&channel, 0, 0) == 9 && scpp_channel_receive(&channel) == 0);
    CHECK(CloseHandle(channel.out));
    puts("PASS native wait, stop, reap, capture, channel and fragment errors with retry and EOF");
    return 0;
}
