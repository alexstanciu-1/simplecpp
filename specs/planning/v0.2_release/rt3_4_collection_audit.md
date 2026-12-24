# RT3 — Collection arguments, joins, queries and numeric formatting

Doc Status: planning

See the [RT3.4 results](rt3_4_results.md). Numeric formatting is the separate RT3.5 review.

Audit at `55e12911b` after [RT3.3](rt3_3_results.md). This is a proposed
split of the remaining collection and conversion work in the [RT3 plan](rt3_audit.md).
Keep builder migration separate. No change to source permissions.

## Reproduced inventory

From the repository root, inspect generated signatures by supplied arity
and verify the existing selector resolver.

```sh
php -r '
namespace scpp\compiler;
require "compiler/boot.php";
foreach (["implode","http_build_query","number_format"] as $name) {
    $group = runtime_functions::resolve("php:func:$name");
    foreach ($group->by_arity as $n => $variants) {
        $keys = [];
        foreach ($variants as $fn) {
            $type = $fn->parameters[$group->argument_index]->name;
            [$selected, $arity] = runtime_overloads::published_variant("overload:$n:$type:php:func:$name");
            if ($selected !== $fn || $arity !== $n) throw new \RuntimeException($type);
            $keys[$fn->role_key()][] = $type;
        }
        echo $name, " ", $n, " ", json_encode($keys), PHP_EOL;
    }
}'
```

| PHP call | Selectors | Arity | Supplied shapes |
|---|---|---|---:|
| implode | vector of string, two hashes of string keyed by int64 or string | 2 | 3 |
| http_build_query | vectors of bool, float64, int64 and string, hashes of int64 and string keyed by int64 or string, hash of byte keyed by int64 | 1–4 | 36 |
| http_build_query | mixed | 1–4 | 4 |
| number_format | int64 and float64 | 1, 2, 4 | 6 |
| number_format | mixed and dynamic | 1, 2, 4 | 6 |

The 55 shapes include one authored vector join. Four boxed queries and six
boxed numeric calls should stay separate. The other 44 shapes describe
existing source calls. They do not imply 44 algorithm implementations.

## Shared dependencies

- [Overload resolution](../../../compiler/types/runtime.php) distinguishes all
  selectors. The role key keeps symbol and policy only. At the same arity
  both hash joins collide, all ten query selectors collide, and int64 and
  float64 formatting collide. [Authored roles](../../../compiler/04_analyze/prepare/authored_roles.php)
  validate a whole optional arity range even for a single overload key.
  Carry the already selected overload identity through availability, collision
  validation, preparation, partial profiles and invalidation. Match overload
  keys at their supplied arity. Keep non-overloaded aliases and old SDKs.
  [Availability](../../../compiler/types/availability.php) currently skips
  missing overload keys. [Collection IO](../../../compiler/04_analyze/prepare/collection_io.php)
  indexes native operations by symbol and requires a native join. Verify
  coverage across both providers and reject duplicate ownership of a shape.
- [Ordinary signatures](../../../compiler/types/library.php) recognize only
  the standard vector of string. Replace needs_vector and with_vector with
  a single provider-qualified application mapping. Reuse published_collection,
  runtime_collection, the provider pin and ordinary record storage in
  [signature lowering](../../../compiler/05_backend/lowering/scalars.php).
  Keep existing vector results. Extend only readonly inputs initially.
  Reject unverified applications, lookalikes, wrong argument order, modes
  and stale pins. Keep the nine distinct source applications in metadata.
  Do not add nine compiler type cases. This does not require opening the
  [generic export profile](../../../compiler/types/library_generic.php).
- [Bootstrap](../../../runtime_next/string/package.php) disables aliases
  while building fields. Share private algorithms directly within fields.
  Avoid calling an application-facing builtin that would bind back to its
  own package. Retain the old physical projections for prior profiles.

## Proposed checkpoints

1. **Binding and transport.** Prove two overloads sharing one native symbol,
   mixed native and authored siblings, withdrawn roles, reference modes and
   source versus installed parity. Verify a later argument mutating the
   earlier collection, active nullable extraction, temporary lifetime and
   unwinding. Confirm direct record borrowing where stable.
2. **Hash joins.** Share the [vector join](../../../runtime_next/src/fields/join.phs)
   algorithm using ordinary ordered traversal. Try a private shared helper
   before accepting additional loops. Preserve separator-first evaluation,
   empty values, embedded NUL, sparse keys and erase/reinsert order. A hash
   values buffer is not a vector. Remove scpp_join_hash from new SDK builds
   only after both selectors pass. Preserve the adjacent CLI producer.
3. **Typed queries.** Implement shared key, separator, escaping and value
   policy with typed traversal and small entry wrappers. Reuse encode_url_bytes
   and the [query contract](../../boxed_slice.md). Numeric root prefixes
   are literal, string keys are encoded, null means "&", empty is literal,
   only mode 2 uses raw encoding. Keep 1/0 for bool and decimal byte output.
   Qualify float separately. [query_float](../../../runtime/src/boxed/query_fields.hpp)
   uses 14 significant digits, normalized exponents, signed infinity and
   a NaN warning. Retain that native overload until an exact leaf is proven.
   Retire [kind projection](../../../compiler/05_backend/lowering/runtime_calls.php)
   only when no supported profile needs it. Mixed recursion remains native.
4. **Numeric formatting, separate review.** Preserve exact int64 magnitude
   including its minimum. Share decimal carry, half-away rounding, negative
   precision, grouping, zero sign suppression and size checks. The
   [native reference](../../../tools/api_generator/templates/strings/string_number_format.cpp.tpl)
   uses shortest fixed or exact terminating digits depending on precision.
   Ordinary export currently lacks float64 by value. Agree on a narrow
   native digit conversion and checked capacity failure boundary first.
   Keep the boxed callers of native numeric overloads until their own
   migration. Do not route native code back through authored functions.

## Verification to require

Extend queries.py and fields.py under compiler/tests/compiler_capabilities/standard_collections.
The latter currently expects a native hash join. Check actual symbols and
partial profiles, both publishers and consumers, clean versus incremental
edits, failed publication, relocation, ASan/UBSan and traced independent
LLVM. Compare bytes, diagnostics, mutation order and exception behavior
against the native reference. Add integer extrema, decimal ties, precision
overflow, nonfinite floats, negative zero and arbitrary separator bytes.
Record source mappings, exported wrappers, shared loops and remaining
native consumers separately.
