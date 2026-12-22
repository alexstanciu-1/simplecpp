# G4B/E PHP collection builtins

Doc Status: planning

Baseline `02af4c945`. Run from the root with a pinned standard collections SDK.
Use a fresh scratch directory for each run. Each row isolates a call in a PHP-flavor
module with the general API enabled. The harness stops at the first failing stage.
These counts measure both emitters, excluding compilation of their output.

```sh
php compiler/tests/compiler_capabilities/standard_collections/boundaries.php SDK OUT --builtins
python3 -B compiler/tests/compiler_capabilities/collection_access/run.py OUT --group transforms --sanitize
```

The C++ and LLVM SDK publications on dev002 produced identical observations.

| Profile | Probes | Preparation rejection | Lowering rejection | Both emitters before | Both emitters after |
|---|---:|---:|---:|---:|---:|
| Production | 310 | 100 | 77 | 129 | 133 |
| Installed collections | 310 | 57 | 0 | 217 | 253 |

Preparation decisions were unchanged, and no existing emission was lost.
The matrix covers 32 candidate functions, 273 List/Map cases and five fixed-byte
array cases. It includes dense lists, string keys, sparse integer keys and seven
element spellings. Every one of the 32 candidate functions was unknown in both
profiles, including array_keys, array_values, array_column, array_key_exists,
sort variants, array_any, array_all and array_search. New spellings need contracts.
The available choices include typed map/filter, array_map, array_filter, in_array,
count, empty, has and hash_contains. Presence of a key and presence of its nullable
value are distinct. The 25 other SDK preparation denials are seven hash_contains
calls on lists, five scalar list isset calls, six mismatched nullable membership
calls, six implicit nullable filters, and a general filter on a fixed array.

The 36 SDK gains come from six map/filter forms with two nullable types and three
collections. Synchronous local callbacks can use the split or managed by-value
parameter and result slots of named functions. Predicates operate on a separate
copy from the entry retained by a filter. Four production filters also gained
emission. Remaining production failures include specializations without a native
transform or membership route, and string hash indexed isset. These legacy paths
are outside the SDK switch.

On dev002 the grouped SDK tests run both backends as provider and consumer.
The nullable callbacks cover numeric payload widths, false and zero, an embedded
NUL, key order, early failure and independent managed writes. The scalar transforms
fixture also runs on the production C++ and LLVM backends with sanitizers, including
a throwing predicate and replacement of a private nullable string argument.

## Fixed array boundary

Four PHP operations on fixed byte arrays reached both emitters in both profiles.
Native SDK checks then exposed references to the legacy collection map/filter
headers and result builders, as well as a missing scpp_fixed_index helper.
Treat these separately from the emission totals. The general collection helpers
exclude fixed arrays under the current traversal contract.

### Fixed array follow-up

Resolved the four observed installed-SDK failures without changing builder
admission. Fixed arrays select their checked byte source once, including a row
of a retained shared field. The prepared scan uses the logical extent and reuses
the ordinary callback, predicate and provider insertion. The native profile
keeps its existing transform adapters. Both paths use the generated fixed-index
header and LLVM shim. Older SDK pins still validate and must be republished for
the newly linked operations.

On dev002 all 310 rows were byte-for-byte identical to the pre-fix stage report
for each publication. The dedicated native fixture
[fixed_arrays.phs](../../../compiler/tests/compiler_capabilities/collection_access/fixed_arrays.phs)
checked managed map rollback, original filter keys, zero extent, strict membership,
row selection and replacement of a shared owner during a callback. Production
C++ and LLVM executed the grouped fixture with sanitizers. The installed gate also
checks an invalid index and the two preparation denials for general filtering and
an unavailable mapping result. The following command creates a fresh publication.

```sh
python3 -B compiler/tests/compiler_capabilities/collection_access/run.py OUT --group fixed --sanitize
```
