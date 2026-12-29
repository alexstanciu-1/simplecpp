# Detached Customer selector qualification

This qualification-only generator consumes the prepared plan for the existing [Customer selection](../../../compiler/examples/json_selector/selection.phs). The generated Simple C++ provider publishes one ordinary `project_customer(const string &$input): result<mixed>` export. The consumer uses the ordinary package call and an owned result. An absent key means the selected field was omitted. False, zero, empty strings, empty objects and empty arrays are present and distinct. The Customer selection has no nullable selected leaves. A known unselected subtree is validated through the cursor without constructing its declared type or retaining a boxed tree.

Use a packed Wide SDK with the pull-reader archive and this compiler's internal selector-plan preparation option. The native comparator is for qualification. Generate `picked.hpp` and `model.cpp` for the unchanged Customer model and selector using `compiler/tests/json_selector_native.php` from the matched native preview, then build `observe.cpp` with the preview's JSON and core archives. Export the native plan with `plan.php` in `native` mode. The same driver uses the installed compiler's prepared collection facts in `projected` mode. The qualification compares those plans byte for byte.

```bash
php8.5 runtime_2/qualification/selector_customer/plan.php \
  "$preview/compiler" "$preview/build/clang/native-layout/facts.json" \
  "$model_project" compiler/examples/json_selector/selection.phs native > "$native_plan"
python3 runtime_2/qualification/selector_customer/check.py \
  "$installed_sdk" "$new_work_dir" "$native_oracle" "$native_plan"
```

`model_project` is an ordinary module containing the example `model.phs` and a JSON runtime dependency. `native_oracle` is the executable built from `observe.cpp`. The recorded native comparator and plan are in `/tmp/scpp-r2-selector-customer.FTVSSQvU`. The runner generates the provider, builds and relocates its publication, removes the model and provider source directories, and builds the consumer in Debug and Release. It tests a damaged archive and warm recovery. LLVM receipts must list the detached archives, and libc must be the consumer's only dynamic dependency.

| Recorded input or artifact | SHA-256 or publication pin |
| --- | --- |
| Unchanged selector | `51ccd9d83d6a0e67f3489164cd191654fba81550c71a793a6619f07390d4b660` |
| Prepared plan, native and installed | `c790628523d1184f7e5f8819f793b3ab0b02ad8082421ba62f1302f890111961` |
| Native comparator's generated `picked.hpp` | `b33e582ac96830e5d389bf7b237e0e57d63bcb328fba33b43ea24c18f96bd1a9` |
| Customer provider publication | `ee25e2da279e8b6f8ad21f9cb33851b6da96ae6c71cbc79375fb614cdee1666e` |
| Customer provider archive | `7b94069096b0f6649c3b9f6141fde98d6777b9a35701c4e4caf9668d4b68bd63` |
| Packed JSON publication | `0a73d4b367bba1bbd3639595f38a6ea2e9a6eeff50931e1b921fb589325120c0` |
| Pull-reader publication | `268ea88fdc77dc619212103ae11cdde5f72037d1db375751850998fd73efd9e7` |
| Document publication | `d8ef2b57d2b434f7b1c05d8de71f64685ba81495b5592c0ad03282b8ccaa0e44` |
| Default fields publication | `991bf6b75ea28c6955e552b028993988051cbfe79dc2f0f0f69669519c0a4227` |

The 27-case native comparison matches selected bytes, checked messages, byte offsets and paths, and destination preservation. The 21 checked failures have an observable provenance difference. The native comparator's generated catalog returns file empty and line zero. The installed pull-reader diagnostic carries `runtime-json-reader/pull_reader.phs` and its checked source line, such as 134 for a wrong type or 187 for a duplicate key. The ordinary archive retains that error owner. Originless exception construction remains restricted to its existing trusted SDK module.

The scratch allocation run exercised 158 denials in a successful two-town projection and 60 in a late element-type failure in each build mode. The in-flight `finally` observed the prior destination 84 and 44 times respectively, and each guarded run ended with zero tracked live blocks. ASan and UBSan ran with LeakSanitizer disabled because this local environment rejects its process inspection. The scratch `allocations.py` and `allocations-final.log` record the separate provider IR instrumentation.

This witness uses the existing pull reader for all tokens. It materializes and releases individual skipped strings and number tokens, and uses the boxed decoder to create each empty JSON object before retaining selected members in schema order. Performance and generalized publication are separate qualification work. The runner establishes one existing selector consumer. General selector syntax, typed projection access, encode, visitation and row binding remain outside this witness.
