# Runtime 2 worker grant inventory and nested scalar enum records

Doc Status: planning

The [parallel contract](../compiler_entry_v0_2.md#parallel-block-expressions)
uses compiler-verified borrowed slots and requires an isolated element.
Worker helpers cannot acquire arbitrary owners or let a segment escape.
The [release lifetime corpus](../../compiler/tests/compiler_capabilities/release/lifetime.py)
explicitly denies a record with managed text as a worker element.
Installed Runtime 2 has a separately qualified readonly text-vector
exception with checked access to counted bytes. See the [retained worker
evidence](v0.2_release/runtime_2_r04_retained_replay.md).

## Current provider inventory

At `14553ca2619a9758d69e742f3407a35afc6aabac`, an installed Core SDK
staged with `--boxed-sdk --cooperative-async --threaded-workers` matched
the native preview's unchanged multi-unit worker corpus from
[`mt_segments_native.py`](../../compiler/tests/mt_segments_native.py)
in PHP, C++, JavaScript, and Python source flavors. Each installed flavor
matched `35351356119911223344213171433032151515219419344` in Debug and
Release under active and sleep waits. The worker corpus includes borrowed
Point fields, mixed jobs, balanced ranges, aliases and runtime-sized
batches. The earlier [installer matrix](v0.2_release/runtime_2_worker_sdk_activation.md)
covers the frozen release worker program.

| Shape or operation | Native preview and installed threaded SDK |
| --- | --- |
| Readonly text-keyed hash grants with isolated values | Both accept embedded-NUL key equality and a direct byte index through the borrowed key. Overlapping readers see the same slot. A failing key index reports `sequence_index_out_of_range` and preserves the prior result. |
| A copied text hash key as an owned worker local, or a call to `strlen` on that key | Both deny these with the existing worker-local or checked-helper rule. |
| Readonly `vector<string>` | The tested native preview rejects the managed element. The installed SDK keeps its separately qualified readonly path. |
| Writable text vector, readonly hash with text values, records with owned text or authored destructors, payload enums with text | Both deny them at `Segment requires isolated inline elements`. |
| General provider activation | The preview's generated collection bindings declare read and write borrows independently. Installed application admission requires a verified standard vector or dense hash projection. A source receipt for sparse iteration does not establish sparse borrow storage, stable original-slot mutation or a common alias coordinate map. |

The observations support the existing isolation boundary for owned
values. Extending it would require a decision about which owned fields
may be observed through a shared read borrow, and who owns lifetime
protection, allocation and failed replacement for mutable grants.
No such extension is required for the native-positive case below.

## Native-positive nested enum record

A [data struct Row](../../runtime_2/qualification/workers_threaded/read_enum_nested/types.phs)
holds an integer and a scalar-payload `Reading` enum. Ordinary vector
construction, copy and enum extraction work before worker admission.
On the unchanged Core compiler both `read_segment<Row>` and
`segment<Row>` reject with `Caller job requires a supported vector or
hash segment`. Native preview `e0cb73aca22cda4b4cd609fdb8ef8ab6d88395a7`
accepts the same keyed record literal and joined workers.

On product commit `f55cd9bcf382a116e5e381b61d204a428178747e`, recursive
record admission reuses the existing scalar-payload enum proof. It still
requires isolated types and the existing verified Element layout.
Worker operations continue to use ordinary projected fields. The
containing Row has stride 24, alignment 8 and enum offset 8. The
emitted Row descriptor delegates the second field to the existing
16-byte Reading descriptor, and the worker GEP uses the ordinary
typed Row. The worker never copies or matches an enum itself. Hash and
vector borrows retain their existing logical coordinates and readonly
key policy. The unchanged worker interface and archive are
`726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03`
and `0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f.a`.

The [cross-unit fixture](../../runtime_2/qualification/workers_threaded/read_enum_nested/main.phs)
observes five cases with both wait policies. The first columns of the
vector traces report layout and the retained snapshot. Reading enum
cases after join also observes that the payload was preserved.
The installed qualifier matched all 20 new outcomes and 64 top-level enum
regressions. A second native C++ build of the new source at `-O0 -g` and
`-O2 -DNDEBUG` matched both installed modes under each wait policy.

| Case | Exit | Stdout | Diagnostic |
| --- | --- | --- | --- |
| Disjoint vector read and write | 0 | `24:8:8\|11:1\|8:42\|13:1\|13:8` | |
| Aliased overlapping grants | 1 | `24:8:8\|11:1\|8:42\|11:1\|99` | `Overlapping read and write segments` |
| Late grant bounds failure | 1 | `24:8:8\|11:1\|8:42\|11:1\|99` | `Segment bounds` |
| Worker indexing failure after admission | 1 | `24:8:8\|11:1\|8:42\|13:1\|99` | `Segment index` |
| Disjoint text-keyed hash grants | 0 | `1\|13\|13:8` | |

The overlap and bounds denials preserve the original cells and result.
After a worker has started, result rollback preserves `[99]` while a
completed sibling write remains visible. The snapshot retains its enum
values in all cases. Changing a nested enum arm to managed text remains
denied on both compiler families. This slice uses existing tagged
layout, collection lifetime and numeric worker ABI.

```bash
WORK=/tmp/scpp-r2-r04-general-grants.Qg6qFt2c
NATIVE=/home/alexv/__AI/simple_cpp/simple_cpp_04
XDEBUG_MODE=off python3 -B runtime_2/qualification/workers_threaded/check_read_enum.py \
  "$WORK/candidate" /tmp/scpp-r2-nested-worker-recheck \
  --native-checkout "$NATIVE" --native-archive "$NATIVE/build/clang/libscpp_runtime.a" --clang clang++-18
```

[Inventory and provider probes](/tmp/scpp-r2-r04-general-grants.Qg6qFt2c) ·
[Original source corpus by flavor](/tmp/scpp-r2-r04-general-grants.Qg6qFt2c/flavors.log) ·
[Before and after compiler inputs](/tmp/scpp-r2-r04-general-grants.Qg6qFt2c/attestation.log) ·
[Native build modes](/tmp/scpp-r2-r04-general-grants.Qg6qFt2c/native-modes.log) ·
[Enum qualification](/tmp/scpp-r2-r04-general-grants.Qg6qFt2c/qualification.log)

## General provider admission in frozen Preview

Frozen Preview `e826418d3cca00c49e01da3d9712c06af550a586` exposes source worker
borrows through verified vector and hash providers. The compiler's only
concrete implementations of the read and write segment interfaces appear in
the generated vector and hash types. The installed Preview SDK verifies the
`segment_storage` flag against its shipped segment header, accepts exactly
the standard vector and hash bindings, and checks their physical field
order. Ordinary archive methods can publish collection capabilities without
acquiring one of those standard identities. `published_collection` resolves
its native provider through that identity before the worker grant check.

The matched check used native Preview source compilation, the sealed
Preview C++ SDK `7fa09a8a088c73b0d49fdebbc4b852cf9aa3f684f1426c949e74aceccdc674a6`,
and installed Runtime 2 at `e2f792270a58fad94d2cbec60cdb9a5ab48792e6` with
worker publication
`b2d6a18c4883f3d30afd447fe80501ea6597e998ec7b94ad7932ef451e76d5cf`.
The ordinary verified vector and hash control returned `11:28:34|11:28`.
An alias overlap returned status 1 with `Overlapping read and write
segments` and preserved both the prior result and vector values
(`99|11:23`). Those traces matched under active and sleep waits and in
installed Debug and Release. An authored record containing `vector<int>`
read its own values normally. None of the four named or inline read and
write worker forms could use that record itself as its storage provider.
Both Preview paths reported `Segment requires a matching local vector or
hash`. Runtime 2 reported `Caller job requires a local vector or hash with
a verified segment layout`.

The stronger test reused the `Values<T>` source library from Preview's
existing `sdk_records.py` witness. The record implements `List<T>` and
`Appendable<T>` and owns a real buffer. Its ordinary count and index
operations returned `1:42` on both toolchains through a source dependency.
Both toolchains independently published the record to a verified ordinary
archive. After the provider source was detached, the ordinary operations
still returned `1:42`. A named worker's read grant was rejected with the
same diagnostics through either delivery route.

The observed boundary establishes no additional Alpha Preview-positive
provider gap. A future general provider would need a source-visible
publication with separate readonly and writable grants, a stable original
slot and key lifetime through join, and a shared backing identity and
logical coordinate map for admission across aliases. A traversal receipt
establishes none of those worker guarantees by itself.

[Native and installed comparison](/tmp/scpp-r2-r04-provider-e2f.RJy8xb3g/report.json) ·
[Source and detached publication comparison](/tmp/scpp-r2-r04-provider-e2f.RJy8xb3g/publication/report.json) ·
[Provider comparison driver](/tmp/scpp-r2-r04-provider-e2f.RJy8xb3g/audit.py) ·
[Publication driver](/tmp/scpp-r2-r04-provider-e2f.RJy8xb3g/published-provider.py)
