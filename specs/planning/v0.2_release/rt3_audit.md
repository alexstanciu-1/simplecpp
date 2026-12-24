# RT3 — Standard runtime algorithms

Doc Status: planning

Static audit at `8e110c756`. No provider, ABI, permission or default change.
See [runtime authority](../../authored_libraries.md#runtime-implementation-and-authority),
[RT1](rt1_results.md), [RT2](rt2_results.md) and [ownership](rt2b_results.md).

## Current evidence

The local default publication in `runtime/generated/prepared.json` has 66
string-function entries, 13 text helpers, two builders with ten operations
each, nine collection transform entries and ten query input descriptions.
These counts include aliases and already authored behavior. They are neither
independent algorithms nor a count of remaining native implementations.

A first filter on the union of each entry's base parameters and result
against int64, string and vector<string> admits 52/66 string functions and
8/13 helpers. This is only a transport screen. Check each published adapter,
arity, argument mode, member and failure contract separately. For example,
the PHP replacement adapter can return a count through a writable argument.
Search functions can use sentinel results in one flavor. Byte length may
already be intrinsic. Hashing and digest services need separate justification.

| Area | Reusable implementation | Gap and proposed boundary |
|---|---|---|
| String storage | [StringStorage](../../../runtime_next/string/src/storage.phs) owns buffer<byte,23,64>, checked growth and live terminator. The private bootstrap publishes a canonical storage facade. | Keep physical byte access, allocation, failure reporting and ownership below algorithms. Audit direct native users before deleting a facade symbol. |
| Publication | [Authored fields](../../../runtime_next/src/fields/module.json) provide eleven exports for seven mappings including split, CSV reading and vector join. [Packaging](../../../runtime_next/string/package.php) builds them after collections with aliases disabled and pins their artifacts. | Reuse the ordinary publisher and dependency digest. Keep lower layers free of calls back to later packages. Verify symbols from the actual application link and the bootstrap separately. |
| Text | [SDK publication](../../../runtime_next/string/scalar_text.php) still renders string operations, text helpers, builders and Stringable into native code. [Templates](../../../tools/api_generator/templates/strings/) contain reusable behavioral references. | Start with pure byte transforms, URL encoding and case conversion. Then progress to slicing, trimming, searching, replacement and UTF-8. Preserve NUL, high bytes, invalid sequences, offsets, empty input, failure identity and flavor differences. |
| CSV writing | [Native row algorithm](../../../runtime/src/io/csv_writer.hpp), [authored formatter](../../../runtime_next/src/fields/write.phs), authored check_csv and checked byte windows. | Compose the row in authored code. Keep one stream write and existing result adaptation. A stream and result_or_false<int> do not fit the ordinary managed signature. |
| Hash join | [Vector join](../../../runtime_next/src/fields/join.phs) already traverses in source order. [Hash join](../../../runtime_next/string/collection_io.cpp) traverses the projected dense values for two PHP key families. | Preserve separator-first evaluation. Prefer ordinary read-only iteration over the map when transport is proven. Never reinterpret its projected buffer as a vector. |
| Typed queries | [Query policy](../../../runtime/src/boxed/query_fields.hpp) and [current projections](../../../compiler/05_backend/lowering/runtime_calls.php) cover four vectors and five maps, with mixed separate. | Move escaping, prefixes, separators and field formatting to shared authored code. Preserve absent versus empty separator, numeric root keys, mode 2, ordered output and 1/0 query booleans. Keep boxed recursion separate. Retire duplicated numeric kind codes only when all typed callers have a replacement. |
| Builders | [Contracts](../../string_slice.md#text-builders) and [current storage](../../../tools/api_generator/templates/strings/builder_type.cpp.tpl) give both an opaque pointer. Native bodies use std::string and std::vector<string> with a cached length. | Authored string or byte storage and a dense parts buffer can implement the algorithms. An inline record would change layout. Prove compatible opaque storage, writable receiver, independent copies, failure rollback, teardown and snapshots first. Empty appends count as parts. Clear, take and reserve have distinct contracts. |
| Numeric text | [Decimal operations](../../../runtime/src/sequence/sequence_semantics.hpp) and the PHP decimal template already distinguish syntax, range and conversion. | First move policy and integer algorithms where the call graph permits. Protect signed minimum, leading plus, diagnostics, canonical booleans, null, negative zero and nonfinite numbers. Keep qualified floating parse/format leaves until fidelity and cost match. Avoid recursive formatting through casts or string append. |
| Collection helpers | [Common lowering](../../../compiler/05_backend/lowering/collection_algorithms.php) already combines prepared iteration, membership, callbacks and result construction. | Distinguish compiler effect scheduling from actual runtime loops. Keep callback order, snapshots, early exit, captures, mutation and exceptional cleanup. Only move algorithm bodies with adequate callable transport. |

## Publication is the first dependency

[Ordinary managed exports](../../../compiler/types/library.php) currently
accept integer words by value and string or vector<string> by readonly
reference, with fresh managed results. This is a limit of this export
profile. The compiler can already handle richer types internally.

[Alias validation](../../../compiler/04_analyze/prepare/collection_io.php)
requires a vector, assumes a fields namespace, excludes module functions
and checks modes, supplied arity and exact type agreement. The native
inventory also requires a join. [Preparation](../../../compiler/04_analyze/prepare/prepare.php)
unconditionally resolves a vector for this mapping. [SDK validation](../../../compiler/host/sdk.php)
pins a specific package closure. Simply exporting a pure string function
does not redirect a builtin. Removing native hash join alone would also
invalidate today's inventory. Generalize the existing checks by role and
required types. Preserve collision rejection, explicit exports, module
availability, installed versus source equivalence and legacy profile behavior.

The implicit dependency on the filename for trusted byte operations and
literal ValueError handling in package.php should stay narrowly scoped.
Use the existing authorization mechanism for reviewed runtime units.
No source export grants itself privilege. No universal ABI, reverse native
core dependency, special-purpose emitter or new public generic constraint.

## Proposed delivery order

1. **RT3.1 — Publication and first text family.** See the [binding audit](rt3_1_binding_audit.md). Generalize existing alias
   binding for compatible signatures. Start with the four URL encode/decode
   forms and a simple non-vector transform. Use checked views and existing
   construction. Compare all bytes, malformed escapes and embedded NUL.
   Inspect both application and runtime call graphs for recursion. Prove
   a further compatible export needs no compiler edit. Checkpoint before
   wider migration.
2. **RT3.2 — CSV and remaining compatible text.** See the [CSV and text audit](rt3_2_audit.md). Author a row encoder
   taking a borrowed vector and four resolved string controls, returning
   one fresh string. Supply omitted defaults at the binding boundary.
   Prefer an authored wrapper calling a narrow native write if the existing
   boundary supports it. Otherwise prepare the two calls in sequence using
   existing call machinery. Never call back into authored policy from the
   native core. Validate once before output. Capture fields before a later
   argument changes them. Test equal controls, disabled escaping, quote
   doubling, whitespace, custom endings, empty rows and failed writes.
   Keep the existing API. Checkpoint on cross-backend ownership and effects.
3. **RT3.3 — Text results, writable inputs and failures.** See the
   [results](rt3_3_results.md) for completed work.
   **Remaining collection and conversion policy.** Qualify borrowed collection
   arguments through existing physical descriptors before moving hash join
   and typed queries. Reuse shared iteration without materializing another
   collection. Inventory each callback and carrier route. Migrate integer
   policy and the remaining compatible text groups together. Keep an
   explicit ledger for bool, nullable, callback, result and writable modes.
4. **RT3.4 — Builders and closeout.** Prove the existing builder storage
   boundary before moving both implementations. Seek review if this needs
   a new representation or ABI. Compare explicit source exports with the
   installed manifest, archive definitions and live consumers. Remove
   redundant native bodies only after proving the last caller migrated.
   Record retained symbols, reason, tests and follow-up for every family.

## Acceptance and decisions

Use [installed client tests](../../../compiler/tests/compiler_capabilities/standard_collections/)
including scalar_text.py, fields.py, streams.py and write_csv.phs, queries.py,
library_clients.py, partial_profiles.py and independent_inventory.py.
Extend grouped tests with independent expected bytes, exact failures and
side-effect traces. Separate typed query coverage from the boxed companion
profile. Verify all C++/LLVM producer and consumer pairs, source versus
installed parity, no-op, signature and body edits, rollback after failed
publication, stale pins, sanitizers and application LLVM independence.
Run both default suites on dev002. Compare allocation counts, wall time,
binary size and per-family symbol counts against the pinned baseline.

Discuss before changing published semantics, builder layout, ABI modes,
trusted capabilities or the native dependency direction. Keep structural
JSON in RT4, module policy and mixed query recursion in RT5. A migration
is incomplete while any required flavor silently falls back.
