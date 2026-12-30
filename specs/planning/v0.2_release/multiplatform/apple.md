# Apple platform qualification

Doc Status: planning

[Beta baselines](../README.md#beta-platform-baselines) · [Milestones](roadmap.md) · [Mobile fixture](../mobile_sdk_targets.md)

## MP-01 inventory

Use macOS 15 on Apple Silicon for the desktop compiler and native run.
The two iOS 18 ARM64 targets share a CPU and LLVM data layout. Their
Mach-O build platforms differ. Validate the deployment floor and platform
in every archive member and again in each app. Keep an unsigned device link
separate from Simulator execution and physical phone qualification.

The [frozen archive](../../../../v0.1/README.md) passed its published SHA-256
check before extraction. Paths below refer to its ignored unpacked tree.

- `runtime/include/modules/ui/ui.cpp` used NSApplication and NSWindow on
  macOS, with a separate UIKit path. The historical WebKit provider in
  `runtime/include/modules/webview/webview.cpp` converted delegate callbacks
  into navigation, failure and message events and cleared the handler and
  navigation delegate during close.
- `tests/native/ui_smoke_{macos,ios}.mm` and
  `tests/native/webview_smoke_{macos,ios}.mm` exercised native C++ handles.
  The iPhone app used UIKit startup, a timed poll and a JavaScript request
  and reply. The current qualification uses the private authored archive.
  No historical C++ state or handle layout is imported.
- `install/macos.sh` used Homebrew, system PHP, PECL ast and a repository
  installer. Beta needs bundled PHP 8.5, independently executable apps,
  qualified Apple tools and a reviewed dependency and notice inventory.

### Compiler host and SDK

[Embedded bindings](../../../../runtime_2/platform/embedded.json) currently
specialize a private LP64 fixture. The remaining fields originate in
`compiler/metadata/linux-x86_64.json`. Desktop publishers including
`publish_text_archive.php`, `publish_json.php`, `publish_regex.php` and
`publish_ui.php` select Linux facts. The installed link path in
`compiler/host/build_records.php` uses GNU archive groups. Audit Darwin
archive selection, underscore-prefixed symbols, platform-specific C types,
variadic calls, system dylib and framework lookup, target cache isolation
and package integrity before enabling ordinary desktop builds. Recheck
threading, ownership, failure retirement and the limited cooperative surface
on an installed Core SDK. The fixture uses PHP and LLVM 18 from the runner
and Apple Clang with explicit target SDKs. It cannot establish clean-host
installation or independent PHP redistribution.

### Wide compatibility work

The [Linux inventory](../rt1_runtime_2_inventory.md) identifies selected
libraries. The [native audit](../../../../runtime_2/qualification/platform/apple/probe.py)
reports unmodified C source diagnostics separately from the required native
links. A header check alone cannot qualify a provider.

| Module | Required Darwin work and evidence |
| --- | --- |
| numeric | Resolve power through libSystem and check scalar boundaries and math results without the Linux libm SONAME. |
| datetime | Check Darwin clock selectors, timespec, time_t and tm declarations. Rebuild timelib and test UTC, local dates and invalid parsing. |
| json | Republish authored readers, writers and structural codecs for ARM64. Check exact bytes, failure handling and selector callbacks. |
| regex | Rebuild the bundled PCRE2-8 archive for the target. Check captures, replacement callbacks, errors and ownership. |
| filesystem | Replace glibc errno access, GNU strerror_r, stat and dirent layouts and Linux open flags. Test byte-preserving names, alias and case behavior, staging, lock contention, pins, snapshots and failure cleanup. |
| io | Bind Darwin standard stream symbols. Recheck sockaddr_un length and path capacity, dev_t, retry and broken-pipe behavior. |
| process | Replace pipe2 assumptions, Linux clock selectors and glibc rusage declarations. Account for Darwin peak RSS in bytes before the authored KiB conversion. Test child status, channels and cleanup. |
| curl | Pin matching headers and libcurl dylib, verify required options and info constants, lifecycle and offline file transfers. |
| mysqli | Qualify MariaDB Connector/C headers, exposed record access and dylib closure. Separate offline argument tests from a live service. |
| ui | Replace GTK calls with AppKit behind the existing ownership boundary. Verify main-thread admission, ordered close delivery, shared handles and final release. |
| webview | Replace WebKitGTK and /proc/self/fd access. Verify app-owned content isolation, ordinary navigation, one-shot replies and teardown with WKWebView. |
| fcgi | Qualify fcgiapp.h and libfcgi linkage and request lifetimes. Separate inert handle checks from listener execution. |

## Reproduction and evidence

[Apple workflow](../../../../.github/workflows/mp-apple.yml) checks out the
active tree without v0.1. On a macOS 15 ARM64 host, run the workflow commands
using an empty temporary directory for RUNNER_TEMP. Retain the apple-receipts
artifact with SDK paths, header observations, Mach-O build records, direct
libraries, source compatibility diagnostics and applicable host reports.

- Local Linux cross-publication with PHP 8.5, clang-18 and llvm-ar-18 at
  `7e415a7` produced six members per iOS archive. The verifier rejected the
  opposite platform, truncation, and a mismatched minimum or platform in the
  last member. At `22ffadc` the macOS ARM64 archive also published locally.
  Cross-publication covers object generation only.
- [Initial native run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741066447)
  at `a084b48` used macOS 15.8.3 ARM64, Xcode 16.4 (16F6), Apple Clang
  17.0.0, macOS SDK 15.5, iOS SDKs 18.5 and Homebrew LLVM 18.1.8.
  All three C executables linked against libSystem. The desktop stat check
  executed successfully. The three build records were MACOS 15.0, IOS 18.0
  and IOSSIMULATOR 18.0. This run still used the older iOS 15 authored
  fixture, which installed on iOS 18.5 but timed out in simctl launch after
  150 seconds. No authored execution is inferred from that attempt.

### Measured header facts

The three SDKs agreed on the following observations in the
[initial receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741066447/artifacts/18237975629).
Apple Clang emitted `e-m:o-i64:64-i128:128-n32:64-S128-Fn32`.
LLVM 18.1.8 emitted the fixture layout without the trailing `-Fn32`.
Keep these toolchain-specific inputs distinct when qualifying IR.

| Header probe | Observed value |
| --- | --- |
| stat size, alignment, st_size and st_mtimespec offsets | 144, 8, 96, 48 |
| dirent size and d_name offset | 1048, 21 |
| rusage size and ru_maxrss offset | 144, 32 |
| timespec size and CLOCK_MONOTONIC | 16, 6 |
| O_CREAT, O_EXCL, O_NOFOLLOW, AT_FDCWD | 512, 2048, 256, -2 |
| EAGAIN, ENOTSUP | 35, 45 |

## Native authored replay

[Run 52742462807](https://github.com/alexstanciu-1/simplecpp/actions/runs/52742462807)
at `5d8b03c171597fffbfb1c9cdc22a46b8358356cf` included shared target
pin `1630a3e`. The private macOS archive linked into an AppKit process.
A real WKWebView attached to the window and detached again. The authored
reports matched NeedsHost → Available → NeedsHost with text, vector,
checked failure, retry and exactly one cleanup each. One script message
arrived on the main thread from the view's local main frame. This measures
attachment and one-way delivery. Full UI event ordering, navigation, reply
invalidation and installed Core and Wide profiles remain open.

The [filesystem probe](../../../../runtime_2/qualification/platform/apple/filesystem.c)
passed on the macOS runner. It reserved an empty file, checked exclusive
creation, rejected a final symlink, observed contention through a hard link
and acquired the lock after release. A descriptor retained the four original
bytes across replacement and unlink, including a zero and a byte above 127.
The working directory was empty on return. The probe exercises native calls
directly. Authored lock flags, error conversion, checked snapshot validation,
case and Unicode behavior and cleanup under injected failures remain open.

[Successful receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52742462807/artifacts/18237092219)
record macOS 15.8.3 ARM64, PHP 8.5.14, Homebrew LLVM 18.1.8 and Xcode
16.4 with Apple Clang 17.0.0. The unsigned device app linked against the
iPhoneOS 18.5 SDK with IOS 18.0 in LC_BUILD_VERSION. The signed Simulator
app ran on an iPhone SE (third generation) with iOS 18.5 and passed all
three observations and cleanup checks. Both archives rejected the opposite
platform. The run did not exercise an iOS 18.0 runtime or a physical phone.

The native and Linux cross-build archive SHA-256 values matched for all
three targets. These hashes cover the private fixture only.

| Target | SHA-256 |
| --- | --- |
| macos-arm64 | `df7adac16091dad4b07b0d48708c8cb60dd13dac99070ae5c0a404f2aa41b6f5` |
| ios-arm64-device | `41ae6fca8778d13e3cd9a6f190b2e1eadcc498efd62d770cd968ea8626cfd13d` |
| ios-arm64-simulator | `8303b43e22b91f3104279f5d41121c896e13d6ab224779341dd85e9ee8e7d3a6` |

The native audit compiled five of 23 unmodified C sources with the selected
SDK headers and warnings as errors. These were io/abi.c, process/shell_abi.c
and all three curl sources. The remaining diagnostics include missing
third-party headers as well as incompatible declarations and constants.
Darwin lock contention yielded 35, compared with 11 in the local Linux
control. The authored lock path currently branches on 11.

## Darwin IR driver qualification

The isolated [driver check](../../../../runtime_2/qualification/platform/apple/driver.php)
exercises [Llvm_Macho](../../../../compiler/host/llvm_macho.php). The caller
supplies the absolute LLVM 18 clang path and a trusted ABI pin. The plan
uses xcrun to select the macOS sysroot and linker. Add
`--no-default-config` and the selected optimization to the compile flags.
Keep `--ld-path` and optional `-Wl,-dead_strip` on the link invocation.
The Clang dry run must select ARM64 macOS 15, the Apple M1 baseline,
the chosen Xcode sysroot and linker, and system C startup.

The object key includes the normalized compiler job, driver, compiler,
selected LLVM dylibs, SDK settings, target, layout, ABI and compile flags.
The link qualification also covers the normalized link job, linker,
libSystem stub and selected static archives. Preserve the separate
application input digests in the ordinary link planner. Program and object
validation rejects symlinks, fat files, alternate CPU subtypes, incorrect
file types and mismatched platform or deployment records. Local negative
checks on a Clang 18 object included truncation, changed deployment floor,
iOS platform, zero command size, changed CPU subtype and inflated command
count. The two real iOS objects were also rejected.

[Run 52747232248](https://github.com/alexstanciu-1/simplecpp/actions/runs/52747232248)
at `8d462d8` passed the native driver check. The cold and warm runs agreed
on object and link identity. Dead stripping changed just the link key.
The independently compiled ARM64 IR program ran successfully. The negative
object cases above also passed. Two initial failures informed this replay.

- With only `-isysroot`, Homebrew Clang 18 selected Command Line Tools for
  linking despite the requested Xcode headers. Pass the same SDK to
  `--sysroot` and check the actual linker job.
- A combined Debug IR and link command requested a dsymutil job. The
  application compiles IR and links objects separately. Qualification now
  uses the same split and checks both products.

The independent staged-sdk job used joined `4a09fd0` with only the staged
driver replaced by `84acbdf`. Text archive publication, targets, doctor and
starter creation succeeded. Debug linking diagnosed unresolved weak imports
for root.error.finish and foreign.error.finish. These declarations belong
to shared error emission. Keep the link qualification distinct from the
standalone driver result. GitHub macOS runner queue delays exceeded four
minutes on intermediate revisions before any native step ran.

## Darwin file stamps

The same run qualified [Apple filesystem facts](../../../../runtime_2/platform/apple/filesystem.json)
against the macOS SDK headers. The [direct LLVM probe](../../../../runtime_2/qualification/platform/apple/stamp.py)
issues one fstatat call, uses the selected offsets and captures the errno
word through __error immediately on failure. It followed a final symlink,
read a nonempty file with a fractional timestamp as whole seconds, and
preserved both output words on missing and dangling paths. The selected
16-bit mode field requires a width-aware load for future predicates.
The qualification uses C strings supplied by its test harness. The authored
lookup owns string lifetime and embedded NUL rejection.

## MP-03 ordinary staged SDK

[Native starter job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52747681496/job/163256444881)
at `8c815725a67a3b4af57df69bb00a6c53428b75d5` consumed unmodified joined
`11adb9390846ce807dea232d99c95fddeed3c10b` in a second checkout. The
joined SDK supplied the split driver and defined both error cleanup
identities. The previous Debug link failure was resolved.

The [staging replay](../../../../runtime_2/qualification/platform/apple/sdk.sh)
used macOS 15.8.3 ARM64, Xcode 16.4, PHP 8.5.14, Homebrew LLVM 18.1.8
and GNU coreutils 9.12. Run it with the joined checkout root and a fresh
work path, with GNU coreutils and llvm@18 installed through Homebrew.
It stages `--target=macos-arm64`, publishes metadata, text and the optimized
text archive, and moves the SDK to a directory with a space in its name.

- Targets, doctor, new and check succeeded through the staged scpp launcher.
  Debug and Release each built, ran and tested the starter. Direct native
  execution under an empty environment with only a system PATH also produced
  the exact expected bytes. Both binaries were thin ARM64 Mach-O, minimum
  macOS 15.0, SDK 15.5, with only libSystem as a direct dependency.
- A syntax error preserved each prior executable digest and output. A valid
  edit rebuilt and ran successfully. Clean retired the generated programs
  and compiler directories and preserved unrelated files.
- [Staging receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52747681496/artifacts/18239443149)
  include the toolchain log, launch output, Mach-O records and dylib lists.
  This covers the ordinary scalar and text starter. Full Core, Wide, bundled
  host tools and clean-machine distribution still require qualification.

## MP-04 Core service inventory

The [publisher replay](../../../../runtime_2/qualification/platform/apple/core.sh)
stages a fresh SDK, records its joined revision, and attempts each publisher
independently. The job fails when any publisher or selected consumer fails.
This separates missing dependencies from independent ABI mismatches.

- [Initial inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52748547419)
  isolated Darwin locale, clock, worker and filesystem differences.
- [Worker replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52749130098)
  on `fffdaf6` passed cooperative and worker publication. The same worker
  program printed `48|95|59|3` in active and sleep modes in both Debug
  and Release. The SDK binds 64-byte mutex storage, a pointer-valued
  pthread identity and a relative sleep adapter.
- [Core replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52749269097/job/163261809564)
  on `8077229` passed every publisher except filesystem. A boxed JSON
  decimal round trip produced `[1.25,-25]` and nested timers produced
  `OIJMP2`. Apple numeric locale selection uses mask 16, an integer
  disposal result and the SDK declarations from xlocale.h.
- [Native declaration check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52749875211/job/163263876276)
  passed the Apple [filesystem header checks](../../../../runtime_2/platform/apple/filesystem_abi.c),
  including 16-bit modes, 32-bit device identities, directory name offset
  21, would-block status 35, XSI strerror_r and the Darwin timestamp
  selectors. This check covers native declarations only.

### Ordinary Core install and consumer replay

[Staged job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52751147567/job/163268139357)
on runner source `f08ae70` consumed unmodified joined
`6f583147cddb24f5ea01d3261245b636e8869f2c`. Both checkouts excluded the
historical archive. All twelve publisher steps passed, including filesystem.
The independent ordinary install used `--target=macos-arm64 --boxed-sdk
--cooperative-async --threaded-workers`.

The [Darwin replay](../../../../runtime_2/qualification/platform/apple/frozen.py)
uses the original Core fixture and its original ten expected outcomes. It
runs the same verifier with Mach-O dependency inspection. Both Debug and
Release matched every exit code, output, diagnostic and filesystem check.
The executable in each case linked directly only to libSystem. Both modes
also passed the [installed lock, pin and filesystem clients](../../../../runtime_2/qualification/platform/apple/filesystem.py),
including contention, ownership transfer, symlink rejection, binary reads,
directory scans, copies, snapshot identity, touch and temporary reservation.
Worker wait modes, nested timers and decimal JSON passed again.
The [staging receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52751147567/artifacts/18239948752)
cover runner-hosted tools. Offline packaging and Wide remain separate.

### Wide publication evidence

The [4720cfd inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52752484212/artifacts/18241327382)
passed document and reader publication, a document client, UTC, clock
and date publication, leap-day formatting, Unix endpoint publication
and the installed Unix client. The native descriptor probe verified peer
shutdown and cleanup. Xcode emitted direct references to Darwin's three
standard stream globals. A separate direct curl probe linked to
`/usr/lib/libcurl.4.dylib` and ran successfully. The ordinary curl publisher
still lacked companion facts on this revision. The same gap affected
math and strtotime. Process, PCRE2, Connector/C, FastCGI and desktop hosts
also needed additional bindings.

The [a240f92 inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52753250003/artifacts/18241604621)
added an independently hashed Homebrew PCRE2 10.49 input, installed archive
and notice verification, and the general callback fixture. All three checks
passed. The provider input is a static 8-bit archive. These checks do not
establish offline dependency availability or full Wide qualification.

The [dd96efd inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755222110/artifacts/18243291971)
on Xcode 16.4 passed the power client, all four datetime publishers and
the combined datetime client, RSS and shell observations, curl lifecycle,
binary transfer and rollback, offline invalid connection handling, and
four FastCGI exchanges over a private Unix socket. libSystem.tbd resolved
to libSystem.B.tbd. Both curl stubs resolved to libcurl.4.tbd. Homebrew
provided [FastCGI](https://formulae.brew.sh/formula/fcgi) 2.4.7 and
[MariaDB Connector/C](https://formulae.brew.sh/formula/mariadb-connector-c)
3.4.12. The recorded ARM64 dylibs used the following load paths.

| Load path | Additional dependencies | License file in keg |
| --- | --- | --- |
| `/opt/homebrew/opt/fcgi/lib/libfcgi.0.dylib` | libSystem | LICENSE |
| `/opt/homebrew/opt/mariadb-connector-c/lib/libmariadb.3.dylib` | libSystem, libz.1, Homebrew openssl@4 libssl.4 and libcrypto.4 | COPYING.LIB |

The installed managed child test failed with `carrier_no_value` before
the duplex check ran. UI and Webview lacked framework bindings at this
pin. These results cover the native runner's installed libraries and an
offline database error path. They leave live database behavior and
redistributable dependency packaging open.

### Desktop providers

The [506921d inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755501387/artifacts/18244251507)
passed every Wide publisher and all desktop clients. The
[Mach-O test](../../../../runtime_2/qualification/platform/apple/desktop_client.py)
checks installed interface and archive hashes before building the ordinary
UI and Webview fixtures in Debug and Release. UI used AppKit, Foundation
and libobjc. Webview added WebKit. Both modes passed window alias and
close ordering, ready-event retention after early release, inline HTML,
one-shot replies, local folder assets and transition to an HTTP loopback
page with evaluation disabled. Webview passed alone and alongside UI.
The only failed inventory entry was managed process execution.

The native providers use main-thread AppKit ownership and separate,
nonpersistent WKWebView configurations. App-owned content uses a registered
scheme, a directory descriptor and a script handler. The HTTP context has
no such handler. Public event ordering, ticket ownership, invalidation and
view teardown decisions stay in Runtime 2.

### Ordinary Wide and Darwin process evidence

The [1fc8e1b inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52757161029/artifacts/18245216638)
passed an independent ordinary install with `--target=macos-arm64
--boxed-sdk --wide --cooperative-async --pcre2-input=… --threaded-workers`.
It passed installed PCRE2 notice verification and the original and boxed
Wide selections in both Debug and Release. Each executable selected
AppKit, Foundation, CoreFoundation, WebKit, libobjc, libSystem, libcurl.4,
libfcgi.0 and libmariadb.3. The managed child diagnostic localized the
failure to `process_poll/cleanup: Operation not permitted`. Duplex timed out.

The [bccd1f4 replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52758292814/artifacts/18245426246)
passed managed child capture, timeout, stop, snapshots and error rollback.
The native witness counted one and two live group members, then one
waitable sole leader. A group signal probe on the latter returned errno 1.
The adapter verified a waitable leader with no other group member before
accepting that outcome. Cleanup returned zero, reaped the leader, and
a separate live group stopped with signal 9. XNU
[excludes zombies when signaling an explicit group](https://github.com/apple-oss-distributions/xnu/blob/main/bsd/kern/kern_sig.c#L1612-L1622)
and [proc_listpgrppids returns a member count](https://github.com/apple-oss-distributions/xnu/blob/main/libsyscall/wrappers/libproc/libproc.c#L70-L78).
The duplex timeout persisted on this revision.

### Green native macOS replay

[SDK job 163299551581](https://github.com/alexstanciu-1/simplecpp/actions/runs/52760447511/job/163299551581)
used harness `c867844` and an independent checkout of
`6a505f4a9d321f467417d71449104d47a7cfa53b`. The
[Core and starter receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52760447511/artifacts/18245737370)
and [all forty Wide records](https://github.com/alexstanciu-1/simplecpp/actions/runs/52760447511/artifacts/18246281256)
passed. A fresh ordinary Wide install exercised the unchanged original and
boxed twelve-module programs in Debug and Release. The run covered the
installed desktop and native dependency clients described above.

The parent endpoint now enables nonblocking I/O at socket creation.
[XNU's stream send-space check](https://github.com/apple-oss-distributions/xnu/blob/main/bsd/kern/uipc_socket.c#L1844-L1850)
can wait despite MSG_DONTWAIT alone. The native probe filled the channel
after 8192 bytes and observed the private retry result -11 while the child
remained live. Close succeeded. The installed duplex client exchanged
262146 bytes including NUL and non-UTF-8 data and closed through aliases.
The results describe a macOS 15 Apple Silicon runner with Homebrew and
Xcode present. Desktop package portability is a separate check.

### MP-07 private tool and target packages

The [initial producer](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763664869)
found a linker reference to libLTO outside the ordinary dylib closure.
The [next run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52764963952)
exercised the private tools but could not move the read-only SDK between
parent directories. The producer now includes the LLVM linker plugin and
temporarily grants write permission to the root directory for that move.

[Job 163330850119](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769647656/job/163330850119)
ran harness `2d4a12b` against joined
`20d0992731ac2ad778f4a113a77888da76630941`. The
[text receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769647656/artifacts/18250265276)
identify the local archive by SHA-256
`e270057ebbf37b5d08ad4376bdf9f6451d4e5ce6a1d1c83c1751d506ca17168e`.
The restored SDK on macOS 15.8.3 used private PHP 8.5.14 with no ini,
Clang 18, llvm-ar, Ninja and system Xcode. Starter and Wide passed in
both profiles. Each missing FastCGI, MariaDB, SSL and crypto dependency
failed individually and restoration recovered the build. After retiring
the SDK, the deployed executable ran with its own adjacent libraries.
The installed selector produced five ARM64 archives. The detached
Invoice consumer and checked error cases passed in both profiles.

Two [independent iPhone smoke payloads](../../../../runtime_2/qualification/mobile/iphone/PACKAGE.md)
contained six checked ARM64 objects apiece. Restore rejected a changed
archive, unexpected member, mismatched host and exchanged device and
Simulator platform. The unsigned device app linked. The iOS 18 Simulator
observed NeedsHost → Available → NeedsHost. Physical device execution
and general iOS application publication remain unverified.

The first successful package recorded 63 entries from 44 Homebrew kegs,
with a missing SQLite header notice. The
[private producer and offline consumer](../../../../runtime_2/platform/apple/tools/README.md)
keep binaries local. Redistribution, source obligations, Developer ID
signing, notarization and independent clean-host verification remain open.

The [7a0c111 replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52772030068/artifacts/18249709617)
recorded the SQLite 3.55.0 dedication from `include/sqlite3.h`, the pinned
upstream Tidy 5.8.0 text and a total of 172 notice and metadata hashes.
All 44 kegs had at least one notice. The installed typed lock and pin
error tests passed in both profiles. The restored starter ran twice with
both Homebrew prefixes blocked, exposing startup diagnostics from PHP's
optional Net-SNMP data files. The isolated clock client then failed to
compile because it tried to order two unsigned 64-bit values. The next
harness selects signed monotonic milliseconds for that comparison and
disables MIB discovery only during private PHP startup.

### Isolated package replay and Android export

[Job 163353699353](https://github.com/alexstanciu-1/simplecpp/actions/runs/52776337442/job/163353699353)
ran harness `b546cf0` with joined source
`fccf51dbf4203b1c7f9966979223ccaaddc1f286`. The
[text receipts](https://github.com/alexstanciu-1/simplecpp/actions/runs/52776337442/artifacts/18252671567)
identify the local archive by SHA-256
`9355ea7bd29d3888a8a1802b6bb8c68992ef224567e9889e3585d8fdcaab2110`.
A fresh extraction on the same macOS 15.8.3 runner verified every listed
hash. Under an empty PATH with both Homebrew prefixes and outgoing IP
connections blocked, doctor, target listing, starter creation, checking
and Debug and Release runs of the starter, clock sample and twelve-module
Wide clients passed. No missing MIB diagnostics appeared. All 44 input
kegs had notices. Xcode 16.4 remained external.

Each of the four datetime publishers rejected a deliberately mismatched
native clock layout before publication. The selector reused its initial
generation, changed after a field edit, retained that publication after
an invalid edit and restored the exact initial archive and state. Five
ARM64 archives and the detached typed client passed again. The Simulator
reported all three host states and the unsigned device link passed.

The macOS package used the shared offline Android installer to add the
two API 33 targets, reject a damaged update, add x86-64 API 35, export
each fixture, roll back and remove the packs. Doctor rejected an absent
NDK. NDK 27.2.12479018 verified all three archive architectures and
linked JNI libraries exposing the application entry. The receipt records
the library hashes. This check covers macOS production and linking only.
A full joined replay can push the exact revision to
`codex/v02-mp-apple-package-check` for one checkout containing both the
harness and SDK source.

### MP-07 transfer boundary

The [macOS 15 package inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52776337442/artifacts/18252671567)
records `review.redistribution = pending` and
`review.source_archives_included = false` in `package/tools.json`.
None of the 44 Homebrew inputs lacked a notice. The 172 notice and
metadata file hashes cover license files, formulae and installation
receipts. They do not establish redistribution permission. The rebased
payload includes private PHP 8.5.14, LLVM 18.1.8 including libLTO,
libgmp from GMP 6.3.0, libintl from gettext 1.0, libsybdb from FreeTDS
1.6.5 and libmariadb from Connector/C 3.4.12. The manifest identifies
original and installed bytes separately. It supplies no per-binary
decision on source availability, relinking, modification notices or
permission to transfer those exact inputs. The producer uses ad-hoc
signatures. Xcode and Apple SDK files remain external.

The qualification excludes uploads of unreviewed binaries. A second
hosted job would need the very same archive or an approved local
transfer. Rebuilding locally on another hosted machine yields a different
producer. The workflow retains text receipts only. Keep the clean-host
gate open until an approved transfer of one digest-pinned archive
succeeds on a separate machine via the
[offline procedure](../../../../runtime_2/platform/apple/tools/README.md#offline-mac-consumer).

### Individual Wide clients on a freshly produced package

The [2c62cdd trial](https://github.com/alexstanciu-1/simplecpp/actions/runs/52778772094/artifacts/18253073621)
passed 34 of 36 checks. Live MariaDB passed both profiles. The FastCGI
test peer failed to start because its driver cleared the Homebrew search
path before resolving `cgi-fcgi`. The updated harness passes an absolute
peer path through the existing exchange callback. Application isolation
and the exact response comparisons remain in force.

The [expanded check](../../../../runtime_2/platform/apple/tools/parity.py)
enumerates all 28 independent labels and adds retained WebView readiness,
live FastCGI and live MariaDB in each profile. The
[Apple adaptations](../../../../runtime_2/platform/apple/tools/README.md#individual-wide-clients)
include an AppKit event client in place of the GTK display-denial case.
The [first expanded job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52782043734/job/163373140167)
expired in the macOS ARM64 queue without running. Its cancellation
supplies no evidence for the expanded set or the FastCGI peer fix.
