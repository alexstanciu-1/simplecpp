// Both the full provider and the SDK expose these process observations through the generated leaf headers.
#include <cstdio>
#include <memory>
#if defined(__linux__)
#include <sys/resource.h>
#include <unistd.h>
#endif

namespace scpp::process {
int64 resident_bytes() {
#if defined(__linux__)
    std::unique_ptr<FILE, decltype(&std::fclose)> file(std::fopen("/proc/self/statm", "r"), &std::fclose);
    long long pages = 0;
    const long page_size = ::sysconf(_SC_PAGESIZE);
    if (file && page_size > 0 && std::fscanf(file.get(), "%*s %lld", &pages) == 1)
        return pages * page_size;
#endif
    return 0;
}

int64 peak_resident_bytes() {
#if defined(__linux__)
    struct rusage usage{};
    if (::getrusage(RUSAGE_SELF, &usage) == 0) return static_cast<int64>(usage.ru_maxrss) * 1024;
#endif
    return 0;
}

int64 resident_bytes(bool_t) { return resident_bytes(); }
int64 peak_resident_bytes(bool_t) { return peak_resident_bytes(); }
}
