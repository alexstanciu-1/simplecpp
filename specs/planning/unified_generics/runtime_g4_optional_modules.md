# G4C and G4E optional module and query inventory

Doc Status: planning

Measured on dev002 at `10229af5b`. This is a snapshot of the opt-in SDK.
It excludes regex, JSON and boxed data. The production selection is unchanged.

## What was counted

The default CMake preset had filesystem, process, datetime and regex enabled.
Also configure `SCPP_ENABLE_IO`, `SCPP_ENABLE_CURL`, `SCPP_ENABLE_MYSQLI` and
`SCPP_ENABLE_UI` with `ON`. Build the production providers and compiler
publication, then run `publish-collections` against that generated compiler.
Numeric declarations are published separately from the native build option.

For each distinct quoted lookup key in the generated
`compiler/generated/types/registry.php`, resolve its optional module with
`type_registry::required_module`, `runtime_functions::resolve` or
`runtime_constants::integer`. For calls, count both source lookup keys and
distinct native symbols after expanding fixed and arity-specific alternatives.
Compare against `interface.json` through `type_availability::bind_partial_module`
and its ordinary admission checks. For resource fields and auxiliary collections
inspect the SDK generator plan as well. A granted signature measures admission.
It does not prove that every behavior or every combination of arguments ran.

| Module | Granted call keys | Native symbols | Named types | Integer constant keys |
| --- | ---: | ---: | ---: | ---: |
| Filesystem | 49/49 | 38/38 | 3/3 | — |
| Process | 21/21 | 17/17 | 5/5 | — |
| I/O | 36/36 | 25/25 | 3/3 | 6/6 |
| Datetime | 15/15 | 14/14 | — | — |
| Numeric | 1/1 | 1/1 | 6/6 | — |
| Curl | 0/18 | 0/22 | 0/2 | 0/40 |
| MySQLi | 0/99 | 0/51 | 0/7 | — |
| UI | 0/12 | 0/12 | 0/3 | — |

The five admitted modules expose 122 keys through 95 distinct symbols.
Comparing key strings alone overstates the gaps. For example, filesystem
and datetime have 11 and 1 additional keys respectively sharing an already
granted physical signature. Both C++ and LLVM ran the filesystem and datetime
clients from `standard_collections/modules.py`, an I/O open/read/close client,
and a CLI argument-count client. The embedded
`function_fragment.parameters` field needs an independent projection even
when its owner type is available. The process test covers copy-out through the
pinned field grant. CLI source file and directory macros have a separate
relocation test in `standard_collections/cli.py`.

## Query alternatives

Each generated PHP `http_build_query` arity from one through four contains
ten alternatives. Nine are typed collections.

* Vectors of bool, float64, int64 or string.
* Maps of int64 or string values with int64 or string keys, plus uint8
  values with int64 keys. Type arguments are value first.
* The remaining alternative takes `mixed`. Its implementation belongs to
  the boxed-data boundary. It is not a missing typed collection overload.

The three `implode` alternatives are a string vector and two string-valued
maps with int64 or string keys. The installed bridge reads the dense
insertion-order entries. It must preserve the generated set of admitted
alternatives, including cases like `hash<bool,string>` that remain rejected
for queries.

Run `python3 -B compiler/tests/compiler_capabilities/standard_collections/queries.py WORK --sanitize`
with the layout from `fields.py`. The test includes all typed alternatives,
default and explicit separators, encoding, embedded zero bytes, empty inputs,
order and exceptions, incremental edits and ten rejected calls. Both production
emitters and all four installed provider/consumer pairings passed, including
the instrumented query runs with ASan and UBSan.

## What prevents a switch for external modules

The configured production libraries below built on dev002. Both production
emitters passed the local probes. Both consumers of the installed C++ SDK
stopped at the missing module import. No database server, network service
or graphical session was used.

* **Curl** (libcurl 8.5.0). A local file URL returned the expected three
  bytes and a readable response header list. Pin the selected
  `curl-deps/libcurl.so` and qualify the handle, response, result and
  constant headers. Reuse read-only string-list input for both header setters
  and the process field projection for `curl_response.headers`. Preserve
  the overload contracts for both option-setting families. The native
  translation unit also uses boxed operations for getinfo and option setting.
  Those dependencies must be supplied or isolated before publishing a subset.
* **MySQLi** (MariaDB Connector/C 3.4.10). A local batch accepted integer and
  string lists and cleared successfully. Pin `mysqli-deps/libmariadb.so`.
  Check the four batch inputs (integer, float, text and blob), ID slices
  with a trailing value pack, retained reference slots for parameter binding,
  and dynamic fetch, cursor and execute operations. The plan also generates
  `hash<mysqli_stmt,string>` without mentioning it in the direct call list.
  Qualify statement retention and final release independently of batch input.
  A database integration test remains necessary.
* **UI** (GTK 3.24.41). An unexecuted branch calling `ui_app_create` linked
  successfully. Pin GTK, GObject and GLib from the existing UI manifest.
  Qualify the handle, event and carrier declarations and test main-thread
  execution and cleanup in a graphical environment. No direct collection
  signatures surfaced here.
* **FCGI and Webview** remained unconfigured. FastCGI development files and
  the json-glib pkg-config entry were absent. WebKitGTK alone is insufficient.
  Repeat the registry and execution audit on a configured builder, including
  Webview's dependency on UI. These modules are outside the counts above.

For each package, follow the bounded artifact selection already used for PCRE2.
The provider archive, selected native libraries, generated headers and module
dependencies must agree across publication, validation, linking and incremental
invalidation. Check missing and altered assets and preserve the ordinary
disabled-module diagnostics. No external provider has been activated by this
audit.

## UI qualification after the inventory

The installed collections SDK now selects UI only when the generated
publication includes it. The original UI translation unit consumes the
SDK-generated private access and value headers. The CMake-selected GTK
include paths and compile options apply to that C++ edge alone. Neither
the application nor the rest of the provider needs GTK headers. The SDK
pins the same three shared libraries selected by the production module
manifest. The host still needs compatible shared-library sonames and their
transitive dependencies, as with the existing PCRE2 link contract.

Both production emitters on dev002 linked the existing window fixture
and returned the expected error through `take` with no display. All four
installed provider and consumer pairings linked the same fixture and
passed the headless error check, sanitizer run, incremental edit, clean
equivalence, dependency withdrawal and recovery, rejection of missing or
altered artifacts and removal of the UI link inputs after an ordinary edit.
The installed profile includes three named types and twelve operations.
With UI disabled, all four import rejection checks passed and both SDK
providers reproduced their earlier package pins.
This headless checkpoint did not open a window. The
[later application replay](#live-application-replay) used a private display.

Run `compiler/tests/compiler_capabilities/standard_collections/ui.py`
with the same isolated publications as `fields.py`. Use `--sanitize` for the
headless run, `--display` to also run the window fixture in a graphical
session, or `--disabled` with an SDK built using `SCPP_ENABLE_UI=OFF`.

## Curl qualification after the inventory

The installed collections SDK now publishes the configured, boxed Curl
module. Both setters use the existing read-only string-list projection for a
vector argument. Curl retains its own header bytes after the call. Responses
use the same checked field projection as process fragments. The selected
libcurl shared library is pinned at link time. Host shared library resolution
and dependencies remain subject to the same conditions as GTK.

Both production emitters ran the binary local-file fixture, including the
closed-handle failure. The three production Curl CTests passed, including
the loopback-only HTTP test. The installed gate in
`compiler/tests/compiler_capabilities/standard_collections/curl.py` passed
with both provider modes and both consumer backends. It exercises all nine
setter overloads, embedded null data, invalid headers, field copies, explicit
result extraction, option reset, pin validation, edits, module withdrawal and
recovery. All four UI-enabled but Curl-disabled combinations rejected imports.

The sanitizer pass on dev002 used `--sanitize --libcxxabi-workaround`.
Only the subprocess deliberately throwing on extraction from a failed result
needed this option. The unmodified sanitizer trace identified a mismatch
between `operator new` in the host libc++ runtime error constructor and
`free` in libc++abi exception teardown. All normal cases, including checked
failure via `take`, ran with the usual allocator checks enabled.

## MySQLi qualification after the inventory

The boxed collections SDK publishes the configured MySQLi module with its
seven types and 99 operation names. The provider pins the selected Connector/C
link input and consumes the configured package headers privately. As with UI
and Curl, host resolution of transitive shared libraries remains external.

The four bulk column builders and the ID slice consume a checked compact list
prefix. Batch storage owns a copy of each submitted column. The ID slice borrows
the live integer prefix through the synchronous call and retains the generated
scalar pack and local-variable restrictions. The provider has no unresolved
native vector or hash methods. Its four bulk operations and five receiver
aliases account for nine collection projections.

Run `compiler/tests/compiler_capabilities/standard_collections/mysqli.py`
against the installed packages used by `fields.py`. On dev002 all four
provider/consumer combinations passed with `--sanitize` and all four
MySQLi-disabled combinations rejected imports with `--disabled`. The gate covers
column types and lengths, embedded NUL, aliasing, reset, invalid connection
diagnostics, unsuccessful query, prepare and cursor extraction via `take`,
declaration and binding rejections, incremental equivalence, withdrawal and
artifact validation. The separate `modules.py` profile check rejects ambiguous
column layouts and altered typed adapter names. The production header check
passed. No database server ran. Successful prepare, typed tails and retained
bindings have compilation and link coverage only.

At the offline checkpoint both profiles rejected strict PHP boolean
comparisons against a query result with an opaque handle
payload. The [PHP result contract](../../error_values_and_take.md#php-result-operations)
requires comparator admission on the successful types first. A successful
row handle is distinct from the true sentinel. Using `is_success` or `take`
distinguishes rows from the other two states but cannot distinguish the two
sentinels. The fixture also reassigned results and read their members before
extraction. The revised fixture uses `take` in PHP and checks the distinct
sentinels in [its C++ flavor unit](../../../compiler/tests/fixtures/lowered_ir/mysqli_module/query_status.cpp)
where those literal tests are admitted. No source rule changed.

### Live application replay

The integrated twelve-module build exercised Curl on local files, FastCGI
on a private Unix socket and MySQLi against a disposable MariaDB instance
with networking disabled. All three projects passed production C++ and
LLVM and the four installed pairings. Their instrumented clients also
passed with the host exception workaround for affected failure paths.
This covers successful queries, prepared statements, retained bindings
and cursor use beyond the offline publication check.

The ten [sample clients](../../../compiler/tests/compiler_capabilities/standard_collections/sample_clients.py)
passed all six configurations. The ticket-report driver ran actual queries.
The preference client and server exchanged single and persistent requests,
including invalid requests and connection failures. The separate desktop
driver ran GTK and WebView in all six configurations on a private Broadway
display. It checked the local bridge and navigation outside the app origin.
Hardware acceleration was unavailable on this display.

## G4F installed collection closure

At `ea4cffffa`, fresh CMake trees on dev002 produced these collections SDKs.
Build the `scpp_compiler_publication` and `scpp_llvm_support` targets and run
`runtime_next/string/package.php publish-collections` separately for both
backends. These are counts per producer. The ten enabled switches were
numeric, datetime, JSON, regex, filesystem, IO, process, Curl, MySQLi and UI.

| Configured optional switches | Modules in the pin | Pinned files | Regex entries |
| --- | ---: | ---: | ---: |
| All off | 1 | 79 | 0 |
| Regex only | 2 | 96 | 159 |
| Ten enabled | 10 | 344 | 159 |

The base publication always includes seven numeric entries. The metadata
always publishes mixed and dynamic together, and the regex switch selects
capture records with the rest of the regex publication. An omitted boxed
group in the tests therefore represents a synthetic reduced package.
Webview and FCGI were outside this qualification. The machine lacked the
json-glib development package and the FCGI development files.

For each of the six pins, resolve project includes in the public headers
against the pin and combine the defined and undefined symbols from the
archives with `nm -Cg`. No project include was missing. No unresolved
Simple C++ native vector or hash dependency remained. The only unresolved
Simple C++ symbol was the application's `scpp_scalar_entry`. Curl and process
headers still include the standard C++ vector header for internal fields.

The actual profiles passed ordinary collection access, mixed values,
mapping, split, joining and argument collection on C++ and LLVM. A disabled
module is unknown to the application. A configured module still needs the
project dependency. A compiler generated with all ten switches accepted the
smaller profiles. A compiler without the corresponding generated bindings
rejected a larger profile when checking its declared ABI, before emission.

### Reduced profile and alias checks

The grouped gate in
`compiler/tests/compiler_capabilities/standard_collections/partial_profiles.py`
uses the same installed layout as `fields.py`. It changes the pin on a warm
build and removes actual files as well as declarations. All three profiles
ran with each C++ and LLVM producer and consumer. Missing split and CSV
bindings used to reach a native container header. Missing scalar CLI calls
failed in Clang. A removed boxed group admitted a mixed cast on LLVM while
C++ needed a missing header. The compiler now diagnoses unavailable calls
and storage during preparation. It checks the generated carrier preamble
when a required group might be missing, stopping at conditional directives.
The independently published CLI argument producer remains usable. The gate
also changes a pinned artifact, restores it, and compares recovered emission
to a clean build for PHP, C++, JS and Python source.

The ten-switch profile had 77 sets of multiple keys with identical signature
records. Group entries by exact signature including the symbol within each
module. Counts were 46 MySQLi, 11 JSON, 10 IO, 4 process, 3 Curl and 3 regex.
The existing grants apply to a physical symbol and signature. In a separate
experiment, removing either `general:func:db_batch_add_ints` or
`php:mysqli_batch:add_ints` from both the module and bridge maps left both
spellings usable via the remaining grant on both backends. Both spellings
share the same argument modes and operation. This preserves current
publication semantics. Restricting one spelling independently would need a
source visibility decision and declaration-specific grants.

## G4F module grants and native callback boundary

On dev002 at `53ba929f7` the ten-switch build granted all 313 generated
call keys, 218 distinct direct symbols, 148 fixed or selector overload
entries, 53 integer constant keys and 35 direct type names. The two regex
callback groups count toward call keys. All 50 fields had storage or a
projection. The only list or map projections were `curl_response.headers`
and `function_fragment.parameters`. Counts describe admission and storage.
The survey discovers keys in generated match arms, so check the census
if the generator changes how it publishes names.

Eight field owners are native records outside pointer-shaped handle
storage. They are `regex_offset_capture`, `regex_nullable_offset_capture`,
`json_parse_error`, `curl_response`, `mysqli_transaction_state`,
`function_fragment`, `process_output` and `file_stamp`.

Each record was tested as a by-value lambda argument, a returned captured
record and a capture read through a scalar field, for production and one
installed C++ SDK with C++ and LLVM consumers. All 96 builds reached
unsupported scalar lowering. The first two forms stopped at lambda
signature selection (64), the third at capture storage (32).
`compiler/05_backend/lowering/callables.php` uses `stored_native_handle`
in both places. A record with owned fields needs its own proven storage,
copy and release behavior throughout invocation and cleanup. Expanding
pointer transport would lose that distinction. This is shared compiler
work. No module grant or native ABI was changed for callbacks.

From the checkout root with the usual libc++ and PHP 8.5 environment,
set `WORK` to an existing disposable directory. This uses only local
compilation. No application calls a network service or opens a display.

```bash
cmake --preset default -DSCPP_ENABLE_NUMERIC=ON -DSCPP_ENABLE_DATETIME=ON \
  -DSCPP_ENABLE_JSON=ON -DSCPP_ENABLE_REGEX=ON -DSCPP_ENABLE_FILESYSTEM=ON \
  -DSCPP_ENABLE_IO=ON -DSCPP_ENABLE_PROCESS=ON -DSCPP_ENABLE_CURL=ON \
  -DSCPP_ENABLE_MYSQLI=ON -DSCPP_ENABLE_UI=ON -DSCPP_ENABLE_WEBVIEW=OFF -DSCPP_ENABLE_FCGI=OFF
cmake --build --preset default -j4 --target scpp_compiler_publication scpp_runtime scpp_llvm_support \
  scpp_process scpp_curl scpp_mysqli scpp_regex scpp_filesystem scpp_json
php runtime_next/string/package.php publish-collections "$WORK/sdk-cpp" cpp \
  "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
python3 -B compiler/tests/compiler_capabilities/standard_collections/module_census.py "$WORK"
```

The trial directory holds `grants.json`, `callbacks.json`, generated
sources and diagnostics. The survey now requires all 96 builds to pass.
It also runs a live process output test for production and installed clients.

### Integrated callback replay

The lowerer now uses the published snapshot, copy and inert default facts
for native module records. Capture fields retain their native physical
storage. Local closures, named adapters and owned callbacks propagate the
ordinary indirect result contract. Guarded, non-default storage such as
`json_pull_reader` remains outside this extension.

All 96 callback builds passed on dev002. The live test exercises input,
capture, local identity, named forwarding, escaping return, an exception
before replacement and a second successful invocation with owned text.
Both production consumers and all four SDK pairings passed. Each SDK
pairing also passed ASan and UBSan, no-op rebuild and removal of the named
target followed by recovery and comparison with a clean build.

## Webview and FastCGI declaration preflight

At `5750f4c0b` on dev002, C++ and LLVM SDK pins for the ten-switch build
had identical grant reports. All 313 call keys, 218 direct symbols, 148
overload entries, both regex callback groups, 53 constants, 35 types and
50 fields passed. The two list fields were Curl headers and fragment
parameters. All 96 callback builds passed again.

The test below adds only the two runtime metadata requests to a disposable
compiler publication. Both pins stay untouched. Each producer and consumer
pair rejected each extra type without its dependency and rejected explicitly
selecting the absent module, 16 checks in total. The generated public
headers compiled against each pin without including the provider libraries.
With the ten-switch build and `WORK/sdk-cpp` from the preceding section, run

```bash
php runtime_next/string/package.php publish-collections "$WORK/sdk-llvm" llvm \
  "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
python3 -B compiler/tests/compiler_capabilities/standard_collections/module_preflight.py "$WORK"
```

* **FastCGI** generated seven operations, three named types and two
  projections. `field:fcgi_request:header_names` and
  `field:fcgi_request:header_values` require the `type:fcgi_request`
  declaration first. Each field is a read-only `vector<string>` in
  source. The generated request has size 144 and alignment 8 with two
  private `std::vector<string>` fields. The symbols
  `scpp_field_12_fcgi_request_header_names` and
  `scpp_field_12_fcgi_request_header_values` each take a live compact
  output prefix followed by a const request pointer. Each builds independent
  `string_rows` and replaces the destination after copying completes.
  Against both SDKs the generated wrappers passed ASan and UBSan on a
  local record, covering empty replacement, duplicate names, preserved
  order, empty and long embedded-NUL values and destruction of the source.
  This did not instantiate a native listener or exchange.
* **Webview** generated 12 operations and one named handle, including
  its nullable and result declarations. It needs the UI provider and its
  window and event declarations. No WebKit calls ran.

At preflight both native providers were unqualified. The separate default-preset
configures with `-DSCPP_ENABLE_FCGI=ON` and `-DSCPP_ENABLE_WEBVIEW=ON`
stopped at missing `fcgiapp.h` and missing `json-glib-1.0` pkg-config data
respectively. Dev002 had WebKitGTK 2.52.6 and versioned FastCGI and
JSON-GLib runtime libraries only for those last two dependencies.
A configured Linux build needs the FastCGI headers and `libfcgi.so`.
Adapt the two native request writes in `runtime/src/fcgi/fcgi.cpp` to
support private list insertion as Curl and process already do. Pass the
configured FastCGI include directory to its private provider compile.
Pin `fcgi-deps/libfcgi.so`. Webview needs WebKitGTK 4.1 (at least 2.40),
JSON-GLib development files, an explicit SDK dependency on UI, and all four
shared objects in `runtime/webview.module.json`. Both modules still need
a provider build, link and behavior checks before granting access.

## Webview and FastCGI installed module qualification

On dev002 the matching distribution development files were extracted under
a private build directory. No packages or search paths were changed
system-wide. FastCGI used `libfcgi-dev` 2.4.2-2.1ubuntu0.24.04.1 and
Webview used `libjson-glib-dev` 1.8.0-2build2 with WebKitGTK 2.52.6.
The preflight's two missing development dependencies were resolved for
this build.

* Both providers use the generated resource catalog and the configured
  private headers and native link inputs. Webview requires UI even when
  the application selects just Webview. A UI dependency alone does not
  activate Webview. FastCGI has no UI dependency. The switches stay off
  by default.
* Curl, process and FastCGI share one private row append helper. FastCGI
  snapshots expose both projected lists independently. A reduced pin
  retaining only `header_names` can still read that field. Removing
  `header_values` diagnoses that field in preparation.
* Re-pinning a callable without its required native type used to reach
  Clang with a missing header. The complete profile now checks the
  canonical inputs and result of direct calls and overloads, including
  carrier payloads. The gate removes a type and its headers from seven
  cases covering UI, Webview, FastCGI, process, Curl and IO. It also
  re-pins Webview without its UI dependency and checks missing and
  altered shared objects.

Separate builds requesting just FastCGI and just Webview each passed
all four SDK pairings and rejected the unselected module. Webview
activated its UI dependency even with the UI option initially off.

The twelve-module publication granted all 332 lookup keys, 237 direct
symbols, 148 overload rows, both regex callback groups, 53 constants,
39 named types and 56 fields including four list projections. The
non-handle survey now includes `fcgi_request` and passed all 108 builds.
Production C++ and LLVM and the four SDK producer and consumer pairings
passed the offline programs. Each SDK pairing passed ASan and UBSan,
unchanged rebuilds, edits, module removal, pin recovery and comparison
with clean emission. Both providers' actual installed FastCGI wrappers
also passed the nonempty request projection test. The Curl and process
sanitizer suites and reduced profile suite passed. Curl used its
documented host workaround for the closed-handle throw.

The Webview test calls all twelve functions on inert handles and checks
failure or absence. The FastCGI test compiles all seven native calls
and executes close, copies and field access without opening a socket.
The [live replay](#live-application-replay) separately exercises WebKit,
FastCGI traffic, accepted request lifetimes and peer failure.

### Both release publishers

The final census compared the complete grant reports and callback
record lists between publishers. Both matched. All 162 callback builds
passed for nine non-handle records, three uses (argument, return and capture)
and six configurations. These small programs check the compilation and
linking of callback bodies. Six additional process clients executed live
values. Running the original single-publisher command still passed 108
builds. The C++ release included 15 archives and
the LLVM release included 16. In each publication the only strong undefined
symbol containing `scpp` left after combining all global definitions was
`scpp_scalar_entry`, supplied by the application. This checks package
closure. Individual applications still need actual link checks for the
selected subset, archive order and external libraries.

The focused regex gate accepts `--matrix-only` to run the 40 typed capture
cases, boxed captures and ordered rewrite rules without the large
three-flavor production fixture. This gate passed at `-O1` on dev002 with
both production backends, both SDK publishers, both clients and instrumented
installed binaries. The full three-flavor replay passed with client flags
set to `-O0` for diagnosis. The default test continues to include the full
fixture and uses `-O1`.

The final extra `-O1` replay passed 11 of the 12 combinations of PHP,
C++ and JS syntax with the four installed pairings, including instrumented
clients. The PHP-flavor fixture produced a single LLVM unit of about 34 MB
with 2,960 landing pads and 5,233 invokes for the C++ publisher. Its Clang
compilation and instrumented recompilation took over half an hour together.
The LLVM publisher emitted different helper bodies, so the first object
could not stand in for the second. The coordinator stopped the final
LLVM-publisher/LLVM-consumer PHP build to stay inside the eight-hour
window. Treat that one optimized result as unverified. Run the default
`regex_matrix.py` command without `--matrix-only` for full qualification.
Investigate this compilation cost separately from execution performance.

### Reproduction

Start from the ten-switch build above and set both `SCPP_ENABLE_WEBVIEW`
and `SCPP_ENABLE_FCGI` to `ON`. With a private development prefix
`DEPS`, point the JSON-GLib pkg-config file's prefix to `$DEPS/usr`,
set `PKG_CONFIG_PATH` to its pkg-config directory and resolve each
development symlink to the matching installed versioned library.
The following commands assume the Linux x86-64 layout used on dev002.

```bash
lib="$DEPS/usr/lib/x86_64-linux-gnu"
export PKG_CONFIG_PATH="$lib/pkgconfig"
cmake --preset default -DSCPP_ENABLE_WEBVIEW=ON -DSCPP_ENABLE_FCGI=ON \
  -DSCPP_FCGI_INCLUDE="$DEPS/usr/include" -DSCPP_FCGI_LIBRARY="$lib/libfcgi.so" \
  -DSCPP_LIB_json-glib-1.0="$lib/libjson-glib-1.0.so"
cmake --build --preset default -j4 --target scpp_compiler_publication scpp_runtime scpp_llvm_support \
  scpp_process scpp_curl scpp_mysqli scpp_regex scpp_filesystem scpp_json scpp_ui scpp_webview scpp_fcgi
for target in cpp llvm; do
  php runtime_next/string/package.php publish-collections "$WORK/sdk-$target" "$target" \
    "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
  SANITIZE=1 php runtime_next/string/package.php publish-collections "$WORK/san/sdk-$target" "$target" \
    "$PWD/runtime_next/string/src" "$PWD/runtime_next/string/provider.json"
done
tests=compiler/tests/compiler_capabilities/standard_collections
python3 -B "$tests/module_census.py" "$WORK" --both
python3 -B "$tests/regex_matrix.py" "$WORK" --sanitize --matrix-only
python3 -B "$tests/web_modules.py" "$WORK" --production --sanitize
```
