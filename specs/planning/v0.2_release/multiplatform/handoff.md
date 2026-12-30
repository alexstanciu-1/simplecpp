Doc Status: planning

# Platform coordination

Start from the [roadmap](roadmap.md) and [matrix](support_matrix.tsv).
The common base is f284df1fb169e31c2e758eeaead5638201005cd5, including
the platform decisions above develop b32e85f84a4491d68205d126d8ed3de02e9f5c83.
Recover from the latest pushed branches. Verify the current head and local
changes in each checkout before continuing.

| Owner | Branch | Responsibility |
| --- | --- | --- |
| Coordinator | codex/v02-multiplatform | Shared compiler and SDK contracts, packaging, Android, integration and qualification |
| Linux | codex/v02-platform-linux | Linux x86-64, WSL2, ARM64 and POSIX evidence |
| Apple | codex/v02-platform-apple | macOS, iOS device and Simulator, Apple toolchain and providers |
| Windows | codex/v02-platform-windows | Native Windows 10 and 11, toolchain and providers |

Workers use separate clones under /home/alexv/tmp/simple_cpp_mp_{linux,apple,windows}.
Keep each lane's probes under runtime_2/qualification/platform in its own
directory. Coordinate changes to common files before editing. Bring reviewed
commits into the joined branch and record the pin used by dependent work.
Leave v0.2/develop-php untouched until the user reviews MP-08.

## Initial checkpoint

MP-01 is open. The local Windows host reports Windows 11 Pro build 26300.
The WSL2 guest is Ubuntu 24.04 x86-64. Prior mobile smoke results predate the
new deployment matrix. Repeat them with the updated targets.
