# R2-15 · Ordered hash language surface and nested storage

Doc Status: planning

Audited the uncommitted [R2-14 candidate](runtime_2_r214_results.md) on top of 9962fe7ca. Focused, isolated local LLVM builds at -O1 with the collections package. No implementation changes in the checkout. See the [map contract](../../authored_libraries.md#L415) and [append rule](../../hash_slice.md#append-and-ordering).

## Evidence

| Area | Observed |
|---|---|
| Literal, ordinary read, insert, count, isset | Passed. Duplicate keys evaluated values 1, 2 and 3 in order before duplicate_initializer_key. |
| Updates | Integer += and ++ and string concatenation passed. A missing compound target failed. Removing the target during the RHS failed with hash_missing_key and preserved the other entry. |
| Traversal | Key/value read passed. Writable foreach was rejected. |
| Value delivery | Independent local copy, by-value argument, direct return and generic identity passed. |
| Recursive descriptors | Vector of maps, map of maps and generic identity on a map produced 11, 9 and 9 shared bodies respectively, zero concrete generic bodies. The outer owners retained the original contents after clearing the input. |
| Writable paths | Updating a map inside a vector passed. Updating a vector or map through an outer map failed on buffer_map, as did both hit and miss for ??=. |
| Missing lookup | A plain int-valued map with ?? failed in preparation with No optional lookup for int64. |
| Integer append | Preparation accepted it, then lowering accessed absent next_index metadata and raised a PHP TypeError. |
| Indexed unset | Parser permits whole-variable unset only. Preserve that boundary and use remove. |

Two disposable experiments localized the issues. Enabling writable iteration alone updated int and string entries, rejected clear during writable iteration, and a separate read walk ignored an appended entry. Applying the existing dense index check with the map failure category let all four blocked writable paths run with the expected values. Neither experiment qualifies full semantics.

## Recommended sequence

1. **Append and installation.** Replace the unchecked [native symbol assumption](../../../compiler/05_backend/lowering/calls.php) for the source provider with a validated private authored callable. Mine [next_index](../../../runtime_next/src/ordinal/next.phs), reuse ordinary calls and tagged failures. Validate the signature and source dependency before use. Preserve the existing SDK. Select the owner, evaluate the RHS once, then scan current live keys. Test negative keys, deletion of maximum, overflow and RHS changes. Preserve ordered evaluation of all literal entries before insertion.
2. **Checked places.** Reuse the [one-based position](../../../compiler/05_backend/lowering/collections.php#L65), dense bounds and existing missing edge. Include buffer_map in LLVM 2 and report hash_missing_key. Test lazy ??=, nested writes, managed replacement, re-probing after RHS removal, invalidation and abrupt exits. **Checkpoint one** requires no compiler crash, exact effects and expected failures.
3. **Traversal and composition.** Enable writable traversal after checking structural restrictions, aliases, break, continue, failure and key immutability. Keep dense survivor order. Cover copy, replacement, returns, generic forwarding, nested managed elements and injected rollback. **Checkpoint two** compares shared implementation counts and cleanup with the existing method baseline.
4. **Read coalescing and qualification.** For non-absent payloads, prefer a prepared presence branch and direct owned hit delivery when ?? consumes the lookup immediately. Reuse the [prepared probe and read](../../../compiler/04_analyze/prepare/prepare.php#L4303). Never expose a fictitious nullable type or evaluate the key twice. Preserve absence semantics for optional values and defer unsupported carrier representation to its own review. Verify dev002 integrated sanitizers, incremental provider edits and recovery, call counts and measurements.

Keep text-key snapshots and linear ordered erase on the separate optimization backlog. This goal does not require the sparse provider, a new collection ABI or a new generic implementation.
