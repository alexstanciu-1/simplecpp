#define _GNU_SOURCE
#include <dlfcn.h>
#include <limits.h>
#include <pthread.h>
#include <stddef.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/syscall.h>
#include <unistd.h>

extern void *__libc_malloc(size_t);
extern void __libc_free(void *);
static int target, armed, attempts, fail_at, denied, loaded, attached, destroyed, finalized;
static pthread_t owner;
static char program[PATH_MAX];
static void *latest;
static void *owned[512];

static int on_owner(void) {
    return target && pthread_equal(owner, pthread_self());
}

static int application(const void *caller) {
    Dl_info info;
    return on_owner() && dladdr(caller, &info) && info.dli_fname && !strcmp(info.dli_fname, program);
}

__attribute__((constructor)) static void configure(void) {
    owner = pthread_self();
    const char *entry = getenv("PROBE_EXECUTABLE");
    const char *ordinal = getenv("PROBE_FAIL_AT");
    if (entry && readlink("/proc/self/exe", program, sizeof(program) - 1) >= 0) {
        target = !strcmp(entry, program);
    }
    fail_at = ordinal ? atoi(ordinal) : 0;
}

void *malloc(size_t size) {
    const int reached = application(__builtin_return_address(0));
    if (reached && armed && ++attempts == fail_at) {
        ++denied;
        return NULL;
    }
    void *result = __libc_malloc(size);
    if (reached && result) {
        for (size_t i = 0; i < sizeof(owned) / sizeof(*owned); ++i) {
            if (!owned[i]) { owned[i] = result; return result; }
        }
        _Exit(94);
    }
    return result;
}

void free(void *value) {
    if (value && on_owner()) {
        for (size_t i = 0; i < sizeof(owned) / sizeof(*owned); ++i) {
            if (owned[i] == value) { owned[i] = NULL; break; }
        }
    }
    __libc_free(value);
}

static int is_view(void *widget) {
    unsigned long (*type)(void) = dlsym(RTLD_NEXT, "webkit_web_view_get_type");
    int (*is_a)(void *, unsigned long) = dlsym(RTLD_NEXT, "g_type_check_instance_is_a");
    return type && is_a && is_a(widget, type());
}

static void load_changed(void *view, int event, void *unused) {
    (void)unused;
    // The test waits for WEBKIT_LOAD_FINISHED after the provider has queued its observation.
    if (view == latest && event == 3) loaded = 1;
}

static void view_finalized(void *unused, void *view) {
    (void)unused;
    (void)view;
    ++finalized;
}

void gtk_container_add(void *container, void *widget) {
    void (*next)(void *, void *) = dlsym(RTLD_NEXT, "gtk_container_add");
    next(container, widget);
    if (application(__builtin_return_address(0)) && is_view(widget)) {
        unsigned long (*connect_after)(void *, const char *, void (*)(void *, int, void *), void *, void *, int)
            = dlsym(RTLD_NEXT, "g_signal_connect_data");
        void (*weak_ref)(void *, void (*)(void *, void *), void *) = dlsym(RTLD_NEXT, "g_object_weak_ref");
        latest = widget;
        loaded = 0;
        ++attached;
        connect_after(widget, "load-changed", load_changed, NULL, NULL, 1);
        weak_ref(widget, view_finalized, NULL);
    }
}

void gtk_widget_destroy(void *widget) {
    if (application(__builtin_return_address(0)) && is_view(widget)) ++destroyed;
    void (*next)(void *) = dlsym(RTLD_NEXT, "gtk_widget_destroy");
    next(widget);
}

ssize_t write(int fd, const void *bytes, size_t count) {
    if (fd == 1 && on_owner()) {
        if (count == 5 && !memcmp(bytes, "PUMP|", 5)) {
            int (*iterate)(void *, int) = dlsym(RTLD_NEXT, "g_main_context_iteration");
            for (int i = 0; i < 5000 && !loaded; ++i) {
                iterate(NULL, 0);
                usleep(1000);
            }
            if (!loaded) _Exit(93);
        } else if (count == 4 && !memcmp(bytes, "ARM|", 4)) {
            armed = 1;
        } else if (count == 5 && !memcmp(bytes, "STOP|", 5)) {
            armed = 0;
        }
    }
    return syscall(SYS_write, fd, bytes, count);
}

__attribute__((destructor)) static void report(void) {
    if (target) {
        size_t live = 0;
        for (size_t i = 0; i < sizeof(owned) / sizeof(*owned); ++i) live += owned[i] != NULL;
        char line[120];
        const int length = snprintf(line, sizeof(line),
            "attempts=%d denied=%d attached=%d destroyed=%d finalized=%d live=%zu\n",
            attempts, denied, attached, destroyed, finalized, live);
        (void)syscall(SYS_write, 2, line, (size_t)length);
    }
}
