# H03 cooperative collection delivery

Doc Status: planning

## Original fixture and boundary

The original [producer](../../../compiler/tests/compiler_capabilities/async_delivery_provider.phs)
and [transport consumer](../../../compiler/tests/compiler_capabilities/async_delivery.phs)
exercise these ordinary two-unit calls. The table lists generic arguments
in source order, which places a hash's value type before its key type.

| Producer | Result | By-value collection input |
| --- | --- | --- |
| `list_int` | `vector<int>` | `vector<int>`, locally incremented |
| `list_text` | `vector<string>` | |
| `int_table` | `hash<int,int>` | `hash<int,int>` |
| `table` | `hash<int,string>` | |
| `text_table` | `hash<string,string>` | |
| `names` | `hash<string,int>` | |
| `small_table` | `hash<byte,int>` | |

The unchanged collection producer bodies and original transport call
sequence pass on both frozen native previews. On installed Wide at
`30efc68accb12e4ec2fe86de31c7c790a94018d7`, all seven result
declarations have the same `Unpublished async result` denial in Debug
and Release. `int_table` independently denies its by-value
`hash<int,int>` parameter, also when the function returns a plain integer.
Removing suspension for the synchronous control delivers every listed
collection in both installed modes. The already-admitted cooperative
input controls run on both previews and both installed modes. Mutating a
by-value `vector<int>` and `hash<string,int>` in the producer yields
`4|2|changed|prior`. The latter therefore has qualified capture but still
needs outgoing delivery for `names`.

## Integer and text vectors

The first group uses the installed application's canonical vector record
and its one compact `items` field. Both outputs use the existing 16-byte,
8-aligned owner header. The integer field uses the word provider. The
text field uses the canonical counted-text provider, which also owns
release of heap-backed elements. The producer's pending return, the
suspended caller's typed result place, and the blocking caller's fresh
result place use that same owner representation.

Lowering checks the exact physical member and records the existing
member cleanup for each active suspension. The producer keeps its
pending vector in its own frame while a finalizer can suspend or replace
the return. Only a successful terminal edge delivers it to caller
staging. Existing initialized-destination operations publish the
successful staged vector. A replacement exception or failed wait retires
the pending vector along with the remaining active frame slots. The
scheduler still sees its existing status and word fields and keeps its
published archive generation. The original `list_int` argument keeps
its caller-to-producer snapshot and transfer rules.

The [focused qualifier](../../../runtime_2/qualification/authored_scheduler/check_vector_results.py)
builds the exact original vector producers and a separate caller via
the installed launcher.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_vector_results.py \
  "$installed_wide" "$new_work"
```

Debug and Release each passed seven normal and replacement cases
matching the frozen C++ and LLVM native previews, five host wait failure
cases and three denied types. Cases cover both wait forms, independent
integer input mutation, unused owned results, a checked replacement in
the original producer, relay replacement, and wait failure after either
producer stages the text result. The ordinary blocking catch and
finally preserve a prior heap-backed vector on a failed second or third
wait. The entry-level wait control reports the existing checked host
error after draining suspended frames. LLVM verification and manifests
confirm the private scheduler link, and libc is the application's only
dynamic dependency.

The counted process allocator injected 14 failures in the suspending
relay case, ten in the blocking integer case including discarded text,
and twelve in the blocking text case per build mode. All runs ended
with zero tracked live allocations. The protected caller observed the
previous vector in seven relay and six blocking text cases. The
qualification uses allocation counts rather than sanitizer results.

The installed Wide catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The scheduler publication is
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`
with archive
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
The two native SDK pins are
`ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
and `d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924`.

## Compact hash delivery

The hash slice starts from joined `905bb0a4f9d2566e0083adc8a02813301196d3c4`.
All five hash result types use four 16-byte, 8-aligned compact owners
in order at offsets 0, 16, 32, and 48 for keys, values, cached hashes,
and buckets. Cached hashes and buckets use the word provider in each
case. The verified key and value provider pairs are `i64/i64`,
`string/i64`, `string/string`, `i64/string`, and `i64/u8`.
The original `small_table` retains its byte-width value provider.
The collection frame plan verifies member order, provider, compact
header mode and lack of an inline extent, then reuses the ordinary
member operations to initialize, move, and retire each owner.

The only newly admitted by-value input is the `hash<int,int>` for
`int_table`. It snapshots the argument at its written evaluation
position. Frame allocation must succeed before the maker takes the
snapshot's owners and resets the caller-owned temporary. The caller's
original hash remains ordered and independently mutable. Pending
hash results use the same staged return protocol as the vectors.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_hash_results.py \
  "$installed_wide" "$new_work"
```

Installed Debug and Release pass the extracted original complete
collection transport, with all producer and consumer lines preserved.
The eight further controls match both native previews and exercise
by-value mutation, key order, both wait forms, replacement, and
heap-backed keys and values with counted NUL bytes. Four permanent wait
failures exercise cleanup after staging, including preservation in a
blocking caller and ordinary terminal propagation. Both modes also
deny borrowed hash input, an unqualified Boolean-valued result and a
composed falseable hash result.

The counted allocator denied all 164 observed acquisitions per build
mode across four paths. All reports contained zero tracked live
allocations. The prior hash was observed in the caller's `finally`
for 106 of those cancellations. The vector qualifier also passed both
modes against the same staged compiler. The complete unchanged H03
fixture still stops at checked unique results and `nullable<R>` on
this combined baseline.

[Installed hash qualification](/tmp/scpp-r2-h03-hash.wd8jexm9/final.log) ·
[Native C++ comparison](/tmp/scpp-r2-h03-hash.wd8jexm9/native-cpp.log) ·
[Native LLVM comparison](/tmp/scpp-r2-h03-hash.wd8jexm9/native-llvm.log) ·
[Vector controls](/tmp/scpp-r2-h03-hash.wd8jexm9/vector-regression.log)

[Baseline runs](/tmp/scpp-r2-h03-collections.lOQ0pqd6/installed.log) ·
[Installed vector qualification](/tmp/scpp-r2-h03-collections.lOQ0pqd6/targeted.log) ·
[Native C++ comparison](/tmp/scpp-r2-h03-collections.lOQ0pqd6/targeted-cpp.log) ·
[Native LLVM comparison](/tmp/scpp-r2-h03-collections.lOQ0pqd6/targeted-llvm.log)
