# RT3.1 — Authored text bindings

Doc Status: planning

[Audit](rt3_1_binding_audit.md) · [Contract](../../authored_libraries.md#runtime-implementation-and-authority) · [Roles](../../../compiler/types/sdk_roles.json)

Baseline `e9a5ce145` includes the contract update and no implementation changes.
Integrated code and tests through `f7e09605f`. Development and verification used
two isolated workers for the URL module and byte oracle. The coordinator owned
binding, publication, reversal, ROT13, integration and dev002 qualification.

## Checkpoints

1. The ordinary export profile now admits authorized signatures with no collection.
   Preparation reuses the ordinary import projection only when a vector occurs.
   The source declaration still owns labels and argument checks. The provider
   receives no permission to call migrated roles through the old native route.
   Partial profiles diagnose absent aliases. Schema 2 retains its native profile.
2. With only reversal added, all four installed producer/consumer pairs referenced
   the authored export in application objects. The seven collection roles stayed
   live. A pre-existing discarded byte predicate call requested an unpublished void
   adapter for a split result. Lowering now delivers the split result through its
   existing slot even when unused. The broader text test exercises this with a
   throwing nested callback. No new ABI or emitter instruction was needed.
3. Two private loops serve four URL exports. At checkpoint two the complete
   grouped oracle passed in all four pairings. The SDK keeps the complete
   declaration plan for query generation and filters native text publication
   separately. The query writer uses the internal encode_url_bytes template.
   Native parse_str calls the form decoder directly, so the boxed build retains
   scpp::str::urldecode. Neither dependency calls back into authored policy.
4. Commit `bb7a4ae03` adds ROT13 with only the authored source and role metadata.
   There are now 13 associations and 17 exports, up from 7 and 11. All six
   former independent LLVM entries are absent. Five public native algorithm
   bodies disappeared from the SDK provider. The explicit native reference
   remains available. The runtime-fields package still depends on collections.
   A new signature outside the ordinary ABI, or a new privileged source unit,
   still needs review. No new flavor spellings or general callback ABI.

## Verification on dev002

- CTest default with 24 lanes passed 990/990 core and 1,060/1,060 wide.
  The first wide pass overlapped other checks and timed out in compiler_provider_channel.
  That test passed alone and the complete wide rerun passed in isolation without
  any timeout changes. Checksums matched all 25 changed implementation and test
  files in the core checkout after the last focused test edits.

- [Scalar text](../../../compiler/tests/compiler_capabilities/standard_collections/scalar_text.py)
  compares both explicit native reference outputs and an independent 3,639-byte
  oracle. All three syntax suites passed in all four C++/LLVM producer and
  consumer pairs, including sanitizer runs. Checked all six imports, byte domain,
  embedded NUL, malformed escapes, source labels, effects and assignment aliasing.
- The [fields suite](../../../compiler/tests/compiler_capabilities/standard_collections/fields.py)
  passed 57 PHP, 28 C++ and 28 JS cases per pairing, 452 total, including
  sanitizer replay. The existing libc++abi mismatch exception is confined to
  expected ValueError processes. Installed negative tests passed 41 re-pinned
  checks per producer plus bootstrap exclusion. Direct readonly exports still
  require stable storage. Language roles accept temporary expressions.
- Both publishers passed source-only extension, invalid export rollback, pin
  restoration, relocation and both consumer builds. Partial profiles passed
  no-op, changed role versus clean output, missing mapping and restored output.
  Query and join tests passed including boxed parse_str and typed independent LLVM.
- Wide independent inventory compared 32 executable outputs and one library
  with the ordinary LLVM route. The new byte_roles client produced no
  application C++ translation units. SDK publication still needs native tools.

## Measurements

[Reproduction harness](../../../compiler/tests/compiler_capabilities/standard_collections/text_roles_bench.py).
Build each checkout with the default preset and publish both SDKs into the
fields.py layout. Copy the same harness into the reference checkout. Run on
one isolated CPU with the matching compiler and SDK. Each cell is the median
of three runs, each reporting the median of nine timed rounds of 30,000 calls
after warmup. The input is eight repetitions of `Ab+%20_c ~12` (96 bytes).
Calls include constructing that input, computing output length and cleanup.
The counter executable wraps scalar operator new separately. These are
requested bytes, excluding allocator rounding and other allocation APIs.

| Operation | C++ ns before → after | LLVM ns before → after | Calls / bytes before → after, both |
|---|---:|---:|---:|
| strrev | 55.7 → 863.9 | 54.1 → 401.1 | 3 / 298 → 4 / 419 |
| str_rot13 | 104.4 → 884.2 | 105.7 → 431.3 | 3 / 298 → 4 / 419 |
| urlencode | 587.1 → 974.2 | 579.9 → 539.3 | 2 / 242 → 4 / 419 |
| rawurlencode | 578.0 → 915.5 | 594.1 → 511.0 | 2 / 242 → 4 / 419 |
| urldecode | 365.2 → 335.6 | 364.8 → 244.0 | 2 / 178 → 3 / 235 |
| rawurldecode | 347.5 → 271.3 | 349.0 → 223.3 | 2 / 178 → 3 / 235 |

| Matched pair | Clean client build plus smoke run, ms | Executable bytes | runtime-fields archive bytes |
|---|---:|---:|---:|
| C++ | 1087.17 → 1063.98 | 752,776 → 749,320 | 107,678 → 121,608 |
| LLVM | 455.01 → 454.67 | 916,264 → 758,016 | 415,422 → 422,826 |

Client timing excludes SDK publication. The small differences do not establish
a compile speedup. The independent archive shrank 2,160 bytes and provider.a
shrank 10,612 bytes for each publisher. Executable sizes depend on archive
member selection and describe only this client.

O4 follow-up: reversal and rotation issue sdk_text_push or scpp_string_push
per byte in optimized objects. C++ rotation also calls checked_int64_to_uint8.
Investigate checked output construction with known length, reservation, range
writes and visibility before deciding whether any new primitive is justified.
URL transforms already append unchanged runs. More allocations remain across
all six operations. Keep RT3.2 and RT3.3 separate from these optimizations.
