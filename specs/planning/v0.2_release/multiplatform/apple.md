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
