# Goal T consolidation audit

Doc Status: planning

Reviewed `6c38bcc6a` after the [integrated measurements](results.md). This is a proposal for discussion. The [runtime boundary audit](../v0.2_release/runtime_language_audit.md) covers publication and application adapters separately.

## First priority — agree on the size of one slot

[Preparation](../../../compiler/types/vector.php#L33) estimates the inline owner's size to enforce the [2,048-byte limit](../../../compiler/04_analyze/prepare/generics.php#L728). A second walk estimates record fields. [Lowering](../../../compiler/05_backend/lowering/sequences.php#L70) derives physical size again using native and boxed layouts, padding, live guards and variant slots. The two walks disagree. Direct exceptions get a dedicated size in preparation. An exception inside a record and a direct or enclosed boxed value can fall back to eight bytes. The local publication reports 16 bytes for an exception and 24 for each boxed value.

Focused checkout probes used this PHP-flavor source with one substitution at a time.

```php
struct R { public mixed $x; }
struct E { public Exception $x; }
$b buffer<R,86>;
echo $b->capacity();
return 0;
```

With a general API module, compact buffers and unified generics, run `php compiler/tools/lowered_ir.php llvm MODULE_JSON OUT` and inspect the owner alloca. Repeat with `cpp` in a fresh directory. Sizes below describe the owner alone. These were local emission checks, with no executable or sanitizer claim.

| Element and extent | Observation | LLVM owner bytes |
|---|---|---:|
| mixed, 85 | Accepted | 2,048 |
| mixed, 86 | Both emitters accepted | 2,072 |
| dynamic, 86 | Both emitters accepted | 2,072 |
| R, 86 | Both emitters accepted | 2,072 |
| R, 86, 64-bit counters | LLVM accepted | 2,072 |
| Exception, 128 | Rejected in preparation | — |
| E, 128 | Both emitters accepted | 2,056 |
| string, 86 | Rejected in preparation | — |
| ?string, 127 | LLVM accepted | 1,024 |
| ?string, 128 | Rejected in preparation | — |

The first four oversized examples demonstrate a budget violation. The emitted storage is sized for the payload. This evidence does not establish a buffer overrun. In the other direction the general nullable estimate can reject storage conservatively. Confirm the exact counter and tag boundary before relaxing any rejection.

**Recommendation.** Derive size and alignment once from existing target facts, canonical physical capabilities and settled children. Use the same checked arithmetic for admission, bound generic arguments, enclosing records and lowering. Preserve deferred admission for unbound parameters. Include guard padding, overlapping variant positions and counter mode. Keep elapsed layout work bounded by canonical identity and configuration. Use backend offsets and size assertions to check the result. Avoid a dependency from preparation on the emitters. A first corrective pass can enforce sound upper bounds while retaining conservative rejections.

## Second priority — one meaning for each field

- [Element qualification](../../../compiler/04_analyze/prepare/element_provider.php) correctly separates generic value delivery, fixed scratch, range evidence and semantic Element. Preserve that distinction. Record qualification rechecks children and the current [field projection](../../../compiler/05_backend/lowering/declarations.php#L169) separately reconstructs lifetime evidence. Reuse an existing canonical child description when the facts are settled. Keep publication availability separate.
- A physical field and a case membership have different cardinalities. [C++](../../../compiler/05_backend/emit_cpp/unit.php#L368) needs unique fields for shell construction. [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php#L459) and C++ both need active entries. [Local copy](../../../compiler/05_backend/lowering/record_values.php#L203) reverses the case map each time and explicitly resets strings and shared fields. Those are the currently admitted managed payloads. Derive both views from one field list and reuse the existing field reset operation. Preserve the difference between replacing a live shell and acquiring an inactive slot.
- [Native record operations](../../../compiler/05_backend/native/buffer_record.hpp) use counter width 0 plus extent for a live flag, width 1 for a case tag, and 32/64 for buffers. Name and validate these modes in one place before encoding the existing ABI. Keep tag-first publication, reverse partial rollback and live moved-from shells through discard. Do not silently combine these modes if payload permissions expand.
- [Optional collections](../../../compiler/types/carrier.php#L486) already share one definition. Keep the six runtime bindings. Review legacy optional map delivery, result transports and the remaining native helper lists alongside the refreshed LLVM symbol inventory. Deleting concrete ABI spellings alone would not consolidate decisions.

## Measurement and stopping point

T measured +6.8% C++ and +11.5% LLVM execution time on one managed-record workload. Identical application IR in an earlier run narrows the search but cannot identify causation. Hold the caller, data, allocator and link flags constant and compare the ordinary record walk with and without the new state tests on plain records. Separately measure guarded, tagged and nested rows. Keep this experiment outside the correctness gate. Only consider a shared unconditional walk if it earns its cost without per-record specializations.

Proposed acceptance includes boundary probes at 127/128 and around the actual frame limit for both counter widths, nested and directly bound values, generic forwarding, incremental field changes, and unchanged source restrictions. Replay the two installed matrices, four sanitized client pairings, tracked rollback and adapter counts. Keep the existing native checkout collection gaps separate from the installed provider switch.
