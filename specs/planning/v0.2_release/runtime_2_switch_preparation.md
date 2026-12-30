# Runtime 2 switch preparation · six-hour run

Doc Status: planning

Proposed after [R2-15](runtime_2_r215_results.md) at `0e5033cc9`. The objective is an independently installable candidate with measured language coverage, an actionable list of blockers and a repeatable rehearsal. Production selection remains unchanged.

## Operating rules

- Use the existing [architecture checklist](../../authored_libraries.md#runtime-2-architecture-checklist), [physical services](../../native_abi.md#runtime-2-physical-services) and source contracts. Work from the isolated commit to keep concurrent edits out of tests and commits. Preserve the baseline for comparison.
- Allow fixes to existing preparation, lowering, LLVM rendering, authored algorithms, metadata wiring, packaging and diagnostics when existing contracts determine the outcome. Mine the reference implementation and tests. Never call it from the candidate or silently fall back.
- Keep the existing ABI, target layouts, failure tags, ownership policy, generic calling convention, supported source permissions and defaults. No C++, new external services, public intrinsics, parallel preparation or type-pair dispatch. Do not adopt a new representation to turn a rejection into a pass.
- If evidence requires a decision, save the smallest reproducer, owning contract, observed stage and proposed options. Continue with the next independent case. Revert only unverified changes from this run. Keep new regression tests grouped and generated output outside Git.
- Times are budgets from start, including investigation. Checkpoint each independently green group. Carry unused time to the next group. Reserve the final hour for verification and reporting. If a batch runs short, expand the highest-risk uncovered lifetime and cross-unit combinations first.

## Goals

| Window | Goal | Change and exit evidence |
|---|---|---|
| 0:00–0:35 | R2-16 · Baseline | Refresh the [instruction inventory](runtime_2_r20b_inventory.csv) against current lowering, LLVM 2 and target services. Derive a repeatable source matrix from existing application, library and capability fixtures. Record stable IDs, expected behavior, required services, first failing stage and reason. Separate source rejection, denied target service, implementation gap, wrong output, crash and untested. Freeze the denominator before fixes. |
| 0:35–1:25 | R2-17 · Ordinary expressions | Exercise already admitted integer widths, byte, bool, floating operations, checked casts, control flow, output and string operations across arguments, returns, fields and updates. Close missing renderings with existing operations and failure categories. Compare exact output, order and failure. Leave new parsing or formatting policy for review. |
| 1:25–2:30 | R2-18 · Managed values | Cover string, inline record and exact strong ownership across calls, fields, nested scopes and protected exits. Probe nullable, result, unique and weak boundaries separately. Fix only cases with established physical plans. Test partial construction, self-replacement, moved values, early exits and last release. No invention of a weak representation or new exception transport. |
| 2:30–3:35 | R2-19 · Collections and generics | Exercise mixed nesting of vectors, maps and records, fresh returns, aliases, writable traversal, lazy fallback, repeated descriptors and reordered one-to-three parameter calls. Investigate existing physical projection failures including buffer of string. Require descriptor and lifetime evidence before changing any negative oracle. Count owned bodies, visibility copies, ordinary helpers and concrete fallbacks separately. |
| 3:35–4:20 | R2-20 · Authored runtime | Compare available string and collection operations with ordinary reference clients. Port the most frequently blocking algorithms expressible over existing checked primitives and existing publication rules. Prioritize byte search, substring and split where their exact contracts and delivery are supported. Verify embedded zeros, empty values, bounds, aliasing and allocation failure. Defer missing publication or ABI mechanisms. |
| 4:20–5:00 | R2-21 · Switch rehearsal | Build a standalone installation using the existing staging flow. Run unchanged representative sources with explicit target selection, including a library and multi-module client. Check missing or damaged packages, same-size provider edits, failure recovery, no-op rebuilds, clean equivalence and absence of legacy linkage. Keep unsupported diagnostics distinct from source errors. |
| 5:00–6:00 | R2-22 · Qualification | Freeze candidate. Run integrated checks, matrix replay, dependency inspection, sanitizers and isolated performance controls on dev002. Compare identical cases to baseline. Report regressions, untested paths, decision queue and a go/no-go recommendation. If a fix cannot be reverified in time, keep the last verified candidate. |

## Evidence and decision

Use focused local WSL checks first. Run the initial full matrix on the preserved baseline and the candidate on dev002 only in the final window, using separate disposable installations under `/home/alex-ai/tmp/`. Run benchmarks sequentially. Use [stage and check instructions](../../../runtime_2/README.md), ASan with leak detection, acquisition failure injection, installed package checks, object import and executable dependency inspection. Linkage to a sanitizer runtime alone does not establish instrumentation. Compare cold and warm compilation, executable size, IR, allocations and representative execution times. Performance is evidence, not a reason to expand scope.

Count coverage against both the full inventory and the supported subset. Target-denied programs stay visible. A passed negative test cannot establish feature parity. Require no regressions on previously green cases, no silent fallback, no invalid IR or compiler crash in the tested set, no known lifetime failure, clean incremental equivalence and explicit disposition of every uncovered release requirement. A switch requires separate review even if all these gates pass.

Typed catches and general exception construction, installed generic exports, additional ownership layouts, sparse storage, boxed services, concurrency and external integrations are inventory items. Where the current target lacks a contract, report the gap. A reduced release surface requires an explicit decision.
