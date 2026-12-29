# Runtime 2 scalar restricted-union collection review

Doc Status: planning

## Evidence at `9337f976a`

The probe declares `union Row { public int $n; public bool $ok; }`. Preview
and installed LLVM 2 agree on size 16, alignment 8, an active read of `n = 7`,
and `inactive_union_member` when reading `ok` in that state. LLVM 2 emits
`{ i64, [1 x i64] }`, with the active member in the first word and both
arms sharing the second word.

Native preview also stores the union in a vector and an integer-key hash.
A read worker delivers `7`. Reading the inactive arm fails and preserves the
prior batch result `99`. A writable vector grant selects `ok = true` and
the owner observes that change after join. A hash worker observes key
`13` and active value `7`. Installed LLVM 2 rejects the worker type with
`Caller job requires a supported vector or hash segment`. Ordinary vector
and hash storage independently fail with `Unavailable experimental buffer
layout: Row`. Empty, plain record, and scalar payload-enum slots already
have qualified installed descriptors.

[Union semantics and layout queries](../compact_layout_types.md) ·
[Compact provider gate](../../compiler/04_analyze/prepare/element_provider.php) ·
[LLVM layout and descriptor geometry](../../compiler/05_backend/emit_llvm_2/composition.php)

## Facts needed for a scalar overlay slot

Preparation already validates the trivial lifetime of every restricted-union
payload. A scoped collection proof could combine that with the settled
nominal declaration, exact plain `int` and `bool` arms in this fixture, and
the existing worker isolation check. The lowered descriptor would have to
validate an unmanaged union, its active word at field index zero, both
scalar arms at payload index one, and one overlay word. These facts give a
complete 16-byte slot with alignment 8. Copy and relocation can then
transport the tag and overlay together as one opaque slot, including tag zero
for an unset union. Neither operation needs to inspect the inactive bytes,
acquire an owner, or retire an arm.
Ordinary collection construction and replacement still need to publish only
after successful allocation and source evaluation.

The scalar payload-enum provider already admits inert tagged values with
`case_tag`, `active_cases`, and an unmanaged, composed layout. Its
descriptor can enumerate the emitted physical members because those members
have distinct positions. A restricted union's semantic arm names refer to
the same physical storage. Its descriptor would need to describe the tag
and the entire overlay once. Passing the semantic arm list to the existing
member-wise projection would describe overlapping storage as independent
fields.

[Prepared union payload rule](../../compiler/types/struct.php:1160) ·
[Common lowered layouts](../../compiler/05_backend/lowering/declarations.php:1038) ·
[Existing physical descriptor builder](../../compiler/05_backend/emit_llvm_2/composition.php:86)

## Access and joined leases

Existing field projection checks the active member for reads and nested
access. A whole-member write evaluates and converts its replacement before
storing the payload and then publishing the new active member. Unset state
and failed conversions retain their existing observable behavior. A slot
provider would serve those operations without changing the state check.

Existing fixed-batch and repeated-batch admission resolves live backing
identity after evaluating grants, checks logical bounds, and then compares
nonempty intervals. Overlapping readers are allowed. Any overlapping
writer rejects the whole batch before dispatch. Vector worker indexing
also checks the selected segment length. A union worker should reuse
these checks and the ordinary checked tagged exit and result delivery.

The review scope is the native-positive two-scalar union, the vector
read/write cases and the integer-key hash read. Verify ordinary collection
copy, growth and replacement before admitting worker grants, then verify
active and inactive reads, arm switches, overlap, bounds and preservation
of the previous result. Strings, retained owners and containers remain
ineligible as union arms. Nested or array overlays, managed elements,
detached union archive values and changes to worker language admission
remain outside this proof. No provider or admission change accompanies
this note.

[Checked field lowering](../../compiler/05_backend/lowering/scalar_ir.php:827) ·
[Fixed batch admission](../../compiler/05_backend/emit_llvm_2/parallel.php:196) ·
[Repeated batch admission](../../compiler/05_backend/emit_llvm_2/parallel_each.php:288)

## Installed qualifier

Common lowering carries the prepared slot geometry. LLVM 2 emits one trivial
16-byte descriptor for the tag and overlay, and both buffers and joined
workers use that geometry. The change qualifies dense vector grants in both
access modes and read grants over integer-keyed hashes. The ordinary union
field projection still checks the active member and publishes a new tag on
successful assignment.

`runtime_2/qualification/workers_threaded/check_scalar_union.py` compared 36
outcomes against native preview using installed Debug and Release with active
and sleep waits. The cross-unit cases cover vector and hash copy and growth,
replacement and failure, unset and inactive members, a write to the second
vector slot, an integer-keyed hash traversal, out-of-bounds grant admission,
and a rejected overlapping reader and writer. Failure preserves the prior
batch result. The overlap case also checks that the original arm survives.
The qualifier verifies the emitted record and whole-slot descriptor, and
checks that the launcher links the exact worker archive without application
native sources or helper bindings. The detached worker archive receipt was
`52e8c428ae7f7da4370361b158f382fbda2fc099202a58454f5cfe86155071a1`.

The scalar proof now uses the existing numeric scalar registry and accepts
Boolean alongside those numeric arms. The same one-word overlay also supports
read and exclusive grants on the existing dense integer- and text-keyed hash
providers. A cross-unit `uint8`/`float`/`bool` union confirms mixed-width slot
layout, text-key traversal, and arm writes observed through the original
hash. Overlapping aliases are rejected before writes to either key family,
preserving both values and the prior result. The expanded qualifier matched
48 installed/native outcomes across Debug, Release, active and sleep waits.
Nested and multiword overlays still require physical storage coverage.
