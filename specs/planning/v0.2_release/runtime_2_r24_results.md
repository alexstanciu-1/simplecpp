# R2-4 canonical string verification

Doc Status: planning

Baseline `7a6629c0a`. [Audit](runtime_2_r24_audit.md) · [Contract](../../authored_libraries.md#runtime-2-canonical-string-qualification) · [Reproduction](../../../runtime_2/README.md#r2-2-synchronous-failure-transport).

## Four stages

1. **Private publication.** The staged host prepares [authored storage](../../../runtime_2/string/storage.phs) with canonical text unavailable. The [publisher](../../../runtime_2/publish_text.php) checks its single offset-zero field, inline count, counter policy, semantic declarations and lowered transport. Five private roles are recorded with their generated symbols and LLVM body. Trusted literal failures use catalog identifiers. Checkpoint 1 passed with a standalone provider, an invalid layout rejected and private names unavailable to applications.
2. **Lifetime and delivery.** Reuse the wide dense byte owner, ordinary cleanup edges and tagged indirect results. Immutable terminated ranges enter only synchronous readonly calls. Checkpoint 2 passed on inline and spilled owners, fields, by-value isolation, protected return cancellation and injected failed growth preserving old contents.
3. **Core operations.** Authored length, checked read, comparison, truth and append supply the logical semantics. Output loops over explicit byte lengths. The [grouped checks](../../../runtime_2/text_checks.py) include embedded zero, high bytes, PHP zero truth, byte 22/23 boundaries, aliases, RHS mutation, a failed second append into unpublished storage and failed acquisition in a protected scope.
4. **Packaging.** A consuming interface records the canonical-string service and the target ABI hash covering the text contract. The private module digest contributes to build identity. Source and installed consumers invoke the same export. A body edit relinks and matches clean executable bytes. Tests reject a missing or damaged provider, changed layout, changed argument mode and recursive dependency. The digest assumes trusted installation files.

## Integrated run


On dev002 the isolated LLVM runner at -O1 with --sanitize took 56.31 seconds. It made 115 build attempts including 11 expected rejections and checked 101 executions. Three additional publisher rejection cases run outside that count. There were 62 distinct sanitizer executable paths, some reused for injected failures. Clang instrumented the emitted IR with AddressSanitizer and leak detection. UBSan flags on pre-existing IR do not establish full source-level UBSan coverage.

The runner inspected 122 object/archive paths. Executables linked only libc.so.6. Observed external imports were malloc, free, memcmp, memcpy, memmove, memset, write, dprintf and _Exit alongside application and private provider symbols. No legacy runtime, reference renderer or C++ support files were staged. Unrelated local edits in the legacy bootstrap and shared lowering files were excluded from the staged installation.

With the provider source moved out of its installation path, an ordinary application appended "abcdefgh" 131,072 times to an empty local string and printed strlen of the result. All eight executions printed 1048576. Cold compile and link took 414 ms for two objects. Warm build took 223 ms, reused both objects and did not relink. LLVM text occupied 58,788 bytes and the executable 22,408 bytes. Median wall time for seven runs following one warm-up was 3.68 ms, range 3.20–3.96 ms, including process startup and output. These times exclude publishing the catalog and provider. This smoke measurement provides no comparison with production or std::string.

## Boundaries

The provider is one private LLVM unit. Role use does not yet prune individual functions. The compiler still knows the verified wide byte layout for literal projection and transfers. Target identity is coarse and changes to text may invalidate scalar build state. Keep general exception construction, formatting, parsing, writable byte indexing, managed container elements, generic descriptor forwarding and wider record transport outside this qualification. The production default is unchanged.
