#include <stdlib.h>
#include <time.h>
#include <stdio.h>
#include <stdint.h>
#include <string.h>
#include <math.h>

struct tm *scpp_windows_gmtime_r(const int64_t *, struct tm *);
struct tm *scpp_windows_localtime_r(const int64_t *, struct tm *);
void scpp_datetime_date_calendar(int64_t, int64_t *);
int scpp_datetime_strtotime(const char *, size_t, int64_t, int64_t *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

static int utc(void)
{
    static const int length[] = {31,28,31,30,31,30,31,31,30,31,30,31};
    int64_t first = -INT64_C(62167219200);
    int weekday = 6;
    struct tm tm;
    for (int year = 0; year <= 9999; ++year) {
        int leap = !(year % 4) && (year % 100 || !(year % 400));
        int yday = 0;
        for (int month = 0; month < 12; ++month) {
            int days = length[month] + (month == 1 && leap);
            int64_t last = first + days * 86400 - 1;
            CHECK(scpp_windows_gmtime_r(&first, &tm) == &tm);
            CHECK(tm.tm_year == year - 1900 && tm.tm_mon == month && tm.tm_mday == 1);
            CHECK(tm.tm_hour == 0 && tm.tm_min == 0 && tm.tm_sec == 0);
            CHECK(tm.tm_wday == weekday && tm.tm_yday == yday && !tm.tm_isdst);
            CHECK(scpp_windows_gmtime_r(&last, &tm) == &tm);
            CHECK(tm.tm_year == year - 1900 && tm.tm_mon == month && tm.tm_mday == days);
            CHECK(tm.tm_hour == 23 && tm.tm_min == 59 && tm.tm_sec == 59);
            CHECK(tm.tm_wday == (weekday + days - 1) % 7 && tm.tm_yday == yday + days - 1);
            weekday = (weekday + days) % 7;
            first = last + 1;
            yday += days;
        }
    }
    CHECK(first == INT64_C(253402300800));
    int64_t invalid[] = {-INT64_C(62167219201), first, INT64_MIN, INT64_MAX};
    struct tm saved = tm;
    for (unsigned i = 0; i < sizeof invalid / sizeof *invalid; ++i) {
        CHECK(!scpp_windows_gmtime_r(&invalid[i], &tm) && !memcmp(&saved, &tm, sizeof tm));
    }
    return 0;
}

static int local(int west)
{
    int64_t epoch = 1704110400; // 2024-01-01 noon UTC
    struct tm tm;
    CHECK(scpp_windows_localtime_r(&epoch, &tm) == &tm);
    CHECK(tm.tm_year == 124 && tm.tm_mon == 0 && tm.tm_mday == 1 && tm.tm_hour == 12 - west);
    tm.tm_isdst = -1;
    CHECK(_mktime64(&tm) == epoch);
    struct tm saved = tm;
    epoch = -1;
    CHECK(!scpp_windows_localtime_r(&epoch, &tm) && !memcmp(&saved, &tm, sizeof tm));
    epoch = INT64_MAX;
    CHECK(!scpp_windows_localtime_r(&epoch, &tm) && !memcmp(&saved, &tm, sizeof tm));
    return 0;
}

static int vendor(void)
{
    int64_t parts[12];
    scpp_datetime_date_calendar(-1, parts);
    CHECK(parts[0] == 1969 && parts[1] == 12 && parts[2] == 31 && parts[3] == 23 && parts[4] == 59 && parts[5] == 59);
    scpp_datetime_date_calendar(-INT64_C(62162121600), parts);
    CHECK(parts[0] == 0 && parts[1] == 2 && parts[2] == 29 && parts[10] == 29 && parts[11] == 1);
    struct { const char *text; int64_t value; } cases[] = {
        {"1970-01-01 00:00:00 UTC", 0}, {"+1 day", 86399}, {"2024-02-31", 1709337600},
        {"2024-07-01 12:00:00 America/New_York", 1719849600}, {"2024-01-01 11:00:00 +05:30", 1704087000}
    };
    int64_t value;
    for (unsigned i = 0; i < sizeof cases / sizeof *cases; ++i) {
        CHECK(scpp_datetime_strtotime(cases[i].text, strlen(cases[i].text), -1, &value) == 1);
        CHECK(value == cases[i].value);
    }
    value = -777;
    CHECK(!scpp_datetime_strtotime("invalid", 7, 0, &value) && value == -777);
    double (*volatile power)(double, double) = pow;
    CHECK(power(4, 0.5) == 2 && power(4, -2) == 0.0625 && signbit(power(-0.0, 3)));
    CHECK(isnan(power(-2, 0.5)) && isinf(power(-2, 1025)) && signbit(power(-2, 1025)));
    return 0;
}

int main(int argc, char **argv)
{
    CHECK(argc == 2 && !utc() && !local(atoi(argv[1])) && !vendor());
    puts("PASS 240000 month boundaries, local UCRT, timelib calendar, strtotime and pow");
    return 0;
}
