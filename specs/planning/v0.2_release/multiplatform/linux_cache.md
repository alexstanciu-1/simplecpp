# Linux optional target cache qualification

Doc Status: planning

## Coverage

The Linux optional target workflow uses one starter directory for native x86-64
and installed ARM64 builds. In each build mode, the consumer checks the ELF
machine, active generation, active object hashes and file identities before
and after a warm build. It edits the starter, alternates targets, rejects an
unterminated string on each target and restores the source in reverse build
order. Restoring the source must reuse the original objects and reproduce
the original executable bytes. Reinstalling an identical target must reuse
the restored generation. Removing it must refuse new builds even with a
populated cache. Target-specific cleanup must preserve the native result.

The Wide consumer checks the installed receipt against the ARM64 runtime
archive path and digest in the active starter link plan across Core, Wide
and rollback to Core. A Wide-only application must still fail under Core,
leaving its last successful products intact.

The workflow compares hashes of the original and edited Debug and Release
ARM64 applications built by native and emulated x86-64 tools. The ARM64
runner executes its matching local copies. Only digests pass between jobs.

## Focused evidence

A local x86-64 rehearsal of the Debug sequence used the launcher, target
management helpers and host path implementation from `fccf51db` with an
earlier staged Core compiler and a local ARM64 test package. The rehearsal
substituted temporary paths and omitted the clean-image checks. Both source
versions produced AArch64 ELFs needing only `libc.so.6`. The two SHA-256
values were

- Original `2f9b01d6c0195f5d5f3348317f71b6b55b09669f4302eea007712d5c608bd5da`
- Edited `8545fbb3a858b07dd880b65c222f7c95ea80d5dd560102d84d327679b5fe5a35`

A separate Release check used two byte-distinct receipts for the same
Core payload. The active runtime archive followed both selections and
rollback. All three builds produced identical ELF bytes.

The clean joined SDK, real Wide switch, cross-host hash comparison and native
execution of the edited ARM64 products remain pending.
