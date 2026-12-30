# Runtime 2 P01 selector model allocation evidence

Doc Status: planning

## Original replay

The unchanged [selector_model](../../../compiler/tests/fixtures/lowered_ir/selector_model)
application rejects in installed Wide Debug and Release at
`48ccf3c489b279e5936241cfec5e9b180c25b47c`. Both build commands exit
with status 1 and report `runtime_2 requires memberwise transfer`.
Neither publishes an application executable. The native reference matches
the source and manifest hashes. Its archived Preview executable exits
with status 0 and both streams empty, as independently rechecked.

The Wide compiler input digest is
`836e56ab18a5194c4fe7583d261db74297b5afd25411920e583af64ad6b8ba91`.
The native reference is pinned by
`2d01f6b2bf72d875b284761a2fbc79a856770271cd8ddf562c105e4d2874f325`.
[Installed replay](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/replay/report.json)
· [Wide stage attestation](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/wide.json)
· [Native reference](/tmp/scpp-r2-p01-differential.e2v0qCEE/native-exact/reference.json)

## Allocation route

The first failing operation is `new Invoice()` in `make_invoice()`.
LLVM 2 emitter instrumentation in a disposable copy shows `r_Invoice`
registered as an owned layout with `discount` and `same_discount` as
`shared` fields. The allocation receives `initial_value=s1`,
`default_layout=null`, and `constructing=false`. The guard rejects that
aggregate transfer before application linkage.

`Invoice` has a base, so its prepared type declines inline layout.
`managed_record()` uses that inline eligibility and the prepared managed
storage fact. The resulting heap layout has `has_native_fields() ==
false` despite its direct shared handles. The constructorless `new`
route in `write_owner()` uses that predicate to choose memberwise
initialization. `construct_owner()` also recognizes direct shared
fields and selects the existing memberwise route. The explicit empty
constructor control retains the original `r_Invoice` field map but
changes the allocation to `initial_value=null`, `default_layout=r_Invoice`,
and `constructing=true`.
[Original allocation trace](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/diagnostic-exact.diagnostic.err)
· [Explicit constructor trace](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/invoice-explicit.diagnostic.err)
· [Inline eligibility](../../../compiler/types/struct.php#L225)
· [Managed record predicate](../../../compiler/05_backend/lowering/declarations.php#L1322)
· [Default allocation route](../../../compiler/05_backend/lowering/owners.php#L621)
· [Explicit constructor route](../../../compiler/05_backend/lowering/methods.php#L119)
· [Emitter guard](../../../compiler/05_backend/emit_llvm_2/ownership.php#L460)

## Adjacent source controls

The reductions below use ordinary source construction. Each runs in a
separate scratch project. The explicit constructors and executable
assertions belong to these controls. The original P01 fixture and its
native oracle remain byte-identical.

| Control | Frozen Preview C++ and LLVM | Installed Wide Debug and Release |
|---|---|---|
| Root class with one shared field and implicit construction | `empty\|17` | `empty\|17` |
| The same class and constructor with an added scalar base | `empty\|17` | Build exits 1 with the memberwise transfer diagnostic |
| The same derived class with an explicit empty constructor | `empty\|17` | `empty\|17` |
| Original Invoice field map with an explicit empty constructor, then set the discount and inspect its identity | `17\|23\|true\|0` | `17\|23\|true\|0` |
| Derived class with an inline scalar record and a nullable integer | `17\|true` | `17\|true` |
| Derived explicit constructor that assigns two aliases to one shared payload, then throws | `body\|drop\|construction failed\|17` | `body\|drop\|construction failed\|17` |

Every executable shown exits 0 with empty stderr. The installed control
binaries each list only `libc.so.6` as a dynamic dependency. The throwing
control retires the shared payload once and preserves the caller's prior
value. These controls narrow the fault to selecting an aggregate
transfer for constructorless derived owners with direct shared fields.
The supported explicit construction route already has the required
layout and cleanup facts.
[Scratch fixture and build logs](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf)
· [Native C++ controls](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/preview-cpp.log)
· [Native LLVM controls](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/preview-llvm.log)
· [Throwing constructor controls](/tmp/scpp-r2-p01-selector-transfer.WBEawVlf/preview-rollback-llvm.log)
