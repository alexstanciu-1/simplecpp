# Runtime 2 installed PHP strtotime

Doc Status: planning

This focused WSL slice builds on `d1550fcd5576aeb3682816b3686aded91b2f5738`.
After activating the base datetime archive, invoke
`php8.5 publish_datetime_strtotime.php --activate` in the staged
installation. PHP `strtotime` then resolves through the ordinary
`runtime::datetime` selection, independently of the clock and PHP
date extensions. The publisher also accepts an absolute output
directory for an ordinary namespaced archive without catalog
activation.

Authored PHS keeps argument evaluation, omission and nullable base
selection, the checked realtime read and result delivery. A present
base supplies its exact signed seconds; omission and null sample once
before testing the text. An empty string and native parse or integer
conversion failure return the existing ordinary false sentinel.
Native reference allocation failure retires the staged objects and
propagates `allocation_failed` before publishing a value.

## Native closure and scoped linkage

The checked-in timelib 2022.17 sources come from PHP `php-8.5.12`.
The staged parser builds the same six timelib C units as preview with
the bundled timezone database 2026.5, plus the existing UTC and
weekday units. The generated C parser and timezone tables are
unchanged. Stage sources retain the upstream README and MIT notice.
The publisher copies that notice into the archive generation, and
ordinary library republication carries it with the dependency closure.

The C adapter confines timelib allocations, borrowed zone pointers,
diagnostics and UTC reference objects to one call. It looks up
canonical bundled IDs in the same case-insensitive order as the
preview callback. The callback has no userdata argument. A
thread-local binding points at the current call's zone table and is
restored after the call. Zones are shared within the call by
canonical ID, then retired after the parser and reference are
finished. The preview retains parsed zones in a thread-local cache
between calls. This candidate uses a bounded table sized by the
bundled database, so repeated operations can reparse the zones.
No timing claim is made from the focused test.

Timelib imports `pow` and `floor`. On the qualified Linux x86-64
host, `libm.a` and `libm.so` are linker scripts. The compiler-owned
target facts allow only the system `libm.so.6` ELF for the verified
strtotime companion. The generated bundle records its requirement
only for the verified direct or transitive archive closure. The
existing native linker resolves and hashes the system file alongside
the ordinary link inputs, with `--as-needed` scoped to that input.
No system file is copied into an archive. User manifests cannot
supply linker options or extra libraries by requesting the module.
The canonical value ABI and previous datetime archive formats are
unchanged.

## Focused evidence

The [installed qualifier](../../../runtime_2/qualification/datetime_utc/strtotime_check.py)
ran the debug and release launchers from a relocated caller with the
provider source directory moved aside. Its separate `--native`
reference compiled the preview's original timelib C and C++ source
for matching controls on the same host.

- Omitted and null bases each read realtime once, including empty
  or invalid input. Present zero and negative bases made no sample.
  Epoch zero remained a successful value.
- UTC base interpretation held under a non-UTC process timezone.
  Explicit offsets, an abbreviation, named zone rules and fractional
  seconds matched preview. Warning-only normalization succeeded.
  Empty, invalid and unknown-zone inputs preserved the prior caller
  destination on false.
- The parser received bytes and length, including NUL. The preview
  and installed providers accepted a leading NUL before a valid date
  but rejected a NUL and garbage after that date. A counted native
  control observed the exact extent. It balanced 50 success, parser
  error, conversion error and forced reference-allocation cases with
  zero live time, timezone or diagnostic objects.
- Host clock failure kept the existing Runtime 2 checked error
  transport. The same preview clock failure-transport difference
  recorded for [current local formatting](runtime_2_datetime_format_now.md)
  remains an Alpha review item.
- The exact relocated archive and a detached ordinary transitive
  consumer linked only libc and system libm. UTC-only products
  linked libc alone even with the strtotime archive active. Combined
  Date, UTC, clock, explicit and current local datetime, and strtotime
  worked through the same launcher. Missing and damaged strtotime
  archives rejected a warm launch and restoring the bytes recovered
  it. Default denial, PHP-only admission, optional activation, and
  rejection of a project `link_flags` field passed.

| Provider | Publication SHA-256 | Archive SHA-256 |
| --- | --- | --- |
| PHP strtotime | `e60ffda224a3b2713b69d1bc864ad76232f3978aeb9f3e4b121a101d44098118` | `b5433b7a34666473cdb727ff0caf7acfab21f266dbd2133b3b21177e3bde21fe` |
| Existing base datetime | `f8e6afacc87f3a7f426275b5ee83879fce59e86973c686fcf811cde6a1cfc455` | `d3a9bcb2faf58f47ac96d16c60fe4efc877a24270442048e5a6add2e2dadc773` |
| Existing clock | `dbd66595c447bdeb86a463d14e1cf44091416384a51a277e4baef864d76f4782` | `39904f583b48e0e5da95fbc813717d9ef6f463bcd658f047507c130e7f1b1248` |
| Existing PHP date | `f390068abd28311f8e3dcf1ba42713726787a170f63281f0de5af7282b5212a2` | `96cd519632cb4fc86e7e89eebf78bd20bad4e67c9c3b3c474b83ed5c84e689f0` |
