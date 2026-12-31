#include <stdint.h>
#include <stddef.h>

#if __STDC_HOSTED__
#include <time.h>
#else
struct tm {
    int tm_sec, tm_min, tm_hour, tm_mday, tm_mon, tm_year, tm_wday, tm_yday, tm_isdst;
};
int _gmtime64_s(struct tm *, const int64_t *);
int _localtime64_s(struct tm *, const int64_t *);
#endif

_Static_assert(sizeof(struct tm) == 36 && _Alignof(struct tm) == 4 && offsetof(struct tm, tm_year) == 20,
               "UCRT calendar geometry");

struct tm *scpp_windows_gmtime_r(const int64_t *epoch, struct tm *out)
{
    if (*epoch < -INT64_C(62167219200) || *epoch > INT64_C(253402300799)) return NULL;
    // The proleptic Gregorian calendar repeats every 146097 days, including
    // weekdays. Move UTC into 2000..2399 before asking the range-limited UCRT.
    const int64_t anchor = 946684800;
    const int64_t cycle = INT64_C(146097) * 86400;
    int64_t delta = *epoch - anchor;
    int64_t periods = delta / cycle - (delta % cycle < 0);
    int64_t projected = *epoch - periods * cycle;
    struct tm calendar;
    if (_gmtime64_s(&calendar, &projected)) return NULL;
    calendar.tm_year += (int)(periods * 400);
    *out = calendar;
    return out;
}

struct tm *scpp_windows_localtime_r(const int64_t *epoch, struct tm *out)
{
    // Do not translate local years. Historical offsets and DST need not repeat.
    struct tm calendar;
    if (*epoch < 0 || _localtime64_s(&calendar, epoch)) return NULL;
    *out = calendar;
    return out;
}
