# R04 release reliability and ordered hash

Doc Status: planning

Compared R03C `159fa42b4` with candidate `4d620b20c` on dev002, Linux x86-64, Clang 18 and PHP 8.5.12. See the [witness runner](../../../compiler/tests/compiler_capabilities/release/README.md) and [support matrix](support_v02.tsv). Each profile uses its own authored standard SDK.

## Ordered hash decision

Promote the grouped index from [dd84a3314](https://github.com/alexstanciu-1/simplecpp/commit/dd84a33144342772a994652df7bd997c96f5eb8c) in the authored provider. The keys, values and cached hashes remain dense in insertion order. The fourth buffer holds 32-byte control groups and one-based positions. A matching tag still requires a full hash and key check. Removal from a full group rebuilds the index so displaced keys remain reachable. Other removals repair shifted positions. Removal remains linear.

Only trusted runtime sources receive the physical operations they need. The implementation uses bounded group loads and word operations on both backends. It omits the experiment's forced inlining, alternate calling conventions and type-specific shortcuts. The native reference stays available for differential testing. Rebuild and pin a complete SDK generation together. The public four-buffer shape is unchanged but the private index format differs.

| Profile | Previous SDK | Candidate SDK |
| --- | --- | --- |
| Core | `de415304614dd3c29f1a331f5d4913b441e436a324ef9c32ddb5ec7abf1702d8` | `a6e9f895c71b735d7db789c44230518466ba872f14b6f7459e4040cae8fb572e` |
| Wide | `21fdf80359d3399df2c726cca9f7f809b0fe36a9072719368ac7cf42c0d9fc44` | `b648e935dd4c07ecec98ddf211b62a421e6ec7dc877168637c06cba3cf2bc68a` |

- The collision oracle compared against an independent ordered dictionary. It forced 96 keys through the same starting group and tag, including wraparound, removal, misses, reinsertion, reserve and snapshot restoration. Both clients alternated old, new, old and new packages in retained output directories.
- Both provider backends crossed with both clients passed 36 sanitizer runs. Each provider has 11 shared vector methods, 12 shared hash methods and three private helpers. Across 1, 4 and 8 layouts the probes counted 4, 16 and 32 call sites and zero typed hooks. Forwarding used four shared bodies and no concrete body.
- Baseline archive inspection found mask extraction with pmovmskb and no YMM or ZMM registers. This qualifies the tested target only. Maximum reservation arithmetic was reviewed without attempting a multi-gigabyte allocation. R07 owns comparable performance measurements.

## Checkpoints

1. Stages 1–3 froze the release claims, improved disabled-module and constraint diagnostics and checked SDK selection, tampering, failed publication and recovery. Invalid bindings now exit with a validation diagnostic. Repeated publications in separate directories produced identical manifests.
2. Stages 4–5 covered acquisition failure, cleanup, abandoned generators and joined worker effects. A discarded native worker result needed the existing vector cleanup path. The lifetime group ran four programs per backend, including both worker wait policies. TSan worker clients returned `48|95|59|3` under both policies on both backends. TSan did not instrument the prebuilt runtime.
3. Stages 6–7 exercised 260 composition edits plus record arity edits, invalid input, removed files, library implementation changes and restoration. Retained LLVM output matched fresh IR after recovery and failed publication preserved the previous executable. The native host checks covered object reuse and invalidation. The threaded executor remains separate.

## Coverage

| Witness | Observation |
| --- | --- |
| Element, 830 per profile | Core 700 admitted, 110 unpublished, 20 expected rejections. Wide 810 admitted and 20 expected rejections |
| Wide composition, 48 groups | 4,486 shared and 32 expected rejections. 5,740 shared occurrences and zero local routes. All 1,144 executions passed |
| Physical inventory | 4,360 LLVM copy/drop definitions across 39 spellings. Grouped fixture 11 shared bodies and zero concrete per backend |
| Horizontal | 106 state and alias cases plus 18 diagnostics per backend |
| Differential | 148 projects on both providers and both backends, 592 outcomes |
| Instrumentation | 28 Element, 10 physical and 8 lifetime clients. C++ ASan/UBSan and LLVM ASan. Prebuilt code outside instrumentation remains a limitation |

The dev002 libc++abi exception allocation mismatch required a trace-specific retry for one physical check and four worker executions per backend. Record those retries separately from uninterrupted sanitizer runs. The oversized exchange fallback remains explicit. Experimental G06 and deferred P02 remain outside release claims.

## Implementation excerpts

Discarded worker results use the existing vector path in `compiler/05_backend/lowering/calls.php`.

```php
if (($site->mt_operation === 'mt_join' || $site->runtime_binding()?->name() === 'vector_filled')
    && ($type = $site->type_def()) instanceof vector_type_definition) {
```

The checked group load uses the prepared stride in `compiler/05_backend/lowering/expressions.php`.

```php
$this->function->instructions[] = new collection_leaf('group_masks', $owner, $index, input: $byte, output: $out, stride: (string)$value->stride);
```

## Release replay

The integrated gate passed 14 core checks covering nine claims and 12 wide checks covering ten claims. The relocated LLVM application, project and library passed with C++ application emission excluded. All nine Clang frontend invocations in the process trace had IR input. Native support remains prebuilt. The independent clean builds reproduced both SDK pins.

Stage 8 used two fresh archives of the candidate, the default CMake preset and eight build jobs. The wide configuration enabled numeric, datetime, filesystem, io, json, regex, process, curl, mysqli, ui, webview and fcgi. Sequential runs of `ctest --preset default -j24` passed 987/987 core in 90.48 seconds and 1,057/1,057 wide in 112.95 seconds. These are suite wall times, not application benchmarks. Local compiler style checks passed across 542 PHP files.

### Change accounting

Zero-context Git hunks relative to R03C. Paired lines count as changed. Other insertions and deletions count separately. Tests include CMake registration. Documentation includes test instructions.

| Area | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Compiler | 249 | 42 | 1 |
| Runtime and generator | 101 | 60 | 14 |
| Tests | 782 | 2 | 0 |
| Documentation | 96 | 3 | 0 |
