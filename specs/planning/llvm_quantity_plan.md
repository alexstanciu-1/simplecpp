# LLVM quantity plan on dev002

Doc Status: planning

Date: 2026-12-05

## Decision

Keep the existing ABI and layout as the starting point for further typed lowering. Keep both prototypes opt-in. Most of the measured gain came from the body plan. Packing gave mixed results and needs a broader workload before adoption. This is a single-function proof. It leaves the frontend, language and C++ emitter alone.

## What changed

See [the plan](../../compiler/05_backend/llvm_try1/quantity_plan.php), [provider](../../compiler/05_backend/llvm_try1/records.php), [runtime](../../runtime/src/output/llvm_record.cpp) and [Clang/Rust synthesis](quantity_lowering_synthesis.md).

The plan recognizes prepared by-value inputs and a narrow sequence of guards, checked record snapshot, scalar update, checked writeback and return. Predicates, fields and return values come from the prepared body. Unsupported bodies use regular lowering. The plan lives only during emission. It emits branches directly in short-circuit order. Only already evaluated projections of the independent change argument are reused. Both inputs stay owned. The invoice pin on count remains. A successful checked read supplies the independent item directly. There is no second transfer into local storage. The original writeback copies the item. The call frame cleans up in reverse order on return or unwinding. Count and its pin can live until function exit here because the invoice itself remains owned and the plan admits no intervening user call or rebind.

Private mode stores exactly three integer fields in one typed 24-byte variant alternative within the existing record. It does not flatten the whole invoice, remove record allocation, or change how arguments cross files. The provider and same-source function can project offsets directly. Other units retain the existing checked field interface. A fourth field selects ordinary storage again. Compiler identity includes the experimental mode. Restart to change modes. All three modes use the same rebuilt runtime archive. The default uses ordinary emission.

## Execution

Elapsed milliseconds per executable invocation, including startup. Each cell is a median of 21 shuffled rounds after warmup. The focused cases use 200,000 calls, an 80-byte description and an existing request. Success writes back the same quantity each iteration. Separate correctness cases change it. Stage 4 constructs new requests.

| Workload | Baseline | Typed | Private |
|---|---:|---:|---:|
| Success | 79.04 | 62.53 | 63.47 |
| Success, second series | 77.58 | 59.70 | 63.12 |
| Stale expected quantity, second series | 65.90 | 53.53 | 57.38 |
| Negative index, second series | 35.35 | 29.53 | 28.37 |
| Stage 4, 30,000 booking cycles | 96.70 | 92.93 | 91.34 |
| Stage 4, unrelated supplier audit | 18.96 | 18.60 | 19.20 |
| Stage 4, startup | 1.48 | 1.49 | 1.49 |

Static calls inside the function body before and after Clang 18 optimization were 47, 13 and 11 respectively. Baseline has nine mark sites and eleven release sites. Both plans have zero of each. These are static sites across all paths. The common frame destructor and checked runtime calls remain. The two focused series produced byte-identical provider IR after tightening eligibility checks.

## Stage 4 builds

Three rotating rounds per mode, fresh application directories, warm OS caches, prebuilt runtime, resident LLVM worker pool capped at eight, -O2. End-to-end includes process startup on cold and restart. Separately reported phase medians and driver overhead need not sum to the total. Milliseconds.

| Edit | Mode | Frontend | Prepare | Emit | LLVM objects | Link | Total |
|---|---|---:|---:|---:|---:|---:|---:|
| cold | baseline | 6971.4 | 1753.3 | 706.9 | 1896.2 | 228.5 | 12068.5 |
| cold | typed | 7264.6 | 1798.1 | 728.0 | 1934.8 | 230.1 | 12484.9 |
| cold | private | 6971.2 | 1775.1 | 710.8 | 1869.4 | 232.3 | 12110.8 |
| body | baseline | 47.5 | 196.0 | 2.1 | 8.0 | 237.5 | 622.4 |
| body | typed | 50.9 | 193.3 | 2.1 | 6.4 | 233.1 | 623.3 |
| body | private | 48.6 | 185.7 | 2.1 | 5.9 | 221.3 | 603.1 |
| layout | baseline | 29.7 | 197.7 | 2.3 | 7.8 | 223.1 | 592.5 |
| layout | typed | 29.6 | 196.1 | 2.2 | 6.2 | 218.4 | 574.4 |
| layout | private | 27.6 | 183.8 | 2.2 | 6.1 | 222.7 | 579.9 |
| restart | baseline | 293.5 | 25.1 | 0.6 | 26.1 | 224.0 | 961.4 |
| restart | typed | 286.4 | 28.3 | 0.6 | 17.2 | 223.9 | 947.5 |
| restart | private | 285.9 | 24.4 | 0.5 | 23.5 | 228.4 | 969.3 |
| noop | baseline | 58.7 | 0.0 | 0.0 | 0.0 | 0.0 | 163.5 |
| noop | typed | 49.0 | 0.0 | 0.0 | 0.0 | 0.0 | 135.8 |
| noop | private | 49.2 | 0.0 | 0.0 | 0.0 | 0.0 | 140.8 |

Cold observations ranged from 11.8 to 29.0 s. The slow typed run spent 17.8 s in frontend work alone. No reliable end-to-end compile speedup. The separate verification round recorded 988 native objects at peak concurrency eight. Changing the success result to 2, reverting it, adding a leading revision field, restoring it and restarting with the body edit each compiled invoice_write alone and linked once. No-op compiled nothing and skipped linking. Resident edits prepared three bodies, restarted body edits one. The small tests additionally verify across restarts a three-field reorder, changed default, copy independence, a thrown bounds error, unsupported-body fallback, mode switches and byte-identical restoration of cold IR.

Peak RSS in MiB, in baseline / typed / private order, was 319.7 / 321.7 / 319.5 for PHP and 63.0 / 61.5 / 61.8 for the largest individual LLVM worker. These are process high-water marks across sessions, excluding the driver and linker, without summing workers. One separate booking run per mode peaked at 4.00 / 4.00 / 4.25 MiB. The first focused series captured only PHP. The repeat also captured workers.

## The real booking caller

The C++ comparison reused the previous dev002 Stage 4 binary and generated sources. The application source trees compared equal. Re-emitted the entry unit with Clang 18, libc++, C++23 and -O2. Optimized direct IR with the same Clang optimizer for inspection. The three direct caller inputs were byte-identical. In 21 additional shuffled rounds the booking medians were 95.46 / 92.14 / 92.68 ms versus 13.10 ms through C++. Supplier audit was 19.05 / 19.11 / 18.74 versus 2.17 ms. The private layout's small booking advantage did not repeat.

In clang.loop.ll.gz, lines 241–242 carry the counter and sum in SSA. Lines 450–470 increment the invoice reference count, store 0, 1 and 2 into the stack request and invoke the provider with a byval argument. Normal and exceptional cleanup edges remain. In direct.loop.ll.gz, lines 258–275 copy and stage the request and materialize the i64 return in a frame slot before immediately loading it. Lines 317–325 increment the counter in frame storage. The loop's strongly connected blocks contain 86 direct non-intrinsic call sites, including 19 marks, 21 releases and 11 integer materializations. Clang has 29 sites across multiple branches, including conditional cleanup. Counts exclude callees and unwind-only blocks. They cannot attribute the entire performance gap to the caller.

Next experiment: keep scalar call results and non-address-taken loop locals in SSA across statements. Preserve owner cleanup and the existing call ABI. Measure separately before introducing stack record arguments that would embed layout in callers.

## Reproduction

Run from the configured dev002 checkout with the LLVM worker and runtime built. Choose fresh output paths. Supply the generated Stage 4 C++ execution fixture directory for the last command.

```sh
q=tests/on_demand/llvm_quantity_plan
python3 -B "$q/checks.py"
python3 -B "$q/run.py" /tmp/invoice-small 3 small
python3 -B "$q/run.py" /tmp/invoice-full 3 full
SCPP_VERIFY_BUILDS_ONLY=1 python3 -B "$q/run.py" /tmp/invoice-check 1 full
python3 -B "$q/loop.py" /tmp/invoice-check "$CPP_EXECUTION_BUILD"
```

[Evidence](../../tests/on_demand/llvm_quantity_plan/evidence/) includes focused before/after IR, optimized caller IR, call inventories, phase reports and elapsed samples. SCPP_LLVM_QUANTITY_PLAN accepts baseline, typed or private. The lean dev002 default preset passed 1,200 of 1,209 tests. The nine failing names match the [previous baseline](llvm_emission_coverage.md). All focused checks passed.
