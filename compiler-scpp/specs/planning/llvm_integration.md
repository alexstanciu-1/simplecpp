# Declaration mirror integration with the LLVM branch

Doc Status: planning

The integration parents are compatibility commit `459446283` and develop commit `3a40f97c2`. The latter introduced the shared lowering used by C++ and LLVM. The compatibility branch supplies both compiler changes and a PHS declaration mirror. The mirror probe preserves constructor initialization and nonreturning paths and substitutes typed stubs for ordinary bodies.

## File and symbol inventory

All 231 handwritten PHP files have a corresponding PHS file, including the 85 backend counterparts missing at the first integration checkpoint. The 13 files of the retired PHS emitter were removed after migrating their remaining consumers. Identifier spelling now belongs to Cpp_Identifier, including the generated application-hash descriptor and its template. The mirror retains its typed manifest pin and scoped lock reservations. Numeric payload descriptors are identified by canonical name. Native layout members publish their spelling and width together.

The comparison includes deliberate differences in parameter and property types, observer ownership, interface accessors and nominal alternatives to PHP unions. Generated sources are excluded from that inventory. Grouped preparation includes the eight generated PHS files.

```sh
php compiler-scpp/specs/planning/probes/declarations/inventory.php compiler compiler-scpp > /tmp/scpp-parity.tsv
```

## Verification

A clean default configure and build on dev002 succeeded. The default suite passed 877 of 878 tests. The four standalone compiler-selection tests ran with default standard-library headers and all four passed. The other 874 ran with the qualified libc++ SDK and 873 passed. The outstanding compiler_style check predates this merge. The style comparison reported 269 findings on the compatibility parent, zero on the develop parent and 265 after integration cleanup, with no additional findings grouped by relative path and rule. The final mirror-only signature alignment was verified separately through the complete 240-unit native build.

The reflection CLI and manifest reject generated reflection. The internal binding test holds an old registration across an invalid edit and recovery, checks the diagnostic, and verifies fresh registration identity and values. The native header consumer compiles the scalar record and vector of shared record owners in independent translation units and reads the invoice after the original owner leaves scope.

Run the declaration check with a new output directory:

```sh
php compiler-scpp/specs/planning/probes/declarations/whole.php /tmp/scpp-mirror-new
```

The full 239-file declaration project parsed and prepared without diagnostics. Clang compiled all 240 emitted translation units on dev002, linked the runtime, filesystem and I/O archives, and the smoke executable exited zero. Focused native probes exercised old and new generator descriptors, retained record-handle identity including unique owners, and PHP keyword method names with edit and recovery.

The default and ownership generator fixtures were regenerated from both merge parents and the candidate with the same target facts. Candidate artifacts were byte-identical to the develop parent in both fixtures, including prepared.json. Relative to the compatibility parent, only the default shared_vector_storage.hpp changed. The frozen input hashes still described the develop parent’s hash metadata. The compatibility branch adds uint32/uint64 hash keys and bool_t/uint16 values. After confirming that the hash metadata was the only input difference across the corpus, the 54 input fingerprints were updated. The output fingerprints, target facts and rejection expectations were preserved. The quick check passed locally. The entire corpus passed on dev002 (17 accepted, 37 rejected), including the CLI publication lifecycle.
