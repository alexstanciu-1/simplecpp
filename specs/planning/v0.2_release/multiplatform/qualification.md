Doc Status: planning

# Candidate qualification log

The candidate is `eb2d46ed884ce5f74eb4695acae1dfc2e9281c47` on
`codex/v02-multiplatform`. The [hosted replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594)
uses that exact revision. Attempt 3 passed all 30 hosted jobs and the
[aggregate check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163443900362).
The local replay of `check_replay.py` verified the full commit, runner
labels and required steps against the latest job list.

## Review disposition

Hold the merge. The hosted matrix, dev002 support and regression suites,
WSL2 trials, native Windows replay and supplemental iOS 18.0 test
passed. Retain the supplemental checks described in the
[recovery handoff](handoff.md#recovery-after-frozen-qualification)
alongside the frozen SDK. Two gates remain.

1. Run the SDKs on independent clean Windows 11 and Apple Silicon
   consumers after arranging eligible hosts and approved private transfer.
   Producer isolation alone cannot establish clean installation.
2. Close the distribution gates below before public package publication.
   The tested archives are private qualification builds.

Windows 10 remains experimental and optional. No physical iPhone or
Android device execution is claimed. Preserve the published Alpha scope.

## Joined replay

Attempt 1 passed 28 of 30 jobs. These
include eight Android x86-64 emulator runs across API 33 and 35, four
from Windows and macOS builds and four from Linux Core and Wide builds.
Windows Server checks supplement Windows 11.
[The staged Apple job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412609097)
and [Apple mobile job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412609336)
never acquired hosted ARM64 runners. The aggregate failed as expected.
Attempt 2 lost both jobs to the same capacity limit. Attempt 3 acquired both
runners on the same SHA. The iPhone app reported NeedsHost, Available
and NeedsHost in order. The staged SDK verified macOS 15.8.3 on ARM64,
including the combined Wide selection and typed file errors in both modes.

### 30 hosted jobs verified

| Job | Runner |
| --- | --- |
| [apple / apple](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438553320) | macos-15 |
| [apple / staged-sdk](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438554033) | macos-15 |
| [apple-tools / package](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438555829) | macos-15 |
| [desktop-android / build (macos-15, darwin)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438636648) | macos-15 |
| [desktop-android / build (windows-2025, windows)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438656891) | windows-2025 |
| [desktop-android / emulator (darwin, 33)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438558696) | ubuntu-24.04 |
| [desktop-android / emulator (darwin, 35)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438558868) | ubuntu-24.04 |
| [desktop-android / emulator (windows, 33)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438558524) | ubuntu-24.04 |
| [desktop-android / emulator (windows, 35)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438558055) | ubuntu-24.04 |
| [linux / probe (ubuntu-24.04, x86_64)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438556712) | ubuntu-24.04 |
| [linux / probe (ubuntu-24.04-arm, aarch64)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438653376) | ubuntu-24.04-arm |
| [linux-android / installed (33, core)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438645552) | ubuntu-24.04 |
| [linux-android / installed (35, core)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438556316) | ubuntu-24.04 |
| [linux-android / installed (35, wide)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438628394) | ubuntu-24.04 |
| [linux-cross / build](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438645957) | ubuntu-24.04 |
| [linux-cross / execute](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438557242) | ubuntu-24.04-arm |
| [linux-parity / installed (ubuntu-24.04)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438617862) | ubuntu-24.04 |
| [linux-parity / installed (ubuntu-24.04-arm)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438641547) | ubuntu-24.04-arm |
| [linux-target / compare](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438558265) | ubuntu-24.04 |
| [linux-target / native-arm64](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438650631) | ubuntu-24.04-arm |
| [linux-target / native-x64](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438556039) | ubuntu-24.04 |
| [linux-tools / detached](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438637112) | ubuntu-24.04 |
| [linux-tools / host (ubuntu-24.04, core)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438554879) | ubuntu-24.04 |
| [linux-tools / host (ubuntu-24.04, wide)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438622299) | ubuntu-24.04 |
| [linux-tools / host (ubuntu-24.04-arm, core)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438657278) | ubuntu-24.04-arm |
| [linux-tools / host (ubuntu-24.04-arm, wide)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438556588) | ubuntu-24.04-arm |
| [linux-wide / wide (ubuntu-24.04)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438609761) | ubuntu-24.04 |
| [linux-wide / wide (ubuntu-24.04-arm)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438612131) | ubuntu-24.04-arm |
| [windows / windows (windows-2022)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438639353) | windows-2022 |
| [windows / windows (windows-2025)](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163438638533) | windows-2025 |

## Package receipts and distribution gates

All four hosted Linux host-tools receipt ZIPs and the Mac receipt ZIP
matched the SHA-256 values reported by GitHub. All four Linux manifests
matched their source receipts with zero unindexed packages.

| Ubuntu 24.04 | Profile | Source packages | Host manifest SHA-256 |
| --- | --- | ---: | --- |
| ARM64 | Core | 6 | `bfd2ce9dda449ad2d1486be62fd51974feaa4838caf50b5ed811d97abffe23c6` |
| ARM64 | Wide | 7 | `7a601d06ab5810293bb403b6098240076bb576a1730134c4e055e1cb14aaa750` |
| x86-64 | Core | 6 | `33d707e602e31f562a2c8efcf7936c5069c9aa3ac42531e47e058f334d9491c5` |
| x86-64 | Wide | 7 | `d335aa983858c0f8dbd64328909b05cb1604db4e6bd1bdbda92b85ca37d6c758` |

* Linux verified and retained 55 distinct host and detached target
  source files locally. See [source tracking](linux_sources.md#frozen-eb2d46ed-source-retention)
  for digests, signature coverage and remaining distribution review.
* macOS 15.8.3 with Xcode 16.4 recorded archive SHA-256
  `64c061f34616cbf7c631a75ddce4b59a6c415230d2dd0bbfadf314a0d6d152b6`.
  The Wide manifest reported no missing notices, redistribution pending
  and no included source archives. Verify [a second Mac](../../../../runtime_2/platform/apple/tools/README.md#evidence-required-from-a-second-mac)
  after transfer approval. Signing and notarization remain open.
* Windows requires the [private consumer trial](../../../../runtime_2/platform/windows/consumer.md)
  on clean Windows 11 with the specified external MSVC and Kit libraries.
  WebView2 is an external prerequisite for browser attachment. Bundled
  notices and tested library hashes do not authorize redistribution.

## macOS ARM64

The [frozen package job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412608925)
passed 31 independent checks per mode in Debug and Release, including
WebView attachment, live FastCGI and live MariaDB. Detached iPhone
packages, Android packages, notice capture and the selector archive
passed. The Invoice provider took 19.81 seconds initially, 5.62 unchanged,
6.35 edited and 5.03 restored in this run. The offline trial masked
Homebrew and outgoing IP connections on the producer. A separate clean
consumer remains open.

## Supplemental Mac standalone replay

[The 353d9445 run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52826627906/job/163525531677)
used macOS 15.8.3 and Xcode 16.4. The consumer matched the producer's SDK
archive SHA-256 `8dd4d9fc53d85e8a45483f0cbb4522d29677cf7ed75c27073f05cc9c2978dd3c`.
This was a fresh archive with its own revision and digest. After moving
the SDK, project and original home, both detached Wide executables ran
successfully with their adjacent libraries. Both dependency listings
showed FastCGI and MariaDB through `@rpath` and system WebKit, with no
direct PHP, LLVM, C++ runtime or Homebrew references. The 31 independent
clients per mode passed again. The package recorded no missing notices.

The text receipt ZIP matched GitHub SHA-256
`1f32e71e12b31be566e85255dac0a84f5ed99378c1b621ac1ae3105b60012ad2`.
The consuming workspace and the producer shared the same machine.
Repeat the procedure on a separate clean Mac with a private specimen.

## Supplemental iOS minimum

The [first minimum attempt](https://github.com/alexstanciu-1/simplecpp/actions/runs/52795921628)
installed 18.0 build 22A3351. The fixture rejected its custom simulator
name before app launch. [The retry](https://github.com/alexstanciu-1/simplecpp/actions/runs/52796694311)
used an iPhone-prefixed name at 913a788a and signed the app. The 30-second
boot command expired before launch. The [next trial](https://github.com/alexstanciu-1/simplecpp/actions/runs/52801132808)
at fc95861f uses one 420-second boot and migration limit. Require the
observed UIKit version and all three WebView states before crediting execution.
GitHub cancelled attempts 1, 2 and 3 of run 52801132808 after 15 minutes
each without acquiring an ARM64 runner.

The separate macOS 26 [first run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52809623927)
built with LLVM 18.1.8 and installed iOS 18.0. A 20-second Xcode
inspection timeout stopped it before boot. The [next run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52810830912/job/163490735817)
booted build 22A3351. The installer reported `Have 18.0; need 18.0.0`
and rejected the Simulator app before launch. The simulator shell had
copied the three-component LLVM version to `MinimumOSVersion`. The
device shell already used `18.0`.

The [corrected trial](https://github.com/alexstanciu-1/simplecpp/actions/runs/52818603998)
at 606934df reads back the two-component plist value before signing.
It leaves the LLVM triple `arm64-apple-ios18.0.0-simulator`, the SDK and
the WebView assertions unchanged. This test harness change is on the
qualification branch and must accompany the SDK for the minimum smoke.

Attempts 1 and 2 could not acquire an ARM64 runner. [Attempt 3](https://github.com/alexstanciu-1/simplecpp/actions/runs/52818603998/job/163516899660)
passed on macOS 26.7.3, Xcode 26.6, Apple SDK 26.5 and LLVM 18.1.8.
The simulator ran iOS 18.0 build 22A3351. UIKit, CoreSimulator,
`MinimumOSVersion` and Mach-O `minos` all reported 18.0.
The downloaded receipts matched GitHub SHA-256
`61d574e18425345d1ab3d46dd6967cebbe1c0d7beaaa0eb83310cdf59a02e1f2`.
Local replay of `verify.py report "$reports/minimum" --policy minimum`
confirmed NeedsHost → Available → NeedsHost, text and vector results,
preserved output on failure, successful retry and one cleanup per phase.
The compiler, SDK and Runtime 2 implementation matched eb2d46ed.
The Simulator harness differed, including the app version observation
and plist fix. This supplemental job does not replace the macOS 15 gate.

## Linux regression

The default suite on dev002 passed all 994 tests in 93.21 seconds
at eb2d46ed with the root default CMake presets and 24 jobs. The
separate installed replay uses fresh Core and Wide stages.
The default-suite log SHA-256 is `88e17f9128f226b79124934c6ad7347ad75f5b48d39c586576f5de84f0c8057c`.

The installed replay passed all 19 selected support rows with fresh Core
and Wide stages, Debug and Release, 24 composition jobs, no composition
filters and sanitizers enabled. G03 completed 10,116 cases and G04 completed
116. P01 passed. Both E01 and E06 passed after their lifecycle phases.
The final report verified the full revision, complete selection and
unchanged stage inputs. G06 and P02 remain outside the support matrix.
The host used Clang 18.1.3, PHP 8.5.12 and GNU readelf 2.42.
Verified report SHA-256 `244f2daad62a733a5b9ea7f40b58e607e808db105da09434ad2a1011dbe5d581`.

## WSL2 on Ubuntu 24.04.3

Both private packages passed relocation and application-only execution.
The Debug and Release starter digests matched across Core and Wide.
Wide rejected a missing WebKit runtime and succeeded with the private
runtime-only overlay. The Xvfb check emitted DRI3 warnings. Hardware
graphics were not tested. The local APT indexes did not include both
installed PHP 8.5.7 package versions. The local trial therefore leaves
the source archive evidence to the corresponding hosted producers.

| Profile | System packages | SHA-256 |
| --- | ---: | --- |
| Core | 23 | `7f9884a9556ca73999c26567037df780666ecd718b93a1af8d99a07e26034f5b` |
| Wide | 31 | `377d9fc69711e1368447b338a72d7ac580d287be723bb64ce880fe2e46f6284e` |

## Windows 11

On Windows 11 build 26300 the frozen stage passed
`replay_sdk.sh "$stage" --process` in Debug and Release. This includes
injected wait, capture, channel and fragment errors and retry, ordinary
capture and stop, duplex and replacement, shell quoting and fragment
protocol checks.

All six clock, direct sleep and cooperative timer clients passed in
Debug and Release with injected errors, ordinary fallback and recovery.
Two PowerShell lookups timed out. The successful run used the same
`clock_errors.sh` staging and injection commands from the frozen Git
archive, followed by the installed native Python executable directly
with `-B`, the exported `clock_errors.py` and the staged tar file.

The first two full package launches encountered WSL UtilAcceptVsock timeout 110.
A plain version query also timed out. The complete earlier native
rehearsal at 78965bd7 and focused later checks cannot replace this run.
The separate clean-host and redistribution reviews remain open.

The supplemental Windows replay at driver revision
`726096319bbc723d01cc7096b38f4ba75f1d2cd2` exported the frozen SDK and
overlaid six test drivers. Run `replay_supplement.sh` with the full
candidate SHA and the [private inputs](../../../../runtime_2/platform/windows/parity.md)
including the r27c Windows NDK. The guard permits retries only on the
exact WSL timeout before Windows claims a per-operation file.

| Profile | Native files | Notices | External libraries | Host tools manifest SHA-256 |
| --- | ---: | ---: | ---: | --- |
| Core | 30 | 8 | 6 | `8a1f374f2baf41adc0cafdaef7b31fac009986668f19aea86019c6ee5a0d0cd0` |
| Wide | 50 | 17 | 20 | `d56090f65b764899eb5b63b068b8c442ca18a7814ddfc8c2f37bf8abf6eb331d` |

Both profiles checked vendor inputs, rejected missing library files and
verified packaged PHP DLLs. These trials used MSVC 14.44.35207 and
Windows Kit 10.0.26100.0 on the producer. Keep the clean-host check
separate.

The private native replay passed. Debug and Release each verified 28
independent Wide clients, WebView attachment, local curl, FastCGI and
MariaDB with TLS. Both SDKs verified nested timers and active and sleep
worker waits in both modes. All four standalone applications ran after
the SDKs were removed. The run did not need any handoff retries.
Log SHA-256 `779560c591c2cf6006d4c7b62e9d1fb8c7049487fd3b72e2e4ea5192e2e02277`.

Core and Wide exported identical JNI files after the offline Android
target lifecycle. These are build comparisons on Windows 11. The
hosted Android executions used separately produced libraries.

| Target | JNI SHA-256 |
| --- | --- |
| ARM64 API 33 | `ea4f9ec6d565a54b08cf4247aa5290e61c44cfb82b3ff80977a808f746d71915` |
| x86-64 API 33 | `3da50ea89e1163a21ae5967b28fc7dbb8be677dc6f669e1318e62be7d8f9312c` |
| x86-64 API 35 | `c5c1384a724e83b184f0fff1e8986bce668881c7c9aac82a271cbecb063d6707` |

## Earlier checkpoints

The installed 19-row replay at b95669fdb8ed0aba462e77967c57db3ceb6fc943
passed on dev002 with 24 composition jobs, no composition filters,
sanitizers and both lifecycle phases. Both SDKs remained unchanged.
The report SHA-256 is `bf4f6f3c6c824cdf3c1ffe14525edc224746b99bbf0da8bff9da0cde328b2b33`.

The [Mac package run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791466804)
at 9d83912d passed 62 Wide checks and the detached selector clients.
The initial, unchanged, edited and restored Invoice provider builds
took 18.12, 7.59, 11.79 and 5.42 seconds respectively. All four timings
are from a single run.

## Frozen Linux cross comparison

[The joined comparison](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163427936381)
matched both digest pairs below at eb2d46ed. The x86-64 host built
for ARM64 with the offline target, and the ARM64 host executed the clients.

## Earlier focused Linux cross comparison

[The 5fc6d878 run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791364953)
matched all application hashes between native x86-64 cross builds and
native ARM64 execution. Core and Wide comparison digests were respectively
`84421d81bf8291584d1b76122469a638f87b41d14481bd4b2d34727a98b21992`
and `9c2adf4b003e2883232c5fa362e88d6233efd88df8662ca925bf018c0af96152`.
The detached receipt `a322662c070b9073f47d621dbf0909900ca1e69191b15307a706fc96491ab06b`
included the cross wrapper packages and the corresponding GCC 13, GCC 14
and glibc source versions.
