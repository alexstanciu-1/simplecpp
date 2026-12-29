# Runtime 2 indexed replacement in generic record exports

Doc Status: planning

At joined `26ee12138f6dce5955bf501d03fa21b995c0e35d`, the ordinary
packed Core SDK rejected publication of the unchanged provider from
[the Preview record matrix](../../../compiler/tests/compiler_capabilities/libraries/records.sh)
at `Unsupported Runtime 2 member projection: Box::replace`. Both installed
build modes reported the same first denial with the original source client
as well. The frozen Preview C++ and independent LLVM SDKs built that
provider, then ran the original client with its source dependency and with
the detached package after changing the dependency path and removing the
provider source path. Each run printed
`0changed1alphaabc8xy6alphacaughtrollback9changedchanged86`.

The [ordinary library contract](../../authored_libraries.md#static-collection-contracts)
includes `IndexReplaceable<V,K>`. The one-field compact `Box<T>` uses an
owned integer index and an owned Element operand. Its verified tagged
projection already describes the receiver, both operand descriptors,
buffer layout and stride, replacement transfer, and checked void
delivery. The compiler change admits that exact combination and reuses
the existing transfer, rollback and import paths. The record descriptor
remains tagged version 4. The compact32 field remains 16 bytes on the
qualified target.

The installed record verifier admits one Element binder and one compact
member. The earlier `Values<T>` source and detached archive control uses
size, positional read and append. The fixed candidate advances the full
unchanged provider to an independent `Box::get` denial. `Box::clear`,
`PairStore` and `Dict` also need separate qualification. The one-binder,
one-field verifier excludes the latter two even once the earlier methods
are admitted.

The standalone free-function binder exports and relays use a separate
version-2 generic descriptor. Their detached identity, Integer, nullable
Exception and text-hash cases passed the existing installed qualifier.
Portable small inline-buffer projections can already run when compiler
preparation sees the shared body. The separate compact text proof also
demonstrates detached concrete wrappers and their installed service
receipt. It does not publish an open shared body with inline physical
projections. The generic publication gate rejects open functions that
demand those projections, and a re-pinned attempt to add
`inline_buffer` or `inline_codec` to an old generic interface was rejected
in the isolated audit. The authored-libraries contract for this initial
public record profile specifies zero-inline fields. Inline projection
publication would need an interface contract of its own.

## Focused replay

Use the ordinary staged Core launcher. The production compiler changes
are at `d9b238fcf3580713d8ae88386929804b6a608e3d`, based on
`8774937cd8531a9f99d19897c18a336192c8e2a9`.

```sh
XDEBUG_MODE=off bash runtime_2/stage.sh "$WORK/core" --boxed-sdk --cooperative-async
python3 -B runtime_2/qualification/installed_generic_record_replace.py "$WORK/core" "$WORK/record"
python3 -B runtime_2/qualification/installed_generic_exports.py "$WORK/core" "$WORK/generic"
```

Debug and Release passed source and detached heap-text replacement,
self-alias replacement, preservation of a copied owner, and an
out-of-range write. The failure executed the caller's finally with both
owners unchanged and returned the same status, stdout and stderr as
both frozen Preview builds on the focused source. The detached driver
verified the selected archive digests, absence of application C++,
native/support sources and adapters, and rejection of a re-pinned
interface that removed the required transfer projection. Both the
warm executable and LLVM manifest retained their bytes and mtimes.
Restoring the original selection passed. The new interface pin was
`a9dacff2963cfbd26066de75900c2fb284411f662ed7ecfe9ea7d403374c7658`
and its authored archive pin was
`4de5c0ebf3daae125addcb48b6362e03737304cda37a9623fb96a5b3f4473b8d`.

The candidate also consumed the exact prior tagged record archive
`5846ff191e29734e207314837a7a51e3717cb6c8f7e0a1bf015f85f9dffaeee4`
in both builds. The earlier SDK rejected the newly admitted replacement
archive during checked import. The focused run exercised checked bounds
rollback. Allocation-denial injection remains outside this run.

## No-argument getter follow-up

Compiler commit `044ac1f703df9331446f58f961957d7c1dfa68e2` admits the
prepared readonly `get():T` projection. It uses the same Element,
compact layout and stride as `at(int):T`, and the same caller-owned
checked destination. The source verifier and detached importer both
require exactly those providers and no operands. The unchanged matrix
provider now reaches `Unsupported Runtime 2 member projection: Box::clear`.

The same installed qualifier now covers the returned owner's lifetime.
An assigned owner survives the source row's retirement. A discarded
getter result and discarded `at(0)` release their scoped owner. Replacing
the prior destination destroys it once, and the retained value is
destroyed once when the caller exits. An empty getter runs the caller's
finally with the previous destination still live. The receiver path now
uses the scoped owner logic already used by free generic calls. Prior to
that change either discarded method left the probe's last owner live.

The focused heap-text control, with embedded NUL, matched status and
both output streams in installed Debug and Release and both frozen
Preview backends. The shared-owner lifetime trace is installed evidence.
The frozen C++ and LLVM backends could not build that broader control.
Both installed modes rejected separate re-pinned omissions of the
getter's Element or the replacement's transfer provider and preserved
the executable and LLVM manifest bytes and mtimes. The previously
published replacement archive also ran unchanged under the new compiler.

The new interface and its authored archive pins are
`936bc8bc8462d6f83970d7d2047703e5d16d9235f2f0963f7ac5ce1da75bb465`
and `c555e7f62161202dcf34637286be73dd38dc9e7d94b0d5d8acb77aad113f5d20`.

### Composed Core and Wide replay

At `f6b4d16f3b87a938437c5369dc8ea3168942e1ce`, the installed Core and
Wide SDKs each passed the same source and detached getter and
replacement qualifier in Debug and Release. Both profiles selected
archive generation
`936bc8bc8462d6f83970d7d2047703e5d16d9235f2f0963f7ac5ce1da75bb465`.
The previous generic export and weak observer cursor qualifiers passed.
Both SDKs matched their original catalogs and all 342 compiler inputs
after replay. The full original generic record corpus still needs
`Box::clear` and the subsequent multi-field operations.
[Composed SDK and replay evidence](/tmp/scpp-r2-getter-composed.szVfytoR)

### One-field clear through the same tagged projection

The installed source and detached Debug and Release replay at
`258da50ee3108690508394a1521041dfae2fa882` passed on fresh Core and Wide.
The compiler uses the existing checked range cleanup projection. The
witness covers reverse retirement, a retained alias, clearing an empty
record again, reusing the emptied collection, and re-pinned metadata
rejection with warm recovery. Both profiles selected detached package
`81c7115a43256b199a4db9e736e2e850ca7d6738198b49042e571f115fc98fbe`
with the refreshed target metadata. The unchanged generic record corpus
still needs the following multi-field operations.
[Composed Core and Wide replay](/tmp/scpp-r2-sparse-fresh.BQ2Un6b3)

### Two-field PairStore publication

Tagged v4 represents field declaration order and binder position
independently. The verifier checks the two distinct Element providers
and their layouts and strides. The optional prepared transfer belongs
to the second append.

The composed `7c7d94a48058e947d93c5afcf23ac5109b2e01af` Core and Wide
installed paths passed PairStore from source and detached archives in
Debug and Release. The qualifier includes the original nested Box and
PairStore prefix and two heap-text fields with counted NUL bytes. A
later operand throws after the key operand runs, preserving both prior
fields before the method begins. A re-pinned package with the wrong
transfer binder rejects before linking, preserves warm artifacts and
recovers after restoration. Both profiles selected detached generation
`ed1e37d0c4e7e4d6e3c63e51507f81db3d57ea87c22fb32c82e66be0fcd0be94`.

The isolated `3a10bb2a7` candidate matched frozen C++ and LLVM.
An older SDK rejected the newly admitted archive at import. The
original full provider now reaches the Dict storage gate.
[Composed Core and Wide evidence](/tmp/scpp-r2-pair-fields-composed.IPurHiYv)
· [Frozen comparison and prior SDK replay](/tmp/scpp-r2-tagged-record-pair.84SyNHRQ)

### Dict HashKey projection and composed buffer replay

The tagged v4 Dict interface records the two compact fields, independent
Element and HashKey binders, and the equality callback for the key.
Validation checks each method's prepared provider roles and order.
Installed Core and Wide Debug and Release at `ef5dd79c0` passed keyed
success from source and detached archives and rejected a re-pinned
package missing the equality provider. The warm executable and
manifest recovered after restoration. The selected interface digest was
`421a61f6be4eba56f26f804e17058afe9e253c23bb32e54cca25bdbebe4b7153`.
Both frozen preview backends matched the isolated keyed success cases.

The appended original composed record case now compiles. The prepared
buffer geometry charges the existing 24-byte nullable text member, so
the emitter and preparation agree on 120 bytes per Package and a
248-byte inline owner for two slots. The original source and detached
applications both build in Debug and Release and stop at the confirmed
checked-bounds discrepancy. Removing the two checked-failure statements
allows the rest of the original source, including the complete appended
fixture, to run successfully in all four builds.

The remaining divergence is observable. Preview catches
`buffer_index_out_of_range` in `catch (Exception)` after the Dict
restores its prior state. Runtime 2 restores the state and runs
`finally`, then emits the terminal diagnostic. The same divergence
occurs in direct buffer access. The [buffer contract](../../buffer_storage.md#dense-storage)
requires catchable bounds and capacity failures.
[Composed Core and Wide evidence](/tmp/scpp-r2-dict-text-geometry.lWTYJjOf)
· [Isolated Dict comparison](/tmp/scpp-r2-tagged-record-dict.JSGe58iA)
