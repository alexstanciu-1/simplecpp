#define _GNU_SOURCE 1

#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/resource.h>
#include <unistd.h>

static unsigned call_count;

__attribute__((constructor))
static void unbuffer_output(void) {
    if (setvbuf(stdout, NULL, _IONBF, 0) != 0) _Exit(71);
}

int getrusage(__rusage_who_t who, struct rusage *usage) {
    static const long peaks[] = {19, 0, 777, -3, 9007199254740991L, -9007199254740992L, 7};
    if (who != RUSAGE_SELF || (uintptr_t)usage % _Alignof(struct rusage) ||
        call_count >= sizeof(peaks)/sizeof(*peaks)) _Exit(72);
    const unsigned char *record = (const unsigned char *)usage;
    for (size_t index = 0; index < sizeof(*usage); ++index) {
        if (record[index] != 0) _Exit(73);
    }

    const unsigned current = call_count++;
    const char *mode = getenv("PEAK_RSS_MODE");
    const int fail = current == 2 || (mode && !strcmp(mode, "fail"))
                  || (current == 3 && mode && !strcmp(mode, "recover"));
    usage->ru_utime.tv_sec = 303;
    usage->ru_maxrss = peaks[current];
    usage->ru_ixrss = 901;
    if (write(STDOUT_FILENO, "H", 1) != 1) _Exit(74);
    if (!fail) return 0;
    errno = EIO;
    return -1;
}
