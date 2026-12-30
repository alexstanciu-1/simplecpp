#include <errno.h>
#include <pthread.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

#define CHECK(name, type) _Static_assert(_Generic(&name, type: 1, default: 0), #name)
_Static_assert(sizeof(int) == 4 && sizeof(long) == 8 && sizeof(uintptr_t) == 8, "LP64");
_Static_assert(sizeof(pthread_t) == 8 && _Alignof(pthread_t) == 8, "thread token");
_Static_assert(__builtin_classify_type((pthread_t)0) == __builtin_classify_type((void *)0), "pointer token");
_Static_assert(sizeof(pthread_mutex_t) == 64 && _Alignof(pthread_mutex_t) == 8, "Darwin mutex");
_Static_assert(sizeof(pthread_cond_t) == 48 && _Alignof(pthread_cond_t) == 8, "Darwin condition");
_Static_assert(_SC_NPROCESSORS_ONLN == 58 && EAGAIN == 35 && EPERM == 1, "Darwin worker constants");
CHECK(getenv, char *(*)(const char *));
CHECK(strcmp, int (*)(const char *, const char *));
CHECK(sysconf, long (*)(int));
CHECK(pthread_create, int (*)(pthread_t *, const pthread_attr_t *, void *(*)(void *), void *));
CHECK(pthread_join, int (*)(pthread_t, void **));
CHECK(pthread_mutex_init, int (*)(pthread_mutex_t *, const pthread_mutexattr_t *));
CHECK(pthread_mutex_destroy, int (*)(pthread_mutex_t *));
CHECK(pthread_mutex_lock, int (*)(pthread_mutex_t *));
CHECK(pthread_mutex_unlock, int (*)(pthread_mutex_t *));
CHECK(pthread_cond_init, int (*)(pthread_cond_t *, const pthread_condattr_t *));
CHECK(pthread_cond_destroy, int (*)(pthread_cond_t *));
CHECK(pthread_cond_wait, int (*)(pthread_cond_t *, pthread_mutex_t *));
CHECK(pthread_cond_signal, int (*)(pthread_cond_t *));
CHECK(pthread_cond_broadcast, int (*)(pthread_cond_t *));
