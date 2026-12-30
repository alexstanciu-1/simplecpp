# Runtime 2 worker inline record parity

Doc Status: planning

On `525b97ea2`, the installed launcher matched the native C++ reference for
the published `parallel_segments` and `parallel_numeric` fixtures, plus the
published Point read-only worker relay. The fixtures cover mixed-width and
nested inline records, reference forwarding, checked ranges, overlap and
failure cleanup. The qualifier checks 66 reference outcomes against both
installed build profiles and both wait policies for 264 comparisons. The
relocated SDK links the selected worker archive with its sources detached.
[Reproducer](../../runtime_2/qualification/workers_threaded/check_record_parity.py)

## Empty record boundary

An empty `data struct Row {}` is admitted as a local value. A probe that
adds one Row to `vector<Row>` and calls `count` through a
`read_segment<Row>` returns 1 in the native C++ reference. The installed
launcher rejects the worker parameter with
`Caller job requires a supported vector or hash segment`. Removing the
worker and counting the same vector directly exposes the earlier storage
boundary, `Unavailable experimental buffer layout: Row`.

Layout observations for an empty record and an inline pair of that record
show the current target differences.

| Build | Empty size and alignment | Pair size and offsets |
| --- | --- | --- |
| Native C++ reference | `1:1` | `2:0:1` |
| Installed Runtime 2 LLVM | `0:1` | `0:0:0` |

The layout queries observe target layout. A dense buffer requires a verified
slot stride and computes its capacity limit using that stride. The private
exact unique allocation separately reserves one byte for a fieldless payload.
[Layout queries](../compact_layout_types.md#layout-queries) · [Buffer storage](../buffer_storage.md) · [Private exact unique payloads](../native_abi.md#runtime-2-private-exact-unique-payloads)

An ordinary detached archive can report the layout of its private empty
record through an integer result. This probe returned size zero and
alignment one in both installed profiles, agreeing with the consumer's
local empty record. A checked `result<Empty>` export was rejected before
publication. The adjoining one-field readonly record control published
through `ordinary-inline-record-v1` and delivered its field value 5 to a
detached consumer in both profiles. The contract requires a nonempty field
list. The detached scalar result carries the observation alone. A
positive inline element stride and an empty inline record archive value
would require separate physical and publication decisions.
[Ordinary binary exports](../authored_libraries.md#ordinary-binary-exports)

## Empty record stride evidence on `f22a668dd`

The source rule for a worker segment admits scalars and recursively isolated
structs without bases or methods. A fieldless `data struct Row {}` meets that
isolation test. Native preview `e0cb73aca` admits local rows, their collection
construction, and named read/write grants plus an inline write grant. The
installed launcher rejects both named grant types with `Caller job requires a
supported vector or hash segment`. The isolated vector construction also fails
at the compact layout gate. [Parallel block expressions](../compiler_entry_v0_2.md#parallel-block-expressions)

The same native source was emitted to C++ and built with `-O0 -g` and
`-O2 -DNDEBUG` against the same prebuilt native runtime. All five vector outcomes matched under active
and sleep waits. The leftmost output reports size and alignment. The rightmost
output reports the count and contents of the destination result vector.

| Source case | Exit | Output | Diagnostic |
| --- | ---: | --- | --- |
| Overlapping readers and a disjoint writer through an alias | 0 | `1:1\|4:4:0\|3:2:2:11` | |
| Overlapping reader and writer through an alias | 1 | `1:1\|4:4:0\|1:99` | `Overlapping read and write segments` |
| Overlapping writers through an alias | 1 | `1:1\|4:4:0\|1:99` | `Overlapping exclusive segments` |
| Tail-empty writer, empty-vector reader and a nonempty writer | 0 | `1:1\|4:4:0\|3:10:0:11` | |
| Offset one into an empty vector, even at length zero | 1 | `1:1\|4:4:0\|1:99` | `Segment bounds` |

A string-key hash uses the same source isolation rule. Native preview returns
`1:11` for its disjoint read/write grants through an alias. Installed Runtime 2
rejects both hash worker parameters. The native source writer fixtures observe
their grants with `count`. A separate source whole-slot copy reaches
`Unsupported scalar lowering: ast_index_assignment` on native C++. A direct
native C++ observer then exercises the real slot operations. A checked read in
one grant and a checked write in a disjoint grant address adjacent `Row` objects,
and the out-of-bounds index raises `Segment index`. This observer uses
`sizeof(Row)` through the existing native borrow contract in both build modes.

There is no qualified Runtime 2 Element descriptor for this shape. The installed
worker's record gate and the compact provider's lifetime and fixed-slot gates
require a nonempty field list. The LLVM 2 descriptor geometry independently
rejects a fieldless aggregate. The canonical descriptor carries one stride and
alignment, and the worker projects positions with the actual record LLVM type.
Heap bounds divide by a validated positive stride. Simply publishing stride one
would leave typed worker projection stepping by the zero-sized LLVM aggregate.
[Worker grant gate](../../compiler/types/segment.php) · [Element provider](../../compiler/04_analyze/prepare/element_provider.php) · [Descriptor geometry](../../compiler/05_backend/emit_llvm_2/composition.php) · [Worker projection](../../compiler/05_backend/emit_llvm_2/parallel.php) · [Buffer geometry](../buffer_storage.md#dense-storage)

The emitted Runtime 2 local has `%r_Empty = type { }` and the pair has two such
fields. The size query uses GEP over those types and returns zero. The adjacent
one-byte record control instead emits `{ i8 }`, a canonical descriptor with
stride and alignment one, and typed worker GEP over that record. Its source
field update prints `1:1|0:7|1` on both backends. This verifies the physical
contract for the one-byte type. The empty type remains separate.

## Alpha layout decision

Alpha uses size one and alignment one wherever an empty record is stored.
Use the same canonical LLVM type for standalone values, embedded fields,
buffer elements, and worker segment projection. Publish the matching element
stride and alignment through the existing descriptor path. Qualification must
cover local layout queries, adjacent embedded fields, vector and hash storage,
checked worker bounds, aliasing and rollback. The exact unique allocation rule
already reserves the byte. Detached ordinary record export still requires a
nonempty field list.

At `81cd6f4ca`, the joined LLVM 2 SDK agrees with native for local `1:1` and
the embedded pair's `2:0:1` layout. Its verified vector, hash and worker
descriptors use the new geometry. Debug and Release pass both wait modes,
overlap and checked bounds cases, and the installed indexed-copy control.
Warm source callers recompile when a contributing field layout changes.
The detached test exports only an integer, so an old archive keeps the
private layout it was compiled against. Rebuilding the source creates a new
pin that observes one-byte records. Restoring the previous pin recovers the
old compiled behavior without transporting any empty record across the ABI.

[Focused reproducer](../../runtime_2/qualification/workers_threaded/check_empty_stride.py)
