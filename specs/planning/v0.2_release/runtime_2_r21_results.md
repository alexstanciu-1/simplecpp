# R2-1 independent scalar LLVM bootstrap

Doc Status: planning

Branch `codex/runtime-migration`, base `1bac3fe76` with existing RT-R3.2 changes.
See the [gates](runtime_2_r20_audit.md#proposed-r2-1-gates), [renderer inventory](runtime_2_r20b_audit.md)
and [reproduction instructions](../../../runtime_2/README.md).

## Stages and internal checks

1. Published the compiler-owned scalar catalog using the shared PHP generator and
   ten templates. Two publications produced identical hashes for 19 artifacts
   including the input stamp. Neither runtime tree, a previous catalog, SDK,
   layout probe, reference LLVM unit renderer nor helper index was present.
   The compiler and its host tools remain PHP. The target uses the Linux
   x86-64 LP64 contract, verified against the selected facts and Clang IR target.
2. Both the first checkpoint and final replay compiled two units for the first
   build, zero with no relink on repeat, and one after a helper edit. The
   cross-unit result changed from 22 to 120. Empty entry, out-of-range entry,
   branching, loops and continue passed. Entry narrowing is checked before truncation.
3. Checked division, remainder, minimum signed word divided by minus one,
   valid and invalid shifts, byte narrowing, integer output before failure,
   floating promotion, add, subtract, multiply, conversion, short circuit and
   writable scalar parameters passed. Direct binary64 operations are selected
   by a published lowering capability. Unavailable handlers and string storage
   are rejected. The scoped terminal failure path emits static bytes and exits.
4. The second checkpoint exercised source and installed library consumption,
   service publication, a provider edit changing output from 17 to 18, incompatible
   target rejection, preservation after rejected builds, clean image equivalence
   and repair of a corrupted active object. The test deliberately isolates the
   single-object repair case from retired objects. A local reference SDK addition
   smoke test returned 22.

## Final dev002 verification

Linux x86-64, PHP 8.5, Clang 18.1.3, -O1. The [grouped check](../../../runtime_2/check.py)
ran 30 build requests including three expected rejections, 26 executable runs
and one explicit library publication. Wall time was 9.19 seconds and reported
peak RSS was 85,760 KiB for the verification command. This includes test and
inspection work and is not a compiler benchmark.

| Unstripped ELF | Bytes |
|---|---:|
| Empty | 15,912 |
| Two source units | 16,216 |
| Scalar library consumer | 16,368 |

The 15 retained object and archive paths had five distinct strong undefined
names. Two were authored calls to compute and the exported widen function.
The others were write, _Exit and dprintf. All inspected executables had only
libc.so.6 in DT_NEEDED. System startup contributes libc entry and weak toolchain
symbols including __cxa_finalize. The build used Clang IR jobs, the system
linker, Ninja and ar for the authored library. No C++ frontend, project runtime
archive, generated C++ unit or C++ standard library was required.

## Limits before expanding the target

- Settle failure propagation and cleanup before managed storage. Require two
  partially initialized fields, rollback, early return and exact release counts.
  Terminal failure cannot cross a live cleanup or handler.
- This is a bounded scalar target. No general records, collections, ownership,
  generics, string storage, arbitrary runtime calls or full floating math.
  Decimal integer output uses POSIX dprintf with a fixed LP64 format. I/O error
  handling and a portable output policy remain open.
- Shared compiler code still contains reference backend recipes, optional
  generated type names and symbolic C++ spellings. Only the tested subset is
  qualified with the reduced catalog. The normal SDK and production defaults
  remain unchanged. No full reference regression suite was run.
