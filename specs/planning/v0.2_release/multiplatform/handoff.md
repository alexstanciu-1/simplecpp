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
