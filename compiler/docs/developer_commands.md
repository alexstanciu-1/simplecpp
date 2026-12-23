# Using scpp

Doc Status: supporting

Follow the [quick start](../../README.md#run-your-first-program) to build the standard SDK from a checkout. Use the launcher beside that checkout's compiler directory. The installed layout also supports an adjacent `sdk/selection.json` and the selected generation beneath `sdk/`. Moving the launcher alone does not move the compiler. An invalid installed selection is an error.

## Build and run

The launcher needs 64-bit PHP 8.5 or later. This preview targets Linux x86-64. Keep the qualified Clang driver (`clang++`), libc++, a linker and the libraries required by the selected SDK on the host. Library publication also uses Ninja and the archive tools. SDK publication and building from source have additional [build prerequisites](../../README.md).

```sh
scpp --version
scpp check
scpp build
scpp run -- "first argument" "" --release
scpp build --release
scpp test --release
scpp clean
```

With no path, selection starts at the current directory and stops at the nearest module.json. An explicit path selects precisely that directory or manifest. Relative application arguments refer to the caller's working directory. Arguments following `--` belong to the application, including an argument spelled `--release`. Put compiler flags before the separator. Program stdout, stderr and exit status belong to the program. A compile failure exits 1 and never runs a previous executable. Bad command usage exits 2.

A successful build prints the path under `build/debug/` or `build/release/`, named after the project directory. It links to the current native generation or published library package in the project's private `.scpp/` tree. To keep an executable independently of the cache, copy the file with symlinks dereferenced. Include the required system libraries on the destination. For a library, copy the complete resolved package directory including module.json and the generation it references.

`scpp clean` removes the compiler-owned links and private compiler caches in both profiles, including the test module. It keeps unrelated build products. Keep personal files out of the private cache. Finish builds before cleaning. The debug profile uses -O0 and -g. LLVM source-level stepping remains future work. Release uses -O2 with the same language checks.

## Project and test structure

The starter uses an explicit inventory. Add new source files to the sources array. The executable test module has its own entry and manifest. Each test program can check multiple cases and returns zero on success. A missing test module fails. Run `scpp test` from the application directory, or `scpp run` from the tests directory.

To share application logic with tests, put exported functions in a [source library](../../specs/authored_libraries.md). For example, put a library named `support` in a subdirectory `support/`. Add `"dependencies":{"support":{"path":"support"}}` to the application manifest and `"dependencies":{"support":{"path":"../support"}}` to the test manifest. Both resolve the same declarations. Alternatively point each dependency at a published package.

Use `scpp check --diagnostics=json` for structured diagnostics on stderr. Locations use source byte offsets and may be points. Checking prepares the selected module. It may publish source dependencies to consume their normal interfaces. A build also checks that the program can be lowered, emitted and linked.

## Standalone input

```sh
scpp example.phs
scpp run example.phs -- "one argument"
printf '%s\n' 'echo 10 + 20;' | scpp -
```

A single file compiles as an isolated module with the general API. The supported extensions are .phs, .cpp, .js and .py, each using its Simple C++ syntax subset. Stdin is PHS. A standalone file does not inherit dependencies from a surrounding project. Use `scpp run .` for the whole project. Stdin used as source has already been consumed when the executable starts. Temporary modules are removed on normal completion and handled errors.
