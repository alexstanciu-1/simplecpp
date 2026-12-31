#define _CRT_RAND_S
#include <stdlib.h>
#include <errno.h>
#include <stdio.h>
#include <string.h>

// Fail after one collision, then retry with a successful draw sequence.
static unsigned draws;
static int fail_second = 1;
static int draw(unsigned *bits)
{
    *bits = draws++;
    if (fail_second && draws == 2) {
        errno = EACCES;
        return EINVAL;
    }
    return 0;
}
#define rand_s draw
#include "stage.c"

int main(void)
{
    const char *prior = ".scpp-stage-AAAAAA";
    HANDLE file = CreateFileW(L".scpp-stage-AAAAAA", GENERIC_WRITE, 0, NULL, CREATE_NEW, 0, NULL);
    DWORD written;
    if (file == INVALID_HANDLE_VALUE || !WriteFile(file, "keep", 4, &written, NULL) ||
        written != 4 || !CloseHandle(file)) return 1;
    char path[] = "./.scpp-stage-XXXXXX";
    if (scpp_windows_stage_reserve(path, 1) != -1 || errno != EINVAL || draws != 2) return 7;
    unsigned long native = 0;
    if (_get_doserrno(&native) || native != 0 || strcmp(path, "./.scpp-stage-XXXXXX")) return 8;
    fail_second = 0;
    draws = 0;
    int descriptor = scpp_windows_stage_reserve(path, 1);
    if (descriptor < 0 || draws != 2 || strcmp(path, "./.scpp-stage-BAAAAA") || _close(descriptor)) return 2;
    if (!DeleteFileW(L".scpp-stage-BAAAAA")) return 3;
    FILE *old = NULL;
    if (fopen_s(&old, prior, "rb")) return 4;
    char bytes[5];
    if (fread(bytes, 1, sizeof bytes, old) != 4 || memcmp(bytes, "keep", 4) || fclose(old)) return 5;
    if (!DeleteFileW(L".scpp-stage-AAAAAA")) return 6;
    puts("PASS reservation preserved random failure, prior contents and exclusive retry");
    return 0;
}
