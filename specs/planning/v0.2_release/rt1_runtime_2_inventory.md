# RT1 Runtime 2 fields inventory

Doc Status: planning

The focused Wide replay used joined `1e609541301fe0076d1b76ab1515e72895fdd264`,
with compiled sources from `f4560c32a`. The installed SDK matched all 340
tracked inputs in the [stage verifier](../../../runtime_2/qualification/support_replay.py).
Its runtime catalog SHA-256 was
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The selected `runtime-fields` target was `Linux-x86_64-lp64-tagged-v1`, with
publication `991bf6b75ea28c6955e552b028993988051cbfe79dc2f0f0f69669519c0a4227`
and archive `57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e`.
Both content pins matched. The installed archive also matched the staged
producer archive byte for byte. Its producer Ninja rules compiled all seven
members from LLVM IR at `-O1` and archived them with `ar`.

Use an ordinary application manifest with `main.phs` as the entry and source
and `dependencies.runtime.modules` set to `["fields"]`. Build via the
installed launcher with `scpp build PROJECT` and `scpp build PROJECT --release`.
The application source also runs as PHP 8.5 with a PHP opening tag.

```php
$split = explode(",", "a,b");
$csv = str_getcsv("c,d", ",", "\"", "");
echo implode("|", $split), ":", implode("|", $csv);
return 0;
```

The control keeps the fields module selection and replaces the source with
`echo "a|b:c|d"; return 0;`. Both clients match the PHP reference output
`a|b:c|d` in both modes. The application manifests list one archive and four
generated LLVM units. They have empty native and support source lists, helper
calls and adapters, with no bindings. A temporary `clang` wrapper on `PATH`
recorded argument vectors and passed `-Wl,-Map,MAP` on the real link. Each
client had four `-x ir -c` jobs, an initial toolchain probe over IR, and one
application link. `readelf -d` lists libc as the only dynamic dependency.

Use `ar t` for members, `nm -g --defined-only -P` for distinct strong global
text definitions (`T`), and the package interface for public exports. The
first section in the GNU ld map identifies actually extracted members and
the reference behind each extraction. Intersect each chosen member's text
definitions with those in the final executable. The installed archive has
seven members, 61 strong global text definitions, and 35 public exports.

| Application | Mode | Extracted members | Extracted text definitions | Public exports among those definitions | Executable bytes |
| --- | --- | ---: | ---: | ---: | ---: |
| Fields calls | Debug | 4 | 48 | 30 | 215,352 |
| Fields calls | Release | 4 | 48 | 30 | 166,360 |
| Literal control | Debug | 0 | 0 | 0 | 151,336 |
| Literal control | Release | 0 | 0 | 0 | 90,392 |

The application object imports the authored `fields\split_php`,
`fields\csv_fields` and `fields\implode_strings` wrappers. The map shows
`split_php` initially pulls in the wrapper member (`46659d47`). That member
pulls in the document UTF-8 helper (`f2c01c7c`) and the field implementation
(`02285bae`). The latter pulls in the vector append specialization
(`55fed746`). The selected objects have 14 distinct forward imports of SDK
text operations, all supplied by the application's generated
`@runtime_2/text` unit. Their remaining imports outside the selected strong
definitions are `_Exit`, `free`, `malloc`, and `memcpy`.

The `@runtime_2/text` object in each fields build was identified by its
definition of `r2.Q_local_73646b74657874_617070656e645f74657874`
(`sdktext::append_text`). `nm -g --undefined-only -P` returned only libc
imports. Debug uses `_Exit`, `free`, `malloc`, `memcmp`, `memcpy`, and
`memmove`. Release uses `bcmp`, `free`, `malloc`, `memcmp`, `memcpy`,
`memmove`, and `memset`. In both modes the control's text object showed the
same respective set. The fields build text object also links with a minimal
LLVM `main` returning 0 using `clang -Wl,--no-undefined` and no package archive.
Both resulting executables ran and depended only on libc. This checks the
absence of direct reverse imports for this generated text object in these
builds. It does not exercise the standalone object's operations or cover
boot, owners, scheduler, workers, or foreign integrations.

The legacy [RT1 inventory](rt1_results.md#native-inventory) counts unique
archives across whole installed profiles and includes names present from
unused functions in selected objects. The current map evidence adds member
attribution for one authored archive. These table sizes measure this
fixture and its literal control. The legacy before/after numbers cover
different package sets and are not size or performance baselines for this
table. The legacy isolated C++ boot, integer errors and owner probes cover
a distinct subset. Full inventory still needs per-profile archive discovery,
content deduplication, source and generator provenance for the remaining
members, selected native and external service maps, and reverse-import
checks across the remaining migrated core and each retained exception.
