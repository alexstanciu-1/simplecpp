#include <stdint.h>
#include <string.h>

#include "timelib/timelib.h"
#include "timelib/timelib_private.h"

_Static_assert(sizeof(size_t) == 8 && sizeof(timelib_sll) == 8 &&
               TIMELIB_LONG_MIN == INT64_MIN && TIMELIB_LONG_MAX == INT64_MAX, "Unexpected timelib target widths");

struct zone_context {
    const timelib_tzdb *db;
    timelib_tzinfo **zones;
};

/* timelib's callback borrows the zone and does not receive a user context. */
static _Thread_local struct zone_context *active_zones;

static timelib_tzinfo *lookup_zone(const char *name, const timelib_tzdb *db, int *error)
{
    int first = 0, end = db->index_size;
    while (first < end) {
        int mid = first + (end - first) / 2;
        if (timelib_strcasecmp(db->index[mid].id, name) < 0)
            first = mid + 1;
        else
            end = mid;
    }
    if (first == db->index_size || timelib_strcasecmp(db->index[first].id, name) != 0 ||
        active_zones == NULL || active_zones->db != db) {
        *error = TIMELIB_ERROR_NO_SUCH_TIMEZONE;
        return NULL;
    }

    timelib_tzinfo **slot = &active_zones->zones[first];
    *error = TIMELIB_ERROR_NO_ERROR;
    if (*slot == NULL) *slot = timelib_parse_tzfile(db->index[first].id, db, error);
    return *slot;
}

/* Return only completed integer values. All lib-owned objects stay in this call. */
int scpp_datetime_strtotime(const char *text, size_t length, int64_t base, int64_t *out)
{
    const timelib_tzdb *db = timelib_builtin_db();
    timelib_tzinfo *zones[db->index_size];
    memset(zones, 0, sizeof zones);
    struct zone_context current = {db, zones};
    struct zone_context *previous = active_zones;
    active_zones = &current;

    int error = TIMELIB_ERROR_NO_ERROR;
    int status = 0;
    timelib_tzinfo *utc = lookup_zone("UTC", db, &error);
    if (utc != NULL) {
        timelib_error_container *diagnostics = NULL;
        timelib_time *parsed = timelib_strtotime(text, length, &diagnostics, db, lookup_zone);
        const int valid = diagnostics->error_count == 0;
        timelib_error_container_dtor(diagnostics);
        if (valid) {
            timelib_time *reference = timelib_time_ctor();
            if (reference != NULL) {
                reference->zone_type = TIMELIB_ZONETYPE_ID;
                reference->tz_info = utc;
                timelib_unixtime2local(reference, base);
                timelib_fill_holes(parsed, reference, TIMELIB_NO_CLONE);
                timelib_update_ts(parsed, utc);
                const timelib_sll seconds = timelib_date_to_int(parsed, &error);
                if (error == 0) {
                    *out = seconds;
                    status = 1;
                }
                timelib_time_dtor(reference);
            } else {
                status = -1;
            }
        }
        timelib_time_dtor(parsed);
    }

    active_zones = previous;
    for (int i = 0; i < db->index_size; ++i) {
        if (zones[i] != NULL) timelib_tzinfo_dtor(zones[i]);
    }
    return status;
}
