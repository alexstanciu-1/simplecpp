# Isolated string SDK

This experiment uses the current compiler and a private library record in
[src/storage.phs](src/storage.phs). The public spelling in a PHS consumer is
still `string`. Do not mix this archive or its headers with native string,
exception, carrier or collection implementations from the production SDK.

Run from the repository root with the default CMake preset already built.
Run the complete checks and measurements only on dev002. Use a fresh directory
under the user's home for each run.

```bash
export TMPDIR="$HOME/tmp"
work=$(mktemp -d "$TMPDIR/c2.XXXXXXXX")
sdk=runtime_next/string
bash "$sdk/tests/boot.sh"
bash "$sdk/tests/run.sh" "$work/release"
SANITIZE=1 bash "$sdk/tests/run.sh" "$work/sanitized"
bash "$sdk/tests/recovery.sh"
taskset -c 6 python3 "$sdk/tests/bench.py" "$work/release"
```

To build one provider use `bash runtime_next/string/build.sh llvm "$work/pkg"`
or select `cpp`. Resolve and verify the installed generation with
`php runtime_next/string/package.php check "$work/pkg"`. Use the printed
directory first on the consumer include path and link its provider.a alone
with the standard native toolchain. The test scripts show the complete calls.

The isolated header implements only the tested operations. The 16-byte
private object lives inside a 24-byte consumer slot. Both dimensions are
checked independently. The slot is not a legacy string. Built-in literal
diagnostics and buffer checks in this link closure use static failures.
There is no application option to enable this profile.

The fast isolated_string_publication CTest exercises both emitters.
The on-demand tests additionally compile the archives and consumers, check
failure paths and rebuild edited and invalid packages. Each SDK publication
currently recompiles one source unit. Immutable generation reuse only
deduplicates installed artifacts.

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
