# v0.2 foundation

Doc Status: supporting

The `simplecpp-active.zip` release asset contains the compiler, runtime, specs and tests. The **Active source ZIP** workflow can also package a selected branch on demand. To produce the same archive locally, run this command from the repository root.

```sh
git archive --format=zip --prefix=simplecpp/ -o simplecpp-active.zip HEAD -- . ':!v0.1'
```

## Run your first program

On Linux x86-64, use the [developer commands](specs/developer_workflow.md) with a standard SDK. From a source checkout with the build prerequisites installed, prepare the SDK once and put this checkout's launcher first on PATH in the current shell.

```sh
cmake --preset default
cmake --build --preset default --target scpp_standard_sdk
export PATH="$PWD:$PATH"
scpp --version
```

From a writable directory outside the checkout, choose a new project name.

```sh
scpp new hello
cd hello
scpp check
scpp run
scpp test
scpp build --release
./build/release/hello
```

Edit `main.phs` and repeat `scpp run`. The starter prints `Hello, world!`. The separate test program in `tests/main.phs` exits zero on success. Use `scpp run -- "two words"` to pass one argument. To try a standalone expression, run `echo 'echo 10 + 20;' | scpp -`. For command details run `scpp --help`.

## Run a file-processing prototype

On Linux with the default build toolchain installed, run the queue report from the repository root.

```sh
python3 examples/queue-report/check.py
build/clang/examples/queue-report/native/program examples/queue-report/snapshot.txt
```

The first command enables the optional filesystem module in the default build directory, publishes the authored string and collection SDK with its filesystem bindings, compiles the application, and checks the report against [the expected output](examples/queue-report/expected.txt). Pass your own snapshot to the executable. Each line contains a queue name and a job status separated by `|`. The [application](examples/queue-report/main.phs) counts waiting, running and failed jobs, counts malformed rows, and lists failures by queue.

Runtime public APIs follow the [minimal public header rule](specs/runtime_public_headers.md).

This is the active destination for explicitly reviewed reuse slices. The compiler, runtime, tools and tests build from the repository root. Normal external compiler,
standard-library and build-tool dependencies are permitted.

The [runtime rewrite objectives](specs/planning/runtime_rewrite_objectives.md)
record the agreed architectural purpose: remove runtime complexity that compensated
for the type-blind compiler, preserve Simple C++ contracts, and reuse proven v0.1
implementation and knowledge, including modules. The note also records the intended
compiler/runtime boundary, core milestone and open design decisions.

The runtime core publishes int64 and byte (an alias of uint8), with additional integer widths
selected through the optional [numeric module](specs/numeric_module.md). It also
implements bool/null, float64, strings,
concrete vectors, typed hashes, nullable/result carriers and concrete record ownership/value APIs.
The [API summary](specs/runtime_api_summary.md) and linked family contracts define
supported behavior. [Typed hashes](specs/hash_slice.md) are generated on request.
The [private packed-storage foundation](specs/packed_storage.md) preserves compact
keys and dense-list storage. [Private mixed ownership](specs/mixed_storage.md) adds
tagged scalars and COW containers. [Private dynamic ownership](specs/dynamic_storage.md)
adds shared-container identity and checked scalar family conversion.
[Concrete mixed/dynamic APIs](specs/boxed_slice.md) are now generated on request;
operators and source compiler integration remain separate work.
[Results containing mixed/dynamic](specs/boxed_results.md) are also available on
explicit request. The optional [JSON module](specs/json_module.md) now decodes directly
into either family and encodes both through checked results. Direct int64, float64,
bool_t and string encoding, including their nullable forms, is also available.
All twelve operations are generated independently on request.

Compiled `mt_join` batches share a process-wide worker pool. The caller participates,
and background workers start on demand and remain available for later joins. Set
`SCPP_MT_WAIT=sleep` (default) to block idle workers or `SCPP_MT_WAIT=active` to
keep them polling between batches on dedicated CPUs.

The optional [datetime module](specs/datetime_module.md) provides eleven clock,
sleep, UTC and host-local operations. Enable it with `-DSCPP_ENABLE_DATETIME=ON` when
configuring, then link `scpp_datetime`; the core has no datetime dependency.
Source compiler integration and PHP compatibility wrappers remain deferred.

The JSON module also has a production build profile. From the repository root:

```sh
cmake --preset default -DSCPP_ENABLE_JSON=ON
cmake --build --preset default
./build/clang/scpp_json_demo
```

Link `scpp_json` to use it. `SCPP_ENABLE_JSON` and `SCPP_ENABLE_DATETIME` can be
enabled together and both work with `BUILD_TESTING=OFF`. `SCPP_ENABLE_NUMERIC=ON`
adds the configured optional integer demand; datetime selects uint64 as a dependency.
All options share the shared `runtime/generated/` root: regeneration cleans disabled
module artifacts as well as removing the corresponding build targets. Options default
to OFF.

Native scalar operator adapters are optional and default to OFF. To generate
`runtime/generated/public/scpp/native_bridge.hpp` for handwritten C++ consumers:

```sh
cmake --preset default -DSCPP_ENABLE_NATIVE_BRIDGE=ON
cmake --build --preset default
```

Consumers must explicitly include `<scpp/native_bridge.hpp>`. Core code uses typed
operands, such as `value + scpp::int64{2}`. Disabling the option removes the header
on regeneration; explicit native construction remains available. The selected
request is written to `build/clang/runtime-publication.json` for all configurations.

The sole API generator is [PHP 8.5 tooling](tools/api_generator/README.md).
It resolves metadata and explicit native C++ probe facts into public headers,
C++ definitions and a prepared API description. The runtime remains C++;
generated public headers remain template-free.

The [PHP compiler](compiler/README.md) implements shared preparation and native lowering for the PHP, C++, JS and Python syntax flavors.

Runtime builds require 64-bit PHP 8.5 or later and Python 3.10+ (including with
tests disabled). No Cargo, Rust toolchain, Composer packages or old-tree files
are needed for generation.

Build from this directory with the default preset: Ninja, 8 jobs, Clang,
libc++ and mold. Ninja/Clang/mold must be installed and discoverable; configuration
rejects a different generator/compiler or missing mold.

```sh
cmake --preset default
cmake --build --preset default
ctest --preset default
./build/clang/scpp_runtime_demo
```

The build directory is `build/clang/` (ignored by Git). Generated public API files
live in `runtime/generated/`. The build preset sets eight jobs; the configure
preset also sets `CMAKE_BUILD_PARALLEL_LEVEL=8`. Project executables and the separate
generated-consumer link proofs explicitly use the discovered mold linker. The
`ubsan` configure/build/test presets retain that toolchain and eight build jobs while
enabling undefined-behavior checks with recovery disabled.

The [plain C++ example](examples/runtime_demo.cpp) combines numeric, bool/null,
string and vector APIs; it does not exercise carriers. It prints `Ada: 21; ratio=7`.
The [API summary](specs/runtime_api_summary.md) lists
supported/rejected operators and casts, ownership boundaries and deferred language
decisions. Typed hashes and private packed storage have been ported; boxed
mixed/dynamic APIs are generated, while source compiler integration remains separate work.

## Generator and artifact ownership

The [PHP API generator](tools/api_generator/README.md) owns publication.
Frozen artifact fixtures and PHP/Python tests provide regression evidence.

`runtime/metadata/runtime.json` owns identities, policies and operation bindings.
`publication.json` selects concrete types/operators/adapters. PHP tooling prepares
one resolved API description and emits public headers, C++ definitions, prepared.json and inventory.
The runtime links only the emitted API and handwritten private runtime algorithms.
Native layout facts come from the standalone C++ probe, never from a legacy runtime.

The production publication lives in `runtime/generated/` for inspection and testing.
Each build checks it against its own demand and target facts before compilation;
unchanged output keeps its timestamps. It represents the most recently built
configuration, so builds sharing this checkout must run sequentially. Target facts,
objects and isolated proof publications remain build-local. Generated files and
CMake outputs remain untracked. The configured
launcher invokes PHP with the current build's explicit facts/context:

```sh
./build/clang/scpp_api_generator runtime/metadata/runtime.json \
  build/clang/runtime-publication.json runtime/generated --check
```

Remove `--check` to publish. Preparation validates before writing; check mode is
read-only. Normal generation fully cleans `.hpp`, `.cpp` and `.json` files in its
dedicated output directory before rewriting the new publication, with a versioned
manifest written last. Other extensions are preserved. Publication is per-file
rather than transactional. Cross-compilation and sealed ABI packages remain outside this slice.

PHP metadata parsing preserves large/raw number tokens, rejects decoded duplicate
keys and limits nesting to 128 containers. This is a tooling boundary, not a
runtime JSON module port. See the generator README for the current implementation
and validation commands.

## Validation

Focused tests cover parser/model behavior, preparation rejection, deterministic
emission, generated freshness, independent public headers and valid/invalid overload
composition. Separate publications exercise every integer width, reduced string
APIs, core-only vectors, additional vector element families and explicit elementwise
casts. The runnable example covers the numeric, bool/null, string and vector families;
carriers have separate consumer and publication tests.

Fresh standalone Clang/libc++ UBSan builds pass without old-tree dependencies or
pregenerated files. String/vector ownership and partial-cast failure consumers pass
Clang/libstdc++ ASan+UBSan. Leak detection is disabled because LeakSanitizer cannot
run in the traced execution environment. libc++ ASan has an independently reproduced
allocation/deallocation mismatch in the installed exception libraries; its checks
were not suppressed. Neither limitation is counted as a successful sanitizer check.

See the family contracts in the API summary for current behavior and the
[compiler README](compiler/README.md) for compiler ownership and validation. Retired plans remain available in Git history.

## Nullable and result carriers

```cpp
nullable_int64 maybe{int64{20}};
result_int64 computed{int64{3}};
int64 sum = maybe + computed;
```

The default publishes all four carrier families for int64, bool_t, string and
vector_string. Payload construction stays explicit; extraction is an implicit,
checked one-layer value copy. Empty/error/sentinel extraction throws. See the
[carrier contract](specs/carrier_slice.md) for states, boolean distinctions,
scpp::error_t and the optional explicit-only extraction policy. No new lifted
arithmetic overload matrix or source compiler integration is introduced.

For application authoring, see [typed boundaries](specs/authoring_guide.md), [object presence and ownership](specs/type_use_modifiers.md), and [compact records and backed enums](specs/compact_layout_types.md).
