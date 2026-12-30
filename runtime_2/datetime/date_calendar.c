#include <stdint.h>
#include <limits.h>
#include <string.h>
#include "timelib/timelib.h"

_Static_assert(sizeof(timelib_sll) == 8 && (timelib_sll)-1 < 0, "Signed wide timelib scalar");
_Static_assert(sizeof(int) == 4 && INT_MIN == INT32_MIN, "PHP leap token's narrowed year");

/* The vendor representation stays private. Return the ordered calendar facts used by date.phs. */
void scpp_datetime_date_calendar(int64_t epoch, int64_t out[static 12]) {
	timelib_time value = {0};
	timelib_unixtime2gmt(&value, (timelib_sll)epoch);
	timelib_sll week, week_year;
	timelib_isoweek_from_date(value.y, value.m, value.d, &week, &week_year);
	const uint32_t year_word = (uint32_t)value.y;
	int32_t short_year;
	memcpy(&short_year, &year_word, sizeof(short_year));
	const int64_t parts[] = {
		value.y, value.m, value.d, value.h, value.i, value.s,
		timelib_day_of_week(value.y, value.m, value.d),
		timelib_day_of_year(value.y, value.m, value.d), week, week_year,
		timelib_days_in_month(value.y, value.m), timelib_days_in_month(short_year, 2) - 28,
	};
	memcpy(out, parts, sizeof(parts));
}
