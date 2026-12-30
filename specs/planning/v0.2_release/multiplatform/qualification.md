Doc Status: planning

# Candidate qualification log

The candidate is `eb2d46ed884ce5f74eb4695acae1dfc2e9281c47` on
`codex/v02-multiplatform`. The [hosted replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594)
uses that exact revision. Retain the job list and confirm the named
steps with check_replay.py before reporting a pass.

## Joined replay

Attempt 1 passed 24 jobs before the first runner cancellation. These
include eight Android x86-64 emulator runs across API 33 and 35, four
from Windows and macOS builds and four from Linux Core and Wide builds.
Windows Server checks supplement Windows 11.
[The staged Apple job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412609097)
and [Apple mobile job](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412609336)
never acquired hosted ARM64 runners. Retry the incomplete jobs at the
same SHA after the run finishes.

## Supplemental iOS minimum

The [first minimum attempt](https://github.com/alexstanciu-1/simplecpp/actions/runs/52795921628)
installed 18.0 build 22A3351. The fixture rejected its custom simulator
name before app launch. [The retry](https://github.com/alexstanciu-1/simplecpp/actions/runs/52796694311)
uses an iPhone-prefixed name at 913a788a. Require both the observed UIKit
version and the three WebView states before crediting minimum execution.

## Linux regression

The default suite on dev002 passed all 994 tests in 93.21 seconds
at eb2d46ed with the root default CMake presets and 24 jobs. The
separate installed replay uses fresh Core and Wide stages.
The default-suite log SHA-256 is `88e17f9128f226b79124934c6ad7347ad75f5b48d39c586576f5de84f0c8057c`.

G01 through G04 passed, including 10,116 G03 and 116 G04 compositions.
The final report must also establish sanitizer coverage and unchanged stages.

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

The first two full package launches encountered WSL UtilAcceptVsock timeout 110.
A plain version query also timed out. The complete earlier native
rehearsal at 78965bd7 and focused later checks cannot replace this run.
The separate clean-host and redistribution reviews remain open.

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

## Focused Linux cross comparison

[The 5fc6d878 run](https://github.com/alexstanciu-1/simplecpp/actions/runs/52791364953)
matched all application hashes between native x86-64 cross builds and
native ARM64 execution. Core and Wide comparison digests were respectively
`84421d81bf8291584d1b76122469a638f87b41d14481bd4b2d34727a98b21992`
and `9c2adf4b003e2883232c5fa362e88d6233efd88df8662ca925bf018c0af96152`.
The detached receipt `a322662c070b9073f47d621dbf0909900ca1e69191b15307a706fc96491ab06b`
included the cross wrapper packages and the corresponding GCC 13, GCC 14
and glibc source versions. Preserve the separate eb2d46ed run result.
