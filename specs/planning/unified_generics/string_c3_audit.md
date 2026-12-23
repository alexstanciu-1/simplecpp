# C3 — String copies, optimizer visibility and physical transfer

Doc Status: planning

Baseline `7d57174ef`. [C2 measurements](string_c2_results.md) are the dev002 timing reference. The following observations are local compilation and link probes on disposable files. No compiler, provider, source contract or production setting was changed. Do not equate static call sites with executed operations or extrapolate timings from optimized IR.

## C3.1 — Establish transfer correctness before optimizing

The [consumer](../../../runtime_next/string/tests/consumer/use.phs) did not exercise a string returned from a call. Three additional PHS functions tested local/local spaceship, local/literal equality and this order-sensitive comparison.

```php
function change(string &$x):string { $x="after"; return "before"; }
export function effect(int $i):int {
    $a string = "before";
    if ($a === change($a)) {return 1;}
    return 0;
}
```

With a C++ provider the C++ consumer returned 1 for each probe ("before" orders after "after"). LLVM emitted the expected left snapshot and call but failed to link this module. The [isolated LLVM facade](../../../runtime_next/string/llvm_client.cpp) lacks scpp_string_move and scpp_string_move_construct. Their production meanings are distinct in [native cleanup](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp#L81). The [candidate bridge](../../../runtime_next/string/bridge.inc) already implements both, through sdk_text_replace for a live destination and sdk_text_move for fresh storage. The C++ facade obtains these through ordinary special members.

Inventory emitted references against the isolated archive before adding helpers. Include fresh and live copy, move, empty, literal assignment, returns, self-assignment, failure before commit and cleanup after partial acquisition. Verify exactly-once destruction and moved-from state. Check scpp_string_replace and scpp_string_assign_bytes when demanded. Reuse the same lifetime operations. Never link the old provider just to satisfy a missing symbol. Add a permanent link and execution gate for all four pairs, including the effectful comparison above.

## C3.2 — Let the comparison reuse a stable operand

[Preparation](../../../compiler/03_parse/structures/expressions.php#L293) already selects byte comparison and operand conversions. [Conditions](../../../compiler/05_backend/lowering/selection.php#L333) and [spaceship](../../../compiler/05_backend/lowering/expressions.php#L174) converge on [compare_strings](../../../compiler/05_backend/lowering/strings.php#L427). It always materializes the left, while the right can use string_operand. The separate constant label path materializes label bytes. Do not silently include switch or match in a binary-only claim.

In the C2 probe, two literal constructions, the user-visible copy, append growth and two left comparison copies account for six allocations. Both left comparisons have a stable operand across their right side. Removing those two copies predicts four allocations. Keeping a literal in read-only byte form during comparison could remove one more. Neither projection is a measured result. The program writes to the original after copying and later observes the copy. Preserve the independence of that copy.

Use the [evaluation contract](../../expression_evaluation.md#eager-binary-operations). Preparation should establish whether the converted left storage stays valid and unchanged until comparison. Start with identity-converted plain locals and an inert RHS (direct local read or literal with safe conversion). Reuse string_operand and existing materialization. A borrowable expression alone is insufficient. A right call, aliased writable argument, changed field owner, invalidated view, unknown effects or observable conversion keeps the snapshot unless proven safe. Preserve both evaluation and failure order. Do not generalize the compound RHS shortcut to arbitrary operations. Existing reference invalidation and scoped view checks help but are not a complete effect analysis.

Test both orders, same local, empty, embedded zeros, long common prefixes, unsigned high bytes, all equality and ordering forms, short-circuit branches, spaceship, alias mutation and exceptional exit. Measure physical copies separately from allocations. Defer literal span comparison if it needs a new intrinsic or a policy for observable construction failure.

## C3.3 — Expose small operations to the optimizer

Observed at -O2 with the C2 provider and consumer emitted separately. C++ client wrappers fold into calls to sdk_text_* functions. LLVM still calls scpp_string_* wrappers. In [append](../../../runtime_next/string/facade.inc) a full append queries size before requesting the range. LLVM hides that query inside its wrapper. The provider then reads the source count for range validation. For an LLVM provider the native SDK shim also forwards to a qualified PHS function. Several of these calls are tail calls, so simple wrapper counts overstate runtime cost.

The C++ provider folds size into a count load and saturating subtraction. The separately optimized LLVM [comparison loop](../../../runtime_next/string/src/storage.phs#L79) retains two static calls to the numeric spaceship adapter, one in the per-byte loop and one for the lengths. Inspect the ordinary integer comparison lowering and reuse its signed comparison result or equivalent normalized sign. Do not special-case string bytes or subtract arbitrary signed integers. Compare long equal prefixes and unequal first bytes separately.

Local visibility diagnostic with clang -O2 -S -emit-llvm, llvm-link-18 and opt-18 -passes='default<O2>'. Link the emitted LLVM client, C++ facade adapter, LLVM provider shim, authored LLVM storage and generated numeric adapter as IR. The compact support calls remain external. Count named calls and invokes in the exported consumer, including cleanup edges.

| Diagnostic | scpp_string_* sites in consumer | Numeric adapter calls in module |
|---|---:|---:|
| Combined IR, default opt pipeline | 20 | 2 |
| Same input with matching x86-64 CPU selected in opt | 0 | 0 |

Inline remarks identified conflicting attributes despite matching triple and data layout. Matching target-cpu or the tested target-features on the PHS definitions also removed these sites in disposable IR. Actual work, allocation helpers, drops and the larger authored append still remain. This is a visibility ceiling, not a proposed global flag, a production executor diagnosis or a measured speedup. [The executor](../../../compiler/06_native/llvm/batch.cpp#L85) already sets a target machine. Verify actual import behavior on both ordinary Clang and that executor before changing target handling. Never remove compatibility checks or assume features beyond the consumer target.

Reuse [qualified helper selection](../../../compiler/host/llvm_imports.php) and the [budgeted visibility policy](../../../compiler/04_analyze/prepare/shared_generics.php#L179) as precedents. Neither currently imports arbitrary private SDK functions. Evaluate a tiny, statically bound set first, with archive-only fallback, body fingerprints, transitive dependency closure and selective invalidation. Retain one linkable definition per operation. Compare normal builds, selected visibility and full visibility as a control. No forced inlining or default change.

## C3.4 — Isolate physical transfer costs

Both optimized consumer IRs retained five logical string slots of 24 bytes each. Local x86-64 assembly reserved 96 bytes in the C++ function prologue and 120 bytes in LLVM, excluding register saves. C++ emitted zero stores for wrapper padding. Stack coloring and ABI spills mean slot count times stride is not measured stack usage. [The facade](../../../runtime_next/string/facade.inc) holds a 16-byte object inline plus eight reserved bytes. Ordinary address passing through this envelope does not itself allocate or serialize a second string. [Native byte construction](../../../runtime_next/string/bridge.inc) currently fills a temporary record and moves its header into the destination. Check optimized stores and rollback before replacing that path.

After the copy and visibility experiments, measure remaining slot traffic, avoid unnecessary initialization of padding where safely possible, and consider a whole-append entry only if duplicate observations survive. Preserve the 24-byte consumer ABI during C3. A real 16-byte consumer requires coordinated registry, header, archive, field, generic descriptor and cache changes. It also competes with the separate inline-storage design. No type punning or decision on either layout here.

## Review gates

Keep each change measurable against C2. Run the four backend pairs, sanitizer and allocation-failure cases, clean versus recovered generations, stale package rejection and production regressions. Record successful-path calls separately from unwind sites, copies, allocations, frame sizes, IR volume, compile/link time, executable sizes and timing distributions. Include 8/22/23/128 bytes, 4000/4096/4200 and variable comparison prefixes. Keep the 4096 anomaly separate. No migration of production string, automatic general borrowing, new public ABI or inline storage in this proposal.
