# Runtime 2 host-local datetime formatter

Doc Status: planning

The candidate extends `f2fbb458960b2f8e0f743de0ae5569056010ad4c`.
It exercises `dt_format(string format, int timestamp): string` through the public
LLVM 2 launcher on WSL2 x86-64, PHP 8.5.7 and Clang 18.1.3. The existing
[datetime contract](../../datetime_module.md#host-local-behavior) specifies the
source call and host-timezone semantics. Production profile defaults were untouched.

## Publication and source behavior

The optional datetime catalog still uses `php publish_datetime_utc.php --activate`.
The verified archive adds one authored readonly-text export and binds it to the
general `dt_format` spelling. Its separate member imports the existing host API
`localtime_r`. The stage's compile-only C probe checks the function signature and
the `time_t` and `struct tm` layout shared with `gmtime_r`. Only six integer
fields are projected from the host object after success. No timezone object or
borrowed libc pointer crosses into authored code. The provider does not change
process timezone or locale.

The algorithm runs host conversion even for an empty format or a U-only
format. It widens the year field before adding 1900. It formats the exact
legacy token set and treats unknown bytes and NUL as literals. A final unpaired
backslash stays literal. Negative years retain the legacy ASCII zero padding
before the sign. This differs from PHP's existing UTC date presenter. The
result owns its bytes. The authored text builder reserves for the pattern
and grows the output without repeatedly copying its completed prefix. Host conversion failure uses the existing owned
datetime exception path and does not publish a replacement. Allocation
failure during formatting uses the ordinary Runtime 2 tagged cleanup protocol.
The target facts change requires regenerating compiler metadata and republishing
canonical text and the installed archives for the new ABI.

## Focused WSL observations

The relocated launcher had no provider authoring sources, build work directories,
or reference application emitters. It linked the exact archive below. The probe
checks the interface and archive digests and verifies the LLVM manifest's sole
archive input with no native sources, support sources, helper calls or bindings.

```text
runtime_2/datetime/41546112ab82afab904b56b9811f57152d397df08fc3517df79261674ca639bb/6914587dadddb64b991756d86980d3c09c477c7344ca15c6a08e8c7d71e395fe.a
```

- UTC0, UTC+11 and an explicit POSIX DST rule matched Python's libc calendar
  readings and independent token formatting. The fixture includes each side of both DST transitions, epoch -1 and years -1 and 10000.
- Literal escaping, embedded NUL, trailing backslash, empty formatting,
  a retained result following source replacement and a pattern snapshot
  preceding a mutating timestamp operand all matched exact bytes.
- An empty format at the maximum signed timestamp failed after entering the
  host conversion. The previous destination was observed in `finally`
  and the launcher reported the expected calendar diagnostic.
- UTC format and parse retained their fixed outputs in the combined app.
  Separate local-only and UTC-only executables imported only `localtime_r`
  and `gmtime_r` respectively. Both depended dynamically on libc alone.
- C++ syntax granted the general spelling with the module selected. PHP
  required `general_api`. The private ABI name was unavailable to the project.
- A warm launch failed with the archive missing and recovered when the same
  archive returned.

The emitted launcher and provider IR passed all four counted allocation
injections while building a 72-byte formatted value. Each failure preserved
the original destination and pattern in finally with zero outstanding counted
blocks. The run used ASan and UBSan. LeakSanitizer was disabled because it could
not run under ptrace in the WSL test environment.

Independent staged qualification passed the fixed UTC formatter smoke with
nine timestamps in two zones, four range failures and seven injected host
failures. The ordinary clock archive passed five single-sample clocks and
109 relocated conversion and failure checks. The staged PHP date qualifier
passed the frozen UTC byte corpus, clock sampling, separate C companion
linkage and rollback. Its clock and UTC catalog coexistence also passed.
The corresponding clock and PHP date selections were:

```text
runtime_2/datetime-clock/184ed2f65926dfd2c951d73398f1093596d829044d76019d67e41f6d91694605/39904f583b48e0e5da95fbc813717d9ef6f463bcd658f047507c130e7f1b1248.a
runtime_2/datetime-date/1a6d6498380b783a5d2117e5151365c3f0a0e0d2b8396231d415b8da374571fb/96cd519632cb4fc86e7e89eebf78bd20bad4e67c9c3b3c474b83ed5c84e689f0.a
```

Focused PHP syntax checks passed. The compiler style check on changed compiler
files reported four existing clock documentation findings and no new findings.

## Remaining source rows

| Row | Required behavior and implementation boundary |
| --- | --- |
| `dt_format_now(format)` | Sample wall seconds once and call the same host-local formatter. The authored clock package supplies a checked source model. Choose a qualified dependency or reuse its private clock transport when composing the local package. |
| `dt_parse(text)` | Admit the three specified local forms and the fixed Z form. Reuse shared fixed calendar validation. Z delegates to UTC parsing. The local path needs a private writable `struct tm` projection and qualified `mktime` boundary, with `tm_isdst=-1`. Accept epoch -1 only when a checked localtime round trip matches the host-normalized fields. Return owned errors without collapsing allocation failure. No separate timezone package is required for this source contract. |
| PHP `strtotime(text[, base])` | Use the bundled timelib parser and zone database. This path has a UTC default, one omitted/null base sample, exact-length input and successful warning-only normalization. It must preserve explicit offsets, abbreviations and named zones, false on errors and a present zero. The current PHP date archive stages a UTC/weekday subset. The existing [native build](../../../cmake/Datetime.cmake) uses six more C units and owns parsed time, diagnostic and zone-cache lifetimes. An independent Runtime 2 archive needs staging, private C ownership and checked-result qualification for that closure. |

Run the [catalog qualifier](../../../runtime_2/qualification/datetime_utc/catalog_check.py)
on the staged installation after generating compiler metadata and canonical
text. The formatter [qualifier](../../../runtime_2/qualification/datetime_utc/format_check.py)
accepts `--smoke` for the focused UTC controls.
