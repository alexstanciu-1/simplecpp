# Runtime 2 installed common local datetime parsing

Doc Status: planning

This focused WSL slice starts at joined
`5654492e66aac62673c69290ab9f407502746642`. The base `runtime::datetime`
provider now supplies `dt_parse(string text): result<int>` after its
ordinary `publish_datetime_utc.php --activate`. The role uses the same
flavor admission as `dt_format`.

The authored parser admits YYYY-MM-DD, YYYY-MM-DD HH:MM:SS,
YYYY-MM-DDTHH:MM:SS and the fixed UTC Z form. It validates widths
and separators before reading components and shares existing ASCII and
Gregorian validation with `dt_parse_iso_utc`. Date-only inputs use
midnight. A 20-byte value ending in Z delegates to the existing UTC
entry, with its normal success and failure diagnostics.

The private Linux bridge initializes a complete `struct tm` and sets
`tm_isdst=-1`. The publisher's C17 probe verifies the layout, signed
`time_t` representation, and `mktime` and `localtime_r` signatures. The
bridge calls `mktime` once on a validated local input. When it returns
-1, the bridge projects the six normalized calendar fields back to
the authored parser. The parser calls the existing checked
`localtime_r` adapter with -1 and accepts only matching fields. A host
failure returns the existing owned, originless checked error. This
path follows the [published local datetime contract](../../datetime_module.md#host-local-behavior)
and preserves the host's timezone, DST-gap normalization and overlap
choice.

## Focused evidence

The [local parser qualifier](../../../runtime_2/qualification/datetime_utc/local_parse_check.py)
ran the relocated installed launcher in debug and release, with its
authored provider files moved aside. The `--native` option compared the
same cases with the original native preview parser translation unit
compiled from source on the same host. It exercised three POSIX
timezones, all accepted input forms, Gregorian year 0000, leap-year
validation, malformed and embedded NUL data, and unchanged caller
values and originless error details on failure.

The test hook confirmed initialized native calendar storage, the
`tm_isdst=-1` input and the expected host call counts. In UTC0, the
genuine epoch -1 was accepted. An injected `mktime` normalized a
different input to those epoch -1 fields and returned -1 with
`errno=EOVERFLOW`. Both parsers accepted it. A mismatching normalization
with clear errno and a forced `localtime_r` failure both returned the
checked local-time error. For a Z input and for a malformed local
input the hook observed no host calls. For an ordinary positive
timestamp it observed one `mktime` and no round trip.

The application linked the exact datetime archive and libc. Its
manifest had no application C++, native adapter or fallback, and its
product imported `mktime` and `localtime_r` without UTC formatter or
clock calls. Deleting or damaging the archive rejected a warm launch.
Restoring exact bytes recovered the same application. General API
and arity gates and the private host-spelling denial also passed.

| Provider | Publication SHA-256 | Archive SHA-256 |
| --- | --- | --- |
| New five-export datetime | `f8e6afacc87f3a7f426275b5ee83879fce59e86973c686fcf811cde6a1cfc455` | `d3a9bcb2faf58f47ac96d16c60fe4efc877a24270442048e5a6add2e2dadc773` |
| Joined four-export datetime | `835f648b70c9355e9c40958083436a1281268920ac010dd34796da8a6a76ed3d` | `c7e0ca027916898943dab406d0a3d47177b839973984f4af6b9710d9b283b983` |
| Clock | `dbd66595c447bdeb86a463d14e1cf44091416384a51a277e4baef864d76f4782` | `39904f583b48e0e5da95fbc813717d9ef6f463bcd658f047507c130e7f1b1248` |
| PHP date | `f390068abd28311f8e3dcf1ba42713726787a170f63281f0de5af7282b5212a2` | `96cd519632cb4fc86e7e89eebf78bd20bad4e67c9c3b3c474b83ed5c84e689f0` |

The three existing formatter members are byte-identical to the joined
members. The UTC parser member now shares the validation helper. The
existing UTC smoke passed nine samples in two timezones, four range
failures, and seven injected host failures. The new launcher ran the
prior four-export provider with its old behavior and rejected
`dt_parse` on that older generation. The clock and PHP date packages
reproduced the exact joined interface and archive hashes.

This is a focused WSL qualification. It leaves `strtotime` and the
separate current-time formatter failure-transport disposition to
their respective review.
