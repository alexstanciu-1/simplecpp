/* Capture the link names emitted by the selected SDK, including Darwin asm aliases. */
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <unistd.h>

#define REFERENCE(name) __typeof__(&name) const symbol_##name = &name
REFERENCE(__error);
REFERENCE(strerror_r);
REFERENCE(opendir);
REFERENCE(readdir);
REFERENCE(closedir);
REFERENCE(memchr);
REFERENCE(open);
REFERENCE(close);
REFERENCE(mkostemp);
REFERENCE(unlink);
REFERENCE(fstatat);
REFERENCE(lstat);
REFERENCE(fstat);
REFERENCE(mkdir);
REFERENCE(utimensat);
REFERENCE(ftruncate);
REFERENCE(fchmod);
REFERENCE(flock);
REFERENCE(getpid);
REFERENCE(pread);
REFERENCE(read);
REFERENCE(write);
REFERENCE(fopen);
REFERENCE(fclose);
REFERENCE(realpath);
REFERENCE(rename);
REFERENCE(rmdir);
REFERENCE(fread);
REFERENCE(fwrite);
REFERENCE(ferror);
REFERENCE(stdin);
REFERENCE(stdout);
REFERENCE(stderr);
