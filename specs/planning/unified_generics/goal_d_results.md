# Goal D — Shared runtime and collection declarations

Doc Status: planning

Baseline `46342fb33`. [Pre-implementation audit](goal_d_audit.md) · [Contract](../../authored_libraries.md#shared-collection-record-profile) · [Roadmap](runtime_roadmap.md).

## Results on dev002

| Stage | Evidence |
|---|---|
| D1 | The isolated installed string SDK now admits verified ordinary libraries with the same canonical ABI. The SDK supplies compact storage headers, buffer operations and a string element layout. A consumer using identity and Values of both int and string ran from source and after removing the library source, with both emitters and all four installed provider/client pairings. |
| D2 | The first checkpoint proved three shared Box methods across int, string and a client-defined record without a sample binding in the library. Private field access failed. The complete fixture has **19 shared definitions** in each archive and each linked client. Box has six, PairStore five and Dict eight, including the deliberate failure test. Installed methods have no concrete implementation fallback. |
| D3 | Independent buffer owners work inside other owners, including Box of Box, Box of PairStore of Box, Box of Dict and Dict of Box. Clearing the original, copying a multi-buffer record, retrieving the same managed result twice, growth with an aliased input, replacement, unwinding and iteration passed. Delivery now binds a fresh destination per call. |
| D4 | Explicit Collection, List and Map declarations select ordinary shared member calls. Independent append, replacement and insertion, count, empty, keyed presence, checked reads and ordered traversal passed. The map uses linear search with int and string keys. A forced failed second acquisition rolled back the live key count in a finally block. |

Both source configurations and all four installed combinations passed in the full record test. The negative cases reject an invalid List contract without replacing the prior generation, incompatible storage, undeclared append, private access and mutation through a read-only reference. A provider-only body edit and restoration changed and restored the output on each backend. Repeated installed builds did not recompile or relink. C++ and the generated native adapters ran with ASan and UBSan. Emitted LLVM functions received ASan attributes before compilation. Prebuilt support archives were not rebuilt with these instruments for the record test.

The isolated SDK suite separately checks generation pins, incompatible metadata, altered artifacts, clean versus incremental output, failure diagnostics and executable behavior. The ordinary library suite now expects a missing legacy string fingerprint to fail against the active ABI. This test previously assumed the older physical fingerprint was still current. Provider acceptance rules were preserved.

The final default suite passed 986 of 994 on the first run. List and keyed initialization ownership and native qualification passed with the external C++ include override removed. All five remaining failures reproduced against the unchanged compiler in the same environment. They were compiler style, JSON native, generator parity, runtime family contract and scalar contract. A comparison of style diagnostics ignoring line numbers showed no additions.

## Reproduction

Use a configured default build with the runtime, LLVM support and ABI core available. Use a disposable directory under the user's home on dev002.

```sh
export TMPDIR="$HOME/tmp"
d=$(mktemp -d)
tests=compiler/tests/compiler_capabilities/libraries
SANITIZE=1 bash "$tests/records.sh"
bash "$tests/run.sh"
bash "$tests/generics.sh"
python3 runtime_next/string/tests/installed.py "$d/sdk"
python3 "$tests/sdk_records.py" "$d/sdk"
ctest --preset default -j24
```

[Record matrix](../../../compiler/tests/compiler_capabilities/libraries/records.sh) · [SDK composition](../../../compiler/tests/compiler_capabilities/libraries/sdk_records.py) · [Interface codec](../../../compiler/types/library_record.php) · [Static capability requirements](../../../compiler/04_analyze/prepare/collection_roles.php)

## Boundaries for E and F

- Keep the existing vector and hash providers in production. These test providers establish the language surface. They do not implement a production growth policy or hashing algorithm. Performance work stays deferred.
- The compact profile still requires `SCPP_COMPACT_BUFFER=1`. The current shared route is the default. Generic record exports cover private buffer fields, direct synchronous public methods and the qualified operand/result subset. Method-specific generics, arbitrary record layouts and unrestricted Element transports remain outside this profile.
- The loader reconstructs declaration tokens from checked metadata and uses ordinary parsing and preparation. The empty signature units can be eliminated later. Shared executable bodies stay in the provider. The static capability vocabulary and member names are compiler-defined. Family adoptions and physical demands travel in the package.
- Keep writable iteration, nested mutation, coalescing, deletion, reinsertion, additional flavors, suspending traversal and full application integration for the provider goals. The isolated SDK is still a limited runtime. Its test covers string and integer elements. The larger matrix uses the ordinary runtime and its exception support.
- The SDK package includes additional verified headers. Regenerate older isolated SDK test packages. Both C++ and LLVM clients need the same provider closure. Full LLVM support archives are still carried for LLVM record libraries linking to ordinary C++ clients.
