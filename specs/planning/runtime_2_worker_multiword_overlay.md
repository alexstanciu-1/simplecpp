# Runtime 2 worker grants over a multiword trivial union

Doc Status: planning

The [segment contract](../compiler_entry_v0_2.md#parallel-block-expressions)
admits read and write borrows of isolated elements whose providers keep
the original slots and their logical coordinates stable through join.
Hash grants add ordered, readonly keys. The [restricted union
contract](../compact_layout_types.md#restricted-unions) permits a trivial
inline record as an arm. A worker can mutate an already active arm
through an exclusive grant.

## Existing installed boundaries

| Scope | Existing focused qualification |
| --- | --- |
| Fixed and runtime-sized batches, caps and zero jobs | [Installed batch](../../runtime_2/qualification/workers_threaded/check_batch.py), [runtime-sized batches](../../runtime_2/qualification/workers_threaded/check_each.py), [named ranges](../../runtime_2/qualification/workers_threaded/check_range.py) |
| Plain isolated records, scalar and readonly text vector grants | [Record parity](../../runtime_2/qualification/workers_threaded/check_record_parity.py), [scalar vector grants](../../runtime_2/qualification/workers_threaded/check_vector_grants.py), [counted text grants](../../runtime_2/qualification/workers_threaded/check_text_grants.py) |
| Ordered hash grants, scalar payload enums and empty records | [Hash grants](../../runtime_2/qualification/workers_threaded/check_hash_grants.py), [payload enum grants](../../runtime_2/qualification/workers_threaded/check_read_enum.py), [empty stride](../../runtime_2/qualification/workers_threaded/check_empty_stride.py) |
| Single-word numeric or Boolean union overlays | [Scalar union qualifier](../../runtime_2/qualification/workers_threaded/check_scalar_union.py) |
| Failure disposal in both wait policies | [Startup](../../runtime_2/qualification/workers_threaded/check_batch.py) observes partial startup, retry and exactly-once joining. [After-join delivery](../../runtime_2/qualification/workers_threaded/check_join_delivery.py) observes ordered failure selection and release, plus preserved destination and committed writes after result allocation failure. |

These witnesses use verified standard vector or dense hash layouts. A
readonly text vector borrow is explicitly qualified. Its provider does
not supply mutable text values or arbitrary managed records; an isolated
scalar or recursively isolated record is the ordinary source boundary.
The Runtime 2 caller also requires a local canonical vector or hash and its
verified structural projection. General storage families such as sparse
providers would need their own stable grant and logical-coordinate evidence.
The existing sparse cursor receipt establishes traversal, independently of
worker borrows. See [installed Runtime 2 worker
readiness](v0.2_release/runtime_2_alpha_joined_review.md#r01-carriers-and-r04-waits-on-c8b76ce74).

## Bounded provider gap

The cross-unit witness uses `data struct Pair { public int $left; public
int $right; }` and `union Row { public Pair $pair; public bool $ok; }`.
It stores three rows in a vector and gives workers disjoint ranges for a
nested write and a read. Distinct modes exercise an inactive arm and a
late overlap. The app preserves a prior batch result of `[99]` on
failure and prints the original first row from `finally`.

Native preview `e0cb73aca22cda4b4cd609fdb8ef8ab6d88395a7` emitted
the unchanged sources to C++. On Clang 18, both `-O0 -g` and
`-O2 -DNDEBUG` matched all three transcripts with active and sleep waits.

| Case | Exit | Stdout | Stderr |
| --- | --- | --- | --- |
| Disjoint writer and reader | 0 | `24:8\|25\|25` | Empty |
| Inactive arm read | 1 | `24:8\|20\|99` | `inactive_union_member` |
| Overlapping reader and writer | 1 | `24:8\|20\|99` | `Overlapping read and write segments` |

Installed Runtime 2 at `77b34995773f4b7524c3cbb6d1227b37fdcde522`
builds the union locally, emits `%r_Row = type { i64, [2 x i64] }`, and
prints `24:8|25` after the same nested write in Debug and Release. The
ordinary `vector<Row>` storage-only control independently fails with
`Unavailable experimental buffer layout: Row`. The two-worker program
stops on the named parameter admission gate in both modes. The diagnostic
branch refers to an undefined `$record_grants` and therefore prints a PHP
warning followed by `Caller job requires a vector segment of int`, even
though the verified worker package is active. The correct condition is the
already-set `$worker_pool`. The denial and the diagnostic defect are
separate. No unsupported worker is dispatched.

The SDK was freshly staged with `--boxed-sdk --cooperative-async`. Its
worker provider was explicitly activated using `publish_worker_probe.php
--activate`, then its publisher sources were detached. Catalog SHA-256
was `6fe811a01d38f4191f25b7dd206e26e65f0184380ce77aa59b1908889893afdf`.
The worker package was
`726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03`
with archive
`0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f.a`.

The witness uses the [existing native and launcher helpers](../../runtime_2/qualification/workers_threaded/check_record_parity.py).
For the installed rejection, run the disposable SDK's
`scpp build "$WORK/union-range"` with and without `--release`. For
the two smaller controls use `union-storage` and `union-local` in the
same command. For the native programs, set `SCPP_MT_WAIT=active` or
`SCPP_MT_WAIT=sleep` and pass zero, one or two arguments.
[Witness sources and installed stderr](/tmp/scpp-r2-r04-provider-next.YCiAZ12O/union-range) ·
[Native baseline transcript](/tmp/scpp-r2-r04-provider-next.YCiAZ12O/native.log) ·
[Source staging helper](/tmp/scpp-r2-r04-provider-next.YCiAZ12O/verify.py)

## Proposed boundary

[Physical preparation](../../compiler/types/physical_storage.php) fixes
`scalar_union_overlay` at 16 bytes with alignment 8 and requires every arm
to be a scalar. The Element provider and [worker admission](../../compiler/types/segment.php)
both consume that proof. Lowering already derives the number of overlay
words for local unions independently, compares that derived width to the
prepared slot when present, and projects nested fields using the usual
union selection guard. Existing [descriptor emission](../../compiler/05_backend/emit_llvm_2/descriptors.php)
uses the verified stride and alignment to describe the union as one
trivial slot. The [worker GEP](../../compiler/05_backend/emit_llvm_2/parallel.php)
already uses the emitted whole record type when that proof exists.

For this shape, extend the prepared overlay proof to a trivial, isolated
inline record built from already admitted word fields. Use the maximum arm
extent rounded to words, plus the same tag word and existing 8-byte
alignment. Keep the lowering equality check, and validate both buffer
stride and typed worker projection in the new qualifier. The slot has no
active-arm cleanup, and moving or copying the tag and overlay together
does not acquire an owner. The existing member-selection check precedes
access and keeps nested writes within the current arm. The evidence
supports a provider capability expansion through existing data and worker
ABIs. It does not require a change to the tagged encoding, scheduler or
archive schema.

Start with dense vector storage and coexistence of read and write
grants. Add counted allocation denial for an unpublished vector change,
the inactive-arm failure and disjoint/overlap controls under both waits,
and a warm layout edit and restoration. Qualify the integer/text-key hash
extension separately if it fits the same verified columns. Arrays,
managed arms, inherited or polymorphic layouts, alignment above eight,
custom providers and detached nominal union values fall outside this
slice. No admission or physical representation changes accompany this
note.

## Installed qualification on `7d3536db5`

The implementation admits base-free inline record arms with direct signed
integer word fields. It derives the arm width with the existing physical
record geometry, enforces the existing frame-size bound, and verifies that
the prepared width matches the lowered overlay. The descriptor and worker
view keep their existing formats. The grant diagnostic now uses the
active worker-pool fact.

The extended [scalar union qualifier](../../runtime_2/qualification/workers_threaded/check_scalar_union.py)
matched 60 installed/native runs. Twelve of these exercise the multiword
fixture in Debug and Release under active and sleep waits. The write
starts at a nonzero grant offset and indexes the second slot in that
grant. After join the two results retain submission order. In both
failure paths the prior result and both observed values survive. The
qualifier checks the exact 24-byte, 8-byte-aligned trivial descriptor,
typed LLVM GEP, pinned detached worker archive and empty native source
inventory.

| Case | Exit | Stdout | Stderr |
| --- | --- | --- | --- |
| Disjoint writer and reader | 0 | `24:8:8\|20:45\|45:27` | Empty |
| Inactive arm read | 1 | `24:8:8\|20:40\|99` | `inactive_union_member` |
| Overlapping reader and writer | 1 | `24:8:8\|20:40\|99` | `Overlapping read and write segments` |

The warm control changed the inline record from two to three words,
observed the 32-byte union descriptor, rejected an ownership-bearing
arm and an out-of-scope mixed-width record grant, then restored the
original 24-byte descriptor and identical executable bytes in both modes.
The first denial kept the source lifetime restriction. The second gave
the expected supported-vector-or-hash diagnostic without a PHP warning.

The final SDK matched all 340 compiler inputs at
`7d3536db51780023485600d0937053d05e2f92f8`. Its target facts, installed
catalog, worker receipt and archive stayed at the pins above.

```sh
WORK=/tmp/scpp-r2-r04-provider-next.YCiAZ12O
NATIVE=/home/alexv/__AI/simple_cpp/simple_cpp_04
XDEBUG_MODE=off python3 -B runtime_2/qualification/workers_threaded/check_scalar_union.py \
  "$WORK/final-sdk" /tmp/scpp-r2-r04-overlay-recheck "$(cat "$WORK/final-worker.pin")" \
  --native-checkout "$NATIVE" --native-archive "$NATIVE/build/clang/libscpp_runtime.a" --clang clang++-18
```

[Final qualifier log](/tmp/scpp-r2-r04-provider-next.YCiAZ12O/qualification-final.log) ·
[Warm layout and rejection controls](/tmp/scpp-r2-r04-provider-next.YCiAZ12O/layout-edit.log)

## Mixed-width trivial arm parity

Frozen Preview `e826418d3cca00c49e01da3d9712c06af550a586` and the installed
Core worker SDK at `e2f792270a58fad94d2cbec60cdb9a5ab48792e6` both reject
`read_segment<Row>` when Row owns a `string` field or has a nullable `int`
field. Both report `Segment requires isolated inline elements`. The
ordinary signed record control passes in active and sleep modes and keeps
its previous result after a rejected range.

The mixed-width variant of the existing multiword fixture changes
`Pair.left` to `int16` and initializes it with `(int16)7`. `Pair.right`
stays `int`, and the other arm of `Row` stays `bool`. On the original
installed SDK, the local layout and field reads agreed with Preview at
`24:8:8|7|20`. Its vector-only reduction failed with
`Unavailable experimental buffer layout: Row`, while Preview counted
three entries. The joined fixture failed at both named worker signatures
in installed Debug and Release. Preview accepted the same source and
produced all three published multiword traces under both waits. The
vector-only reduction locates the missing proof in canonical Element
storage before worker admission.

At `3f27357c2d14f58c866fab5c8bf38c117546211e`, common physical preparation
accepts `int16` alongside `int` in an isolated inline integer record arm.
It computes the ordered field offsets and checks 8-byte word spacing,
alignment and the existing extent bound before publishing the established
union descriptor. The runtime keeps the existing tag, active-arm checks,
24-byte stride and typed worker projection. The staged compiler input
digest is `6c608af92031674f49a10b7b11b411ee5237c77137ae9f4876963b3fbf1adabf`.
The selected worker publication remained
`b2d6a18c4883f3d30afd447fe80501ea6597e998ec7b94ad7932ef451e76d5cf`.

The existing [scalar-union qualifier](../../runtime_2/qualification/workers_threaded/check_scalar_union.py)
passed 72 comparisons, including the original all-`int` control and the
new mixed-width disjoint write, inactive arm and overlap cases in Debug
and Release under active and sleep waits. A warm cross-unit edit grew
`Row` to a 32-byte stride. Deleting its declaration preserved the last
successful executable and manifest. Restoring the source returned the
24-byte layout. The recovered executable matched its original bytes, and
both the executable and manifest matched a clean build after restoration.
Other field kinds and managed arms remain outside this qualification.

[Managed negative controls](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/report.json) ·
[Preview and original worker comparison](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/mixed-width-report.json) ·
[Local and vector-only reductions](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/storage-report.json) ·
[Qualified SDK](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/postfix-sdk.json) ·
[72-comparison replay](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/full-qualifier.log) ·
[Warm recovery](/tmp/scpp-r2-r04-segment-e2f.td86xyHw/warm-report.json)
