// Link the emitted functions with --wrap on the reader's complete-object constructor.
#include <cstdint>
#include <cstdio>
#define CASES(X) X(control,0) X(unused,0) X(init,1) X(later,1) X(copied,1) X(arg,1) \
    X(received,1) X(directFail,0) X(factoryFail,0) X(nested,1) X(nestedFail,0) X(absent,0) X(cycles,1) X(snapshots,1) X(pair,2) X(once,1) X(twice,2) \
    X(joinedLeft,1) X(joinedRight,1) X(changed,1) X(unwindCopy,1) X(refill,1) X(repeatedExit,1) X(repeatedThrow,1)
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
#define DECLARE(name, expected) int64_t fn_##name();
CASES(DECLARE)
}
#ifdef CPP
using namespace scpp_scalar;
#endif
static int attempts, stop;
struct injected {};
extern "C" void __real__ZN4scpp16json_pull_readerC1Ev(void*);
extern "C" void __wrap__ZN4scpp16json_pull_readerC1Ev(void* p) {
    if (++attempts == stop) throw injected{};
    __real__ZN4scpp16json_pull_readerC1Ev(p);
}
int main() {
    int errors = 0;
    struct probe { const char* name; int64_t (*call)(); int expected; };
#define ENTRY(name, expected) {#name, fn_##name, expected},
    const probe tests[] = { CASES(ENTRY) };
    for (auto test : tests) {
        for (stop = 0; stop <= 2; ++stop) {
            attempts = 0;
            bool failed = false;
            try { if (test.call() != 1) ++errors; }
            catch (injected&) { failed = true; }
            if (stop == 0) std::printf("%s %d\n", test.name, attempts);
            const bool injected_failure = stop > 0 && stop <= test.expected;
            if (attempts != (injected_failure ? stop : test.expected) || failed != injected_failure) {
                std::fprintf(stderr, "%s injection %d observed %d attempts, failure %d\n", test.name, stop, attempts, failed);
                ++errors;
            }
        }
    }
    return errors != 0;
}
