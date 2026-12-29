#define _GNU_SOURCE
#include <dlfcn.h>
#include <limits.h>
#include <link.h>
#include <pthread.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>
#include <sys/syscall.h>
#include <unistd.h>

extern void *__libc_malloc(size_t);
extern void __libc_free(void *);
static char executable[PATH_MAX];
static int target, destroy, disconnect, unref;
static pthread_t owner;
static void *image;
static void (*release)(void *);
static uintptr_t finish_offset;
static void *selected;
static int wrong_thread;

/* Private emitted LLVM owner control. The driver also verifies its declaration. */
struct control {
    uint32_t strong, weak, complete;
    void *descriptor;
};
static struct {
    void *ptr;
    size_t size;
} live[64];
static unsigned char state[512];
static size_t state_size;

static int in_app(const void *address) {
    Dl_info info;
    return target && dladdr(address, &info) && info.dli_fbase == image;
}

static void say(int fd, const char *line) {
    (void)syscall(SYS_write, fd, line, strlen(line));
}

__attribute__((constructor)) static void configure(void) {
    const char *path = getenv("PROBE_EXECUTABLE");
    if (!path || readlink("/proc/self/exe", executable, sizeof(executable) - 1) < 0 ||
        strcmp(path, executable)) return;
    // The main executable is the first ELF image, with an empty linker name.
    struct link_map *map;
    if (dlinfo(dlopen(NULL, RTLD_NOW), RTLD_DI_LINKMAP, &map) != 0) _Exit(90);
    image = (void *)map->l_addr;
    owner = pthread_self();
    release = (void (*)(void *))((uintptr_t)image + strtoull(getenv("PROBE_RELEASE"), NULL, 16));
    finish_offset = strtoull(getenv("PROBE_FINISH"), NULL, 16);
    wrong_thread = getenv("PROBE_WRONG_THREAD") != NULL;
    target = 1;
}

void *malloc(size_t size) {
    void *ptr = __libc_malloc(size);
    if (ptr && size >= sizeof(struct control) && in_app(__builtin_return_address(0))) {
        for (size_t i = 0; i < sizeof(live) / sizeof(*live); ++i) {
            if (!live[i].ptr) {
                live[i].ptr = ptr;
                live[i].size = size;
                return ptr;
            }
        }
        _Exit(91);
    }
    return ptr;
}

void free(void *ptr) {
    if (ptr && target && pthread_equal(pthread_self(), owner)) {
        for (size_t i = 0; i < sizeof(live) / sizeof(*live); ++i) {
            if (live[i].ptr == ptr) { live[i].ptr = NULL; break; }
        }
    }
    __libc_free(ptr);
}

void gtk_widget_destroy(void *widget) {
    if (in_app(__builtin_return_address(0))) {
        if (!pthread_equal(pthread_self(), owner)) _Exit(92);
        ++destroy;
        say(2, "destroy\n");
    }
    void (*next)(void *) = dlsym(RTLD_NEXT, "gtk_widget_destroy");
    next(widget);
}

unsigned int g_signal_handlers_disconnect_matched(void *obj, unsigned int mask, unsigned int id,
    unsigned int detail, void *closure, void *func, void *data) {
    if (in_app(__builtin_return_address(0))) {
        if (!pthread_equal(pthread_self(), owner)) _Exit(92);
        ++disconnect;
        say(2, "disconnect\n");
    }
    unsigned int (*next)(void *, unsigned int, unsigned int, unsigned int, void *, void *, void *)
        = dlsym(RTLD_NEXT, "g_signal_handlers_disconnect_matched");
    return next(obj, mask, id, detail, closure, func, data);
}

void g_object_unref(void *object) {
    if (in_app(__builtin_return_address(0))) {
        if (!pthread_equal(pthread_self(), owner)) _Exit(92);
        ++unref;
        say(2, "unref\n");
    }
    void (*next)(void *) = dlsym(RTLD_NEXT, "g_object_unref");
    next(object);
}

static void *worker(void *ptr) {
    if (pthread_equal(pthread_self(), owner)) _Exit(93);
    say(2, "worker release\n");
    release(ptr);
    _Exit(94);
}

__attribute__((noreturn)) void abort(void) {
    if (target && selected && !pthread_equal(pthread_self(), owner)) {
        // The last strong count was consumed, but the remaining managed state must be intact.
        if (!in_app(__builtin_return_address(0)) || ((struct control *)selected)->strong != 0 ||
            memcmp(state, (const char *)selected + sizeof(uint32_t), state_size) ||
            disconnect || unref || destroy > 1) _Exit(95);
        say(2, "guard before retirement\n");
    }
    void (*next)(void) = dlsym(RTLD_NEXT, "abort");
    next();
    _Exit(96);
}

static void start(void) {
    const uintptr_t finish = (uintptr_t)image + finish_offset;
    for (size_t i = 0; i < sizeof(live) / sizeof(*live); ++i) {
        struct control *current = live[i].ptr;
        if (!current || current->strong != 1 || !current->complete || !in_app(current->descriptor)) continue;
        uintptr_t callback;
        memcpy(&callback, current->descriptor, sizeof(callback));
        if (callback != finish) continue;
        if (selected || live[i].size - sizeof(uint32_t) > sizeof(state)) _Exit(97);
        selected = current;
        state_size = live[i].size - sizeof(uint32_t);
        memcpy(state, (const char *)current + sizeof(uint32_t), state_size);
    }
    if (!selected || disconnect || unref || destroy > 1) _Exit(98);
    say(2, "one live owner\n");
    if (wrong_thread) {
        pthread_t thread;
        if (pthread_create(&thread, NULL, worker, selected)) _Exit(99);
        (void)pthread_join(thread, NULL);
        _Exit(100);
    }
}

ssize_t write(int fd, const void *bytes, size_t count) {
    const ssize_t sent = syscall(SYS_write, fd, bytes, count);
    if (target && fd == 1 && pthread_equal(pthread_self(), owner) &&
        ((count == 4 && !memcmp(bytes, "APP|", 4)) ||
         (count == 6 && !memcmp(bytes, "EVENT|", 6)) ||
         (count == 7 && !memcmp(bytes, "WINDOW|", 7)))) start();
    return sent;
}
