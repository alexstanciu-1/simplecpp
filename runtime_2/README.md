# Simple C++ runtime 2

Doc Status: supporting

This directory starts a new runtime. It has no compatibility requirement
with the layouts, symbols, package formats or build procedures of
`runtime/` or `runtime_next/`. Their implementations and tests are useful
references for language behavior.

## Code ownership

- Write runtime algorithms in Simple C++. Derive exported interfaces from
  prepared declarations. Use metadata for external ABI and intrinsic contracts.
- Adding C++ to this runtime requires explicit agreement between the project
  owner and implementer for each specific piece, including generated C++.
  No exceptions have been agreed for this runtime.
- Identify the origin of linked support code. Compiling a C++ helper to LLVM
  or storing it outside this folder does not make it an LLVM-authored primitive.

## R2-1 scalar pilot

The internal build profile uses the ordinary module loader, preparation,
lowering, LLVM bundle and native object graph. The staged installation omits
the reference LLVM renderer. Use an empty destination outside the checkout.
The test requires Linux x86-64, PHP 8.5, Clang 18, GNU binutils, Ninja,
Python 3 and rsync.

```bash
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
cd "$stage"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
PHP=php8.5 python3 check.py verification
```

For an ordinary module or scalar library, use a toolchain JSON file containing
`{"runtime_provider":"runtime_2","cxx":"clang","flags":["-O1"]}`.
The existing host field `cxx` selects the driver. This target only accepts
Clang in IR mode and links with system C startup.

```bash
php8.5 compiler/main.php build /path/to/module compiler/metadata/linux-x86_64.json \
  /path/to/generated /path/to/native /path/to/toolchain.json --ir-llvm
```

Publish only into the isolated installation. The compiler fundamentals and
the reference SDK use different generated catalogs. Ordinary library exports
are derived from prepared source. The scalar package has its own target and
contract fingerprint. The profile does not install a runtime module.

The pilot covers synchronous scalar functions, variables, ordinary direct
calls, branch and loop control, integer operations, selected binary64
operations, checked conversions and integer output. There is no handler or
managed cleanup transport. See the [verification record](../specs/planning/v0.2_release/runtime_2_r21_results.md).
