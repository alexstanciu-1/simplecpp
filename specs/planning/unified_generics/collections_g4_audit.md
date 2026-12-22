# G4 — native collection boundaries and production readiness

Doc Status: planning

Audit at `9877e9743`. [Roadmap](runtime_roadmap.md) · [G3 results](collections_g3_results.md) · [Standard binding contract](../../authored_libraries.md#standard-collection-binding-in-a-collections-sdk)

## Switch criterion

Every source-visible occurrence of a standard collection must resolve to the same applied provider identity for its ordered type arguments in a compilation. This includes inferred returns, callbacks, fields, nested carriers and compiler-created packs. Native code may use private containers behind a checked boundary. A successful build alone cannot prove this invariant. An inferred native value can continue through native operations without ever meeting its declared counterpart.

## Paired local probes

Seventeen independent general-API PHS bodies ran with the ordinary loader and the pinned compact SDK model, through preparation, lowering and both emitters. All 17 passed the ordinary route. Eight passed the SDK route and nine failed during preparation. The model uses real interfaces and placeholder archives. These observations exclude native compilation, linking and execution. They supplement the integrated G3 runs on dev002.

| Probe | SDK result |
|---|---|
| CLI arguments and count, typed string list and implode | Both emitted |
| Inferred explode followed by count, index or append | All three emitted. The generated return still names the native vector |
| Weak vector, shared class identity key, vector_filled | All three emitted |
| Typed destination or typed function return from explode, typed destination from str_getcsv | Three same-spelling conversion errors |
| implode over explode, http_build_query over hash<int,string> | Two argument mismatches |
| ?vector<int> and ?hash<int,string> initialized from literals | Two inactive storage denials |
| int variadic pack, Iterator<int> yielding from a vector loop | Unsupported pack and synchronous traversal restriction |

Minimal independent reproducers include the following.

```php
$a vector<string> = explode(",", "a,b");
echo implode(",", explode(",", "a,b"));
$h hash<int,string> = ["k" => 2]; echo http_build_query($h);
$v ?vector<int> = [2];
function count_args(int ...$a): int { return count($a); }
function items(vector<int> $a): Iterator<int> { foreach ($a as $i) { yield $i; } }
```

## Boundary census

The locally generated registry's runtime_functions section contained 463 direct runtime_function constructions. A scan of literal parameter lists and return definitions matched 462. The remaining nested callback signature was string_byte_find_if. Select definitions containing a vector or hash type token, including wrapped names, and deduplicate by function name, parameter definitions, return definition and native symbol. Group by header directory.

| Header group | Distinct rows | Parameter mentions collection | Return mentions collection |
|---|---:|---:|---:|
| CLI | 1 | 0 | 1 |
| PHP | 15 | 12 | 3 |
| C++ and JS | 4 | 2 | 2 |
| Filesystem | 1 | 0 | 1 |
| Process | 3 | 3 | 0 |
| Regex | 53 | 45 | 17 |
| Total | 77 | 62 | 24 |

There are 66 distinct symbol spellings. Nine rows occur in both directional columns. Parameter mentions include writable outputs. These are inventory counts for this generated checkout, including the four already bound names. They do not measure outstanding implementations or active calls in any single profile. Regenerate per supported profile and enumerate actual bindings, modes, defaults, overload selectors and effects before deletion. Count inferred factories, delegated methods, regex mode selection, callbacks and structural codecs separately. Generated runtime fields include function_fragment.parameters and fcgi_request.header_names and header_values. Check the owning object's actual read, replacement and lifetime contract before choosing a projection.

## Reuse and remaining work

* [Selection](../../../compiler/host/program.php#L41), [binding](../../../compiler/01_prepare_inputs/manifest.php#L91) and [publication](../../../runtime_next/string/package.php#L87) already pin one provider and select compact storage. Keep bootstrap free of self-import. [Library closure](../../../compiler/host/library.php#L21) rejects additional native modules. The [SDK file list](../../../compiler/host/sdk.php#L40) is a small runtime subset. Adding header names alone cannot supply matching implementations, dependencies, layout facts or link inputs. Verify applications unrelated to collections too.
* [Collection_IO](../../../compiler/04_analyze/prepare/collection_io.php) validates four source bindings against two physical signatures. It hardcodes the native string vector and overload placement. Reuse [borrowed input and staged output](../../../runtime_next/string/collection_io.cpp), prepared calls and provider projections. Bind source types recursively in the selected compilation before overload matching. Keep generated singleton definitions immutable. For each native operation retain its separate physical recipe. Check exact type arguments even when multiple applications share a PHP class.
* [Runtime calls](../../../compiler/05_backend/lowering/runtime_calls.php#L128), [boxed export](../../../compiler/05_backend/lowering/boxed.php#L707) and [callback construction](../../../compiler/types/runtime.php#L401) still consume native types. Cover split, CSV, query building, process arguments, directory scans, JSON field codecs and regex captures. A read-only native call may borrow a live prefix or logical entries for its duration. Results need checked construction and rollback. For writable outputs preserve specified error-state mutations, aliasing and callback re-entry. Never derive map order from sparse bucket offsets or assume every output commits on success only.
* [Carrier storage](../../../compiler/types/struct.php#L654) requires independent inactive storage evidence. Verify compact fields can be inactive and destroyed only when live before deriving it. Cover empty versus absent, reset, exception cleanup and result payloads. [Variadics](../../../compiler/types/resolution.php#L12) still compare against a native factory. Reuse provider construction, ownership and unpacking with the existing source restrictions.
* [Traversal](../../../compiler/04_analyze/prepare/prepare.php#L1244) rejects generator and async contexts. Reuse bounded traversal and existing frame ownership. Preserve denials for unsafe borrows. [Worker segments](../../../compiler/05_backend/lowering/parallel.php#L62) select native physical kinds. Qualify range grants, partitioning and join before claiming parity. Replay weak-owner operations, specialized keys and optional handle eligibility against previously valid programs. Distinguish missing SDK modules from rejected Element evidence.
* Keep private native scratch, boxed storage, descriptor and buffer support while reachable. Remove old source-facing factories and algorithms only after checking generated, handwritten and package consumers. A header named vectors.hpp alone proves no source dependency.

## Proposed order

1. **G4A — source identity and native calls.** Build a paired parity inventory. Generalize the existing binding step and prove it with split, CSV and join across flavors. Assert identity on inferred expressions and verify unsupported boundaries fail explicitly. Require a working link and execution on all four producer/client pairs.
2. **G4B — compiler-created values and lifetimes.** Restore nullable and result storage, packs and unpacking, permitted suspension and worker paths. Recheck previously published combinations and mutation through aliases. Keep source permissions unchanged.
3. **G4C — runtime closure and modules.** Qualify the SDK dependency graph and matching string, exception and collection ABIs. Start with one optional module round trip. Migrate remaining direct signatures, embedded fields, codecs, boxed conversions, callbacks and writable outputs. Keep regex as a separate checkpoint. Track unrelated missing SDK functionality independently.
4. **G4D — distribution gate.** Compare clean and incremental builds across source and installed packages, invalidation and recovery, expected denials, runtime outputs, failures and sanitizers. Require zero native standard identities in application-visible graphs and zero concrete provider bodies in the shared workload. Compare the default suite against a fresh baseline. Switch the distribution atomically and retire unreachable recipes. Retain the baseline commit for comparison.

Decide whether optional modules must all pass before changing the distribution. Recommendation is yes. A separately qualified core SDK is useful for early testing. No per-type fallback and no optimization work are required for that milestone.
