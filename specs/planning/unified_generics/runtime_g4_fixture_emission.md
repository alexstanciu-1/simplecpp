# G4 collection fixture emission audit

Doc Status: planning

## Scope and replay

On dev002 at `ea4cffffa`, publish both collection SDKs to an isolated WORK
directory as in `compiler/tests/compiler_capabilities/standard_collections/fields.py`.
This run used the numeric, regex and JSON modules. From the repository root run

```sh
python3 -B compiler/tests/compiler_capabilities/standard_collections/fixture_emission.py WORK --jobs 4 > WORK/results.jsonl
```

Add `--only vector_returns` or repeat the option for focused comparisons.
The audit reports every stage and first failing diagnostic group per profile.
A production or installed failure exits 1. The audit reports `element-rejected`
only when both production emitters succeed and all four SDK pairings stop in
preparation with the same diagnostic group consisting solely of unsatisfied
Element requirements. This also exits 1. Disabled optional modules remain
visible separately. Use the complete module profile for switch qualification.

The population includes PHS projects and individual positive sources under
`compiler/tests/fixtures/lowered_ir` with explicit `vector<` or `hash<`
syntax in their source lists, excluding projects exercised by
`compatibility.py` and auxiliary selector catalogs. Manifest projects retain
their declared sources, including other flavors. The three compiler mirror
fixtures include their driver-supplied sources from `lowered_ir_errors.py`.
Other projects use an isolated application manifest for the main file and
its PHS siblings or one standalone input. Inferred-only collections and
special harnesses such as the selector ABI remain outside this sample.

Each case uses six fresh PHP compiler processes. Both production consumers
and both consumers of each installed SDK prepare, lower and emit in memory,
including LLVM's C++ runtime adapters. No Clang invocation, application
execution, service connection, link or runtime equivalence check is implied.

## Baseline

78 fixtures and 468 attempts. Production and installed backends agreed on
the stage within each profile. The two installed providers also agreed.

| Observation | Fixtures |
| --- | ---: |
| All six emitted | 46 |
| Production emitted, installed preparation failed | 28 |
| Production emitted, installed lowering failed | 1 |
| Production lowering failed | 2 |
| Installed module unavailable | 1 |

The largest group consists of 21 installed Element rejections. Every affected
fixture contains authored destruction, including `hash_record_values/main.phs`
at line 11 and `record_filter/main.phs` at line 12. This evidence does not
prove safe relocation for these types. Keep that requirement intact.

| Other installed-only fixture | First failing surface |
| --- | --- |
| borrowed_collection_callbacks | hash.phs line 10 and vector.phs line 10, reference callback signatures |
| hash_prices | main.phs line 7, interface method taking a writable map |
| nullable_collection_places | main.phs line 158, nullable reference parameter |
| nullable_vector | main.phs line 5, call or null ternary, also a nullable collection element layout |
| regex_tables | main.phs line 9, installed regex callback publication |
| scope_inventory_order | 64-bit unsigned element layout in the mirror helper |
| suspension/generator_nested_foreach.phs | line 24, yielding traversal of a collection field |
| vector_returns | main.phs line 19, interface returning a collection during lowering |

Both original `lowered_ir.php` backends independently confirmed the
production failures at `hash_nested_fields/main.phs` line 156 and
`hash_nullable_coalesce_store/main.phs` line 63. The installed SDK also
rejects static properties and the unsigned layout in the former and emits
the latter. The `mysqli_module` dependency is absent from both installed
packages. The production compiler also lacked the cursor parameter type
on this configuration.

## Focused follow-up

Replaying the same 468 attempts after the pinned generator field and optional
element fixes changed exactly two projects to all-pass. That leaves 48 emitted
projects, 27 installed-only gaps, the same two production failures and one
disabled module.

Run `generator_fields.py WORK --sanitize` and `nullable_vector.py WORK --sanitize`
from the same test directory with the checkout root as working directory.
Publish corresponding sanitized SDKs under WORK/san first. Both production
emitters and all four installed provider/consumer pairings passed the original
fixtures on dev002, including seven generator paths and three nullable vector
paths. Installed consumers repeated with ASan and UBSan and verified incremental
no-op builds. The installed application boundary now emits the same terminal newline as
production. Both drivers compare the complete failure output.
