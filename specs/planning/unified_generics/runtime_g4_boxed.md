# G4C boxed values, structural output and optional JSON

Doc Status: planning

[Dynamic values](../../dynamic_types.md) · [Structural export](../../data_initialization.md#explicit-boxed-export) · [Typed JSON](runtime_g4_json.md)

## Coverage and dependencies

The collections SDK uses the metadata generator's mixed and dynamic dispatch, checked scalar conversions, private packed keys and private table storage. Both box families share one packed string pool. Installed lists and lists within data records borrow their published live range during the same synchronous field walk that already constructs a fresh packed list. This preserves value snapshots, including when a source changes later. The diagnostic writer uses logical list and map elements in traversal order. The CLI helper uses the same invocation context as argument count and the typed list.

Only the optional JSON module links the JSON parser and writer. It publishes the generated mixed and dynamic overloads, the two decoders and the mixed publication writer. The core provider owns the result lifetimes. These can be used without opening the module's source declarations. The production default is unchanged.

## dev002 observations

Run from the root with freshly built production and SDK providers. Use the SDK layout in [fields.py](../../../compiler/tests/compiler_capabilities/standard_collections/fields.py).

- [census.py](../../../compiler/tests/compiler_capabilities/standard_collections/census.py) with `WORK --boxed --jobs 2` matched all 28 independently linked cases on production C++ and LLVM and the four installed provider and emitter pairings. Each result compares exit status, stdout bytes and stderr bytes to production C++. Before installing the box providers, six diagnostic cases worked with the installed SDK.
- [boxes.py](../../../compiler/tests/compiler_capabilities/standard_collections/boxes.py) checks single evaluation, scalar operators, binary strings, empty and record lists, snapshots, mixed copy-on-write and dynamic aliasing. Both production backends matched. All four SDK pairs passed regular, unchanged incremental and ASan/UBSan builds. No typed native vector, hash or JSON symbols appeared in these clients. The inspected provider archive had no duplicate strong definitions and one definition each of packed string pool access, checked carrier access and checked coalescing.
- [cli.py](../../../compiler/tests/compiler_capabilities/standard_collections/cli.py) checks both mixed argument aliases against the independently returned typed argument list, including empty and invalid UTF-8 bytes.
- [json_documents.py](../../../compiler/tests/compiler_capabilities/standard_collections/json_documents.py) and [json_records.py](../../../compiler/tests/compiler_capabilities/standard_collections/json_records.py) check disabled module errors, successful and malformed decoding, failed take preserving a prior value, mixed publication, boxed schema leaves and ordinary structural codecs on all four installed pairs. Run the scripts with `WORK --sanitize`, adding `--libcxxabi-workaround` for JSON only on dev002. The workaround allows the host exception message allocation mismatch in malformed-input processes. Valid inputs also run without it.

## Collection interactions

The ordinary vector address query also supplies native bool and float vectors to the existing export adapter and diagnostic writer. These casts and a bool vector in a data struct previously reached unsupported lowering in both production emitters. Coverage now checks all four scalar vector families, typed list and hash transforms and membership, and both boxed families through direct and chained map and filter calls. The standalone cursor templates come from the same publication as the compiler.

[queries.py](../../../compiler/tests/compiler_capabilities/standard_collections/queries.py) covers the four mixed query arities alongside the nine typed families, with numeric root prefixes, percent encoding, insertion order, nested list snapshots and parse failure preserving the existing destination. The expanded grouped checks passed on both production backends and all four installed SDK pairings including ASan/UBSan and incremental edits. The query provider only compiles the table walker for mixed values. Typed operations still use the standard list and map projections.

## Boundaries

A list cast needs an existing scalar factory or a field-derived data struct. Map casts, direct nested list casts, cross-family containers and boxed values as arbitrary typed collection elements remain outside the checked contract. Decoding a full mixed or dynamic document is separate from selecting a typed reader for a mixed or dynamic record field. Neither typed field reader is published. An authored destructor still needs proven safe relocation before its record can satisfy Element in the SDK. The production boxed_record_vectors fixture uses an authored destructor as a copy counter and therefore cannot be replayed unchanged against the installed provider. Ordinary data structs without it work in both. The native Decoder fixture does not establish a source syntax for importing a box into a typed record. A configuration with only one boxed family still needs separate qualification.
