# RT1 Runtime 2 installed native inventory

Doc Status: planning

## Core and Wide publications

Run the [static inventory](../../../runtime_2/qualification/rt1_native_inventory.py)
against the exact installed SDK paths. This verifies staged compiler
inputs, walks the runtime module catalog, and uses the installed Runtime 2
validators for ordinary library interfaces and for private text, sparse
source and cooperative providers. The report checks declared collection
ancestry against the installed provider, checks function symbols against
their archive definitions, and lists each archive once by its verified
content digest. Runtime aliases, native symbols and host companion roles
are separate fields in the report.

```bash
python3 runtime_2/qualification/rt1_native_inventory.py 1e6095413 \
  --core "$core_sdk" --wide "$wide_sdk" > rt1-inventory.json
```

Both profiles at `1e609541301fe0076d1b76ab1515e72895fdd264` match 340
staged compiler inputs, with inventory identity
`ff32dea2d598c97838230c2d59d47d4323c7e8feb10735905ecee109bc083f9f`.
Core catalog SHA-256 is
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
Wide catalog SHA-256 is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

| Installed inventory | Core | Wide |
| --- | ---: | ---: |
| Runtime catalog aliases | 8 | 22 |
| Public archive package generations | 6 | 20 |
| Declared interface functions | 131 | 649 |
| Declared interface records | 4 | 38 |
| Distinct archives, including the private cooperative archive | 7 | 22 |
| Member entries across those distinct archives | 54 | 211 |
| Distinct strong global text names across those archives | 285 | 1,713 |
| Total bytes across those distinct archives | 740,746 | 4,959,620 |

All seven Core archive digests are also present in Wide. The private
cooperative archive has two members and is selected by its own installer
receipt. The sparse cursor in these packages uses a verified source
interface, and the numeric module is a manifest-only capability. Neither
contributes a packed archive. Both installations select the same authored
collections generation `fb85703a67f2dc3ed44ab172fcf52a72a3c4fe130ef313d71bd2e2df2bd29fb9`
and sealed text generation `a4f4f4376ce66e888565fb3daf2aab3fc424631711d67c2bb2732210218f9974`.
The `ui` and `webview` aliases each publish a distinct `runtime-ui`
generation. The counts cover catalog contents. Any given application
selects a compatible combination of module roles.

The Wide regex publication has a 35-member provider archive and a
27-member bundled PCRE2-8 archive. The latter defines 96 strong global
text names, including `pcre2_compile_8`. Both datetime date and strtotime
archives contain bundled timelib definitions. Provider staging can also
leave unselected producer artifacts. For example, `ui-build/host.so`,
`webview-build/host.so` and `fcgi-build/host.so` are C qualification probes.
Their ELF dependencies corroborate the producer linkage. The installed
catalog selects the pinned package archives and the link planner resolves
host companions separately. Probe `.so` files and loose build objects are
outside the packed-archive counts.

| System role | SONAMEs |
| --- | --- |
| Numeric power and strtotime | `libm.so.6` for both roles |
| UI and Webview GTK | `libgtk-3.so.0`, `libgobject-2.0.so.0`, `libglib-2.0.so.0` |
| Webview host | `libwebkit2gtk-4.1.so.0`, `libjavascriptcoregtk-4.1.so.0`, `libjson-glib-1.0.so.0`, `libgio-2.0.so.0` |
| curl lifecycle | `libcurl.so.4` |
| mysqli Connector/C | `libmariadb.so.3` |
| FastCGI | `libfcgi.so.0` |

The read-only system lookup uses the installed compiler's target validation
and driver lookup for each role. Core advertises the numeric math role.
In plain WSL nine Wide roles resolved, while the WebKit, JavaScriptCore and
JSON-GLib roles did not. The existing isolated `/usr` dependency view
resolved all twelve Wide roles with eleven distinct library digests. Both
reads produced identical package inventory and provider ancestry. The role
plans do not report an application's final `DT_NEEDED` entries or prove
that a hosted service is running.

## Focused fields link and reverse imports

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
a distinct subset. Completing RT1 still needs source and generator
provenance for the remaining members, selected native and external service
maps across representative installed applications, and reverse-import
checks across the remaining migrated core and each retained exception.
