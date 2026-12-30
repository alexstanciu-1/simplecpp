# RT3.3 — Text results, writable inputs and failures

Doc Status: planning

[Results](rt3_3_results.md) · Static audit at `fe163cfeb`. [RT3.2 results](rt3_2_results.md) · [RT3 plan](rt3_audit.md) · [Library contract](../../authored_libraries.md) · [Text](../../string_slice.md) · [Carriers](../../carrier_slice.md)

## Inventory

Match [string.functions](../../../runtime/metadata/runtime.json) to the
[generated declarations](../../../compiler/generated/types/registry.php) by
runtime function name. Count each source key absent from the [role
catalog](../../../compiler/types/sdk_roles.json), including PHP aliases and
receiver forms. Count required through full arity including the receiver,
once per spelling. This is a static screen. A supplied arity need not own
a distinct implementation. Exclude the two general leaves strlen and
string_byte_from_int, and audit overloads implode and number_format separately.
The original RT3 plan also includes typed queries, callbacks and numeric
policy. Keep these visible as work after the proposed text slice.

| Group | Source families | Spellings | Arities |
|---|---|---:|---:|
| Boolean output | str_starts_with, str_ends_with, str_contains across three flavors | 9 | 9 |
| Boolean input | nl2br, wordwrap, substr_compare | 3 | 9 |
| Sentinel position | strpos, stripos, strrpos, strripos | 4 | 8 |
| Sentinel string | strstr (also strchr), stristr, strrchr, strpbrk, hex2bin | 6 | 10 |
| Readonly nullable | strspn, strcspn, htmlspecialchars | 3 | 10 |
| Writable count | str_replace, str_ireplace in PHP | 2 | 4 |
| Failure construction | str_decrement and three repeat spellings | 4 | 4 |
| **22 families** | | **31** | **54** |

## Reuse and gaps

1. [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L3646)
   already binds source labels, argument order, modes, defaults and policy.
   Keep the source declaration for diagnostics. Select one fixed-arity export
   for each supplied shape. [Role validation](../../../compiler/04_analyze/prepare/authored_roles.php#L43)
   rejects writable slots and duplicate role keys. Identical spellings sharing
   a policy (starts_with and the strstr alias) need one validated mapping.
   Reject conflicting targets. Preserve the partial-profile distinction
   between differing policies introduced in RT3.2.
2. [Export admission](../../../compiler/04_analyze/prepare/program.php#L336)
   derives one mode per type. [Header and import](../../../compiler/types/library.php#L23)
   distinguish one integer word from managed values and assume synchronous
   readers. A writable int is still an int. Store mode and effects separately
   from type. Validate both directions using the same physical signature.
   Keep prior rows valid and fail closed on unsupported new rows. New modes
   expand the ordinary export contract and require agreement.
3. [Signature lowering](../../../compiler/05_backend/lowering/scalars.php#L44)
   currently projects only view/value and one result storage decision.
   Reuse ordinary [direct delivery](../../../compiler/05_backend/lowering/calls.php#L452)
   and prepared carrier representations. Probe physical agreement on both
   producers before settling wire slots. Verify normalized bool, inactive
   nullable payloads and active-only managed cleanup. Never use payload
   truth or an empty string as a success test. Do not admit result parameters.
4. [Search and replacement](../../../runtime_next/src/fields/ranges.phs#L46)
   already offer checked byte matching and nonoverlapping output. Share the
   inner traversal. Preserve [PHP signed offsets](../../../tools/api_generator/templates/strings/string_search_position.cpp.tpl)
   including nonnegative reverse suffix search and negative reverse upper
   bounds, ASCII folding, empty needles, embedded NUL and offset errors.
   Convert a miss to false_sentinel in authored code. A successful zero
   position and a successful empty slice remain distinct from failure.
5. [Count publication](../../../tools/api_generator/templates/strings/string_replace_count.cpp.tpl)
   occurs only after successful result construction. Stage matches locally,
   then commit once with no subsequently throwing transfer. Test count
   unchanged on failure, zero on empty search, expression order, exact
   writable destinations and three-argument calls using the same algorithm.
6. Carry omitted, null, zero and negative lengths through distinct validation
   where required. Preserve htmlspecialchars flag, double_encode and UTF-8
   checks in order. Differentially test malformed subsequences and byte
   replacement. Defer that function if exact parity cannot be shown.
7. [Trusted failure selection](../../../compiler/host/library.php#L110)
   currently maps a unit's literal throws to [ValueError](../../../runtime_next/string/exception.cpp#L10).
   The leaf ignores the passed length. Prefer a private synchronous failure
   boundary accepting borrowed bytes with length and preserving exception
   identity. Keep message construction in authored code. No public grants
   or general cross-library exception protocol. Verify cleanup on unwind.
8. [Repeat](../../../runtime/src/sequence/sequence_semantics.hpp#L59)
   checks negative counts even for empty input, then handles empty/zero
   before checking the target string maximum by division. Preserve
   invalid_argument and length_error. Audit [C++ direct output](../../../compiler/05_backend/emit_cpp/function.php#L755)
   and [LLVM output](../../../compiler/05_backend/emit_llvm/native/output_repeat.inc)
   together. Keep the native path if target limits or error identities
   remain unresolved. Do not call authored code from the native core.
9. [Native filtering](../../../runtime_next/string/sdk_plan.php#L24)
   works per adapter. Audit direct providers, included find and starts_with
   headers, operator leaves, output and bootstrap callers before deletion.
   Count source bindings, distinct exports, remaining native definitions and
   actual emitted calls separately.

## Proposed stages and gates

1. Qualify the common signature model and boolean calls. Checkpoint on
   ordinary and installed cross-backend calls, role collisions, partial
   profiles, old package compatibility and rejected mode tampering.
2. Qualify result delivery and nullable reads. Checkpoint on sentinel versus
   zero/empty, explicit null, false alternatives, managed success, forwarding,
   unwinding, source restrictions and no application-generated C++.
3. Qualify writable counts and private computed failures. Migrate both
   replacement variants together. Gate repeat on both output paths. Record
   every retained role and native caller with a reason.
4. Compare native reference and authored behavior on dev002 across all four
   publisher/consumer pairs. Exercise named gaps, byte oracles, malformed
   input, exceptions, sanitizers, incremental edits, failed publication,
   relocation, LLVM independence, core and wide suites. Measure compile time,
   execution, allocations, binary size and remaining native dependencies.
   Keep optimization work separate.
