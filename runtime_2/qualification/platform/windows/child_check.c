#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <stdlib.h>
#include <stdio.h>
#include <string.h>
#include <errno.h>

typedef struct child child;
int64_t scpp_child_start(const char *, const char *, const char *, size_t, int64_t,
                         const char *, size_t, int64_t *, int64_t *);
int64_t scpp_child_observe(child *, int64_t);
int64_t scpp_child_signal(child *);
int64_t scpp_child_reap(child *, int64_t, int64_t *, int64_t *);
int64_t scpp_child_close(child *);
void scpp_child_drop(child *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu)\n", __LINE__, #test, GetLastError()); return __LINE__; } } while (0)

static int launch(const char *program, HANDLE canary)
{
    char argument[40];
    sprintf_s(argument, sizeof argument, "%llu", (unsigned long long)(uintptr_t)canary);
    int64_t token = 0, error, status, signal;
    CHECK(!scpp_child_start(program, "", argument, strlen(argument) + 1, 1, "", 0, &token, &error));
    child *state = (child *)(intptr_t)token;
    CHECK(scpp_child_observe(state, 1) == 1);
    CHECK(!scpp_child_signal(state));
    CHECK(scpp_child_reap(state, 1, &status, &signal) == 1 && status == 259 && !signal);
    CHECK(!scpp_child_close(state));
    CHECK(WaitForSingleObject(canary, 0) == WAIT_TIMEOUT);
    return 0;
}

int main(int argc, char **argv)
{
    if (argc == 2) {
        BOOL in_job;
        if (!IsProcessInJob(GetCurrentProcess(), NULL, &in_job) || !in_job) return 1;
        HANDLE canary = (HANDLE)(uintptr_t)_strtoui64(argv[1], NULL, 10);
        if (SetEvent(canary)) return 2;
        return 259;
    }
    WCHAR path[1024];
    char program[4096];
    CHECK(GetModuleFileNameW(NULL, path, 1024) && WideCharToMultiByte(CP_UTF8, 0, path, -1, program, 4096, NULL, NULL));
    SECURITY_ATTRIBUTES sa = {sizeof sa, NULL, TRUE};
    HANDLE canary = CreateEventW(&sa, TRUE, FALSE, NULL);
    CHECK(canary && !launch(program, canary));
    DWORD before = 0, after;
    for (int i = 0; i <= 6; ++i) {
        int64_t token = 37, error;
        CHECK(scpp_child_start(program, "", "arg", 3, 1, "", 0, &token, &error) == 9 &&
              error == (((int64_t)ERROR_INVALID_PARAMETER << 16) | EINVAL) && token == 37);
        CHECK(scpp_child_start(program, "", "\xff", 2, 1, "", 0, &token, &error) == 9 &&
              error == (((int64_t)ERROR_NO_UNICODE_TRANSLATION << 16) | EILSEQ) && token == 37);
        CHECK(scpp_child_start(".\\scpp-nonexistent.exe", "", "", 0, 0, "", 0, &token, &error) == 9 && token == 37);
        CHECK(!launch(program, canary));
        CHECK(!scpp_child_start(program, "", "0", 2, 1, "", 0, &token, &error));
        scpp_child_drop((child *)(intptr_t)token);
        // The first failed launch initializes Windows process support lazily.
        if (!i) CHECK(GetProcessHandleCount(GetCurrentProcess(), &before));
    }
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &after) && before == after);
    CHECK(CloseHandle(canary));
    puts("PASS inherited handle allowlist, job, natural 259 status, bad frames, launch rollback and drop");
    return 0;
}
