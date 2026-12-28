#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include "timelib.h"

int scpp_datetime_strtotime(const char *, size_t, int64_t, int64_t *);
static int times, zones, diagnostics, fail_reference, arm_ctor, fail_conversion;
static size_t observed_length;

timelib_time *__real_timelib_time_ctor(void);
timelib_time *__wrap_timelib_time_ctor(void)
{
    if (arm_ctor) {
        arm_ctor = 0;
        return NULL;
    }
    timelib_time *value = __real_timelib_time_ctor();
    if (value) ++times;
    return value;
}

void __real_timelib_time_dtor(timelib_time *);
void __wrap_timelib_time_dtor(timelib_time *value)
{
    if (!value || --times < 0) abort();
    __real_timelib_time_dtor(value);
}

timelib_tzinfo *__real_timelib_parse_tzfile(const char *, const timelib_tzdb *, int *);
timelib_tzinfo *__wrap_timelib_parse_tzfile(const char *id, const timelib_tzdb *db, int *error)
{
    timelib_tzinfo *zone = __real_timelib_parse_tzfile(id, db, error);
    if (zone) ++zones;
    return zone;
}

void __real_timelib_tzinfo_dtor(timelib_tzinfo *);
void __wrap_timelib_tzinfo_dtor(timelib_tzinfo *value)
{
    if (!value || --zones < 0) abort();
    __real_timelib_tzinfo_dtor(value);
}

timelib_time *__real_timelib_strtotime(const char *, size_t, timelib_error_container **,
    const timelib_tzdb *, timelib_tz_get_wrapper);
timelib_time *__wrap_timelib_strtotime(const char *text, size_t length, timelib_error_container **out,
    const timelib_tzdb *db, timelib_tz_get_wrapper lookup)
{
    observed_length = length;
    timelib_time *parsed = __real_timelib_strtotime(text, length, out, db, lookup);
    if (*out) ++diagnostics;
    if (fail_reference) arm_ctor = 1;
    return parsed;
}

void __real_timelib_error_container_dtor(timelib_error_container *);
void __wrap_timelib_error_container_dtor(timelib_error_container *value)
{
    if (!value || --diagnostics < 0) abort();
    __real_timelib_error_container_dtor(value);
}

timelib_long __real_timelib_date_to_int(timelib_time *, int *);
timelib_long __wrap_timelib_date_to_int(timelib_time *value, int *error)
{
    if (fail_conversion) {
        *error = 1;
        return 0;
    }
    return __real_timelib_date_to_int(value, error);
}

static void probe(const char *text, size_t length, int status, int64_t expected)
{
    int64_t out = -777;
    if (scpp_datetime_strtotime(text, length, 0, &out) != status || out != expected
        || observed_length != length || times || zones || diagnostics || arm_ctor) abort();
}

int main(void)
{
    const char *zone = "2024-07-01 12:00:00 America/New_York";
    const char *invalid = "2024-07-01 12:00:00 America/New_York @#";
    const char raw[] = "\0001970-01-01";
    for (int i = 0; i < 10; ++i) {
        probe(zone, strlen(zone), 1, 1719849600);
        probe(invalid, strlen(invalid), 0, -777);
        probe(raw, sizeof(raw) - 1, 1, 0);
        fail_reference = 1;
        probe(zone, strlen(zone), -1, -777);
        fail_reference = 0;
        fail_conversion = 1;
        probe(zone, strlen(zone), 0, -777);
        fail_conversion = 0;
    }
    puts("50 balanced operations; exact full-byte input; reference allocation and integer conversion failure");
}
