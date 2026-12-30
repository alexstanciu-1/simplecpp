#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdlib.h>
#include <unistd.h>

long sysconf(int name)
{
    if (name == _SC_NPROCESSORS_ONLN) {
        const char *selected = getenv("SCPP_POOL_TEST_ONLINE");
        if (selected) return strtol(selected, NULL, 10);
    }
    typedef long (*native_sysconf)(int);
    native_sysconf query = (native_sysconf)dlsym(RTLD_NEXT, "sysconf");
    if (!query) abort();
    return query(name);
}
