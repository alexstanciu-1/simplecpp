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

## Joined Alpha package inventory

On `575d00f96fab65b6f9143bd6deb916b23830b251`, the static inventory
verified 342 installed inputs in each SDK, along with package ancestry,
archive pins, exported symbols and the provider receipts. The selected
Core catalog has nine aliases and eight distinct archives with 62 members.
Wide has 22 aliases and 22 distinct archives with 211 members. The Wide
catalog digest matches the earlier snapshot. The plain WSL inventory
still leaves the three WebView host dependencies unresolved. The isolated
dependency view and real host execution are separate release evidence.
[Joined inventory report](/tmp/scpp-r2-alpha-g01g02.B7lT93FJ/rt1-inventory.json)

## Joined Wide host replay

At `d038a02ba37654641692077dcd988940c9839471`, both copied installations
passed the 342-input RT1 attestation in plain WSL and in the existing
isolated `/usr` dependency view. The SDK inventory digest was
`7d6a89ddcdf470dc5999fc6a6bd5295c3ee49f2e9569572e204f7c9cef3e4ffd`.
Core verified nine aliases and eight distinct archives with 62 members.
Wide verified 22 aliases and 22 distinct archives with 211 members.
Package metadata, archive definitions and ancestry match between the two
host views and the earlier `575d00f96` inventory. The Wide catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

Plain WSL resolved Core's numeric math role and nine of the twelve Wide
companion roles. The unresolved roles were `libwebkit2gtk-4.1.so.0`,
`libjavascriptcoregtk-4.1.so.0` and `libjson-glib-1.0.so.0`. The
isolated view resolved all twelve from eleven distinct DSOs. All resolved
DSO digests there matched the earlier `fdd8e3b99` isolated RT1 capture.
Compared with plain WSL, the isolated view supplied different bytes under
the same GLib, GObject and GIO SONAMEs. The other six roles resolved to
the same bytes in both views. The two math roles share one libm.

Plain WSL still lacks GTK, WebKitGTK, JavaScriptCoreGTK, JSON-GLib and
GIO Unix development metadata, plus `fcgiapp.h`. The isolated view
provided them. Curl, MariaDB and PCRE2 development probes passed in
both views. `xdpyinfo` is absent in both, so support replay's optional
`--display` preflight needs that tool. The focused desktop qualifier
uses a working X11 display directly.

The existing [Wide selector smoke](../../../runtime_2/qualification/wide_selection/check.py)
passed through the copied SDK's ordinary launcher with an authenticated
private Xvfb display. The original and boxed variants passed in Debug
and Release, including GTK creation and Webview readiness. All four
final ELFs had direct `DT_NEEDED` entries for the three previously
unresolved libraries, GTK, GObject, GLib, GIO and libc. The manifests list
17 archive inputs per original build and 18 per boxed build, with no
application C++ sources, adapters or fallback. Archive selection can
include unused providers. Curl, MySQLi and FastCGI companion lookup
passed without exercising their hosted services. The same smoke on plain
WSL stops on its first normal launcher build with
`Missing qualified Runtime 2 Webview webkit library`.

Use copies of `core` and `wide` from the exact stage in a new `$work`
directory. The existing `with-native-usr` helper and extracted payload
come from the earlier isolated WSL capture.

```sh
XDEBUG_MODE=off python3 -B runtime_2/qualification/rt1_native_inventory.py d038a02ba \
  --core "$work/core" --wide "$work/wide" > "$work/plain.json"
XDEBUG_MODE=off "$work/with-native-usr" "$payload" \
  python3 -B runtime_2/qualification/rt1_native_inventory.py d038a02ba \
  --core "$work/core" --wide "$work/wide" > "$work/isolated.json"
mkdir -m 700 "$work/xdg"
XDEBUG_MODE=off "$work/with-native-usr" "$payload" \
  bwrap --dev-bind / / --tmpfs /tmp/.X11-unix -- bash -c \
  'chmod 1777 /tmp/.X11-unix && exec xvfb-run -a env XDG_RUNTIME_DIR="$1/xdg" \
    python3 -B runtime_2/qualification/wide_selection/check.py "$1/wide" "$1/smoke"' bash "$work"
```

[Exact stage](/tmp/scpp-r2-alpha-joined-d038.pRfMPuao) ·
[Isolated host payload](/tmp/scpp-r2-wide-isolated.MnRXltAl) ·
[Inventory, prerequisite probes and hosted results](/tmp/scpp-r2-wide-host-refresh.dDnxty5o)

## Retained native boundaries for Alpha

- PHP `date()` keeps the two bundled timelib calendar C units and the
  calendar projection compiled as C into the date archive.
- Current-process RSS from `memory_get_usage()` keeps the fixed-format
  libc `__isoc99_fscanf` call for `/proc/self/statm`. The C source is the
  compile-only ABI probe used during publication. [Current RSS evidence](runtime_2_process_current_rss_candidate.md)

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

## Composed form and query link attribution

The focused Wide replay at `c8b76ce74547231b6ab5f8162f9686779419f6c8`
used a private SDK copy with 340 verified staged compiler inputs and
inventory identity
`0183288770dc744bf35a27d360584dd81ba2197b323ca1e979d433c0aa8ad59d`.
It ran under the existing isolated `/usr` dependency view with the SDK's
form and query source directories and the query publication source parked.
The existing [detached form/query witness](../../../runtime_2/qualification/form_query/check.py)
publishes a `recode` library that calls `parse_str` and `http_build_query`.
It builds the installed client with that library's source parked. The
direct companion uses the same caller and function in two application
source units with `export` removed for the local function. A literal
control retains the same profile and output bytes. All variants match
PHP's `a%5Bx%5D=long+value&b=one+two` with an empty stderr.

| Provider | Publication | Archive |
| --- | --- | --- |
| Form | `fc61973c55644192f570b6a06b83a712921551b7b87f03c1cad36180b85ac8f2` | `02f400a42ef3c054a93be5ac5f3745319666a9eafafa54c433ef4d16df769105` |
| Query | `2d17e334082dd9e00d036804435113b457dfde8c1bfed9858dadc7549f040f31` | `6eefc5a6db089fcae25e9e5ffdf88828eee4fc367e67f4c8dd4e25e98fb34f7e` |

The direct client passes the installed fields, form and query archives to
the linker. In both build modes the link map extracts two of the three
form members and five of the six query members, contributing 10 and 50
strong global text definitions respectively. It extracts zero fields
members. The control passes only the fields archive and extracts zero
archive members. In each mode the detached client extracts one `recode`
member plus the same form and query members from the detached package's
byte-identical archive copies. Fields appears twice by path in the
detached link plan and contributes zero members there as well.

The direct application's `recode` object imports the form `parse_form`
export and the query `fields\query_mixed` export. The detached `recode`
archive member has the same import edge. Form's parser (`03d4faca`) pulls
in its vector append specialization. Query's mixed entry (`464ba97b`)
pulls in URL encoding (`d8f17a41`), float text (`a800b862`), integer keys
(`8427aa52`) and its own vector append specialization. The selected form
members import 11 SDK text operations, including `decode_form`. The
selected query members import seven, including `format_query_binary64`.
That float formatter is supplied by generated SDK text even though this
input contains strings only. These are object references and may include
unexecuted operations.

The generated SDK text and collection objects have only libc imports.
The generated application entry has a separate weak cleanup reference to
`root.error.finish`. Both providers define it, and the final link map
attributes its definition to the form parser in all composed cases. The
optional `foreign.error.finish` is weak and remains unresolved. There is
no direct import of a form or query symbol from the generated SDK text or
collection objects in this witness.

The same GNU ld map method as the fields witness was used. The recorded
Clang argument vectors show five application IR compilations for direct
composition and four for the nonusing or detached application in each
mode. Producer compiles for the detached library also use IR. All six
application manifests exclude native support sources, helper calls,
bindings and fallback adapters. The executables list libc as their only
direct dynamic dependency. This adds one composed service-free witness.
The remaining migrated core and representative clients of native or
external services still need selected-link and reverse-import coverage.

## Native Regex link attribution

On the same exact `c8b76ce74547231b6ab5f8162f9686779419f6c8` Wide compiler
and isolated `/usr` view, the unchanged [match-status witness](../../../runtime_2/qualification/regex/preg_match_status.phs)
passed with `verified` and empty stderr in Debug and Release. It exercises
match, no match, invalid pattern, invalid UTF-8, and a subject containing
NUL. The private SDK copy had the Regex authoring and publication source
directories parked. The literal control prints `verified` and uses the
same manifest, including explicit Regex selection.

The Regex publication was
`ce5a9ec60a98c59e26006e0e4ad44e45b8e80f6def0ee0e42f678580763a0c8d`.
Both clients passed the pinned authored provider archive
`f9858e4a909a5171bea2c0f72d03df06612a3539b919f25117884903eeff7314`,
its bundled native PCRE2-8 archive
`5ed0d1c223f4f367a492fa0b4a2afa105ec9752d44f9575504a6c49ecf048f6a`,
and the ambient fields archive to the linker. The ordinary launcher
compiled six LLVM IR units per client and mode. The application IR calls
the `regex\preg_without_output` export and contains no direct
`pcre2_compile_8` reference. All application manifests have empty native
and support source lists and no fallback. `readelf -d` shows only libc as
a direct dynamic dependency in both clients and modes.

| Witness | Authored Regex members | PCRE2 members | Fields members |
| --- | ---: | ---: | ---: |
| Match status, each mode | 1 of 35 | 18 of 27 | 0 of 7 |
| Literal control, each mode | 0 of 35 | 0 of 27 | 0 of 7 |

The link map attributes `regex\preg_without_output` to the authored
[scalar provider](../../../runtime_2/regex/scalar.phs) member `a708a4e1`.
That member supplies six strong text definitions, including three public
Regex exports. Its undefined references include six PCRE2 C ABI entries
for compile, match, code and match-data retirement, match-data creation,
and ovector access. It also imports three generated SDK text operations
and libc support. The application entry's weak `root.error.finish`
resolves to the same provider member. The separate optional
`foreign.error.finish` remains weak and unresolved.

The native engine members contribute 71 strong text definitions, 19 of
which are localized in the final executable. Their non-engine references
are libc and POSIX services, including allocation, `mmap`, `munmap`, and
pthread mutex operations. These are native provider dependencies. The
native engine members have no reverse imports of project symbols. The
generated SDK text and collection/interface support objects likewise have
no imports of the Regex provider or engine.

A separate diagnostic relink of the same compiled objects and archives
used a test-only C observer and GNU ld `--wrap` for PCRE2 compile and match
entries. It preserved the fixture output and observed six compile and
five match calls in each mode. The observer was outside the ordinary SDK
build and is excluded from all archive and dynamic dependency counts.
This establishes actual engine use for one service-free path. Other
Regex shapes and service-backed modules remain outside this link witness.

## Native worker and cooperative scheduler attribution

The worker-selected Core and Wide SDKs at `fdd8e3b99` verified all 341 staged
compiler inputs, the installed collection generation, and all package and
archive pins. Core verified nine catalog entries and eight archive pins.
Wide verified 23 catalog entries, 23 archive pins, and all 12 system
companion roles in the isolated WSL dependency view. Both profiles select
the same eight-member worker archive and two-member cooperative archive.

The ordinary Wide launcher built four applications in Debug and Release
with the same SDK selection. The literal control and cooperative-only
witness print `42`. The unchanged R04 worker fixture prints
`48|95|59|3`. The combined split-source worker and cooperative case prints
`FR|9|5:9`. A linker map records actual archive member extraction.

| Application | Worker members | Cooperative members | Application LLVM compile jobs |
| --- | ---: | ---: | ---: |
| Literal control | 0 of 8 | 0 of 2 | 4 |
| Threaded worker batch | 6 of 8 | 0 of 2 | 4 |
| Cooperative wait | 0 of 8 | 2 of 2 | 4 |
| Combined | 6 of 8 | 2 of 2 | 5 |

Only the worker cases import pthread create, join, mutex, and condition
operations. Only the cooperative cases import `clock_nanosleep`. Libc is
the sole direct dynamic dependency in all eight builds. The LLVM manifests
exclude application native sources, helper calls, bindings, and fallback
adapters. The literal application's link inputs contain neither scheduling
archive.

[Selected SDK inventory](/tmp/scpp-r2-alpha-fdd8.m1ap26u3/rt1-selected.json) ·
[Link maps and import results](/tmp/scpp-r2-alpha-fdd8.m1ap26u3/rt1-link)

## Process shell pipe attribution

The fresh Wide installation at
`021de4ab4603bbe2c01bed042974858e9cce0c98` matched all 341 staged compiler
inputs. It used the existing isolated WSL development dependency view and
the boxed, cooperative and threaded installer selections. Its catalog SHA-256
was `0c5b7e1455282d963bcab7c90b0314bdc2d697e0a5e023a945328a190b2dd0ac`.
The qualifier relocated the SDK and parked the Process publisher, its authored
sources and its loose producer objects before application compilation.

The unchanged [PHP shell fixture](../../../runtime_2/qualification/process_shell/main.phs)
uses ordinary `shell_exec` and fixed local commands. It checks counted binary
stdout, an empty result, inherited stderr, nonzero child status and a
16,386-byte output spanning several reads. In Debug and Release it printed
`arg|literal stdout|A<NUL>B|empty|16386` and wrote one `inherited stderr` line.
The worker-free control used the identical manifest and printed the same
counted stdout as a literal, with empty stderr.

| Per build mode | Process archive members extracted | Fields archive members extracted | LLVM compile jobs |
| --- | ---: | ---: | ---: |
| Shell fixture | 1 of 9 | 0 of 7 | 9 |
| Literal control | 0 of 9 | 0 of 7 | 9 |

The application passes the authored Process archive
`19cc49e283799c34e522e82a99bd120ddeb6979ad62f35f80d4a68d0db978bb6`
from publication
`7a23130ae003e7914d28410384ce671b69cad3faebdc8b733d77a6b8e3e12845`
and the ambient fields archive to the linker in both cases. The map
attributes the one extraction to the application's reference to
`process\shell_output`. The extracted member `be9b8e55` comes from
[authored shell policy](../../../runtime_2/process/shell.phs) with compiler-owned
bindings to the Linux libc pipe operations. It defines the export and
five authored owner methods. Its native undefined entries are
`popen`, `fread`, `ferror`, `pclose`, `malloc`, `free`, `memcpy` and
`_Exit`. Its three remaining imports are resolved by the generated SDK text
unit's append, contains and size functions. The application and generated
support objects have no direct imports of the libc pipe operations.

The prebuilt Process archive also includes the distinct producer-side
[C child host adapter](../../../runtime_2/process/child.c) member
`e34039dc`. Neither executable extracts it. Neither application manifest
links the worker or cooperative archive. Pipe functions appear as dynamic
imports only in the shell client, and libc is the sole direct dynamic
dependency in both clients. Application manifests have empty native/support
source, helper, binding and adapter lists. The recorded Clang compile jobs
all take LLVM IR. Replaying only the exact application link command
with a GNU linker map reproduces each launcher executable byte for byte.
This is a selected-link witness for the shell role.

```bash
WORK=/tmp/scpp-r2-rt1-process-link.9f3xVfZO
XDEBUG_MODE=off python3 -B runtime_2/qualification/process_shell/check_link.py \
  "$WORK/wide" /tmp/scpp-r2-rt1-process-recheck
```

[Stage attestation](/tmp/scpp-r2-rt1-process-link.9f3xVfZO/attestation.log) ·
[Link evidence](/tmp/scpp-r2-rt1-process-link.9f3xVfZO/verified.log) ·
[Maps and compiler traces](/tmp/scpp-r2-rt1-process-link.9f3xVfZO/verified)

## Inventory and process link replay at c9fae7bb8

The staged Core and Wide SDKs at `c9fae7bb8546f9745b29be2139cbb96f31fc16cb`
each matched 342 compiler inputs. The inventory includes 22 distinct
verified archives across both profiles. Core counted 54 members from
740,746 archive bytes. Wide counted 211 members from 4,959,620 archive
bytes. These are package counts.

The installed Wide process shell pipe replay and literal control each
compiled nine LLVM units in Debug and Release. In each mode the pipe
selected one member of the nine-member process archive. The literal
control selected zero. The selected member's eight OS imports resolve
through libc, and its three text imports resolve through the generated
SDK text unit. The ordinary builds contain no application C++ or fallback.

[Exact staged RT1 inventory](/tmp/scpp-r2-composed-lock.KAMY6ZWN/rt1.json)
· [Process link maps and manifests](/tmp/scpp-r2-composed-lock.KAMY6ZWN/process-link)

## Core filesystem read link and reverse imports

The fresh boxed Core stage at `c9fae7bb8546f9745b29be2139cbb96f31fc16cb`
matched 342 staged compiler inputs at digest
`7214084732880f5cd0b35b723100b06862f03bbd0a2a46865e7f1ff013140f85`.
Its runtime catalog SHA-256 was
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
The qualifier copied the stage and parked the filesystem and canonical
text publishers, authored source directories and loose filesystem producer
objects. Both applications selected `runtime::filesystem` through the
ordinary manifest.

The unchanged [checked read fixture](../../../runtime_2/qualification/filesystem_read/main.phs)
delivered 6,129 input bytes, including counted NULs, in Debug and Release.
Its missing-file outcome preserved the prior string and reported
`error:keep:fs_get: cannot open file|done|keep`. The control printed the
same successful output as a literal with the same module selection.
Every successful run had empty stderr.

| Per build mode | Filesystem members extracted | Fields members extracted | LLVM compile jobs |
| --- | ---: | ---: | ---: |
| Checked file read | 1 of 17 | 0 of 7 | 7 |
| Literal control | 0 of 17 | 0 of 7 | 7 |

The filesystem publication is
`6d3927eae5c9fa3d866d0335509437d7dee05b229a860f9c82cdd0415c24486b`,
with archive
`b59afbd6ac9522856d0515229d038aeccc93b773ea611e99b5fda7b269038c05`.
Both applications pass this archive and the default fields archive on
the linker command. The map attributes the single extraction to the
application's import of `filesystem\read_bytes`. Member `d612e668`
comes from [authored read wrappers](../../../runtime_2/filesystem/read.phs).
It defines both the checked and false-sentinel read exports. It imports
`fopen`, `fread`, `ferror`, `fclose`, `malloc`, `free`, `memchr`,
`memcpy`, `_Exit`, and the SDK text provider's `append_text` symbol.
Only the reading executable imports the four stdio functions. The
read application's weak `root.error.finish` reference resolves to the
same filesystem member. The weak `foreign.error.finish` remains
unresolved. Both executed programs have libc as their only direct DSO.

The six nonapplication objects comprise the generated SDK text unit,
the authored hash and vector units, and three verified interface units.
Their undefined symbol sets in either case contain only libc functions
and have no intersection with the filesystem archive definitions.
Linking these six objects with a minimal LLVM `main` and
`--no-undefined`, without any installed archives, produced working
libc-only executables in both modes. This isolates direct reverse imports
for the generated Core support reached by this filesystem client.
It leaves other filesystem members and other services outside the witness.

The launcher manifests exclude application C++, native and support source
entries, helper calls, bindings and fallback adapters. The Clang trace
records only LLVM compile jobs. Replaying only the exact link with a GNU
linker map reproduces all four launcher executables byte for byte.

```bash
install -d "$NEW_WORK"
cp -a "$EXACT_CORE_SDK" "$NEW_WORK/core"
cp "$LINK_DRIVER" "$NEW_WORK/link-read.py"
XDEBUG_MODE=off python3 -B "$NEW_WORK/link-read.py" "$PWD"
```

[Link driver](/tmp/scpp-r2-rt1-core-filesystem-verified.bXhy8YkB/link-read.py) ·
[Stage and symbol report](/tmp/scpp-r2-rt1-core-filesystem-verified.bXhy8YkB/report.json) ·
[Link maps and compiler traces](/tmp/scpp-r2-rt1-core-filesystem-verified.bXhy8YkB/inspection)

## Core boxed JSON link and reverse imports

The packed Core stage at `29efd51d516bb671df1263b564f0b2021f5ddb82`
matched 342 compiler inputs at digest
`7214084732880f5cd0b35b723100b06862f03bbd0a2a46865e7f1ff013140f85`.
Its runtime catalog SHA-256 was
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
The qualifier used a private copy with the JSON publisher, authored
sources and loose producer objects parked. The canonical text publisher
and authored source directory were also parked.

The [round-trip fixture](/tmp/scpp-r2-rt1-core-json.p01vSdg4/main.phs)
uses ordinary `runtime::json` selection, `json_decode_mixed` and
`json_encode`. A malformed second decode preserves the first mixed
value. The result retains a counted NUL through re-encoding and prints
`{"n":0,"s":"A\u0000B","items":[false,7]}`. The literal control prints
the same lines with the same manifest. Both modes return zero with empty
stderr.

| Per build mode | JSON members extracted | Fields members extracted | LLVM compile jobs |
| --- | ---: | ---: | ---: |
| Boxed round trip | 9 of 11 | 0 of 7 | 5 |
| Literal control | 0 of 11 | 0 of 7 | 5 |

The installed JSON publication is
`134aa6eccd08d246a855a764b43eaee82e5e513c584ecf5341d62f2376b5f623`,
with archive
`c2d36d1bc4f7b8838155097fd84f9f42efdf34e04419aae7425b21e56c1866a3`.
Both applications pass the JSON and ambient fields archives to the
linker. The JSON application's direct imports first select
`boxed_reader_mixed.phs` (`ad022146`) and `boxed_writer_mixed.phs`
(`694af2c3`). These pull in the lexical, number and string units
(`4bef74f1`, `116fd5a5`, `149bb50c`), publication text helpers
(`33aae23f`), the scalar writer (`ef0677d8`), and the package's vector and
hash specializations (`55fed746`, `0a0940cb`). The dynamic reader and writer
members remain unselected. The JSON document and structural companions
stay outside the application link plan.

The extracted JSON members have ten forward imports of generated SDK
text functions, including byte reading, append, integer formatting and
JSON binary64 formatting. The selected mixed reader also imports
`newlocale`, `strtod_l` and `freelocale` from libc. These are references
in the selected object. The fixture uses integers and does not exercise
the decimal parse branch. The JSON number C source used during publication
is a compile-only ABI probe. The corresponding selected codec members come
from authored source and the shared collection specializations. Both
executables have libc as their only direct dynamic dependency.

The four nonapplication objects comprise generated SDK text, vector,
hash and the verified interface unit. Their undefined symbol sets in both
the JSON application and the control contain only libc functions and have
no intersection with definitions in the JSON archive. Linking those four
objects with a minimal LLVM `main` and `--no-undefined`, without installed
archives, produced working libc-only programs in both modes. This isolates
generated Core reverse imports for the selected boxed codec. It leaves
unselected codecs and other Core providers outside the witness.

The application manifests exclude C++, native and support source entries,
helper calls, bindings and fallback adapters. The recorded Clang compile
jobs all use LLVM IR. Replaying only the exact link with a GNU linker map
reproduces all four executables byte for byte.

```bash
install -d "$NEW_WORK"
cp -a "$EXACT_CORE_SDK" "$NEW_WORK/core"
cp "$WITNESS_SOURCE" "$NEW_WORK/main.phs"
cp "$LINK_DRIVER" "$NEW_WORK/link-json.py"
XDEBUG_MODE=off python3 -B "$NEW_WORK/link-json.py" "$PWD"
```

[Link driver](/tmp/scpp-r2-rt1-core-json.p01vSdg4/link-json.py) ·
[Stage and symbol report](/tmp/scpp-r2-rt1-core-json.p01vSdg4/report.json) ·
[Link maps and compiler traces](/tmp/scpp-r2-rt1-core-json.p01vSdg4/inspection)

## Date and Strtotime link attribution at `0de41e4d1`

A private copy of the notice-qualified Wide extraction verified 342
compiler inputs at `0de41e4d1162db2248e1e8b5f6e975d86b0ae034`, with
compiler input digest
`9a2256a99850b76c6ba1e4d38c5c0e0c36dea0d969665c84e456f29b5dad745c`.
The ordinary launcher built both PHP datetime fixtures and their literal
controls in Debug and Release. Each control used its matching fixture's
unchanged `runtime::datetime` manifest. The extraction lacked the datetime
producer sources, loose objects and publisher scripts.

| Application | Archive members extracted in each mode | Direct ELF libraries |
| --- | --- | --- |
| `date` token and counted-byte corpus | 4 of 4 from Date | `libc.so.6` |
| `strtotime` parse and clock corpus | 10 of 10 from Strtotime | `libc.so.6`, `libm.so.6` |
| Both same-module literal controls | 0 | `libc.so.6` |

Date selected its authored `date.phs` entry, `date_calendar.c`, and the
bundled UTC and weekday units `timelib/utc.cpp` and `timelib/dow.cpp`.
The publisher compiles both of those `.cpp` files as C. Strtotime selected
its authored `strtotime.phs` entry, the C bridge, and the eight bundled
units `utc.cpp`, `dow.cpp`, `parse_date.c`, `parse_posix.c`, `parse_tz.c`,
`timelib.c`, `tm2unixtime.c` and `unixtime2tm.c`. `parse_date.c` imports
`pow` and `timelib.c` imports `floor`. The launcher passed the same base,
clock, Date, Strtotime and fields archives in all eight link commands,
with the qualified system math library scoped by `--as-needed`. No other
archive members were extracted. The controls and Date did not retain
libm. Each application archive's authored entry imports generated SDK
text functions and `clock_gettime`.

The generated nonapplication objects imported only libc functions, with
no references to any definitions in either retained archive. Those objects
linked and ran with a minimal LLVM entry and `--no-undefined`, without
SDK archive inputs. Each ordinary build recorded four LLVM compile jobs,
zero application C++ inputs and no fallback adapters. Adding a GNU link
map to the captured link command reproduced all eight executables byte
for byte.

The Date token and counted-byte fixture matched PHP in UTC and New York.
Strtotime matched the existing 15 installed cases and the injected clock
failure in both modes. Both selected generations carried a timelib notice
with the exact pinned repository SHA-256
`2120d029e7c67b9d08c1f665f1c3ed581206f00970b664cccdebe1419bf566e9`.
This covers retained Date and Strtotime attribution for these installed
clients. The final receiving-OS replay is separate.

[Link driver](/tmp/scpp-r2-rt1-timelib-0de.zw2ACpE2/link-timelib.py) ·
[Artifact, symbol and behavior report](/tmp/scpp-r2-rt1-timelib-0de.zw2ACpE2/report.json) ·
[Link maps and compiler traces](/tmp/scpp-r2-rt1-timelib-0de.zw2ACpE2/inspection)

## Combined capability stage refresh

The ordinary combined Wide installation at
`10ea0f0f2fbc3ab2dcd8a729f159b173b92cd579` attests all 342 compiler
inputs at the docs-only follow-up `ab6f3567eb5b0cba2df373c9caff0509c6cbea6d`.
The staged compiler digest is
`fb5b2fbe6e631463704ec59222eae76965614730fd03607a9569b515943c63d3`.
The static inventory compared it with the installed `6de2b4b57` Wide
stage. It checked the new package and archive pins against the installed
interfaces and confirmed their published symbols. The three changed
packages retain their previous target, function-to-symbol mapping,
record names, services, and collection generation.

| Package | Prior → current publication | Prior → current authored archive | Members | Published functions |
| --- | --- | --- | ---: | ---: |
| MySQLi | `7ea8fd60…` → `08d2f21e…` | `27d48892…` → `0d47a416…` | 14 | 64 |
| Regex | `e62b2f51…` → `fd522cf8…` | `f9858e4a…` → `89bd2175…` | 35 | 283 |
| Worker probe | `b2d6a18c…` → `f771a8b7…` | `0f3e951d…` → `4ee0fd10…` | 8 | 1 |

Across the republished archives, the 44 MySQLi Connector/C references,
11 authored Regex PCRE2 references, and 11 worker pthread references
retained the same symbol sets. The Connector/C role still resolves
`libmariadb.so.3`. The PCRE2-8 companion has the same 27 members and archive
pin `5ed0d1c223f4f367a492fa0b4a2afa105ec9752d44f9575504a6c49ecf048f6a`.
The independently selected cooperative archive also retains pin
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
[Exact package receipts and role imports](/tmp/scpp-r2-rt1-combined.Ga8GHHze/receipts.json)

The unchanged Regex match-status fixture and identical-manifest literal
control each printed `verified` with empty stderr in Debug and Release.
The ordinary launcher selected LLVM 2 in a private relocated copy with
Regex authoring sources, publisher, and loose provider build parked. Each
application compiled six LLVM IR units. Linker maps show that the Regex
client draws one authored provider member and 18 static PCRE2 members in
each mode. The literal control draws zero archive members. Neither client
draws a fields member, though fields, Regex, and PCRE2 are linker inputs
for both. The client IR calls the authored Regex export. That provider
member references six PCRE2 C ABI entries. The engine's external
references are libc and POSIX services, and generated SDK support has
no provider or engine reverse imports. The four application manifests
and captured compile commands show no application C++, native or
support source compilation, or fallback. Libc is the sole direct
dynamic dependency for all four applications.
[Ordinary launcher replay](/tmp/scpp-r2-rt1-combined.Ga8GHHze/replay.log) ·
[Member, symbol, and import attribution](/tmp/scpp-r2-rt1-combined.Ga8GHHze/attribution.log)

This replay refreshes actual link selection for the changed Regex
publication. MySQLi and worker results here cover static receipts and
native role verification. Their earlier hosted and selected-link
witnesses retain their original revision pins.
