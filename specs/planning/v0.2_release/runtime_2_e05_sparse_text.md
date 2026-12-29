# E05 managed sparse provider evidence

Doc Status: planning

## Exact installed observation

At `e22acb03a8cdeb7a85b5cdc892707f5ba3b87482`, the ordinary installed Core and
Wide launchers both reject the original managed
`SparseProbe<string,string>` direct-method example before LLVM emission.
The source selects `runtime::sparse-cursor` and only calls `put`, `replace`
and `at` around a value copy. Debug and Release exit 1 with empty stdout and
report `Sparse cursor provider requires integer key and value`. The
cross-source const-borrow variant and the original nested
`SparseProbe<string,int>` field report the same diagnostic. The original
preview sparse archive qualifier includes both managed examples. This replay
used the original client sources and did not rerun that preview qualifier.
[Original string pair](../../../compiler/tests/compiler_capabilities/rt2/client.inc#L24)
[Original nested field](../../../compiler/tests/compiler_capabilities/rt2/exercise.inc#L1)
[Preview archive qualifier](../../../compiler/tests/compiler_capabilities/rt2/installed.py)

Both SDKs matched all 341 staged compiler inputs at digest
`a46fb3667713392b516cc79bb9c80174386a941b2de04a5843f767cc3dbf24a9`.
The Core catalog is
`6fe811a01d38f4191f25b7dd206e26e65f0184380ce77aa59b1908889893afdf`.
The Wide catalog is
`0c5b7e1455282d963bcab7c90b0314bdc2d697e0a5e023a945328a190b2dd0ac`.
Both explicitly select source provider
`c4a7b86df57326c13761f15fcc096fb577f42d2fb01d16d116d13ec234ac0b7e`
with source digest
`b9e8dbdc2b2b00d6395338a3635ed7e69695f6b9b0c484983b733b975e1ce51a`.

To replay the smallest original positive, place lines 24–30 of
`compiler/tests/compiler_capabilities/rt2/client.inc` in a fresh `main.phs`
and append `echo "verified";`. Use the following module and run the installed
`scpp build` on its directory in Debug and with `--release`.

```json
{
  "name": "sparse-text",
  "entry": "main.phs",
  "general_api": true,
  "sources": ["main.phs"],
  "dependencies": {"runtime": {"modules": ["numeric", "sparse-cursor"]}}
}
```

## Positive controls and remaining scope

- The E05 support replay observed `nested`, `identity`, `deep` and
  `siblings` in Core Debug and Release, plus ordinary integer-pair sparse
  traversal through the explicit source selection. The four original dense
  groups also passed on Wide, with verified LLVM and empty C++ fallback inputs.
  [E05 replay](../../../runtime_2/qualification/support_replay.py)
- The original `owned` and `sharing` witnesses passed on Core and Wide in both
  modes. Each retained its 11 shared application definitions. The split-source
  edit, rejected source removal and restored build matched fresh LLVM. A
  nested value under a shared allocation-identity key also survived mutating
  the key object's field, and a string-keyed stored buffer kept its independent
  element after editing the original buffer.
  [Grouped qualifier](../../../compiler/tests/compiler_capabilities/release/sharing.py)
- Both profiles deny a float key, a nested generic key without a HashKey
  promise, writes through readonly vector, hash and nested borrows, access to a
  private buffer field, and direct application use of `sparse_buffer`.
  [HashKey contract](../../metaprogramming_contract.md#generic-collections)

The managed direct-method gap begins at the exact source specialization gate.
The current LLVM 2 sparse leaf also addresses rows as two integer words and
uses word copies for insertion and replacement. Managed entries require
physical field geometry and copy, move and retirement for the active
components before widening source admission. The checked traversal and the
detached archive receipt still cover the separately qualified
`SparseProbe<int,int>` layout.
[Specialization gate](../../../compiler/03_parse/structures/structs.php#L397)
[Sparse LLVM 2 leaf](../../../compiler/05_backend/emit_llvm_2/sparse.php#L79)
[Checked traversal admission](../../../compiler/04_analyze/prepare/collection_roles.php#L131)
[Detached receipt](../../../compiler/05_backend/emit_llvm_2/sparse_provider.php#L17)

## Source text-pair follow-up

Candidate `640e327d19f73e426723d4b6fe50a9362675fa71` passed the unchanged
string-pair example on installed Core and Wide in Debug and Release. All
341 staged compiler inputs matched
`0b2abe080664f9022a88f99824afee5daa0fb0e6e9cf346f8d8a998cc84a9334`.
The SDK catalogs and verified sparse source generation above still apply.

The shared methods use the existing Element descriptor for the 48-byte
canonical-text entry, with alignment eight and the existing 24-byte sparse
header. The source qualifier exercises counted NUL bytes in inline and heap
text, two different suffixes after a NUL in keys, copy isolation, a member
read during replacement, erase, clear, reset, and relocation. The same
application uses the integer-pair source provider. It verifies the LLVM
units and links without application C++ or fallback inputs.

In each profile Debug injected 148 allocation denials, with 14 reaching
insertion, copy or growth and observing the prior state. Release injected
143 denials, with 13 prior-state observations. The checks include both field
acquisitions during insertion, occupied row acquisition during copy, and both
backing allocations during growth. Every run retired its tracked allocations.
After each fault group the same installed executable reran successfully
with allocation enabled. The ordinary runtime failure path runs `finally`
before exiting, so recovery is exercised in a fresh invocation.
[Text-pair qualifier](../../../runtime_2/qualification/sparse/check_text_pairs.py)

The integer-pair source and detached archive qualifiers also passed.
The detached archive generation remained
`6b9ff41f528d50faa4027d9d9c0224b1f2965ae613eb45504e257dde3f2c1035`.
The archive consumer rejects a text-pair specialization, and the source
consumer rejects text-pair cursor traversal. The original nested
`SparseProbe<string,int>` field remains an outstanding compatibility case.
[Source traversal qualifier](../../../runtime_2/qualification/sparse/check_synchronous.py)
[Detached qualifier](../../../runtime_2/qualification/sparse/check_archive.py)
