# C++ emitter retirement backlog

Doc Status: planning

At backend checkpoint `4a13fd9b8`, the dev002 replay compared current C++ and IR → C++ against the same executable fixture oracles. All 2,997 comparable cases matched, including all 114 from the previous seven batches. The same 273 cases lacked a comparison before and after the checkpoint. The inventory includes syntax flavors and successive project revisions. It measures observable behavior rather than generated C++ text identity.

## Next goal candidates

| Order | Work and evidence | First checkpoint and completion test | Owner |
| --- | --- | --- | --- |
| 1 | Recover 170 missing captures. Start with `vector_operations` (24), `yield` (24) and `yield_foreach` (18), covering 66 cases. | Trace one fixture from the source snapshot through any generated-code rewriting to the native observer. Associate each exported case with its actual inputs, entry and flavor. Re-run the existing oracle on both executables. | Fixture producers and replay harness |
| 2 | Disambiguate 100 captures. Different prepared sources can emit identical reference C++. The largest family is `string_equality` (12). | Use `bitwise/cpp_recovery_4` and the adjacent recovery revisions to verify explicit producer and revision identity. Preserve each revision as its own test even when the reference code matches byte for byte. | Fixture producers and replay harness |
| 3 | Restore the three instrumented `strings` cases (cpp/php/js). | Apply the existing native copy observer to both paths, preserving the original fixture expectations and binary output. Record an observer incompatibility separately from an execution mismatch. | Native test harness |
| 4 | Recover the async exporter that failed a reference generated-text assertion before it exported cases. This family is outside the 273. | Reproduce the first assertion independently with current C++. Determine whether it tests a required property or an obsolete spelling. Report newly exported case counts separately. | Async fixture and reference harness |
| 5 | Fix confirmed IR → C++ defects discovered by queues 1–4. There are currently zero confirmed failures in the 2,997 comparable fixtures. | Take one minimal source per cause, compare reference and candidate exit, allowed stdout bytes and stderr, and verify any lifetime or ordering observer. Keep the existing matches green on dev002. | Lowering or C++ emitter for failures on settled prepared input |
| 6 | Exercise the normal project path. The replay compiles emitted units independently of normal driver selection. | Use billing-small for cold build, no-op, five-file edit and restart. Include public layout and signature edits, remove/error/recover, last-good executable, precise rebuilt objects and links. Verify equivalence to a fresh build. | Driver, incremental build and test infrastructure. Assign observed emission or dependency defects to the backend |
| 7 | Complete retirement acceptance beyond the exporter matrix. The historical inventory classified 206 CTest registrations by exported family, 87 as IR-specific and 810 as outside the replay or unmapped. A registration can contain several checks. | Map relevant native ABI, module, selector, async, diagnostic and generated-layout observers to their real commands. Reuse earlier Category 11 evidence as a baseline. Run the default suite and applicable on-demand matrices on dev002. Compare native consumers, output organization, paired execution, peak memory and split compile timings before selecting a default. | Test infrastructure and integration, with individual backend defects assigned by cause |

The [case ledger](cpp_retirement_unexercised.tsv) names every exported exclusion by family, case and queue. Queues 1–3 partition those 273 rows. Queues 4–7 have separate denominators. A mismatch enters queue 5 once it has an executable reproducer. The first recommended goal is recovering the 66 vector and generator comparisons under queue 1. Its permanent implementation belongs in the test harness and requires widening the current backend-only code scope.

## Implementation and integration boundary

During a backend-only goal, use existing tests and temporary probes for evidence. Implement an established emission defect under `compiler/05_backend` when the required prepared facts already exist. Bring missing preparation facts, fixture provenance, runtime changes and driver integration back for separate agreement. Keep runtime performance questions, such as the cost of native scalar-carrier comparisons, as measurements until a representative benchmark shows a regression. The checked owner borrow remains a separate optimization debt.

The desktop checkout also contains earlier uncommitted harness, fixtures, driver, runtime-generator templates and documentation work. Inventory and verify those changes separately before using a clean checkout for retirement acceptance. The backend checkpoint covers its 30 backend files.
