# Module manifests and application compilation

Doc Status: supporting

```sh
XDEBUG_MODE=off php compiler/main.php project /path/to/app \
  build/clang/native-layout/facts.json /path/to/output [--force]
```

`Project_Compiler` owns loading, change checks, reuse, compilation and publication.
It returns an ordinary report array and writes no host output. The CLI owns argument
parsing, JSON formatting and exit codes. The explicit-file `program` command uses
the same compilation/publication worker; it always compiles its input inventory.
The panel's stage-specific frontend path remains unchanged.

The project command emits a bundle and a link manifest. Use `build` for executable
or static library production and for recursively building authored source dependencies.

## Authored libraries

A library has its own manifest and no entry. For example, put the following in
`math/module.json` and the declaration in `math/ops.phs`.

```json
{"name":"math","kind":"library","sources":["ops.phs"]}
```

```php
namespace Math;
function increment(int $value): int { return $value + 1; }
export function plusone(int $value): int { return increment($value); }
```

From an application, request `"dependencies":{"math":{"path":"../math"}}`.
Then `use function Math\plusone;` and `return plusone(41);` resolve in the ordinary
frontend. The helper is private. Direct source dependencies build into the
generated directory's dependencies cache. The application sees only the
generated interface. To distribute the package separately, run

```sh
php compiler/main.php build math build/clang/native-layout/facts.json \
  out/math-work out/math-package toolchain.json --ir-llvm
```

Use the [standard SDK configuration](native_build.md#standard-runtime-selection) for both producer and consumer.
Select `--ir-cpp` for C++ output. Use a separate work and package directory
per product. The package contains module.json selecting an immutable generation
with interface.json and content-addressed static archives. Copy the manifest
and its selected directory together. Point the consumer dependency path at the
installed package. Earlier generations can be omitted from distribution.

The [authored library contract](../../specs/authored_libraries.md) specifies
the initial host ABI. The compiler checks digests for consistency. Only link
packages from trusted sources. The archive is native code. The required build
tools include Ninja and ar. The [grouped library test](../tests/compiler_capabilities/libraries/run.sh)
also requires the scpp_abi_core, scpp_runtime and scpp_llvm_support targets.

Generic free functions use the same package and build commands. For example,
`export function identity<T>(T $x): T { return $x; }` publishes one shared
implementation. An installed consumer can call `identity<int>(42)`. The compiler
generates the public declaration and descriptor requirements in interface.json.
Ship the whole selected generation. The [generic archive tests](../tests/compiler_capabilities/libraries/generics.sh)
exercise independent consumers and require the JSON module and sanitizer support.

## Manifest

A directory means its `module.json`; an explicit manifest path is also accepted.
A minimal application manifest is `{}`: discover its sources, select a single
root-level `main.cpp`, `main.phs`, `main.js` or `main.py`, and include the runtime's defaults.

```json
{
  "dependencies": {
    "runtime": {"modules": ["json"]},
    "shared": {"path": "../shared"}
  }
}
```

| Optional field | Meaning/default |
| --- | --- |
| `name` | Folder name when omitted; unique within the selected graph. |
| `kind` | Omit for existing application and artifact manifests. Use `library` for authored sources. The compiler writes `archive` and `publication` for installed packages. |
| `type` | `default` or native `c++`; defaults to `default`. The executable app must be `default`. |
| `cpp_namespace` | Selected app’s native namespace. Omit for `App`, use a qualified path such as `acme::ledger`, or JSON `null` for global emission. |
| `async_task_methods` | Selected app’s C++ task method placement. Omit or use `"inline"` for header definitions. Use `"grouped"` to compile the demanded out-of-class methods in one application unit. An app with no task demand emits no methods unit. |
| `entry` | Application-relative entry; otherwise find exactly one root-level `main`. |
| `sources` | Application source list or path-to-flavor map; omission discovers, `[]` selects none. |
| `dependencies` | Named object of dependency requests; defaults to empty, plus implicit runtime for the application. |
| `modules` | Activation aliases mapped to submodule directories/manifest paths. |
| `defaults` | Aliases activated alongside the module; defaults to empty. |
| `artifacts` | Paths to manually built dependency libraries/objects; defaults to empty. No existence/version checks. |

Dependency entries accept `path` and `modules`. Their keys must match the loaded
module names. Paths are relative to the declaring manifest, or absolute. Only the
compiler-known `runtime` can omit its path. `config` and other unknown fields reject.
Names use letters, digits, `_`, `-`, `.` and start with a letter or underscore.

For legacy dependencies without `kind`, `sources` and `entry` are not consumed in an application
build. These modules have no loaded source units/ASTs. Their source or header files
need not be present. Missing or invalid manually declared artifacts do not prevent
bundle generation; the caller's linker may subsequently reject them.

## Activation and graph ownership

Defaults, explicit requests and transitive requests merge idempotently. Canonical
manifest paths identify modules; conflicting names and actual dependency cycles
reject. Registering a submodule alone does not activate it. Activation is separate
from dependency edges, so sibling defaults can both depend on their parent runtime.
A child's own manifest declares its actual dependencies.

The session owns selected modules; modules own their loaded source units. On the
manifest path only the selected app has loaded source units. `module.artifacts`
contains dependency link paths. The emitted manifest's `link_inputs` passes these
paths to the native build, with consumers before dependencies. No artifact is read
or scanned to produce this list, and no declaration import is implied.

The bundled runtime manifests point at the existing `build/clang` static archives.
Build the desired runtime modules manually with the existing CMake options. The
application compiler does not run CMake or the API generator. Do not additionally
link the same runtime implementation from source when using the declared archive.

## Optional modules in the installed collections SDK

An SDK can qualify a subset of a native module. The publisher builds the
reviewed operations against its own string headers and pins the module manifest,
archive, generated leaf headers and physical signatures in the same generation.
The ordinary manifest selection below activates the module and its archive.
Aliases must resolve to the same native symbol, header, argument passing modes
and result. A subset grants no other functions, constants or resource types.

With filesystem enabled, the collections SDK currently includes path predicates,
lexical basename and dirname, mkdir, rmdir, touch, copy, rename, remove and PHP
unlink. Enabling process also publishes both RSS queries, including their
omitted and explicit boolean argument forms. The optional numeric module pins
the generated integer declarations by name, value bits and signedness. The
stable unsigned hash is an independently qualified function. Activating numeric
leaves existing uint64 transport and operator restrictions intact. When enabled,
datetime activates numeric transitively through its own pinned manifest. The
SDK qualifies clocks, sleep, UTC and local formatting, PHP date and microtime.
UTC and local parsing use the same checked integer result carrier. PHP
strtotime returns the configured false-sentinel carrier. Its C timelib sources
use the same archive graph, with C language and preprocessor flags limited
to C compilation edges.

Run the cross-backend package test with
`python3 compiler/tests/compiler_capabilities/standard_collections/modules.py OUT --sanitize`.
The bundled runtime and existing SDK generations keep their own declarations.

## Filesystem module

Configure the default build with `cmake --preset default -DSCPP_ENABLE_FILESYSTEM=ON`
and run `cmake --build --preset default --target scpp_filesystem`. In a compiler checkout this target also publishes the matching compiler bindings. In the application manifest select
`"dependencies": {"runtime": {"modules": ["filesystem"]}}`. The compiler checks that
selection when preparing a filesystem call or import. Changing the selection uses
the same fresh frontend generation as a change to an optional type dependency.

Runtime metadata owns the published filesystem signatures. The API generator uses
the prepared signatures for both the public C++ declarations and the compiler
bindings. Implementations are compiled privately into the filesystem archive.

C++ source resolves general names such as `fs_get` by default. PHP source resolves
natural names such as `file_get_contents`. A root manifest with `"general_api": true`
also registers the general names for PHP, JS and Python. Changing this flag
invalidates prepared name resolution even when the module selection stays the same.
An identical PHP contract binds directly to the native operation. A changed
result contract uses a generated PHP adapter. Lowered callers include the
declaration header for their selected operation.

See the [filesystem contract](../../specs/filesystem_module.md) for the full signatures,
failure channels, typed directory listing and Linux checked read.

## Application discovery and inventory

Application extensions are `.cpp`, `.phs`, `.js`, and `.py`. Classic PHP scripts use `.php`; discovery skips them and explicit source selection rejects them. The PHP flavor label is `php`. Discovery is recursive and stable,
skipping hidden entries, symlinks, build/generated/vendor/node_modules directories,
nested module roots, known dependency directories, and the current output directory.
Application files may use different flavors in the same module.

An explicit list replaces discovery; a flavor map also permits custom extensions:

```json
{"entry":"src/main.scpp", "sources":{"src/main.scpp":"cpp"}}
```

Source paths must be canonical relative paths within the application root. Keep
application sources and dependencies in distinct directory trees; explicit source
selection identifies application files where directory ownership would be ambiguous.

Only the application's `module.sources.json` is published. Existing identical JSON
is left untouched, preserving its timestamp and inode. Changed inventories use a
staged file and atomic rename. Collision and symlink checks happen before the
comparison. Dependency inventories are never created, read or overwritten.
The inventory remains inspection output, not a configuration input or cache.

## Incremental boundary

The project command reloads graph metadata and discovers application membership.
It compares mtime (seconds) and size of application inputs, target facts and compiler
PHP code. It does not scan dependency trees or stat dependency artifacts. Known
nested dependency directories are excluded from application scans. Application
build directories, output, VCS state and generated inspection inventories are also
excluded. Explicit app sources remain tracked even under excluded build directories.

The saved input layout is version 5: module selection metadata, one source record
under its owning module, and `other_inputs`. Dependency source inventories are empty;
artifact paths are recorded as configuration, without filesystem metadata. Older
saved layouts cause one full rebuild. The previous output manifest is read once and
shared across baseline extraction, reuse checks and publication. The compiler pins its
open file until publication. If another writer replaced that manifest during
compilation, publication rejects the stale snapshot under the exclusive lock.

`source_unit` retains the general `change_status` enum and its mtime/size. Removed
app sources remain records for the change pass without entering active compilation.
Failures do not advance the baseline. All detected app changes trigger full compiler
preparation/emission; unchanged inputs reuse intact output by mtime/size checks.
A fresh final check rejects detected edits during compilation. There is no partial
AST reuse or concurrency synchronization.

For selected application sources, an mtime in the read second, the preceding second,
or the future requires a content check. Before publication the compiler compares
the parsed bytes with the file on disk for these sources. If the timestamp is
still ambiguous, it saves a SHA-256 digest in the source record. A subsequent
stat match requires verifying that digest. Once verification starts at least two
seconds after the recorded mtime, a match retires the digest under the bundle
lock without regenerating C++. Settled sources use the stat fast path. A tool
that restores an already settled timestamp and size can still conceal an edit.
Other tracked inputs and generated artifacts retain their mtime/size checks. `--force`
requests a full application rebuild. Manually rebuilt dependencies require the
caller to relink; automatic invalidation for them is deferred.

## Checks

```sh
XDEBUG_MODE=off php compiler/tests/project_compiler.php
XDEBUG_MODE=off php compiler/tests/manifests.php
XDEBUG_MODE=off python3 -B compiler/tests/incremental.py
XDEBUG_MODE=off python3 -B compiler/tests/manifests_native.py
```

## Type export availability context

Each compilation_session derives an immutable type_availability membership index from the selected
module names. The coordinator passes it through frontend collection and parsing to each ast_file_node.
Retained roots hold the immutable context directly, not a mutable session backlink. Standalone frontend
calls default to an empty optional-module selection. Always-available types need no selected module.

The generated registry exposes required_module(name) for scalar aliases and canonical names, using
compiler.modules membership metadata. Type_Resolution checks it at the common written-type boundary,
including signatures, fields, casts and generic arguments. Parser recognition still knows generated type
spellings; it does not grant source availability. No process-global activation state is introduced.

Generation knows definitions independently from application selection. This infrastructure does not
activate optional integer widths or change current type admission. Generated collection/boxed families
retain their existing publication behavior; this slice does not retrofit module gates to every runtime API.

A changed selected module set makes Project_Compiler start a fresh frontend generation. Direct users of
Incremental_Frontend must likewise request a full rebuild on selection changes; stale-context reuse is
rejected. Unchanged selections retain existing AST and preparation reuse. Failed collection leaves the
previous session current; successful new publication retires it even if subsequent preparation fails.

The module-availability test generates an isolated optional-byte fixture and checks aliases, independent
contexts, all-flavor declaration boundaries, module removal/re-addition, unchanged reuse and recovery
against fresh emitted artifacts. Production metadata and generated types remain unchanged in availability.

## Executable entry and dependency boundary

Only the selected application entry may contain top-level executable statements. Other sources contribute declarations to the same program. An explicit entry must resolve in the selected source set on each build, including after deletion. Without an explicit entry, discovery requires exactly one root-level main. Logical source identity uses the module and its relative source path.

The [native build host](native_build.md) consumes the published bundle and dependency link inputs. Build dependency artifacts separately.

## Pre-discovery source generator

A root application or source library may name one installed generator in its manifest. The build host
maps the executable ID to an absolute executable path through the JSON object
in `SCPP_SOURCE_GENERATORS`, for example `{"openm3.models":"/opt/openm3/modelgen"}`.

```json
{
  "generator": {
    "executable": "openm3.models",
    "inputs": ["models/*.model"],
    "output_dir": "generated",
    "outputs": ["*.js", "metadata.json"]
  },
  "expression_providers": {
    "query": {"provider": "openm3.query", "inputs": ["generated/metadata.json"]}
  }
}
```

The compiler calls the executable directly with two arguments. The first is a
JSON file containing the sorted list of matched module-relative input paths.
The second is an empty staging directory. The working directory is the module
root. Write all generated files beneath the staging directory and return zero
on success. Input and output patterns use ordinary filesystem globs. A literal
path must exist. A wildcard may match zero files. Output paths are relative to
the staging directory.

The compiler fingerprints the executable, configuration, input names and bytes,
then publishes the complete output directory before collecting sources and
provider inputs. Declared outputs with source extensions join the application,
including projects with explicit source lists. Removing a model removes
its source when the generator omits that file from the new generation.
A library still has no executable entry. Archive dependencies never invoke
their source generator.

For a library run the compiler sets `SCPP_SOURCE_GENERATOR_COMPILER` to the
active installation's compiler directory. The private generation state
records the allowlisted generator ID, executable path and digest, SDK digest,
and the declared input and output digests. The SDK digest covers the
compiler and its metadata, target facts and the verified dependency selections.
List generator-side project inputs in `inputs` and required SDK modules in the
manifest dependencies. Reuse verifies generation identity and the declared
output inventory. Preparation checks each generated library source against
its verified digest. The finished archive keeps its ordinary interface and
can be consumed after model, generator and generated sources are removed.
Unchanged builds reuse the published tree. Missing or edited published files
trigger regeneration. Failed execution or missing required outputs preserve
the previous tree and stop the build.

The output directory must be a dedicated top-level name. The compiler publishes
complete snapshots under `.scpp-generations/`. On POSIX the output symlink
switches atomically to the selected snapshot. The Windows SDK instead installs
a directory containing `.scpp-current`. It atomically replaces this file with
the module-relative snapshot path. A Windows tool reading the generated plan
directly should read the file once, then open `plan.json` in that snapshot.
Source names and structured diagnostics retain the declared output directory
on both hosts. Older snapshots remain available to concurrent readers.

Between builds, clear the cache by removing the generated symlink or the
Windows pointer file and its empty directory, then the private snapshots.
Preserve any unrelated files in the output directory.
