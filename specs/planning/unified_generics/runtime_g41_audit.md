# G4.1 — runtime visibility and safe borrowing

Doc Status: planning

Audit at `4bcbfc32b`. [Responsibilities and G4.H](runtime_roadmap.md#runtime-implementation-responsibilities) · [G4.0 measurements](runtime_g40.md) · [Scan IR and assembly](runtime_g40_code.md) · [Production switch gates](collections_g4_audit.md).

## Finding

Start with stable call arguments and the existing string size and read operations. Treat these as separate experiments so that a change in storage traffic cannot obscure a change in optimizer visibility. Keep the original A–F workloads. Add equivalent variants for new algorithm choices. G4.1 does not require a hash migration, generic automatic borrowing, full managed library exports, a public byte view or a source inline keyword.

## 1. Capturing an earlier argument

The generated string_byte_slice binding already uses a const reference for the subject. [Runtime argument lowering](../../../compiler/05_backend/lowering/runtime_calls.php#L381) materializes an earlier borrowed string unless its slot has the borrowed_local exception. [String operands](../../../compiler/05_backend/lowering/strings.php#L478) can already use an existing place. Passing convention, stability while evaluating the remaining operands and safety during the call are independent facts.

Local PHS probes used the G4.0 emission driver with the G3 SDK interface fixture. Each function returned the expression below. Both emitted C++ and unoptimized LLVM showed an input copy in all four cases. The controls passed a const string reference and by-value integer parameters. The effect case used a writable string reference. This checked emission only. The SDK fixture cannot establish link or execution parity.

| Subject and later expressions | Proposed delivery | Reason |
|---|---|---|
| `string_byte_slice($s, 0, 1)` | Borrow | Literal bounds |
| `string_byte_slice($s, $i, $n)` | Borrow | Plain integer reads |
| `string_byte_slice($s, $i, $end - $i)` | Borrow when proven | Prepared integer calculation with no effects on the owner. Preserve any checked failure before invocation |
| `string_byte_slice($s, change($s), 1)` | Snapshot | Later call replaces the subject. The old value must survive |

The third case matters for the actual benchmark. A literal-only improvement misses the main loop. G4.0 made 129 input copies at 4,097 requested bytes each. Removing only these copies predicts 392 requests and 24,336 bytes instead of 521 and 552,849. Verify the difference with a dedicated input-copy observation. Remaining copies include field delivery and by-value checksum traversal.

Reuse [binding and invalidation](../../../compiler/04_analyze/prepare/prepare.php#L5368), [reference rules](../../native_abi.md) and the simple inert-read precedent in [private readers](../../../compiler/05_backend/lowering/private_readers.php#L44). Keep its restricted alternate signature out of this solution. Preparation should select a call-site capture plan in evaluation order before physical slot reordering. Require an identity conversion, stable live owner and a trusted synchronous reader whose contract excludes retention, re-entry and writes through another alias. Preserve the existing snapshot if the proof fails. A const reference does not prove any of these effects on its own. Never whitelist the function spelling or mark every first operand borrowed. Test named arguments, later throwing conversions, alias writes, callbacks and invalidation after edits. Preserve the snapshot semantics of string_byte_find_if even when a callback mutates the original.

## 2. Small helper bodies

[Provider roles](../../../runtime_next/string/provider.json) and [authored storage](../../../runtime_next/string/src/storage.phs#L70) already implement constant-time size and checked read. The [G4.0 experiment](../../../experiments/runtime_feasibility/visibility.sh) linked real implementations from a build tree. Its visibility result covers both helpers together. It does not isolate strlen or qualify a source-free installation.

| Existing route | Reuse | Gap |
|---|---|---|
| [Installed SDK](../../../compiler/host/sdk.php#L40) | Pinned manifest, target, layouts, archive, file hashes | Exact file list lacks optimized bodies. A payload must be optional, sealed with its generation and bound to the corresponding provider and toolchain |
| [Ownership visibility](../../../compiler/05_backend/emit_llvm/owners.php#L60) | Direct-use inventory, declaration fallback, available_externally definitions | Current index is compiler-owned. String storage is provider-owned. Include literal data, error paths, attributes and helper dependencies |
| [Threaded imports](../../../compiler/host/llvm_imports.php#L21) | Validated bitcode, per-unit selection and object keys | [Configuration](../../../compiler/host/build_records.php#L79) requires the threaded executor. [Unit inventory](../../../compiler/05_backend/emit_llvm/program.php#L25) lists ownership calls only. A single bundle digest can invalidate unrelated participants |
| [Ordinary string ABI](../../../compiler/05_backend/emit_llvm/cleanup.php#L190) | Linked callable symbols and current unwind rules | Size is declared with a group of string operations. A declaration does not prove a direct call. Track actual uses including byte projections |

Prefer provider-generated, selected LLVM definitions using the existing per-unit visibility mechanism for ordinary Clang and threaded builds. Qualify target layout, symbols, toolchain, dependencies and body digests during publication. Avoid a new Clang process per client unit, mandatory ThinLTO or hand-written copies of the string layout. Keep the ordinary symbol callable. Absence of optional optimization information uses the ABI. Reject a corrupt pinned publication. Measure size alone, read alone and both. Changed bodies must rebuild affected consumers, archive-only edits should relink, and unchanged builds should do neither. Verify C++ behavior through the ordinary ABI. Defer a second optimization delivery mechanism for C++.

## 3. Byte access and output

* [LLVM byte_span](../../../compiler/05_backend/emit_llvm/native_abi.php#L8) projects data and logical length at a synchronous use. Existing literal comparison consumes this projection. A loop requires a stronger guarantee across iterations. Start only with an immutable owner proven live and stable for the whole traversal, no pointer escape and a proven subrange. Keep checked access across possible mutation, callbacks, rebinding, suspension or uncertain aliasing. Preserve empty inputs, embedded zeros, unsigned byte order and the live terminator boundary.
* [Source byte operations](../../string_slice.md#explicit-byte-helpers) already include find, slice and slice equality. The experiment-only slice bridge throws on invalid ranges. The actual contract returns empty for negative bounds or a start past the end and truncates overruns. Qualify those semantics before timing a real SDK binding. Find has a distinct result-or-false contract and offset errors. Existing [membership emission](../../../compiler/05_backend/emit_llvm/packs.php) demonstrates memchr. Reuse that strategy for a proven single byte only if measurements justify it.
* [StringStorage push and append](../../../runtime_next/string/src/storage.phs#L34) and [the SDK client](../../../runtime_next/string/client.inc#L23) already implement a checked byte push and bulk append. The isolated public facade does not expose all those operations. Prefer a private runtime binding or existing supported byte construction, subject to review of any added permissions. Keep mutation and growth in the provider. No public raw pointer or new buffer instruction is justified yet.
* [Fresh append](goal_a_results.md) qualified independent words. Managed string transfer still requires a proof of alias safety, one successful activation and exactly one cleanup. Do not elide observable copies, grow before an aliased source is safe, or turn ordinary by-value foreach into a reference. Measure residual cost separately before widening this goal.

## Proposed stages and review gates

1. **Argument capture.** Add paired regressions and use existing operand storage for demonstrably safe synchronous calls in both backends. Count snapshots and requested bytes independently. Preserve observable effects, cleanup, and existing source permissions.
2. **Visibility.** Publish only qualified size and read dependencies. Compare ABI-only, size-only, read-only and both using ordinary LLVM compilation. Verify source-free installed consumers, upgrade and rollback, stale packages, direct versus unused calls and ordinary linked fallback. Checkpoint on build time, emitted IR volume and call removal.
3. **Byte processing.** Measure a scoped contiguous read and existing provider push and range operations. Compare unchanged and revised scan, split and CSV bodies. Review any new public surface, private authority or ABI requirements before implementation.
4. **Qualification.** Rerun G4.0 on dev002 with both native baselines, C++ reference and LLVM, unchanged corpora and separate variant labels. Measure allocations, input copies, IR, assembly, compile and execution time, incremental equivalence and size. Cover the inline boundary, arbitrary bytes, invalid bounds, partial construction, unwinding and sanitizers. Keep the hash workload unchanged as a control for G4.H.

The production switch still needs canonical managed signatures and module closure. Resolve those in G4A–D. G4.H should compare ordered providers with the same operation counts before selecting an implementation.
