# R2-7 proposal · Authored vector methods in Runtime 2

Doc Status: planning

Based on [R2-6](runtime_2_r26_results.md) in the working tree. This audit proposes the next milestone. No production switch or source permission change.

## Focused local evidence

The probes copied [the existing vector](../../../runtime_next/src/collections/vector.phs) into a disposable staged compiler and removed the module export for application-local use. The full declaration stopped at the private repeated construction call, even when only size was called. To isolate the other methods, each probe retained the private buffer field and one original method, omitting the interfaces. A second fixture retained the interfaces and seven methods including append and checked access.

| Methods | First observed boundary |
|---|---|
| size, capacity, append, clear | Ran. The combined fixture printed 110 for size, capacity and size after clear. |
| has | Fixed integer input. A disposable implementation of the existing word load returned false for index zero on an empty vector. |
| reserve, at, replace, compact | Fixed integer input, then unsupported lowered throw in the disposable probe. |
| remove | Fixed integer input, then unsupported erase. |
| resize | Private construct_repeated permission. Later operations remain to be verified. |

An applied string record survived copying and clearing the original with size one on the copy. This verifies the count only. Direct buffer probes independently confirmed missing compact and erase. Indexed append plus read and read-only foreach both reached the fixed input gap. Their remaining paths are unverified. No source changes from the disposable diagnostic probe were retained.

## Reuse and proposed stages

1. **Fixed arguments and results.** Consume the existing lowered word and flag operations with exact widths, keeping normalized integer transport separate from physical element slots. Test integer arguments alongside byte, boolean, integer, floating-point and string payloads. Checkpoint after all fixed inputs and results pass in shared methods.
2. **Dense storage.** Implement erase, compact and repeated construction using the [existing buffer contract](../../buffer_storage.md), current views, allocation, relocation and reverse retirement. Erase retires the removed value once. Compact preserves the original owner on allocation failure. Repeated construction keeps the prefix private until successful completion. Test overlap, inline restoration, empty ranges and injected failures. Checkpoint after static and projected parity.
3. **Trusted source and failures.** Reuse the host's [per-source authorization](../../../compiler/01_prepare_inputs/modules.php#L153) and the [private provider precedent](../../../runtime_2/publish_text.php). Only the compiler-selected runtime source receives private buffer operations. Map approved literal failures through the existing tagged error mechanism with exact diagnostics. Keep application throws and installed open generic exports outside this scope. Check trust isolation and incremental invalidation.
4. **Authored vector.** Bring over all eleven methods with their existing List and mutation contracts. Share the prepared bodies in the consuming compilation. Exercise nonempty reads, copies, aliasing during growth, removal order, failure recovery and last-use removal. Inspect owned bodies, visible copies, concrete fallbacks and helper counts. Run the staged sanitizer and dependency suite plus matched performance on dev002 at the end.

## Decisions for review

Prefer a private source dependency for this milestone. Keep the public vector spelling, standard collection wiring, full traversal and writable storage as a separate milestone. A closed provider such as string can publish a fixed artifact. An open vector needs its generic declaration and projected methods during preparation. Avoid cloning the string publication process or introducing a general generic archive ABI to get the first vector running. Avoid recognizing method names in the emitter. The next step should prove that ordinary preparation and physical operations suffice.
