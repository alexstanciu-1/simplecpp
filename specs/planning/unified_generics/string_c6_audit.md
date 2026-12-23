# C6 — Literal append and concatenation

Doc Status: planning

Discussion before implementation. Baseline `8d4381b48`. [C5](string_c5_results.md) permits static bytes for comparisons and length. Extending that permission to these consumers needs a [string contract](../../string_slice.md) update first.

## Local probe

A disposable PHS library used `"ab\0c"` as L and `"de"` as R. Functions take string parameters, with writable references for mutation. Both emitters produced the counts below. Clang -O2 without LTO retained all 10 counted constructors, 2 copies and 10 owner appends on each backend. LLVM also passed opt-18 verification. These are static call sites, not allocation counts.

| Expression | Literal constructors | Copies | Owner appends | Opportunity |
|---|---:|---:|---:|---|
| s .= L | 1 | 0 | 1 | Append static bytes |
| s .= "" | 1 | 0 | 1 | Keep destination effects and checks |
| return s . L | 1 | 1 | 1 | Build one fresh result |
| return L . s | 1 | 0 | 1 | Initial literal already owns the result, avoid subsequent growth when safe |
| return L . R | 2 | 0 | 1 | One checked construction |
| return s . L . R | 2 | 1 | 2 | Preserve grouping, optimize eligible inner pair and outer suffix |
| s .= s | 0 | 0 | 1 | Keep alias-aware path |
| return "abc$s!" | 2 | 0 | 2 | First literal initializes, final literal can append directly |

A separate field and nullable probe emitted on both backends. The inline field snapshots its value and moves it back. [simple_compound_rhs](../../../compiler/03_parse/structures/common.php#L565) omits string literals while [locals](../../../compiler/05_backend/lowering/strings.php#L580) special-case them. The nullable reference checks and copies the payload, constructs the suffix and publishes the completed value. Keep those access and publication rules separate from suffix selection. The compact SDK does not implement every production carrier.

## Existing mechanisms and gaps

- [Prepared binary facts](../../../compiler/03_parse/structures/expressions.php#L324), assignment conversions and [static_bytes](../../../compiler/03_parse/structures/strings.php#L30) already distinguish identity literals. [Nine append sites](../../../compiler/05_backend/lowering/strings.php#L416) span interpolation, binary operations, direct and staged compound assignment, [carriers](../../../compiler/05_backend/lowering/carriers.php#L405) and four [indexed paths](../../../compiler/05_backend/lowering/collections.php#L366). Today every transfer requires two places. Share source selection, keeping destination selection, snapshots and write-back with their current owners. Do not broaden numeric simple-RHS rules.
- C5 emits counted static bytes and projects stable owners. LLVM already routes throwing transfers through flow->call. C++ and LLVM need a common operation distinguishing mutation from fresh construction, with exception cleanup only for live owners. Never project borrowed bytes before later effects. Do not synthesize a buffer header for a literal.
- [Production generator](../../../tools/api_generator/templates/strings/string_methods_definition.cpp.tpl#L12) already obtains a string view and implements inline, spill and large append. Factor the counted implementation behind private access. [LLVM support](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp#L100) currently accepts only two owners. Add private support for emitted clients on both providers, verify stale artifacts and relinking. Keep existing symbols and layouts. Old support archives lack the new entries.
- [Compact storage](../../../runtime_next/string/src/storage.phs#L17) owns growth, maximum logical length and live terminator. B5 grow_and_copy_from requires a real live source. [Private bridge](../../../runtime_next/string/bridge.inc#L21) already constructs from counted bytes. Reuse PHS reserve for checked growth, then copy disjoint static bytes over the old terminator, write zero and publish live count last. Validate before mutation. No throwing work after growth. Keep empty storage canonical and do not assume a readable byte after the span.
- [Compact copies](../../../compiler/05_backend/native/compact_buffer.hpp#L124) allocate exactly the live size. Skipping a temporary alone still leaves copy then growth for a nonempty owner plus nonempty literal. For a fresh, disjoint destination allow two counted inputs and one acquisition, checked by subtraction before addition. Share the existing construction bridge and leave capacity policy with the provider. A source may alias the final assignment target. Finish construction before replacing it.

## Proposed stages

1. Settle the permission to skip temporary acquisitions and fuse fresh construction. Preserve checked limits, ordered effects, validation, ownership and failures of remaining acquisitions. Select static suffixes through prepared conversions. Keep the existing path for guarded or converted inputs unless their required effects have completed.
2. Share literal append across existing destinations and interpolation tails. Add private counted support, retain self-append, and remove redundant field snapshots only with a stable selected destination and atomic append. Even empty suffixes must preserve access checks and required write-back.
3. Build fresh literal pairs or a literal and a stable owner in either order. Start with directly readable operands. Retain sequential lowering for effectful RHS, possible invalidation, checked extraction and unresolved timing of a required acquisition. Avoid flattening arbitrary chains and unbounded compile-time concatenation.
4. Verify production and isolated providers, both emitters and four SDK pairs, allocation failure at every actual acquisition, sanitizers, stale packages and incremental recovery. Exercise NUL, high bytes, empty inputs, inline boundaries, growth, aliases, field and nullable checks, throwing operands and chains. Count optimized constructors, appends, copies, cleanup, binary size and allocations separately. Benchmark spare capacity, forced growth and fresh results in both orders against C5 and native C++. Keep C5's self-append benchmark as a control. It contains no literal append.

Defer a public span, arbitrary borrowed mutations, buffer intrinsics, broad chain fusion, switch/match, builders and inline storage for the compact provider.
