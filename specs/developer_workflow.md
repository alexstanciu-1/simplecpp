# Simple C++ developer commands

Doc Status: normative

The public Linux command is `scpp`. Its contract is independent of the host implementation. The compiler's existing inspection and explicit toolchain commands remain available to developers of the compiler. Package management and source-level debugging are separate work.

## Supported emission target

LLVM 2 with Runtime 2 is the only supported emission target for v0.2.
The legacy C++ emitter is unsupported. New compiler work has no C++ emission
or parity requirement. Qualify generated code on LLVM 2 and verify the emitted
IR. Existing C++ emission results remain historical evidence.

The Simple C++ `cpp` source flavor and C ABI interoperability remain supported.

## Supported runtime

Runtime 2 (`runtime_2/`) is the only supported runtime for v0.2.
The `runtime/` and `runtime_next/` implementations are obsolete. Do not select
either as a fallback. New work requires no feature development, maintenance
or parity testing for either obsolete runtime. Qualify runtime behavior
against the Runtime 2 SDK.

## Selection

Help and version work without a project or a working SDK. A project is an ordinary module.json. An omitted path searches the current directory and then its ancestors, stopping at the first manifest. An explicit project path names a directory or module.json. The installed compiler selects its own standard SDK generation and matching layout facts. A project cannot override that decision. Use the same verified SDK, dependency loader, preparation, independent LLVM and native publication as a standard internal build. Missing or incompatible components fail with a diagnostic. Never retry with another provider or backend.

## Operations

- `scpp new PATH` creates a fresh PHS project with an executable test module. Existing paths are left alone.
- `scpp check [PROJECT]` resolves dependencies and prepares the selected module without emitting, linking or running it. Source library dependencies may need cached publication to obtain the same verified interface as a build. Preparation success does not guarantee successful code generation.
- `scpp build [PROJECT]` builds a native executable or publishes an authored library. Report the resulting path.
- `scpp run [PROJECT|FILE|-] [-- ARG...]` builds and executes only the successful product of this invocation. `scpp FILE` and `scpp -` are shorthand. A single file uses its ordinary source flavor in isolation. A dash consumes stdin as PHS. Disposable input and output are cleaned up. Preserve caller working directory, environment, argument boundaries, standard streams and application exit status. Stdin used as source is exhausted.
- `scpp test [PROJECT] [-- ARG...]` runs the project's tests/module.json as an ordinary executable. A missing test module is an error. Success requires exit zero.
- `scpp clean [PROJECT]` removes only compiler-owned products and cache for the project. Preserve unrelated files.
- Debug is the default profile with -O0 and -g. `--release` selects -O2. Both preserve language checks. Debug does not promise source-level LLVM debug metadata. Keep public products under build/PROFILE and intermediates under .scpp/PROFILE, isolated between profiles and test modules. Reuse unchanged builds and preserve the last successful product on failure.
- Usage errors exit 2. Compilation and configuration errors exit 1. `--diagnostics=json` selects the compiler diagnostic envelope on stderr. Application streams are separate from compiler reporting.

See [authored libraries](authored_libraries.md) and [entry semantics](compiler_entry_v0_2.md).
