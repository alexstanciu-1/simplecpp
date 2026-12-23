# G4 typed JSON and collection fields

Doc Status: planning

[Structural contract](../../data_initialization.md) · [SDK and production checks](../../../compiler/tests/compiler_capabilities/standard_collections/json_records.py)

## Verified behavior

The installed JSON module reuses the ordinary field walk and `json_decode_as<Record>` decoder. Preparation selects the standard list's published values projection. The writer borrows the live range. The reader appends to private storage, retains shared elements and publishes only a completed value. The production LLVM decoder uses the same descriptor as ordinary storage for plain and managed record vectors. The runtime still checks descriptor identity on replacement.

On dev002 the grouped tests passed on both production emitters and all four SDK provider and consumer pairings. Checks included a default-value edit against a fresh build, unchanged rebuild, exact shared-owner drops during a failed read, preservation of a previously initialized destination and ASan/UBSan on the SDK consumers. For the malformed-input sanitizer run only, the harness allowed the dev002 libc++abi exception allocation mismatch. The valid path ran without that workaround.

## Follow-ups before extending the surface

- A data record containing a vector of rows whose own fields contain vectors works with the standard SDK. The legacy native collection path rejects the nested field layout at lowering on both emitters. The SDK regression includes a shared class with a vector of shared classes containing `vector<int>`.
- `Row::decode($reader)` has an incomplete production path. Preparation resolves a direct record return and both emitters reject the call in lowering. The partial SDK rejects the static method. Specify failure and cursor advancement before exposing this path. Ordinary pull-reader operations and `json_decode_as<Row>($text)` remain separate.
- A map field needs a documented choice of JSON object keys and key conversion policy. Direct nested lists need a structural shape and read contract for multiple list layers. Keep both out of the partial SDK schema grants. The [boxed provider](runtime_g4_boxed.md) adds mixed and dynamic field writers. The reader still excludes those fields, floats and nullable scalars.
