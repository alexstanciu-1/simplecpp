# Stage 1 LLVM backlog — a 50 KB quote CLI

Doc Status: planning

## Stage 1 goal

> Build a 50,000-byte Simple C++ hotel quote CLI on the LLVM backend and prove how little the resident compiler rebuilds after a source edit. Use free functions, variables and typed constants across files. Exercise control flow, checked arithmetic, ownership, vectors and typed hashes in reachable application code. Deliver the executable sample, repeatable checks, and a revision-by-revision account of the assets reused and rebuilt.

Count decimal bytes of manifest-selected application source, including comments. Report the actual size when the last meaningful increment takes the sample across 50,000 bytes. Keep one LLVM module and object per source unit. The first fixture uses CLI argument count, echo and exit status. The expanded sample reads named plans and request files, uses property-only structs and classes across units, and publishes completed batches through the filesystem runtime. Stages 2 through 5 are separate sample projects at 200 KB, 800 KB, 3.2 MB and 12.8 MB. Their implementation starts under later goals. [Staircase and lowering plan](incremental_llvm_lowering.md#five-sample-projects)

## Work order

| ID | Depends on | Work and acceptance |
| --- | --- | --- |
| S01 | — | Inventory the actual source spelling, prepared fact, lowering owner and runtime entry (where needed) for each operation below. Label existing support with a runnable probe and identify missing support by layer. Capture the working cross-file scalar and owned-string baseline, including exact embedded-NUL bytes. |
| S02 | S01 | Resolve the two feasibility questions below with small source fixtures. Settle the payload, ownership operations and exact hash key types before designing the catalog around them. Record the approved source contracts and any implementation gaps for S06 and S07. |
| S03 | S01 | Build the first runnable slice with main, providers A/B/C and a tariff function. Include a call from main through a provider into the tariff unit. Use integer cents, checked addition/subtraction, integer comparisons, a typed cross-file constant and a separate shared function whose body can change independently. Check both CLI modes against the byte oracle below. |
| S04 | S03 | Lower braced if/elseif/else, short-circuit AND/OR and early return. Take every branch in the small fixture. Use a visible right-hand-side effect to check both evaluated and skipped cases. Check arithmetic boundaries against the existing arithmetic contract. |
| S05 | S04 | Lower while, continue and break. Cover zero iterations, normal back-edge, skipped offer and early exit. Exercise owned locals across each scope exit, including a return inside the loop. Verify cleanup on each path using the runtime's lifetime checks or a focused instrumented fixture. |
| S06 | S02, S05 | Use a vector for ordered offer IDs. Append, count, read by index and update an entry. Use hashes for lookup, covering insert, replace, presence, checked read and remove for string, uint32 and int64 keys. Exercise a uint32 above signed 32-bit maximum and a negative int64. Distinguish a missing key from a present zero. For vector and hash, check that a by-value edit preserves the caller's value and a mutable-reference edit changes it. |
| S07 | S02, S05 | Use the selected payload in quote processing. Transfer a unique owner across a free-function boundary and check the specified moved-from behavior and copy restrictions. Copy a shared owner, observe it weakly, lock while an alias lives, then release the final strong owner and check expiration. Include cleanup on early exit. Verify observable results and release counts with focused probes. |
| S08 | S06, S07 | Integrate the features into the small CLI. Compare exact stdout bytes and exit status with the hand-calculated oracle and the current C++ backend. Keep the small fixture runnable so later discrepancies can be isolated cheaply. |
| S09 | S08 | Grow the sample in compiling increments with distinct providers, tariff rules, quote selection and reporting. Run a focused edit after each increment. Deliver the manifest, source byte and comment counts, unit count, dependency edges and their fan-out. Check reachability from main and retain an independent provider family as an unaffected control. Comments explain the rules. Reach the target with application logic, without padding. |
| S10 | S09 | Run the resident edit matrix below on dev002. Deliver a repeatable driver and actual per-revision evidence. Compare the final repaired build to fresh LLVM and C++ runs. Record cold and warm timings separately. |

S02 and S03 can proceed independently after inventory. Each lowering increment goes through normal source preparation, LLVM verification, object emission, linking and execution. Keep semantic admission in preparation and place runtime calls behind the published runtime interface. Use focused local checks while advancing the backlog. Reserve full matrices and sustained timing runs for dev002.

### Implementation evidence

The [sample and measured rebuilds](../../samples/llvm-hotel-quotes-50k/README.md) track S01–S10. The selected ownership payload is a primitive integer with checked get/set operations. The default publication includes the int64-valued hash with uint32 keys.

### Two decisions to make early

- **Ownership payload.** Identify a runtime-owned concrete payload constructible and observable from class-free application source. Check whether source preparation and each backend admit shared, unique and weak operations for it. Native publication alone establishes only the runtime half. If a new source contract is needed, present the smallest viable contract and its observable transfer/lifetime behavior for a decision. [Concrete ownership](../ownership_slice.md)
- **Unsigned hash keys.** Verify the declared uint32 key identity through source admission, metadata, runtime operations and both emitters. If the contract needs extending, settle that extension explicitly and carry the unsigned key type throughout. The three requested types constrain keys only. Values can be ordinary integer cents or another supported application value. [Array semantics](../array_semantics.md) · [Hash operations](../hash_slice.md)

## Small executable oracle

Emit one ASCII line per provider in vector order, with LF after every line. With no user argument the exact output is `A 12000\nB 9000\nC 8000\n`. With one argument it is `A 11500\nB 8500\nC 8000\n`. Both exit zero. The notation `\n` means byte 0A. A and B apply the same 500-cent discount. C has an independent price path. Changing the shared function to give a 600-cent discount yields `A 11400\nB 8400\nC 8000\n` in discounted mode. Keep a separate named constant referenced directly by A and B so a constant value edit probes a different dependency from a function body edit.

## Resident edit matrix

Keep the same compiler PID throughout. For each edit, name the changed source and expected consumers before running it. Record the observed and runnable revisions, diagnostics, prepared and reused body IDs, rendered and byte-changed IR unit IDs, compiled object IDs, link count, stdout bytes and exit status. Distinguish a unit revisited by preparation from an object that was actually rebuilt.

| Revision | Expected evidence |
| --- | --- |
| Cold, then unchanged | Initial assets cover the manifest. The second request reuses the executable with zero renders, object compilations or links. |
| Whitespace-only edit | Source observation advances. Identify any frontend work. Identical lowered content reuses objects and executable. |
| Independent provider C body | Only C's object changes, followed by one link. Only C's expected price changes. |
| Shared tariff body | A and B return new prices through the same call contract. Only the tariff object recompiles, followed by one link. |
| Typed constant value | Revisit consumers of the changed value. Derive expected module changes from where the value is materialized. Compare exact expected and observed object sets. C stays reusable. |
| Incompatible shared signature | Add a required parameter and leave the two callers untouched. Identify both affected calls and the missing argument. Verify the last successful executable's identity and bytes, and associate the diagnostic with the failed revision. |
| Repair the callers | Update A and B, recover in the same process, and account for each compile and link since the last successful publication. C stays reusable. Compare per-unit IR and executable behavior with a clean LLVM build, and observable results with C++. |

Replay a representative body edit through the observing host with an atomic save and a rescan, and check the runnable revision. Record and investigate unexpected work before claiming the incremental gate. Stage 1 is complete when S01–S10 have their evidence, including the dev002 matrix and the two resolved feasibility questions. [Resident acceptance strategy](incremental_llvm_lowering.md#first-acceptance-run)
