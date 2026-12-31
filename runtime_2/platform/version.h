// Desktop adapters write at most the offered suffix. The count excludes a terminator.
#if defined(_WIN32)
typedef struct {
    uint32_t size, major, minor, build, platform;
    uint16_t service_pack[128];
} scpp_version_info;
_Static_assert(sizeof(scpp_version_info) == 276, "OSVERSIONINFOW");
__declspec(dllimport) int __stdcall GetVersionExW(scpp_version_info *);
static int64_t scpp_version_component(unsigned char *out, int64_t room, uint32_t value)
{
    unsigned char digits[10];
    int64_t count = 0;
    do {
        digits[count++] = '0' + value % 10;
        value /= 10;
    } while (value);
    if (count > room) return -1;
    for (int64_t i = 0; i < count; ++i) out[i] = digits[count - 1 - i];
    return count;
}
#elif defined(__APPLE__)
extern int sysctlbyname(const char *, void *, __SIZE_TYPE__ *, void *, __SIZE_TYPE__);
#elif defined(__linux__)
typedef struct {
    char system[65], node[65], release[65], version[65], machine[65], domain[65];
} scpp_utsname;
extern int uname(scpp_utsname *);
#endif

__attribute__((visibility("hidden"))) int64_t scpp_platform_version(unsigned char *out, int64_t room)
{
    if (!out || room <= 0) return -1;
#if defined(_WIN32)
    scpp_version_info os;
    os.size = sizeof os;
    if (!GetVersionExW(&os)) return -1;
    uint32_t fields[] = {os.major, os.minor, os.build};
    int64_t used = 0;
    for (int i = 0; i < 3; ++i) {
        if (used == room) return -1;
        if (i) out[used++] = '.';
        int64_t size = scpp_version_component(out + used, room - used, fields[i]);
        if (size < 0) return -1;
        used += size;
    }
    return used;
#elif defined(__APPLE__)
    __SIZE_TYPE__ size = (__SIZE_TYPE__)room;
    if (sysctlbyname("kern.osproductversion", out, &size, 0, 0) || size <= 1 ||
        size > (__SIZE_TYPE__)room || out[size - 1]) return -1;
    return (int64_t)size - 1;
#elif defined(__linux__)
    scpp_utsname os;
    if (uname(&os)) return -1;
    for (int64_t i = 0; i < 65; ++i) {
        if (!os.release[i]) return i ? i : -1;
        if (i == room) return -1;
        out[i] = (unsigned char)os.release[i];
    }
    return -1;
#else
    return -1;
#endif
}
_Static_assert(_Generic(&scpp_platform_version, int64_t (*)(unsigned char *, int64_t): 1, default: 0), "OS version ABI");
