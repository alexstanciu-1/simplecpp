// dev002 (glibc). The timing binary contains no allocator hooks.
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <time.h>

extern int64_t bookings(int64_t) __asm__(BOOKINGS);
static uint64_t calls, bytes;
#ifdef COUNT
extern void *__libc_malloc(size_t), *__libc_calloc(size_t,size_t), *__libc_realloc(void*,size_t);
void *malloc(size_t n) { ++calls; bytes+=n; return __libc_malloc(n); }
void *calloc(size_t a,size_t n) { ++calls; bytes+=a*n; return __libc_calloc(a,n); }
void *realloc(void *p,size_t n) { ++calls; bytes+=n; return __libc_realloc(p,n); }
#endif
static uint64_t now(void) {
    struct timespec t;
    clock_gettime(CLOCK_MONOTONIC,&t);
    return 1000000000ULL*t.tv_sec+t.tv_nsec;
}
int __wrap_main(int argc, char **argv) {
    if (argc!=4) return 2;
    int seed=atoi(argv[1]), batches=atoi(argv[2]);
    int64_t expected=atoll(argv[3]);
    if (bookings(seed)!=expected) return 3;
    uint64_t start=now();
    calls=bytes=0;
    for (int i=0;i<batches;i++) if (bookings(seed)!=expected) return 4;
    uint64_t allocations=calls, requested=bytes;
    printf("%lu %lu %lu\n",now()-start,allocations,requested);
    return 0;
}
