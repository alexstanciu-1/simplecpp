#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <stdio.h>

typedef struct { int64_t seconds, nanos; } clock_sample;
int scpp_windows_clock_gettime(int, clock_sample *);
int scpp_windows_clock_nanosleep(int, int, const clock_sample *, clock_sample *);
#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

static uint64_t utc(void)
{
    FILETIME time;
    GetSystemTimePreciseAsFileTime(&time);
    return ((uint64_t)time.dwHighDateTime << 32) | time.dwLowDateTime;
}

int main(void)
{
    clock_sample sample = {17, 19}, remaining = {21, 23};
    CHECK(scpp_windows_clock_gettime(2, &sample) == ERROR_INVALID_PARAMETER);
    CHECK(GetLastError() == ERROR_INVALID_PARAMETER && sample.seconds == 17 && sample.nanos == 19);
    CHECK(scpp_windows_clock_gettime(1, NULL) == ERROR_INVALID_PARAMETER);
    uint64_t before = utc();
    CHECK(!scpp_windows_clock_gettime(0, &sample));
    uint64_t after = utc();
    CHECK(sample.nanos >= 0 && sample.nanos < 1000000000 && sample.nanos % 100 == 0);
    uint64_t time = (uint64_t)(sample.seconds + INT64_C(11644473600)) * 10000000 + sample.nanos / 100;
    // Wall time may step backwards. Its FILETIME epoch and tick scale must still agree.
    CHECK((before <= time && time <= after) || (after <= time && time <= before));
    clock_sample previous;
    CHECK(!scpp_windows_clock_gettime(1, &previous));
    for (int i = 0; i < 128; ++i) {
        CHECK(!scpp_windows_clock_gettime(1, &sample));
        CHECK(sample.nanos >= 0 && sample.nanos < 1000000000);
        CHECK(sample.seconds > previous.seconds ||
              (sample.seconds == previous.seconds && sample.nanos >= previous.nanos));
        previous = sample;
    }
    clock_sample invalid[] = {{-1, 0}, {0, -1}, {0, 1000000000}, {86400, 1}, {INT64_MAX, 0}};
    for (size_t i = 0; i < sizeof invalid / sizeof *invalid; ++i)
        CHECK(scpp_windows_clock_nanosleep(1, 0, invalid + i, &remaining) == ERROR_INVALID_PARAMETER);
    clock_sample request = {0, 0};
    CHECK(scpp_windows_clock_nanosleep(0, 0, &request, &remaining) == ERROR_INVALID_PARAMETER);
    CHECK(scpp_windows_clock_nanosleep(1, 1, &request, &remaining) == ERROR_INVALID_PARAMETER);
    CHECK(!scpp_windows_clock_nanosleep(1, 0, &request, &remaining));
    request.nanos = 2000001;
    CHECK(!scpp_windows_clock_gettime(1, &previous));
    CHECK(!scpp_windows_clock_nanosleep(1, 0, &request, &remaining));
    CHECK(!scpp_windows_clock_gettime(1, &sample));
    CHECK((sample.seconds - previous.seconds) * 1000000000 + sample.nanos - previous.nanos >= request.nanos);
    CHECK(remaining.seconds == 21 && remaining.nanos == 23);
    puts("PASS UTC, monotonic samples, bounded sleep, invalid requests, untouched remainder");
    return 0;
}
