# C5 — Static literal bytes and scoped byte views

Doc Status: planning

Baseline `2b2211daa`. Discussion only. [C4 results](string_c4_results.md) measured four allocations for the compact consumer. The comparison literal accounts for one. The initial literal must supply owned mutable storage, the explicit copy remains independent, and self-append grows. Three allocations is a target to verify, not a result.

## Evidence

A disposable PHS library used nine functions with string parameters, a writable append destination and the four bytes in `"ab\0c"`. Emitted both backends locally, verified LLVM with opt-18, and inspected both after clang -O2 without LTO. Counts below are literal construction sites, excluding other copies, moves and normal or exceptional drops.

| Expression | C++ | LLVM |
|---|---:|---:|
| Parameter === literal | 1 | 1 |
| Literal !== parameter | 1 | 1 |
| Parameter <=> literal | 1 | 1 |
| Two distinct literals with <=> | 2 | 2 |
| Echo literal | 0 | 0 |
| Compound append literal | 1 | 1 |
| Return parameter concatenated with literal | 1 | 1 |
| strlen of literal | 1 | 1 |
| One literal switch case | 1 | 1 |

LLVM originally emitted ten literal arrays including output. Both optimized units contained three distinct byte constants and nine constructor calls. Literal pooling alone cannot remove those calls. A constructor site is not necessarily a heap allocation. [Production storage](../../string_slice.md#L109) has inline capacity, unlike the compact candidate.

## Reuse and gaps

- [Literal AST](../../../compiler/03_parse/structures/strings.php#L15) already owns decoded bytes and distinguishes empty from unprepared. Keep canonical string identity and ordinary overload resolution. Use the same decoded length and escaping as [direct output](../../../compiler/05_backend/lowering/strings.php#L595), [C++](../../../compiler/05_backend/cpp_support/strings.php) and [LLVM](../../../compiler/05_backend/emit_llvm/cleanup.php#L129).
- [Native ABI calls](../../../compiler/05_backend/lowering/runtime_calls.php#L350) already split identity-converted literal bytes from owner-backed arguments. Both emitters supply pointer and length for static_bytes. The [ABI contract](../../native_abi.md) distinguishes counted bytes from terminated strings. Retain the current snapshot before a later mutating argument.
- [Scoped_Byte_View](../../../compiler/04_analyze/prepare/byte_view.php) proves a narrow loop pattern over a stable record field. [LLVM](../../../compiler/05_backend/emit_llvm/function.php#L995) already transports data and length independently. C++ checked_byte_view borrows a live string and rejects rvalues. Reuse its validity rules and [tests](../../../compiler/tests/scoped_byte_view_native.py). A borrowed pair alone proves no lifetime. Avoid extending the loop recognizer to every expression.
- [Binary preparation](../../../compiler/03_parse/structures/expressions.php#L301) already distinguishes borrow and snapshot. [Comparison lowering](../../../compiler/05_backend/lowering/strings.php#L427) still requires two string places. [Labels](../../../compiler/05_backend/lowering/selection.php#L423) are separate. Cpp_String_Literals::equal_bytes serves enum conversion, not the general binary path. No assumption that every method named strlen or compare has canonical semantics.
- [Compact SDK](../../../runtime_next/string/client.inc) already has an lvalue-only view and sdk_text_data. Its [consumer facade](../../../runtime_next/string/facade.inc) lacks data() and its [LLVM adapter](../../../runtime_next/string/llvm_client.cpp) lacks scpp_string_data. The production API has both. Close that private gap without linking legacy objects or silently including a production checked-view header.
- [C4](../../buffer_storage.md#checked-range-comparison) compares two live buffer ranges. Static bytes have no buffer owner or live counter. Share the validated comparison of byte spans and sign normalization. Never fake an owning header or read private string offsets. The PHS implementation should retain its logical-length and terminator policy. Keep the existing two-owner comparison as the reference.
- [Transfers](../../../compiler/05_backend/lowering/strings.php#L554) can append directly to a destination while still materializing the literal source. Removing that source requires a provider operation accepting a readonly span with checked growth and failure rollback. An arbitrary borrowed source might alias the growing destination. Restrict a future append fast path to disjoint static bytes first.

## Proposed contract and stages

1. Decide whether an identity literal used only for bytes may skip ownership entirely. Recommend yes. Preserve required effects, conversions, checked size limits and errors. A skipped temporary has no allocation failure or cleanup. Preserve failures of actual acquisitions. Keep content length explicit, excluding any transport terminator and including embedded zeros. No exported type, implicit pointer conversion or general borrow inference.
2. Represent a readonly input as either decoded static bytes or a stable owner place with a bounded use. Resolve actual data at consumption. Static bytes live with their module. Owner views expire at mutation, move or destruction and cannot cross unknown effects, suspension or escape. Keep a required snapshot or owned temporary alive through the final read and all exits. Do not retain source AST references in emitted code. Preserve [evaluation](../../expression_evaluation.md) including ordered checked result access.
3. Start with binary equality, strict equality, ordering, spaceship in either direction and canonical literal length. Use length-first equality and lexicographic common prefix then length for ordering. Skip data access on empty spans. No raw memcmp magnitude, C-string scan or fake owner. Two literals may fold after preparation. Keep non-identity conversions and existing two-owner comparisons intact. Route the compact and production consumer through the same provider-neutral operation. Evaluate switch/match labels separately, preserving selector evaluation and dispatch. Leave calls requiring real string storage, append, public views and broad buffer borrowing for follow-ups.
4. Verify the four SDK pairs, production regressions, ASan/UBSan, injected allocation failure, stale and incremental builds. Check empty, embedded NUL, unsigned high bytes, both orders, short circuiting, effectful and throwing operands, temporary owners and rejected escapes. Assert calls, guards and IR, not just output. Compare the C4 consumer and the prefix matrix with separate allocation counts. Measure the data plus size boundary on LLVM before expanding coverage.

Open design choice: use a provider-neutral internal comparison of views first, or add a private literal-comparison entry to each provider. Prefer the former for C5, with a single shared byte comparison implementation and no new public signature. Revisit a combined acquisition only if separate data and size calls prove expensive. Broader PHS access to byte views needs a separate source contract.
