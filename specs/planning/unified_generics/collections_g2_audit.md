# G2 — Ordinary collection language surface

Doc Status: planning

Audit at `460ae0434`. [G1 evidence](collections_g1_results.md) · [Migration gates](collections_g_audit.md) · [Element](../../metaprogramming_contract.md#L152) · [Standard binding](../../authored_libraries.md#standard-collection-binding-in-a-collections-sdk)

## Evidence

Focused local PHS preparation with general API enabled. Regenerated the runtime headers and compiler publication in a disposable copy using the existing Clang preset facts and publication profile. Local ignored headers initially predated the layout callback context. Used the normal module loader and an LLVM-published collections SDK through Library_Build, comparing the same programs with standard names. Both clients use entry_target(63). These 35 probes classify preparation only.

| Outcome | Cases |
|---|---|
| Both accept (17) | Vector count, empty, append syntax, resize with integer and converted float fill, has, integer to float append, float to integer indexed replacement, nullable integer and string append. Hash count, empty, indexed isset, remove, reserve, has and nullable store followed by isset. |
| Previous profile only (9) | Populated vector and keyed hash literals, compact with zero or one argument, vector_filled, integer-key hash append, indexed coalescing, hash_contains and hash_find. |
| Collections SDK only (6) | Vector size and append methods, vector of byte with literal append, hash put, at and key_at methods. |
| Both reject (3) | Vector integer indexed isset, hash set method syntax, vector of text_builder. |

The old fill factory constructs a different type under the same diagnostic name. Preparation rejects a conversion from vector<int64> to vector<int64>. Some method and literal errors also expose generic record identifiers. Check the actual source publication separately from C++ convenience methods.

This smaller execution probe illustrates the difference between key existence and value presence.

```php
$h hash<?int,string> = [];
$h["a"] = null;
if ($h->has("a")) { echo 1; }
if (isset($h["a"])) { echo 2; }
if (isset($h["b"])) { echo 3; }
$v vector<int> = [];
$v->resize(2, 1.5);
echo "|", $v[0], "|", count($v);
if (empty($h)) { echo 4; }
```

C++ and LLVM both printed `12|1|2`. Standard PHP presence should yield `1|1|2`. The [role call](../../../compiler/04_analyze/prepare/prepare.php#L2722) currently asks only has. Separately, reducing a boolean output link failure to `echo true;` gave true on C++ and an unresolved scpp_output_php_bool on this LLVM client. Check the installed support closure independently of collections. No dev002 rerun or full flavor claim for this audit.

## Element evidence

[Semantic admission](../../../compiler/04_analyze/prepare/generics.php#L832) and [compact storage](../../../compiler/04_analyze/prepare/generics.php#L478) are separate checks. With compact mode selected, compare both predicates on resolved definitions from the [provider fixture](../../../compiler/tests/compiler_capabilities/generic_capabilities/providers.php), both builders, compatibility uint64 and the ten basic values. This measures registry evidence independently of module visibility or execution.

- Both checks pass for int, int8, int16, int32, byte, uint16, uint32, float, bool and string.
- Semantic only for 17 registered fixture types, both builders and uint64. Examples include json_document, json_pull_reader and file_stamp. Keep uint64 separate. The other 16 fixture types were absent from this generated profile. Recheck under their owning modules.
- Generic record composition already recurses through fields, including compact buffer fields. Direct dense storage arguments, native module values and some nullable payloads still have narrower buffer qualification. A record containing a qualifying buffer and a raw nested buffer have different checks.
- Element grants independent storage and lifetime operations. HashKey adds hashing and key equivalence. Numeric operations, ordinary equality, default construction, null handling, thread transfer and writable aliases require their own evidence. A valid Element without physical support is an implementation gap. Preserve a clear diagnostic. Never switch that application back to a legacy container.

## Proposed checkpoints

1. **Binding and source inventory.** Freeze an independent cross-flavor baseline by publication profile. Start with the failures above. Use [ordinary calls](../../../compiler/04_analyze/prepare/prepare.php#L4006), selected declarations and [roles](../../../compiler/04_analyze/prepare/collection_roles.php#L9). Keep provider operations callable internally. Decide source exposure explicitly. Keep arbitrary List and Map implementations independent of standard identity.
2. **Construction and capacity.** Select contextual standard literals before record construction. Reuse typed destination conversions and guarded fresh storage. Evaluate each key and value once in order and preserve duplicate-key order. Cover nested destinations, arguments and returns. Route the [fill factory](../../../compiler/types/runtime.php#L294) through the session-selected family and existing resize, including zero and shrinking cases. Bind both [compact forms](../../vector_slice.md#vector-construction-and-capacity) to one floor operation. Prefer a checked general buffer compaction primitive using relocation if observable copies cannot be avoided.
3. **Lookup and append.** Reuse [one position search](../../../runtime_next/src/collections/hash.phs#L2). Keep a hit position internal to the observation with no intervening user code. Test presence without copying a managed value. Deliver owned hits only where requested. Preserve absent versus stored null, zero, false and empty string, optional lookup, shared identity, copying failure and lazy fallback. The [archive validator](../../../compiler/types/library_record.php#L66) cannot currently publish arbitrary ?V or writable output methods. Prefer existing integer and binder results plus ordinary carrier construction. Bind integer-key append only for canonical int64 keys. Snapshot RHS before scanning live keys, ignore negatives, reject maximum overflow before mutation, then put once. No new public key-returning method required.
4. **Parity and release gates.** Preserve failure categories and diagnostic names for bounds, missing keys, counts, reserve and append overflow. Replace deliberate buffer failures in the provider. Run all four source-free producer and consumer pairings, negative and recovery edits, ASan and UBSan, default tests, counts and conversion/alias checks. Track previously accepted types separately from new Element coverage. G3 keeps writable paths and traversal. G4 keeps remaining module migration and default switch. Track specialized user forwarders separately.

No compiler, SDK, source contract or production default changed in this audit.
