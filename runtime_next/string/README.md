# Authored string storage

The production runtime builds [StringStorage](src/storage.phs) over
`buffer<byte,23,64>`. Both backends expose the existing public `string`
surface. Rebuild consumers with the matching runtime. The private tag changed
even though the owner still occupies 24 bytes.

## Production build and verification

Run from the repository root. C++ is the default storage provider. The provider
backend is independent of the consuming application's backend.

```bash
cmake --preset default
cmake --build --preset default --target scpp_runtime scpp_llvm_support
cmake --preset default -B build/provider-llvm -DSCPP_STRING_PROVIDER_BACKEND=llvm
cmake --build build/provider-llvm --target scpp_runtime scpp_llvm_support -j24
```

CMake emits the provider in each build tree using declarations and layout
facts. Runtime-only distributions and standalone generator output use the
checked-in C++ snapshot. After updating the compiler and runtime publications,
refresh and verify it from a fresh work directory on dev002.

```bash
export TMPDIR="$HOME/tmp"
work=$(mktemp -d "$TMPDIR/string.XXXXXXXX")
SCPP_COMPACT_BUFFER=1 php runtime_next/string/production.php cpp "$work/provider" build/clang/native-layout/facts.json
cp "$work/provider/authored_string.inc" runtime/src/sequence/authored_string.inc
bash runtime_next/string/tests/publication.sh php build/clang/native-layout/facts.json
bash runtime_next/string/tests/production.sh "$work/surface"
# Use a separately built C8D checkout for the reference.
taskset -c 6 python3 runtime_next/string/tests/production_bench.py /path/to/c8d . "$work/timing" >"$work/results.csv"
```

See the [C9–C11 measurements](../../specs/planning/unified_generics/string_c9_c11_results.md).

## Isolated qualification SDK

`build.sh` packages the same private record for independent qualification.
Keep its headers, static failure support and archive separate from the
production SDK.

Run from the repository root. For a declaration-only bootstrap run
`cmake --preset default` followed by
`cmake --build --preset default --target scpp_compiler_publication scpp_runtime_publication`.
The SDK does not require the production runtime archive. The production comparison
requires the complete default build.
Run the complete checks and measurements only on dev002. Use a fresh directory
under the user's home for each run.

```bash
export TMPDIR="$HOME/tmp"
work=$(mktemp -d "$TMPDIR/c7.XXXXXXXX")
sdk=runtime_next/string
bash "$sdk/tests/boot.sh"
python3 "$sdk/tests/installed.py" "$work/installed-test"
bash "$sdk/tests/run.sh" "$work/release"
SANITIZE=1 bash "$sdk/tests/run.sh" "$work/sanitized"
bash "$sdk/tests/recovery.sh"
taskset -c 6 python3 "$sdk/tests/bench.py" "$work/release"
```

## Installed application

Build one provider with `bash runtime_next/string/build.sh llvm "$work/pkg"`
or select `cpp`. The output is the immutable generation directory. Copy this
directory under an installation root without renaming it. Record its basename
as the SHA-256 pin in the trusted toolchain configuration at publication time.
The `package.php check` command inspects a local publication via `current`.
Consumers ignore that pointer and verify the external pin on every build.

```json
{
  "cxx": "clang++",
  "flags": ["-std=c++23", "-stdlib=libc++", "-O2"],
  "sdk": {"root": "/absolute/installation", "sha256": "<64 lowercase hex digits>"}
}
```

With `generation` set to the installed directory, use the normal driver.

```bash
php compiler/main.php build runtime_next/string/tests/installed \
  "$generation/native-layout/facts.json" "$work/gen" "$work/bin" "$work/toolchain.json" --ir-llvm
"$work/bin/program"
```

Use separate output directories for `--ir-cpp`. The consumer needs the compiler,
its generated registry, the PHP API generator helpers and the toolchain qualification
probe. The installation includes the scalar header used by that probe.
The isolation test copies just these tools and an application, with no runtime
checkout. It also checks C17 and C++ header isolation, link maps, sanitizer
replays, stale artifacts, relinking and fresh-build equivalence.

The isolated header implements only the tested operations. The 24-byte
private object fills the consumer slot with one `buffer<byte,23,64>`. A nonempty string uses one slot for the terminator, leaving 22 inline payload bytes. Both dimensions are
checked independently. The slot is not a legacy string. Built-in literal
diagnostics and buffer checks in this link closure use static failures.
Only the build toolchain selects the profile. For qualification, use an
application and the installed runtime alone, ordinary Clang and no extra
link flags. Production remains the default.

The fast isolated_string_publication CTest exercises both emitters.
The on-demand tests additionally compile the archives and consumers, check
failure paths and rebuild edited and invalid packages. The publisher prepares one source
unit per invocation. Ninja reuses unchanged native objects and archives.
The application caches headers by physical contract and content so a body-only
edit changes the link input without changing the include path.

The private SDK publishes both `scpp/string.hpp` and `scpp/string/type.hpp`.
Rebuild existing packages before linking a client that uses literal append or
two-span construction. The static suffix must be disjoint from the destination.
The compiler only passes module literals across growth. Fresh joins read
stable inputs until construction completes. No pointer is retained.

After the default build, use a fresh scratch directory on the test host.

```bash
tests=runtime_next/string/tests
bash "$tests/run.sh" "$work/current"
SANITIZE=1 bash "$tests/run.sh" "$work/sanitized"
bash "$tests/literals/production.sh" "$work/production"
bash "$tests/literals/build.sh" "$work/current"
python3 "$tests/literals/compare.py" "$work/current"
```

The last command also accepts earlier benchmark directories before the current
one. Each directory must contain binaries built by its own compiler and SDK.

For the inline comparison, build the previous heap SDK with its own checkout
and retain its validated release directory. Run the same driver against
each generation's matching private header and archive on dev002.

```bash
taskset -c 6 python3 runtime_next/string/tests/inline_bench.py "$work/base" "$work/current" >"$work/results.csv"
```

The driver measures the native SDK boundary. The separate literal test
above exercises generated consumers on both backends.

### Structural collection providers

Installed LLVM visitors read native vector slots and table iteration outputs in
their physical widths. Standard collections expose their selected dense values
and, for maps, keys. The JSON input path additionally needs a compact list
owner with a matching element layout. Its operations initialize fresh storage,
grow and append, release partially built lists and transfer a completed value.
Native retained vectors and maps have no such independent input plan. The independent backend
rejects them before emitting the list reader. Ordinary C++ and LLVM adapters retain
their existing native decoder support.
