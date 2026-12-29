# Runtime 2 typed Customer traversal and row binding

Doc Status: planning

On `e30b65e5589e93a3a67c306a3480d31629296c75`, the unchanged Customer selector's
prepared plan drives a typed Simple C++ walk over its detached
`CustomerProjection`. The client compiles the consumer and the generated
walk as ordinary source units. The provider package contains its verified
declarations, interface and archives. The authoring model, selector and
provider sources can be absent while the client compiles and runs.

The walk calls a concrete source-local consumer in declaration order. It
preserves the root and singular index of -1, collection element indices,
begin/end boundaries including empty sequences, and counted scalar values.
The row consumer assigns absolute row indices before descending. New parents
refer to rows in the batch after any previous append. A row carries root ID,
parent row index, relationship, element index and qualified model name.
Selected scalar cells retain owned text and typed Boolean or integer
values. Selected sequences retain their lengths, including zero.
The detached JSON projection supplies no original source-object identity.
Every row in this slice has an absent nullable source ID.

The authored consumer builds a complete staged batch before replacing the
destination. It copies the current batch in this bounded implementation.
An exception or allocator failure ends that staging lifetime before the
caller's `finally` observes its earlier rows, cells and sequences. This
proves an observable transaction. It does not measure large-batch append
cost or guarantee buffer capacity or addresses. The collector and its
callback methods are source-local. The ordinary projection descriptor
and archive ABI keep their existing meanings.

The native Customer model uses inline Town values. The native oracle
visits the same Customer twice and confirms that the borrowed original
objects are the same in order on the second visit, with distinct addresses
for the two equal-valued Town elements. It returns absent source IDs.
The installed client reproduces the separate rows and parent links and
also reuses one live detached projection across two appends. Both clients
print retained text after the source owner has retired. The first
late failure is forced at the fourth object entry, with rows, cells and
the first selected sequence already staged. The native reader throws and
the authored collector throws at that same point.

## Qualification

Use the [detached projection qualifier](../../runtime_2/qualification/selector_customer/projection_check.py)
to produce the archive. Prepare the unchanged Customer native catalog
and model as in the [existing Customer reference](../../runtime_2/qualification/selector_customer/README.md).
The native model directory contains the generated `model.cpp` and
`picked.hpp`. The qualifier compiles a focused reference driver using
those two files and the existing built preview runtime.

```bash
python3 -B runtime_2/qualification/selector_customer/traversal_check.py \
  "$installed_sdk" "$detached_projection" "$native_checkout" "$native_model" \
  "$native_plan" "$new_work_dir"
```

Debug and Release each match seven native transcripts and all 44
successful-append and 20 late-throw allocation denials. Every injected
failure preserves the complete initial batch and reports zero live
allocations. The installed LLVM manifests use only LLVM input units and
verified archive dependencies. The executable links libc and reaches
no native model or fallback emitter.

The detached publication is
`fc38b9d21d22c7939ea3c27ffd0a484d2a01e19411c695fa1b977a3d167587cb`.
Its primary archive is
`111877fe702d3d500167ab86fd077fbccf55fc71dd3f1872832be6101816bcff`.
The native catalog and model hashes are
`b33e582ac96830e5d389bf7b237e0e57d63bcb328fba33b43ea24c18f96bd1a9`
and `9149757a859b9aeb3a0882d41085902a6567a86d86791b6708c8fec775d70b53`.
The native JSON and core archives are
`d8b48ba8f4cc419a7bff98f171827621ee29834b5fbe3da1d1fe54c2de5247b5`
and `5097b2a3c73cde12b9dd27b667d74a1f2b9ab81a86260936a5f2522d4b2f7642`.
Replay artifacts and traces remain under
`/tmp/scpp-r2-customer-traversal.2JwQzvch`.
