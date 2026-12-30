# PHP native-build host

Doc Status: supporting

The PHP host owns the `build` command: source compilation and bundle publication,
qualification cache lookup, Ninja graph publication and native invocation happen in
one PHP process. Preparation and lowering remain independent of native compilation.
Use [LLVM native builds](#llvm-native-builds) for the default path. The C++ reference instructions below require `--ir-cpp`.

```sh
XDEBUG_MODE=off php compiler/main.php build \
  /path/to/app /path/to/facts.json /path/to/generated /path/to/native /path/to/toolchain.json
```

## Standard runtime selection

On Linux x86-64 use the default preset and build `scpp_standard_sdk` before
compiling projects. The normal preset build includes this target. It builds
the bootstrap and authored providers independently of application code.
The host reads `build/clang/standard-sdk/selection.json` relative to the
compiler installation and verifies the sibling generation named by its
SHA-256 pin. Keep those files together when relocating them. The diagnostic
`current` pointer does not select a consumer generation.

The standard application, library, project and PHP frontend paths share the
same provider selection. Preserve the toolchain's isolated link. Custom
`link_flags` are rejected. An explicit trusted `sdk` object containing an
absolute `root` and `sha256` can select an existing publication. Missing or
damaged standard artifacts fail the build. Restore a verified generation
and its selection file before retrying.

For checkout-only development, set `"runtime_provider":"native-reference"`
in the toolchain and supply the checkout include directory, or pass
`--native-reference` to the source-only `project` command. Remove that
selection and checkout include path to return to the standard SDK. Preserve
separate C++ and LLVM output directories. The translated frontend, native
model and selector tools remain development workflows.

The standard toolchain file is a JSON object, for example:

```json
{
  "cxx": "clang++",
  "flags": ["-std=c++23", "-O2", "-g0", "-stdlib=libc++", "-Wall", "-Wextra", "-Werror"],
  "link_flags": [],
  "jobs": 4
}
```

`cxx` and `flags` are required. Optional fields are `link_flags`, `jobs` (1..1024),
`ninja` (default `ninja`), `python` (default `python3`) and `cache` (default
`qualification` inside the native directory). Executable names are resolved through
PATH in PHP, without invoking `which` or compiler version commands. Relative flag
operands, executable paths and cache paths are interpreted from the native directory.
Unknown configuration fields reject. The host targets the configured Linux Clang/GCC toolchain. The ordinary build
reuses a matching published bundle, Ninja objects and qualification state across PHP
invocations. Keep the generated and native directories between builds. A source
change on the one-shot CLI still runs full semantic preparation.

## C++ reference builds

The C++ emitter can split a secondary unit with at least four concrete function
definitions into four translation units sharing a private declaration header.
Units with global storage definitions or generator bodies stay whole. Eligible
units of at least 256 KiB of generated C++ split immediately. From 128 KiB up
to this threshold, the first build records the whole unit's digest. A later
change to its emitted bytes promotes it. The manifest retains the assignment
of surviving signatures to objects across edits and restarts. Below 128 KiB,
ordinary source-unit compilation applies.

The native host builds a private PCH for each split unit when using a named
Clang driver. Ninja tracks header dependencies and compiler flags. Other
drivers compile the same parts with ordinary includes. Explicit PCH flags
remain reserved for the build host.

Unsplit generated units already using the shared application-vector implementation
can reuse a single Clang PCH when at least 32 such units are present. The PCH
contains storage and traversal templates. Concrete payloads, typed handles and
application record layouts remain ordinary dependencies. Split units retain their
private PCH. The manifest lists the selected consumers and Ninja tracks the PCH
inputs. The cutoff is a conservative policy for larger programs.

Input paths support spaces, Unicode, dollar signs and colons. Quote, backslash and
pipe characters in native graph input paths reject in this slice; the current
Ninja/Make depfile grammar does not reliably round-trip those spellings.

The bundle manifest supplies generated translation units, external native sources and
prebuilt dependency link inputs. The build command checks that selected dependency archives exist before compiling source. Build those dependencies separately. Use
native facts and prebuilt runtime artifacts compatible with the chosen target,
compiler and standard library. The default runtime manifest selects the existing
Clang/libc++ archive; it does not automatically substitute a GCC archive.

`Native_Build::configuration()` validates the JSON file when it is loaded and
returns a validated `native_toolchain_configuration`. A retained caller can pass
this record to successive builds. PHP callers that supply an associative array
to `run()` or `report()` get the same field validation on entry. Optional null
fields use their defaults. Flag and link-flag lists preserve order and duplicates.

A retained C++ reference caller uses the same host without starting another PHP process.

```php
require_once 'compiler/boot.php';
require_once 'compiler/host/native_build.php';

$project = new \scpp\compiler\Incremental_Project($app, $generated, $target, llvm: false);
$config = \scpp\compiler\Native_Build::configuration($toolchain_file, llvm: false);
$report = $project->run(); // Do not build if source preparation/publication throws.
$native = \scpp\compiler\Native_Build::run($generated, $native_directory, $config);
// Reuse $project; call run() and Native_Build::run() after subsequent source edits.
```

## Standalone native driver

On Linux, a caller can use `Native_Build::run($bundle, $directory, $config, publish_only: true)`
to publish the saved graph under the normal locks. The result contains its `graph` path.
Invoke the compiled example as `driver --ninja BUNDLE BUILD_DIR ABSOLUTE_NINJA`.
It acquires the shared bundle lock followed by the exclusive build-directory lock,
checks the graph's ordered source and library paths against the current manifest,
and runs Ninja's `program` target with the saved qualification gate. Republish
the graph after a membership or toolchain configuration change. A body edit can
reuse the same graph. On success the driver starts the linked application while
its executable is protected, releases both locks, then forwards the application's
streams and exit status. A Ninja failure returns its status immediately.

## Cache and invocation ownership

`Qualification_Cache` reads the existing Python qualification index and record in
PHP. Cache schema 2 binds the entire tracked-input snapshot into the content-addressed
context via `inputs_sha256`. Removing even one dependency or substituting a nonempty
map makes both Python and PHP readers miss. Older schema records also miss and are
refreshed by the Python owner; they are not silently accepted with weaker validation.
This is cache integrity checking, not authentication against a writer that can rewrite
the cache. Request/context JSON hashing, option admission, recognized environment
and working-directory identity, seven-day expiry and trace checks remain shared
protocol rules. The PHP option scan determines admission and relative-path dependence
together; parity vectors cover both readers. File validation
uses stat metadata, not compiler binary hashes. It clears PHP's stat/realpath caches
on every input check so a retained process observes changes. Warm validation launches
no processes: no Python/PHP helper, `stat`, `which`, compiler driver or shell.

**Accepted bootstrap debt:** Python-written nanosecond timestamps are explicitly
floored to seconds for comparison with PHP `stat()`. Same-size changes within one
second can escape detection if other compared fields remain equal. Restore high-
resolution timestamps in the compiled compiler; do not launch a helper to work
around this accepted limitation. See the [planning note](../../specs/planning/php_toolchain_qualification.md).

`.scpp-native-context` contains the verified context key and is a normal implicit
input of every compile and link edge. A context change (including search environment,
compiler replacement or tracked input identity) therefore rebuilds affected native
artifacts instead of merely requalifying and reusing stale objects. Application
headers still use ordinary depfiles, so an application-header-only edit rebuilds
its consumers without invalidating unrelated objects.

A valid hit publishes that stamp directly in PHP, only if its content changed, and
creates an invocation-only graph whose stamp-producing qualification edge is phony.
The saved `build.ninja` retains the real probe gate. On its cold/standalone path the
Python qualifier writes the same stamp via `--context-stamp`; Ninja's `restat` rule
preserves reuse if qualification refreshes without changing the context. This also
covers weekly expiry: it does not by itself force native rebuilding. The temporary
graph is removed after invocation. Stable object names and depfiles preserve no-op
reuse and surviving objects across source membership changes.

The PHP native host holds a shared bundle lock from manifest read through Ninja
exit. The bundle writer uses the same persistent lock inode exclusively for publication
and retirement. A separate build-directory lock serializes graph publication and
invocation. Standalone bundle consumers can hold a shared lock on `.scpp-bundle.lock`
around manifest and artifact reads. The
qualification-record lock is nonblocking on the warm path; contention falls back
to the protected graph. This stamp integration applies to the PHP host's saved
graph; the existing panel/PCH graph orchestration remains outside this slice.

On a miss, expiry or unsupported flag, Ninja runs the existing Python qualifier,
which owns fingerprinting, probing and atomic cache refresh. Unknown options may
require full fingerprinting even when a resulting qualification record is reusable.
Python is not a warm-cache launcher. Native compiler and Ninja processes still run
when their work is needed. Qualification traces never alter source evaluation-order
semantics.

The report contains the native exit code, captured output, qualification path,
lookup duration and native invocation duration. A nonzero native status produces
no successful executable field; the CLI returns failure. Source failures stop
before native invocation. This host does not run the resulting application.

## Verification

```sh
XDEBUG_MODE=off python3 -B compiler/tests/native_build.py
XDEBUG_MODE=off python3 -B compiler/tools/check_style.py
```

The proof covers cpp/php/js on Clang/GCC, with a matching GCC runtime fixture:

- Cold build, executable output, warm no-op object/executable reuse and graph stability.
- Retained PHP cache checks with process-launch functions disabled; warm native
  invocation with Python deliberately unavailable.
- Python/PHP record interoperability, Unicode/space/dollar paths, relative cwd,
  compiler/flag/link-flag/environment identity, expiry and future timestamps.
- Incomplete nonempty indexes, single-dependency removal, legacy-schema recovery,
  malformed records, contention, stat-cache clearing, changed/deleted/created inputs,
  and the explicitly accepted nanosecond-only difference.
- 33 cross-reader admission vectors per native compiler, including relative linker
  and dash-prefixed input paths, unknown options and nonempty `"0"` environment values.
- Cold and already-cached `CPATH` transitions, replacement of the selected compiler
  at the same path, and standalone context invalidation; unchanged refreshes retain
  objects and the executable.
- Header-only rebuild isolation, source deletion/restoration, relinking on membership
  changes, and retained/fresh generated-output and executable comparison in all flavors.
- Failed qualification/native/source compilation followed by recovery, with no stale
  successful executable result; standalone Ninja still runs its qualification gate.

The test reports the median of 31 warm cache checks separately from native builds.
These local checks are not a dev002 end-to-end performance comparison and do not
establish total compilation speedup.

## PHP source locations on Linux

A bundle using `__FILE__` or `__DIR__` carries its build-time source root in
the manifest. The native build embeds its relative displacement from the
executable directory. Each source unit contributes its own suffix, including
for dependency modules. At startup the linked path helper snapshots the parent
of `/proc/self/exe`. This produces absolute strings that remain usable from
another working directory and follow the package when it is moved as a unit.
A custom C++ build can define `SCPP_SOURCE_ROOT_FROM_EXE` as a string literal
for its installation layout. The default places the executable at the source root.

## LLVM native builds

Use dedicated generated and native directories. Build the default SDK first.
The toolchain example above uses SDK-provided headers.

```sh
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk
php compiler/main.php build app build/clang/native-layout/facts.json generated-llvm native-llvm toolchain.json
native-llvm/program
```

The default path uses [LLVM text publication](incremental_executable.md#llvm-text-bundles).
The native build requires full matching SDK layout facts,
Linux x86-64 Clang, C++23 and libc++. Native model exports require `--ir-cpp`.
The SDK defaults to independent LLVM for applications and their source libraries.
Clang compiles IR and drives the link against prebuilt native support. The
SDK producer still needs C++. Missing operations fail during the consumer
build. Only explicit development configurations such as
`"llvm_independent": false` may generate native companion sources.
Changing the runtime provider and changing the emitter are independent choices.
Use explicit CPU names. The bounded [driver options](../host/llvm_toolchain.php)
accept ordinary optimization and warning flags, include paths and explicit
linker selection such as `-fuse-ld=lld` or `-fuse-ld=mold`. Custom link options and explicit archives in `link_flags` require the native reference configuration. Unsupported flags fail before compilation.
Install the SDK, compiler and system libraries as a consistent unit. Rebuild
the SDK after native support changes. Keep toolchains, headers and libraries
stable during a build. Implicit system libraries remain installation inputs.

The host checks the publication identity under the shared bundle lock, then
locks the native directory. The one-shot command and retained clients use
the same [native coordinator](../host/llvm_build.php). A retained caller passes
`Incremental_Project::llvm_identity` after a successful LLVM run. The report
separates emitted work from `native.compiled` (dirty IR paths), `reused`,
`cpp_objects` (active companions), `linked`, qualification and phase times.

* Clang compiles dirty text in groups bounded by `jobs`. Each object has a
  compilation identity and a separate SHA-256 receipt. An identical repair
  can reuse the executable. Helper imports default to off.
* Ninja checks active C++ inputs and depfiles. Its mutable outputs are
  snapshotted for linking. The manifest loader still uses prebuilt dependency
  artifacts. Pure IR builds skip Ninja. The SDK archive and bundle publisher
  share [one inventory](../05_backend/emit_llvm/native/sources.txt).
* The link plan includes ordered object identities, support and dependency
  bytes, repeated archives, driver qualification, linker and options. A changed
  plan or invalid executable requires a link into a private generation.
* `program` follows `llvm-current/program`. An atomic pointer rename commits
  the executable and its build record together. Hold a shared lock on
  `.scpp-native.lock` when inspecting multiple artifacts or retaining a path
  across calls. A running Linux process can continue using its opened image.
  Reclamation keeps current and previous generations plus verified objects of
  the latest failed native attempt until retry or supersession. This is process
  interruption recovery. No power-loss durability guarantee is provided.
  Use a fresh native directory if ownership records are damaged.

Run `python3 -B compiler/tests/retention/llvm_native.py` for focused recovery.
Use `--full` on dev002 for clean equivalence, fault injection and timing.

### Installed IR qualification

With `llvm_independent`, every build inspects the Clang IR and link jobs,
resolves compiler libraries and checks tool bytes. The IR receipt has its
own lock and includes the normalized jobs, target and ABI. Only a matching
receipt skips the IR probe. A changed compiler job invalidates object reuse.
Large compiler components use the system `/usr/bin/sha256sum` when available,
with at most two concurrent reads within the job budget. PHP computes the
same SHA-256 otherwise. Path aliases share a read within one qualification.
Keep tool installations stable throughout a build. No digest is carried
from an earlier request based on file size or timestamps.

### Build-scoped LLVM executor

`llvm_executor` in the toolchain JSON defaults to `"clang"`. To use the optional
executor, install LLVM 18 development headers, the shared LLVM library and
`llvm-config-18` from the same installation as Clang. Reconfigure and build
the tool explicitly. Keep the executable and its generated `.sdk` file together.

```sh
cmake --preset default
cmake --build --preset default --target scpp_llvm_support scpp_llvm_executor
python3 -B compiler/tests/retention/llvm_executor.py --quick
```

Set `"llvm_executor": "threaded"` in the example toolchain and use the same
`build ... --ir-llvm` command. The first implementation targets
`x86_64-pc-linux-gnu`, generic x86-64, PIC or PIE (default), O0 through O3,
optional function and data sections, and no debug information. It rejects
CPU overrides, size optimization and debug generation. The host tool links
the distribution LLVM SDK using libstdc++. Emitted applications continue to
use libc++. Keep tool installations stable throughout the build.

For an installed IR build, install the host tool separately from the pinned
runtime SDK. After building the target, run the following command on the
matching LLVM installation.

```sh
cmake --install build/clang --prefix "$HOME/.local" --component llvm-executor
```

Set `llvm_independent` to `true`, select `"llvm_executor": "threaded"` and
supply `llvm_executor_path` as the absolute path to the installed
`bin/scpp_llvm_executor`. Omit `llvm_imports` and custom `link_flags`.
Every request checks the executable, adjacent `.sdk` version and library
path, and the library actually resolved by the loader against qualified
Clang. Application and source dependency IR use the selected executor.
Ninja still assembles dependency archives. Clang still probes IR and links
the application. To check both executors and recovery on dev002, run
`python3 -B compiler/tests/retention/llvm_independent_host.py TOOLCHAIN_JSON EXECUTOR_PATH`
with an ordinary pinned Clang configuration and the installed executable.

Only dirty IR launches a batch. One process uses at most the smallest of
`jobs`, 256 and the dirty count, including the calling thread. Set `jobs` to
the available CPU and memory budget. Ninja and the link run after the batch.
No state survives in a daemon. The object key binds the worker binary, shared
LLVM component and pipeline options. Changing concurrency preserves reuse.
The report includes `native.executor` and cumulative per-unit `worker_ms`
for parsing and verification, optimization and code generation. Use
`objects_ms` for elapsed time including planning, startup and staging.

The host sends a versioned JSON request on standard input containing options
and ordered input and staging path pairs. The worker checks all paths before
starting a lane. Results follow request order. An ordinary unit failure stops
new work, joins active lanes and reports cancelled units. The host can keep
verified successful siblings after a complete response. A lost worker or
malformed response discards unacknowledged staging files. Failures never
trigger an automatic Clang retry. The previous executable remains available.

On dev002 run `python3 -B compiler/tests/retention/llvm_executor.py` for
switching, qualification and interruption. Run `llvm_native.py --full` in
the same directory with and without `SCPP_TEST_THREADED=1` for retained
equivalence. See [measurements](../../specs/planning/compiler_capabilities/threaded_llvm_executor.md).

### Ownership visibility and the archive fallback

The LLVM emitter records references as it emits calls, invokes, address
operands and cleanup. The [generated index](../05_backend/emit_llvm/owner_fast_paths.json)
provides the ABI declarations, optimization bodies and their dependencies.
An unused operation contributes nothing. Taking an address requires a declaration.
A direct call selects the body when the index supplies one, including when
the unit also takes the address. Both executors receive identical LLVM text.
Any call left by optimization resolves through `libscpp_llvm_support.a`.
Ordinary Clang needs neither the worker nor the helper bundle. A threaded
build without imports needs the worker but can omit the bundle. Explicitly
requested missing or invalid imports fail before publication.

The [native entry points](../05_backend/emit_llvm/native/owners.cpp) and
their included C++ implementations own semantics. After changing them,
the application control header or the replacement inventory, maintainers
use the qualified Linux x86-64 Clang and LLVM 18 Release SDK to check the
distributed index.

```sh
cmake --preset default
cmake --build --preset default --target scpp_check_owner_visibility
```

The maintainer tool verifies the native module and its ABI-only control.
The publication step indexes the LLVM 18 printer output, expands attribute
references and records dependencies. The target compares the resulting
`build/clang/owner_fast_paths.json` byte for byte with the distributed file.
Review differences before copying the index to `compiler/05_backend/emit_llvm/`
and repeating the check. Application builds load this file lazily and do
not run the generator. Project reuse hashes the index. Object reuse depends
on the selected text and import plan for that unit.

### Optional native helper imports

The threaded executor can import selected native C++ implementations before
optimization. Clang remains the default. Omitting `llvm_imports` disables the
feature for both executors. Build the additional SDK target once for the
default Linux x86-64 Release preset with Clang and LLVM 18.

```sh
cmake --preset default
cmake --build --preset default --target scpp_llvm_executor scpp_llvm_helpers
python3 -B compiler/tests/retention/llvm_imports.py --quick
```

For example, use the following toolchain file with the public include path
adjusted to the checkout and the existing `build ... --ir-llvm` command.

```json
{
  "cxx": "clang++-18",
  "flags": ["-std=c++23", "-stdlib=libc++", "-O2", "-g0"],
  "link_flags": ["-fuse-ld=lld", "-Wl,--gc-sections"],
  "jobs": 8,
  "llvm_executor": "threaded",
  "llvm_imports": "owners"
}
```

Use `owners` for ownership imports. It selects allocation from a value,
identification and unique destruction when called. Rebuild the [SDK policy](../05_backend/emit_llvm/native/owners.imports.json)
after changing the support archive, layout facts or compiler. Use O2 or O3
and the qualified, uninstrumented SDK. Older profiles remain compatible.
`owners4` selects the same helpers, `owners3` omits unique destruction and
`owners-native` also permits replacement of generated bodies. Last shared
release already includes destruction. The legacy native entry point remains
available for older callers.

The sealed manifest carries direct calls in `helper_calls` keyed by LLVM
artifact. Units without calls have no entry. Older manifests lacking the
inventory require republication. The host intersects each list with the SDK
policy without parsing IR. Each affected object key includes selected symbols,
replacement permissions and bitcode digest. Changes inside the single bundle
invalidate its consumers together. A policy change can affect fewer units.
The worker checks the exact bundle bytes, parses in each consuming context,
checks target, layout, function type, calling convention and ABI attributes,
then links needed bodies. Invalid inputs fail the build. No helper file is
opened by a worker batch without consumers. The host still checks the SDK
on an opted-in no-op. `native.imported` counts bodies selected by the worker
in this invocation, and `native.worker_ms.import` is cumulative across lanes.
An imported body can remain a call after optimization.

See [Goal VI](../../specs/planning/compiler_capabilities/selective_ownership_visibility.md)
for the per-unit comparison and [Goal IV](../../specs/planning/compiler_capabilities/selective_llvm_imports.md)
for the original replacement experiment.
