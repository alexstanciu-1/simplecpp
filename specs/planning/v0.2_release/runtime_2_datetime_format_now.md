# Runtime 2 installed current local datetime format

Doc Status: planning

This focused WSL replay starts from joined
`b279417ca8175764da8f93dbf79414618b742542`. The ordinary installed
`runtime::datetime` selection now provides the general source spelling
`dt_format_now(string format): string` after
`publish_datetime_utc.php --activate`. C++ uses the general spelling
with the selected module. PHP, JavaScript and Python require
`general_api`. The optional clock and PHP date packages keep their
own selection and exports.

The new archive member reuses the already-qualified private realtime
reader and the authored explicit-timestamp local formatter. It
keeps the evaluated pattern live, reads `CLOCK_REALTIME` once,
checks the sample, then sends the sampled whole seconds to the existing
formatter. Host timezone, DST, raw format bytes and result ownership
follow the [existing formatter contract](../../datetime_module.md#host-local-behavior).
The publisher checks the clock and calendar signatures and layouts with
the existing C17 probes. No external clock archive or new target ABI
is needed.

## Focused installed verification

The [current local formatter qualifier](../../../runtime_2/qualification/datetime_utc/local_now_check.py)
ran the relocated launcher with the authored source directories moved
aside. Its debug and release applications each linked the exact
datetime archive, with libc-only dynamic linkage and no application
C++, native adapter or fallback. Controlled samples verified pattern
evaluation before the host clock read, one read and one local
conversion, epoch -1, a fixed offset, a spring DST boundary, embedded
NUL, an escaped token and a final backslash. A throwing pattern
performed neither host call. The qualifier also checked source grants
and arity, warm missing and corrupt archive rejection and exact
restoration, plus a consumer of the UTC, clock and PHP date roles.

| Package | Publication SHA-256 | Archive SHA-256 |
| --- | --- | --- |
| Datetime with four exports | `4005f3415978daac4ee945b905fc70e2d6ae3a4daa5760435895018a9c90350d` | `c7e0ca027916898943dab406d0a3d47177b839973984f4af6b9710d9b283b983` |
| Joined three-export datetime | `aad0bf5e01b6b47c6430a9f3b9e5a53cbaa3dc50cdfae68b5597f08d819b7ec0` | `6914587dadddb64b991756d86980d3c09c477c7344ca15c6a08e8c7d71e395fe` |
| Clock | `c03f328ffba074bf16d05dc4472fa2c58bfc9f7ef75537dfd64f0b831128f2b0` | `39904f583b48e0e5da95fbc813717d9ef6f463bcd658f047507c130e7f1b1248` |
| PHP date | `335e31e890e6cd94d89325d2def4bad68e636d47fa2e1a49b6781a2b335e2cd9` | `96cd519632cb4fc86e7e89eebf78bd20bad4e67c9c3b3c474b83ed5c84e689f0` |

The previous three datetime object members are byte-identical
inside the new archive. The latest launcher also accepted the exact
joined three-export generation and diagnosed only the missing new
export. Independently staged clock and date publications had the same
generation and bytes on both compiler pins.

## Alpha failure-transport disposition

With an injected host clock EIO, Runtime 2 reports
`datetime host clock read failed` through the existing owned exception
path. An invalid fractional component reports
`datetime host clock sample is invalid` before local conversion.
A NULL `localtime_r` reports the existing
`datetime value cannot be represented as host calendar time`.
The installed qualifier caught each exception and observed the prior
destination in `finally`, with empty diagnostic file and zero line.
The clock failure and invalid fraction performed no local conversion.

The matched preview native PHS executable was replayed against the
same control conditions.

| Injected condition | Preview observation | Candidate handling |
| --- | --- | --- |
| `clock_gettime(CLOCK_REALTIME)` returns EIO | libc++ emitted `clock_gettime(CLOCK_REALTIME) failed: Input/output error` and terminated with SIGABRT after the pattern and clock markers. Source catch, finally and local conversion were absent. | Existing catchable clock error, followed by finally with the previous destination. |
| `localtime_r` returns NULL | Exit 1 and the calendar diagnostic on stderr. Finally ran with the previous destination; the source root catch was bypassed. | Existing local-formatter exception reaches the source root catch before finally. |
| Host sample has -1 nanoseconds | Preview rendered the sample in this fault experiment. The fraction is outside the documented successful libc sample range. | Existing checked clock rejects the sample. |

Successful single-sample formatting is qualified. Alpha retains the
catchable Runtime 2 error transport described above by user approval. The
preview differences remain part of the qualification record. Existing UTC,
explicit local formatter, clock and PHP date operations keep their prior
behavior.

## Exact-code Wide replay on `884c3fa44`

The focused replay used a private copy of the already published Wide SDK.
All 340 staged compiler and generator inputs matched
`884c3fa4453b842890d93c33d797afdd7c5a634a`. The staged catalogs and provider
inputs verified before and after the replay. The ordinary installed
launcher selected datetime publication
`067c9d5d5533da33aea623035e0d79b00f2b622c29a2d8f1212fd837209eb8d6`
and archive
`d3a9bcb2faf58f47ac96d16c60fe4efc877a24270442048e5a6add2e2dadc773`.

The replay reused the qualifier's unchanged `dt_format_now` application,
host call interposer, and seven expected transcripts. The outer harness
started from Wide with datetime already installed. Debug and Release
matched the two fixed-zone samples, spring DST transition, throwing
pattern argument, failed clock read, invalid sample, and failed local
calendar conversion. The last three cases reached the source catch and
preserved the previous result through `finally`, as approved above. The
clock failure and invalid sample returned before local conversion. The
existing native diagnostic comparison supplies the preview observations
in the disposition table.

The application manifests had no native sources or fallback adapters. The
executables linked only libc and imported `clock_gettime` and
`localtime_r`. The adjacent controls matched the missing module, general
API, arity, and private-role diagnostics. The UTC/local explicit-timestamp
control printed `1969-12-31T23:59:59Z|0`. This is focused evidence for the
installed formatter and approved diagnostic difference. SDK republication
and the full datetime operation replay remain separate gates.
