Doc Status: planning

# Platform coordination

Start from the [roadmap](roadmap.md) and [matrix](support_matrix.tsv).
The [frozen candidate log](qualification.md) distinguishes joined SDK evidence
from earlier rehearsals and supplemental qualification on
`codex/v02-mp-qualification`. Keep the SDK branch pinned at eb2d46ed.
The common base is f284df1fb169e31c2e758eeaead5638201005cd5, including
the platform decisions above develop b32e85f84a4491d68205d126d8ed3de02e9f5c83.
Recover from the latest pushed branches. Verify the current head and local
changes in each checkout before continuing.

| Owner | Branch | Responsibility |
| --- | --- | --- |
| Coordinator | codex/v02-multiplatform | Shared compiler and SDK contracts, packaging, Android, integration and qualification |
| Linux | codex/v02-platform-linux | Linux x86-64, WSL2, ARM64 and POSIX evidence |
| Apple | codex/v02-platform-apple | macOS, iOS device and Simulator, Apple toolchain and providers |
| Windows | codex/v02-platform-windows | Windows 11, experimental Windows 10 compatibility, toolchain and providers |

Workers use separate clones under /home/alexv/tmp/simple_cpp_mp_{linux,apple,windows}.
Keep each lane's probes under runtime_2/qualification/platform in its own
directory. Coordinate changes to common files before editing. Bring reviewed
commits into the joined branch and record the pin used by dependent work.
The approved integration after PR #251 requires combined CI and the
24-job dev002 suite. Keep [Beta release gates](../checklist.md#beta-platform-release-gates)
open until the final package review.

## Current Windows decision

For v0.2, Windows 10 22H2 is experimental. This supersedes references to
Windows 10 execution as a gate in earlier checkpoints. Continue the SDK
import checks and qualify native Windows 11 Core and Wide. No Windows 10
VM or self-hosted runner is required for the merge review.

## Recovery after frozen qualification

Use the [current disposition](qualification.md#review-disposition) before
reading the historical checkpoints below. The joined suite at eb2d46ed
passed all 30 hosted jobs, the aggregate validator, the dev002 default
suite and all 19 installed support rows. Native Windows 11 and WSL2
passed at that SDK revision. Keep the 606934df iOS minimum harness fix,
the 353d9445 Mac consumer checks and the f442954c Windows replay wrapper
when preparing the review. The SDK branch alone predates these checks.

The original hosted Mac package and temporary Windows trials were
disposable. Do not expect to recover private binaries from GitHub text
receipts. Once a private handoff and independent machines are available,
produce fresh specimens at the frozen SDK revision and retain their new
hashes, source identities and external input versions. Use the same
verified specimen on each corresponding consumer. Follow the
[Mac consumer procedure](../../../../runtime_2/platform/apple/tools/README.md#offline-mac-consumer)
and [Windows guest procedure](../../../../runtime_2/platform/windows/consumer.md#validate-a-prepared-offline-guest).
Record separate producer and consumer evidence. No transfer or publication
has been approved. The [Linux source inventory](linux_sources.md#frozen-eb2d46ed-source-retention)
covers the frozen package inputs only.

## Initial checkpoint

MP-01 is open. The local Windows host reports Windows 11 Pro build 26300.
The WSL2 guest is Ubuntu 24.04 x86-64. Prior mobile smoke results predate the
new deployment matrix. Repeat them with the updated targets.

## First native archive checkpoint

The private fixture uses a restricted set of services. Its catalog still
inherits unrelated Linux facts and must stay isolated from application SDK
selection. The upcoming service catalogs must qualify each imported operation.
The following results come from different pins and require replay on the
joined revision.

| Evidence | Result |
| --- | --- |
| [Linux e07f4dd with publisher 8813353](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741998009) | Native Ubuntu 24.04 x86-64 and ARM64 published and executed the authored archive. |
| Windows 11 build 26300, publisher 55ec572 and fixture 14dd51c | Native Clang and LLD 22.1.3 ran five exact responses. The initial c30b598 link failed on duplicate builtin.finish. Explicit COMDAT preserved its cross-unit identity. The Linux x86-64 control archive remained byte-identical. |
| [Android d1353ea](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741504099) | Both x86-64 emulator jobs passed WebView transitions. ARM64 API 33 JNI host linked. Device execution remains untested. |
| [Apple a084b48](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741066447) | Native C probes linked. The Simulator launch timed out after installation. Keep execution open pending a successful rerun. |
| WSL2, publisher 1630a3e and verifier 2911d28 | All six members in each iOS archive matched the platform and deployment version. Both swapped device and Simulator archives were rejected. |

## Desktop launchers and installed profiles

The [Linux](linux.md), [Apple](apple.md) and [Windows](windows.md) inventories
cover all twelve Wide modules. The matrix distinguishes focused execution
from the full support replay. Check each workflow's publisher revision
when reproducing worker evidence.

- [Linux Core c49b28e](https://github.com/alexstanciu-1/simplecpp/actions/runs/52744250111)
  used the ordinary boxed SDK with cooperative async and threaded workers.
  Both architectures matched all ten Core fixture outcomes in Debug and
  Release after relocation. Active and sleep modes ran the same worker
  application. ARM64 previously failed at the x86 pause intrinsic. It now
  uses the ARM yield hint and checks the 48-byte mutex against host headers.
- [Linux Wide 661925f](https://github.com/alexstanciu-1/simplecpp/actions/runs/52745190624)
  used c49b28e. The twelve-module request passed on both CPUs for original
  and boxed consumers in both build modes. Pair the PCRE2 header, archive
  and notice from one package. The GTK fixture requires the accessibility bus.
  Live services and the full support replay remain open.
- [Linux cross afc163f](https://github.com/alexstanciu-1/simplecpp/actions/runs/52744069698)
  used dbe1e3e. The x86-64 host compiled the staged SDK starter and refused
  foreign execution. The ARM64 runner verified the transferred digests and
  executed both products with only libc required directly.
- [Apple 5d8b03c](https://github.com/alexstanciu-1/simplecpp/actions/runs/52742462807)
  closed the earlier cold launch failure. The macOS AppKit and iOS 18
  Simulator apps ran WebView attachment transitions. The unsigned device
  application linked. The separate [combined mobile run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741504099)
  passed the Simulator and both Android emulator jobs at d1353ea.
- Windows 11 build 26300 at 4a09fd0 ran the ordinary scalar and text starter
  and tests with native PHP 8.5.4 and LLVM 22.1.3. Stage the Windows files
  in WSL using the Windows target, then publish the compiler catalog, text
  and text archive with native PHP. The independent replay checked direct
  PE execution, exact redirected bytes, failed rebuild retention, retry
  and cleanup. Windows 10 and the full desktop module profiles remain open.

Next qualify the ordinary macOS starter, expand the non-Linux providers and
publish relocatable host tools. Keep platform probe archives separate from
the ordinary SDK. Use the joined Linux check branch to test the same source
for the scripts and the installed SDK. Reserve full Linux matrices for dev002.

## Joined replay at 08b5994

All three Linux workflows consumed the same source revision, including the
new platform-specific library identities. The [Core jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52745816809)
and [Wide jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52745816780)
passed on native Ubuntu 24.04 x86-64 and ARM64. The [cross jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52745816783)
built on x86-64 and executed the transferred products on ARM64. The
[compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52745816766)
also passed. These are focused results before the installation descriptor
fingerprint change at 21bd9a0. They do not substitute for MP-08.

The Windows replay is now in
[replay_sdk.sh](../../../../runtime_2/qualification/platform/windows/replay_sdk.sh).
From WSL stage a fresh directory with `bash runtime_2/stage.sh "$sdk" --target=windows-x86_64`
and pass that directory to the script. It uses the native Windows PHP
installation and a private copy. The first independent replay at 4a09fd0
checked Debug and Release byte output, the PE import table, build recovery,
and protection of unrelated files on clean.

## Desktop service and packaging checkpoint

The [native Apple replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52747681496)
used 11adb93 for the relocated macOS starter, failure recovery and cleanup.
The Debug toolchain checks separate compile and link jobs. Targets requiring
resolved error identities supply coalesced cleanup definitions. Darwin's
Core catalog and the 64-byte mutex slot landed at fffdaf6. WSL2 passed the
direct worker probe with 27 starts and 27 joins, and the installed Release
worker printed `48|95|59|3` in active and sleep modes. A fresh WSL2 boxed
installation with both cooperative async and workers at 8077229 passed
`scpp doctor`. Native Darwin Core and the new locale bindings need replay.

The [Linux package trial](https://github.com/alexstanciu-1/simplecpp/actions/runs/52748678165)
used 269caea plus the package harness through f5058d7. Both native Ubuntu
architectures passed offline consumption by another user, including Debug
and Release, a frozen Core case, worker waits and PATH restoration. The
[tool inventory](../../../../runtime_2/platform/linux/tools/README.md)
lists remaining host dependencies. Packaging Wide and additional targets,
redistribution review and a full frozen replay remain open.

Windows 11 build 26300 passed the fresh native SDK replay through 0acfc3f
in both modes. The installed module exercised 30 lexical cases, binary
16,000-byte writes and reads, empty truncation, embedded-NUL rejection,
and missing-path rollback. The two-source stamp fixture returned `1:9:9`
on success and printed `1:-4:3` before `carrier_no_value` on failure.
The length at the native span boundary excludes the storage terminator.
Keep the ordinary module selection limited to verified exports while the
remaining operations are integrated. The independent status adapter at
d97cc00 still needs SDK wiring and native symbolic-link coverage.
Windows 10 execution remains open.

## Native SDK checkpoint

The [Apple run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52751147567)
on macOS 15 ARM64 exercised joined source 6f58314. All ten unchanged Core
cases passed in Debug and Release. The installed SDK also passed the
managed timer, active and sleep worker, JSON and filesystem checks.
Wide publication and a relocatable Apple package remain separate gates.

The [Linux package run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52750181602)
used source 8077229 with packaging changes through d9b3027. All four
Core and Wide combinations passed on native Ubuntu 24.04 x64 and ARM64
with a relocated read-only SDK and private build tools. Review remaining
host libraries, notices and redistribution terms before distribution.

On Windows 11 build 26300, the installed launcher passed nested timers
and both worker waits at 11eeb1b, predicates and metadata at a456b0e,
JSON number conversion at e4e1ad3 and 23 filesystem exports through
fa1427b, including mutation and UTF-8 paths. This supersedes the earlier
status adapter wiring note. Native symlink coverage remains outstanding.

## Desktop filesystem and Wide checkpoint

Windows 11 build 26300 passed the installed Debug and Release replay
at fc0a688 with all 38 public filesystem bindings. The ordinary module
replaces the temporary Windows source subset. The focused run covered
ordered UTF-8 scans, failed scan rollback, canonical paths, exclusive
reservation, a 40,003-byte binary snapshot, mismatched size, pin identity
after replacement, reads after deletion, final handle release, shared
and exclusive contention and transfer. Release both pin aliases before
removing the containing directory on Windows. The independent native
lock probe at e8f9cde also checked child-process wake and unlock retry.
Run the installed checks from WSL with the following commands.

```sh
stage=$(mktemp -d)
bash runtime_2/stage.sh "$stage/sdk" --target=windows-x86_64
bash runtime_2/qualification/platform/windows/replay_sdk.sh "$stage/sdk"
```

The [macOS Wide inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52752484212)
at 4720cfd verified JSON document and reader, UTC and local calendar
operations and Unix I/O. System math, curl, process, regex and further
dependency-backed publishers still need native replay on the joined
implementation. An independent native curl link alone does not qualify
the installed module.

At 8a3d7ea the WSL2 x64 fresh boxed SDK with cooperative async and
threaded workers passed doctor, ordinary filesystem and process
publication and the two-source lock fixture in Debug and Release.
The first [hosted Windows attempt](https://github.com/alexstanciu-1/simplecpp/actions/runs/52753165400)
stopped in the native probe before Core. Clang substituted the hosted
MSVC version for the module target under warnings-as-errors. Keep the
probe and SDK on the same explicit target when rerunning.

## Cross-package and Windows Core checkpoint

The [optional Linux ARM64 target](https://github.com/alexstanciu-1/simplecpp/actions/runs/52751901830)
used publisher 4720cfd and packaging 3ab7e50. Native x64 and emulated
x64 tools produced identical ARM64 starters. The ARM64 runner verified
the digests and ran both binaries natively. Debug SHA-256 was
`2f9b01d6c0195f5d5f3348317f71b6b55b09669f4302eea007712d5c608bd5da`
and Release was
`170748e386459dd83e5aabb15abdd40466b4dbfe4eef601d5fbecee77765edfb`.
The [package instructions](../../../../runtime_2/platform/linux/targets.md)
describe the preassembled Core package. Independent target installation
and removal remain open.

The [Windows hosted run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52754184651)
used joined dd96efd and harness c6fe354 on Windows Server 2025 Datacenter.
The harness supplies the explicit target to the native probe and changes
only the POSIX assumption about `fs_is_windows()` in a temporary fixture.
Both modes matched all ten Core outcomes. The executable's UTF-8 manifest
and digest were checked with non-ASCII arguments and environment text.
The run required real file, directory and dangling symlinks. Keep this
supplementary evidence distinct from Windows 10 and Windows 11 execution.
The joined workflow now checks out a single revision for both harness and SDK.

The [Apple regex run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52753250003)
on a240f92 verified PCRE2 10.49 input hashes, notice and static archive
publication, and the callback client. The new Darwin realpath symbol
passed Core. The Mach-O link input fixture can run independently on WSL
with `bash runtime_2/qualification/platform/companions/check.sh`.

## Desktop Wide checkpoint

WSL2 Ubuntu 24.04.3 on kernel 6.6.87.2 ran all ten Core fixture outcomes
in Debug and Release at 8a3d7ea. At 1fc8e1b3, a fresh ordinary install
with --boxed-sdk --wide --cooperative-async --threaded-workers passed
doctor, then wide_selection/check.py matched both original and boxed
consumers in both modes. This used PHP 8.5.7, /usr/bin/clang and the
isolated Ubuntu dependency overlay. A bare WSL host lacked GTK, WebKit
and FastCGI development packages.

Windows 11 build 26300 passed the installed I/O replay at 0eb0fc30,
including binary streams, pointer-width local sockets and cleanup in both
modes. The four memory usage helpers were independently activated by the
qualification fixture. The complete process module still needs child,
channel and shell coverage. The [Windows record](windows.md) covers the
separate installed numeric and calendar replay at 1fc8e1b3.

The [macOS inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755222110)
at dd96efd failed overall. Numeric, JSON, calendar, regex, I/O, RSS, shell,
curl transfer, offline Connector/C and FastCGI passed focused checks.
Managed child delivery failed and the revision predated the desktop
bindings. A successful combined profile is still required. The [Linux
package record](linux.md) distinguishes offline SDK inputs from host
runtime libraries and lists the separate target management checks.

## Native Android hosts and SDK observations

[The six cross-host jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52758930272)
passed at 797b5a17. Windows Server 2025 and macOS 15 each produced three
NDK 27.2.12479018 JNI libraries. The ARM64 API 33 check ended at the ELF
link. Linux KVM ran the four x86-64 API 33 and 35 cases. The app checks
matched the build host, revision, archive digest and library digest before
packaging. The APK carried the exact host-linked library. This does not
establish local virtualization support on Windows or macOS.

The [Linux Core target replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755692932)
completed installation, failed updates, rollback, removal and native ARM64
execution. The Windows process replay at 82d04dbd passed both modes on build
26300. See [Windows evidence](windows.md) for the separate PCRE2 and JSON runs.
The [macOS candidate](https://github.com/alexstanciu-1/simplecpp/actions/runs/52758292814)
passed original and boxed Wide selection in both modes and the isolated child
cleanup check. The separate duplex channel timed out. The parent socket change
at 6a505f4a needs native replay.

For a fresh, writable staged SDK run
`python3 runtime_2/qualification/platform/check_observation.py SDK`.
The test changes and restores the observation files. Windows can use
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --platform`.
An application selecting the platform module can call `platform_info()`.
The SDK-authorized source unit alone can import the private observation
functions. The current OS version field is nullable and unpopulated. Desktop
WebView status discovery and general native projections remain open.
The WSL2 run at ab54ba60 also matched all ten Core outcomes in each mode.
The isolated embedded test is `python3 runtime_2/qualification/mobile/check_services.py`.
It rejects a private import from a second source unit and a mismatched native
return type. Run this focused test on Linux x86-64.

## Desktop services and deployment

The [new observation replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52759689479)
at 40ea70bf passed iPhone Simulator and Android API 33 and 35. SDK-owned
source now queries OS and architecture itself. The embedded host still
provides readiness for the duration of a call.

On Windows 11 build 26300 the coordinator staged 7185a1b8 and replayed
the pinned PCRE2, JSON, static curl and platform checks separately in
fresh native directories. Both modes passed, including receipt rollback,
callback substitution, document, reader and structural clients, lifecycle
and local file transfers. No TLS connection or live database was tested.

At f968087f the ordinary desktop platform module gained
`capability_status(RuntimeCapability::WebView)`. On WSL2 the fresh Core
SDK reported NotInSdk. Wide without a display reported Unavailable. With
Xvfb and GTK, the same SDK reported NeedsHost, Available after attaching
a view, Available after a failed second attachment and NeedsHost again
after close. Both profiles passed. Run
`python3 runtime_2/qualification/platform/check_webview.py SDK` on each
fresh SDK with a virtual display for Linux Wide. Display environment
presence alone cannot establish that the display server will accept a
connection. Native Apple and Windows capability replay remains open.

The Windows DLL publication fixture uses Clang and LLD to produce a PE
executable and a tiny DLL on Linux. Run
`bash runtime_2/qualification/platform/windows/dll_product.sh`. With
fa9c78fe the test verified reuse, rejected an altered private DLL, preserved
the prior product and retained a user-edited file during clean. Products
requiring DLLs use a versioned directory with program.exe and the DLLs
published together. The launcher prints the selected executable path.
The Connector/C application still needs its own native Windows replay.

## Darwin process follow-up

The [native macOS 15 run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52760447511/job/163299551581)
tested 6a505f4a with harness c867844. All 40 Wide records passed, including
managed child cleanup, nonblocking channel backpressure, the 262,146-byte
duplex case and ordinary Wide installation. Both original and boxed
selection clients matched in Debug and Release. The joined harness adds
platform discovery and WebView transitions to the next replay. Portable
SDK relocation remains a separate gate.

## Joined Windows companions and cross-target follow-up

The Windows 11 build 26300 replay used fresh stages of e40227e9 for
Connector/C and d1e41775 for FastCGI. Both passed in Debug and Release.
The Connector/C client used an offline named pipe failure and verified
DLL integrity, prior product preservation, relocation and clean. Live
SQL is unverified. The FastCGI client verified binary bodies, headers,
oversize rejection, abandonment, bind failures and cleanup. The first
piped invocation returned 1 after both successful profile reports.
The direct replay of the same stage exited 0. The cause of the first
wrapper status is unresolved. The fixture allows 50 ms for initial idle
polling. Windows UI and WebView remain separate.

The [Linux cross-target run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52759234958)
used an emulated x64 host to install ARM64 Wide. Both products matched
native builds and executed on native ARM64. Native x64 installation is
still outstanding. See the [Linux evidence](linux.md) for the exercised
services and rollback checks.

A disposable filesystem archive experiment returned a source descendant
of Exception in the existing result<bool>. An independent consumer with
the same declaration recovered its three integer fields through take,
throw and a typed catch. Without the declaration the catch was rejected.
The root message remained the ordinary source exception default.
Publish one verified SDK declaration and supply the existing diagnostic
to the root before replacing any provider failure. Preserve the ordinary
source exception default and successful false for lock contention.

## Installed typed system errors and Win32 UI

At 41510cc3 the disposable exception experiment above became an installed
SDK declaration. The [witness](../../../../runtime_2/qualification/platform/check_system_error.py)
passed on WSL2 and Windows 11 build 26300 in Debug and Release. Throwing
the failed lock result through a root catch and finally preserved the
diagnostic and selected the derived catch. The same missing parent
reported NotFound with POSIX code 2 or Win32 code 3. Missing pins and
busy locks retained their existing success paths. Debug rejected a
changed declaration and recovered after restoration. The WSL2 boxed
SDK also passed the unchanged ten Core outcomes in each mode.

The standalone Linux lock and pin regression scripts require a plain
stage with metadata and text published. Both passed with the provider
sources removed. The boxed SDK adds a default fields archive and does
not match their single-archive assertion. Keep this distinction when
replaying. Other filesystem and service failures still need review for
typed system error delivery.

The Windows UI replay on the same stage passed aliases, events, title
validation, exit, final releases and the UI-only import plan in both
modes. WebView2 has a separate provider and remains open.
[Apple package attempt](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763664869)
failed at the first platform consumer because the relocated LLVM inputs
lacked libLTO.dylib. Recheck the full tool dependency closure after repair.

## Desktop observation and embedded replay

The desktop SDK supplies a scoped writable byte suffix to the selected
OS version provider. Run `python3 -B runtime_2/qualification/platform/check_output.py`
on Linux to verify signature rejection, both counter widths, existing
content, heap storage, zero capacity, failure, over-reporting and private
access. The installed version query matched the live WSL2 and Windows
11 hosts. The embedded smoke ABI keeps the optional version absent. Both
shell and Python publishers must include the embedded declaration.

Windows WebView2 passed the native installed Debug and Release replay
with the private loader receipt. The real provider retained readiness,
served HTML and folder pages, isolated a loopback website and returned
to NeedsHost after detachment. Core returned NotInSdk. Windows 10,
missing-runtime behavior and browser cache retirement still need evidence.

[Apple run 52764836325](https://github.com/alexstanciu-1/simplecpp/actions/runs/52764836325)
passed the system error and combined Wide clients but failed to resolve
the optional WebView observer for a platform-only client. bc91052e
provides a weak fallback. The Mach-O link check selected that fallback
alone and the strong provider with a UI host. Native replay is required.
[Package run 52764963952](https://github.com/alexstanciu-1/simplecpp/actions/runs/52764963952)
reached the read-only directory retirement step before failing to move it.

The d8870916 replay corrects the missing shell declaration and Linux
locale probe arguments. Follow [native Linux](https://github.com/alexstanciu-1/simplecpp/actions/runs/52766530472),
[Linux Wide](https://github.com/alexstanciu-1/simplecpp/actions/runs/52766530459),
[Linux cross](https://github.com/alexstanciu-1/simplecpp/actions/runs/52766530492)
and [Apple](https://github.com/alexstanciu-1/simplecpp/actions/runs/52766530482).

## Joined installer and native replay

The three d8870916 Linux runs above passed. The [native Apple staged SDK](https://github.com/alexstanciu-1/simplecpp/actions/runs/52766335244)
passed at bc91052e with the optional observer fallback. That job skipped
the embedded fixture. Track iPhone and the separate relocated tools job
independently.

The 4c908687 Windows installer passed on Windows 11 build 26300 for
Core and Wide. The Wide replay used companion manifest SHA-256
`c810e76c6fd61db4c0c48e69c0b617b8062d580c57f5e830b1d208c784d300bd`.
The original and boxed installed clients passed in Debug and Release.
Changed receipts and notices, an incompatible provider and an existing
destination were refused. The standalone host tools pack has a separate gate.

## Private host pack and typed clocks

5c5bd9d9 passed the Windows 11 Core and Wide private host tool replays
on the coordinator workstation. See [Windows prerequisites](windows.md)
for external MSVC and Windows SDK libraries and the pending redistribution
review. The Linux [Core](https://github.com/alexstanciu-1/simplecpp/actions/runs/52768459191),
[Wide](https://github.com/alexstanciu-1/simplecpp/actions/runs/52768459247)
and [cross](https://github.com/alexstanciu-1/simplecpp/actions/runs/52768459151)
jobs passed on that pin.

5f2a0ba5 added a private signed-word output record for microtime. 2947d366
uses that service across the five clock operations. The trusted publisher
checks the target headers and binds realtime and monotonic selectors.
The private data struct must match the field order, types and layout.
The host writes into function-local scratch. Only a zero status commits it.
Simple C++ checks the sample and rounds negative partial ticks. The emitter
keeps a widened multiply-add and signed or unsigned range check. The other
date archives still have a private realtime-parts entry point.

On WSL2, run clock_check.py, clock_catalog_check.py and microtime_check.py
from runtime_2/qualification/datetime_utc against independent fresh stages
with text published. The relocated 109 checks, provider removal, mismatched
fields, failed partial writes, hidden service, rollback, restored publication
and catalog recovery passed. Windows 11 build 26300 passed the installed
Debug and Release datetime and numeric replay on 2947d366 as well.

## Common sampler, file errors and selector portability

8693ddd5 retires the remaining emitted realtime reader. UTC, clock, date
and strtotime independently compile the private sample.phs unit. The four
publishers rejected a 24-byte declaration in place of the qualified 16-byte
record. A sibling source unit could not import the private reader. The
clock and microtime checks, calendar catalog including all four allocation
failures, PHP date, dt_format_now and strtotime passed on WSL2. The Windows
datetime replay passed in both profiles. See [Linux Core](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769902066),
[Wide](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769902148)
and [cross execution](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769901982).

09964852 and 2d4f46a9 integrate the [offline Wide target replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763121765).
The native x64 consumer and native ARM64 execution matched. See
[Linux](linux.md) for the emulated producer and exact digest boundary.

fe88b646 preserves the native error on file pin and lock operations.
WSL2 Debug and Release replayed detached filesystem_lock and filesystem_pin,
including injected stat, acquire, unlock, close and partial-read failures.
The Windows platform replay held an exclusive byte lock while an alias read
the pinned file. The failed read kept its previous destination and reported
Win32 33. A fresh read succeeded after unlock. Missing pins and try-lock
contention retained their ordinary outcomes.

20d09927 and fa4556bd integrate the projection archive checks and
host-specific generator publication. On WSL2 the three target object
formats passed projection_archive.py. After configuring the default
preset, build scpp_standard_sdk and scpp_layout_facts for the focused
compiler_project_generator CTest. It passed twice in isolation.

The coordinator replayed fa4556bd on Windows 11 with the relocated
private Wide pack and System32-only PATH. Both profiles passed original
and boxed clients, generation reuse and relinking, a failed selector edit,
exact restoration and detached execution. Diagnostics retained the logical
generated source path. The app ran after SDK retirement.

On WSL2 a fresh relocated Wide stage ran installed_selector_check.py
against the previously built native deep Invoice oracle and plan. Both
profiles passed 9 selected outputs and 13 diagnostics, rollback, warm
reuse and exact restoration. The new offline shell replay also passed
locally with host tools on PATH. The clean Linux jobs must run it with
an empty PATH in the read-only package container.

## Apple private package and offline Linux fixture

9bf921f0 imports the [Apple packaging run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52769647656)
harness from 2d4a12b3. The tested SDK source was 20d09927. The private
SDK tarball SHA-256 was
`e270057ebbf37b5d08ad4376bdf9f6451d4e5ce6a1d1c83c1751d506ca17168e`.
The moved SDK, detached app, five ARM64 selector archives and typed Invoice
client passed on macOS 15.8.3. The restored iOS 18 Simulator observed
NeedsHost, Available and NeedsHost. The unsigned device target linked.
These [iPhone smoke payloads](../../../../runtime_2/qualification/mobile/iphone/PACKAGE.md)
remain separate from ordinary compiler target activation. The package
review still lists SQLite 3.55.0 in missing notices. Independent clean
host testing and distribution review remain open.

361cbc7c adds the relocated executable and hash check to the Linux
offline selector fixture. Follow [run 52771575817](https://github.com/alexstanciu-1/simplecpp/actions/runs/52771575817)
for Core and Wide on both architectures.

## Offline package replay

All four jobs in [52771575817](https://github.com/alexstanciu-1/simplecpp/actions/runs/52771575817)
passed. Both Wide job logs report Debug and Release generator reuse,
rollback, exact restoration and successful detached clients with no
external compiler tools on PATH. The bundled PHP verified the relocated
selector path and digest.

5d1e7c79 joins the Windows consumer and browser changes from 20dce9a0.
The worker isolated six Core and twenty Wide libraries on Windows 11,
verified missing import rejection and recovery, and tested an empty fixed
WebView runtime override. Two owned browser profiles retired normally.
The supplied override and a preexisting sibling remained intact. The
joined WebView2 replay passed Debug and Release with HTML, reply,
evaluation, folder and loopback website clients. See [Windows](windows.md)
for the clean-host gate, experimental Windows 10 evidence and cleanup limits.

The focused Linux preflight at 5d1e7c791dd2e402de49d990dfc76c86e6dc829a
used PHP 8.5.12 and Clang 18.1.3 with libc++. The default CMake preset
built scpp_standard_sdk and scpp_layout_facts at 24 jobs. All three
focused CTests passed at -j24, including compiler_project,
compiler_project_generator and compiler_native_abi_access. The generator
test took 2.35 seconds. The full frozen-revision regression suite remains
pending.

## Desktop handle and offline target checkpoint

The signed descriptor slice in 0ea34d81 keeps pin and lock access inside
private Simple C++ owners. The trusted filesystem publisher declares the
unit, class, field, method and effect of each native operation. Preparation
checks the direct receiver, private signed storage, initial sentinel and
the single service site in each declared method. The interface fingerprint
includes those declarations. The Simple C++ code owns retry, transfer,
explicit close and destructor paths. This check is specific to signed
descriptors. It does not prove arbitrary pointer ownership or every control
flow path through an authored destructor.

On WSL2, the installed pin and lock fixtures passed identity, aliasing,
blocking, transfer, inherited cleanup and injected I/O failures. On
Windows 11 build 26300 the native replay preserved error code 33 and the
prior destination during contention and read successfully after unlock.
These focused runs preceded the additional missing and duplicate site checks.
After relocation at c619b7e1, [check_handles.py](../../../../runtime_2/qualification/platform/check_handles.py)
rejected ten invalid source changes without changing the catalog. Restoring
the source reproduced the publication. All ten unchanged Core cases passed
in both modes on WSL2. Use a disposable staged SDK with its filesystem
publisher sources present for that negative test.

The [Linux Android replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52773458602)
on 69a30011 passed Core on API 33 and 35 and Wide on API 35. Every job
installed, rolled back and removed detached targets and linked all three
JNI libraries. Separate emulator runners exercised the exported x86-64
libraries. The [Windows replay](../../../../runtime_2/platform/windows/android.md)
at fdc4aa40 verified the same target operations and identical linked bytes
between Core and Wide. That replay did not launch an emulator. c619b7e1
integrates the shared installation transaction from that Windows change.

[Windows Server 2022 and 2025](https://github.com/alexstanciu-1/simplecpp/actions/runs/52773730557)
at 44f65fef passed the Windows-adjusted frozen fixture and UTF-8 checks.
The [Linux inventory](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166206)
at d4a0ff1f passed four relocated hosts and detached ARM64 Core.
3eb24271 joins the inventory with the shared installer. Follow the
[distribution inventory](../../../../runtime_2/platform/linux/distribution.md)
for external host requirements and the outstanding distribution review.

At c619b7e1, both [Ubuntu architectures](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774922831)
and both [Windows Server images](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774923114)
reported all ten invalid bindings rejected and publication restored. Both
Windows jobs also matched all ten Core outcomes in Debug and Release.

## Shared package tools and stream ownership

The Android publisher, SDK compiler identity and offline transaction now
live under [platform/tools](../../../../runtime_2/platform/tools). The Linux
and Windows launchers keep their own locking and host prerequisites. The
first combined detached ARM64 run loaded both the host and selected
compiler's Host_Path class. fccf51db defers the host dependency and adds
a discovery check before any compiler loads. All five jobs in the
[package rerun](https://github.com/alexstanciu-1/simplecpp/actions/runs/52775994598)
passed, including detached ARM64 Core and four offline native profiles.
Track the emulated Wide producer and native ARM64 comparison separately.

The [Linux Wide replay](linux_wide.md) qualified all twelve providers on
both architectures at 8baed78c. It was integrated as 9016bcd8. A fresh
Windows 11 private Wide pack at 9016bcd8 passed original and boxed clients,
selector recovery and detached execution in both modes. Standalone
execution survived SDK retirement. The [Windows kit](../../../../runtime_2/platform/windows/consumer.md)
describes the external inputs and remaining clean-guest check.

04751344 extends the private handle check to file stream pointer tokens
with a zero sentinel. The publisher binds eleven operations to StreamState.
The authored owner handles close and borrowed standard stream flushing.
Seven invalid receiver, storage and operation edits were rejected and
publication recovered on WSL2. On dev002 the existing public I/O replay
passed Debug and Release for lifecycle, byte, line, position, CSV, standard
streams and detached stdout. Generation
`67307f70d265192ad4b075268f3a554b23942ce1c14f4b10a94b6202c1709d24`
matched the WSL2 publication. The replay uses the serial I/O fixture
driver. It is separate from the complete 24-job Linux release suite.

## Standard streams and desktop packages

1847fc13 binds standard input, output and error directly to the private
StreamState owner. WSL2 rejected ten invalid bindings and restored the
unchanged catalog. At 0953441b the dev002 public I/O replay passed both
modes with the same generation as WSL2,
`9ce1edaa0d1ead029e47b90ba6030dab4b64f5428db652b28b747fe1367426a5`.
The WSL2 Core replay matched all ten outcomes per mode after 6756c61b
applied the target CPU flags to the cooperative adapter.

The [Windows Wide clients](../../../../runtime_2/platform/windows/parity.md)
cover all twelve modules with representative Debug and Release cases.
The database client ran on Windows against a temporary WSL server.
The [Apple package run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52776337442)
qualified an isolated consumer on the producer Mac, iPhone Simulator,
unsigned device linking and Android package transactions. Keep the
separate clean-host and redistribution reviews open. The
[Linux Android replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52776992828)
passed all three emulator jobs. These are development results on distinct
revisions. MP-08 still needs a frozen candidate.

## File stamp and ownership replay

At 2c62cdd2 a fresh private Wide pack on Windows 11 build 26300 passed
the selector recovery and detached client checks in both modes. Standalone
execution succeeded after the SDK was retired. The WSL2 private stream
proof also passed both modes at 60a5b256, including closed aliases and
ordinary false.

e073d678 preserves one native lookup result through the authored file stamp
provider. The cross-unit missing-parent case retained the previous stamp,
the original message and POSIX code 2 on WSL2 or Win32 code 3 on Windows 11.
Both modes passed. A WSL transport timeout before the Windows replay cleared
on retry with the same staged input. The dev002 installed filesystem replay
passed, including NUL rejection, negative timestamps, symlinks, archive
recovery and all four unchanged queue-report cases. This focused driver
uses serial fixtures. The 24-job frozen suite remains open.

## Scalar metadata and parallel replay

At a67dcaa9 the new authored size and modification time checks exposed a
source location for errors that previously returned an empty filename
and line zero. The dev002 fixture caught this on the directory case.
6e589b97 grants the original behavior only to the publisher's metadata
unit. The ordinary client still records its own file and line. WSL2
and Windows 11 build 26300 both passed the two-mode cross-unit check
for lock, stamp, size and mtime. The installed dev002 replay matched all
19 scalar metadata rows for both general and PHP names, including
prior values, false sentinels, large sizes and negative timestamps.

[Linux host packages](https://github.com/alexstanciu-1/simplecpp/actions/runs/52779360427)
passed the expanded input and notice checks at 1c6203e6 on both
architectures. The [source inventory](linux_sources.md) distinguishes
these checks from source archive and redistribution review.
5dcd2f89 lets the two Linux target runners work independently. A final
job compares both pairs of executable digests.

## Joined replay preparation

The [joined macOS package](https://github.com/alexstanciu-1/simplecpp/actions/runs/52778288795)
passed at 2c62cdd2 using the harness in the same commit, including detached
iPhone restoration and optional Android packages. The isolated consumer
still ran on the producer Mac. The independent module replay is separate.

The default dev002 preflight at 6e589b97cfc3d100b423eb2a8fc610f6a13bf5f6
built with the default CMake preset and passed 994 of 994 tests with
`ctest --preset default -j24 --output-on-failure` in 92.18 seconds.
No tests were moved out of the default suite. The hosted replay added
at 2d2265b1 has local checks for all eleven workflow references and the
aggregate step. The step rejected missing, failed, cancelled and skipped
inputs. Its first hosted run and the frozen dev002 replay remain open.

## Desktop rehearsal and remaining evidence

The Windows 11 build 26300 private Wide rehearsal at 520ab719 verified
50 native files and 17 notices. Core at 64c3dcec verified 30 files and
eight notices. Both rejected missing inputs. The separate standalone
trial at 67fd7c0b ran both modes after SDK and build tree removal.
Use the [candidate procedure](../../../../runtime_2/platform/windows/parity.md)
from 43e56c59 for the frozen replay. The worker's orchestration smoke
covered input pins, source export, staging and installer syntax only.
An isolated trial on the producer does not establish a second clean
Windows installation or approval to redistribute the binaries.

WSL2 passed the relocated Core consumer and altered manifest recovery
at 6e589b97. At dd2a82ab both Linux architectures passed the hosted
[Core](https://github.com/alexstanciu-1/simplecpp/actions/runs/52782624200),
[Wide](https://github.com/alexstanciu-1/simplecpp/actions/runs/52782624000)
and [cross](https://github.com/alexstanciu-1/simplecpp/actions/runs/52782623802)
checks. The local process pipe replay covered seven rejected binding
changes and both build modes with open, partial read, allocation and
close failures. Closure was checked after detaching the owner.

The first independent Mac run at fdb65c38 passed 34 of 36 checks.
Both FastCGI checks needed the absolute test peer path before clearing
PATH. The joined harness at ca279694 includes the path correction and
expands coverage to all 28 independent labels and three additional
clients per mode. Require a completed rerun. The Android cross replay
at f44b1dc3 passed Windows-produced applications on API 33 and 35.
The Mac producer was cancelled twice before providing application
artifacts, so those two emulator results remain open.

## Joined preflight and native failures

The [independent Linux replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52783592687)
at 7e1fb71f passed all 28 cases in both profiles on both architectures,
plus live cURL, MySQLi and FastCGI. The [first joined replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52785370790)
at 138ebf66 passed all Android host builds and API 33 and 35 emulator
runs, including the previously missing Mac-produced JNI libraries.
The Apple simulator job was cancelled before it acquired a runner.
The Windows orchestration smoke verified the new 6 and 20 external library
pins at this revision. The [WSL2 run](linux.md) covered the relocated
Wide SDK, masked host development tools and standalone binaries.

On dev002 the ordinary Core and Wide packages at 835a789a passed 18 of
19 support rows. The five E06 sanitizer checks stopped at the Debug
command comparison. The retained Ninja rule included the required
`-march=x86-64-v2` flag. The verifier at ca1201df requires that exact
flag and the matching target, and still compares rebuilt member hashes.
At 38ab80d2 the focused E06 replay passed with both callers and providers
instrumented. The installed filesystem replay with sanitizers passed on
that same revision, including 19 pathname rows. This pair of runs does
not constitute a complete 19-row result on one commit.

The managed launch checks at cbe73b33 preserve the original error and
previous handle. The filesystem checks through 04d8a140 cover canonical
paths, staging, directory enumeration and byte operations. Linux and
Windows 11 verified that a missing parent remains POSIX 2 or Win32 3,
including the originless message. Repeat these checks as part of
the frozen replay. Keep the public Windows 10 qualification experimental.

## First joined run disposition

At 138ebf66 the hosted replay ended with 25 passing jobs of 30. The
separate evidence job rejected the incomplete matrix. Two Apple jobs
were cancelled before runner assignment. The other three open jobs were
the Apple package, the native x86-64 Linux target builder, and the digest
comparison that depends on both Linux builders.

* [Apple package](https://github.com/alexstanciu-1/simplecpp/actions/runs/52785370790/job/163384600887)
  passed all 62 independent Wide client checks including FastCGI and
  MySQLi. The first Invoice selector publication timed out at 30 seconds.
  At 0586f765 only the Darwin selector harness increases its cold
  publication timeout to 120 seconds and reports elapsed time. Require
  the selector and rollback checks to complete before closing the job.
* [Linux cross build](https://github.com/alexstanciu-1/simplecpp/actions/runs/52785370790/job/163384600242)
  verified the Wide host identity for both detached profiles. The
  offline consumer failed to resolve ld.lld-18. The native ARM64 job
  passed. Repeat both and compare all executable digests after repairing
  the missing tool alias in the x86-64 Wide host package.

At b95669fd the Windows 11 build 26300 Debug and Release checks exercised
a byte lock during pin, byte and snapshot reads. The failure retained
Win32 code 33 and the prior output. A later stale snapshot observation
stayed an ordinary failure. The WSL2 cross-unit checks passed both modes.
A changed snapshot observation is independent of a native read error.

## Second qualification checkpoint

The [Linux host archive run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791364343)
at 5fc6d878 passed on x86-64 and ARM64 for Core and Wide, including
the offline package, required aliases, prerequisite lists, source
versions and archive members. The [native Wide replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791364216)
also covered all four datetime publishers. The
[cross build](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791364217)
executed on ARM64. The offline optional target replay has additional
coverage. Require its two digests and detached source checks separately.

The [Linux Core run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52792081576)
at c61b7967 checked permanent timer failures on both architectures.
For a focused replay use the relocated Core SDK and run
`python3 -B runtime_2/qualification/authored_scheduler/check_installed.py --host-fault-sdk "$sdk"`.
A caller receives the original native error after retirement of the
suspended frames. An invalid interruption remainder stays ordinary.

The [Windows rehearsal](windows.md#full-private-rehearsal-on-windows-11)
passed on the local Windows 11 host at 78965bd7. Follow-up checks on
c303996a passed the installed process clients in Debug and Release,
including typed wait, capture, channel and fragment errors. The local
WSL2 channel replay checked transfer failure followed by failure during
cleanup. The caller saw the original transfer failure, and the worker
was reaped. Explicit close remained retryable through another alias.
These focused results do not replace the frozen package replay.

For the next native Windows trial use the [candidate procedure](../../../../runtime_2/platform/windows/parity.md)
and the separate clock check. Also stage a fresh Windows SDK and use
`runtime_2/qualification/platform/windows/replay_sdk.sh "$stage" --process`.
The process driver runs the injected provider in its own copy before
the ordinary clients. Keep the clean-host checks and distribution
review open. The [roadmap](roadmap.md) lists the evidence for a freeze.
