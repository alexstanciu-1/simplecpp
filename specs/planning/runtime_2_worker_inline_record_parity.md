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
