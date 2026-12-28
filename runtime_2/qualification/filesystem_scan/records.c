#define _GNU_SOURCE 1

#include <dirent.h>
#include <dlfcn.h>
#include <errno.h>
#include <stddef.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static struct dirent record;
static unsigned call_count;

struct dirent *readdir(DIR *unused) {
    (void)unused;
    if (errno != 0) _Exit(73);
    const char *test = getenv("SCAN_RECORD");
    static const char *names[] = {".", "long captured name that must own bytes", "..", "\xff", "..real", "\x80"};
    memset(&record, 0x7f, sizeof(record));
    if (call_count == sizeof(names)/sizeof(*names)) return NULL;
    const char *name = names[call_count++];
    const size_t size = strlen(name) + 1;
    memcpy(record.d_name, name, size);
    record.d_reclen = (unsigned short)(offsetof(struct dirent, d_name) + size);

    if (call_count == 2 && !strcmp(test, "short")) record.d_reclen = 19;
    if (call_count == 2 && !strcmp(test, "outside-nul")) record.d_reclen = 20;
    if (call_count == 2 && !strcmp(test, "empty-name")) record.d_name[0] = 0;
    errno = EIO;
    return &record;
}

int closedir(DIR *dir) {
    int (*host)(DIR *) = dlsym(RTLD_NEXT, "closedir");
    fputs("closed\n", stderr);
    return host(dir);
}
