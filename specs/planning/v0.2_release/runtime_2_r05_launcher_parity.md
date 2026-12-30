# Runtime 2 R05 launcher parity slice

Doc Status: planning

This focused WSL replay starts at joined Alpha
`871728556af10318490732ef6770b0f21c4371fe` and uses the
[R05 published preview results](r05_results.md) and
[developer command contract](../../developer_workflow.md).

The relocated Runtime 2 stage passed help, LLVM 2 version, implicit
nearest-manifest lookup from a child directory, explicit manifest selection,
and explicit rejection of a child directory without a manifest. Starter and
repeat-starter denial, debug and release test modules, malformed usage,
failed-source diagnostics, recovery, and clean passed. Both the installation
and project paths contained spaces. A stdin program preserved an empty
argument, a compiler-looking application argument, the caller environment and
exit status 17, and removed its temporary project.

Removing the generated type registry originally caused help, version,
malformed usage and application commands to fail before command dispatch with
PHP status 255. Both entry scripts now use the same lightweight dispatcher and
load the compiler only when compiling. Requests that require either missing
Runtime 2 catalog entry file receive the existing republish diagnostic with
status 1. This includes the JSON diagnostic envelope. Restoring the catalog
recovers the same project. Separate removal and recovery controls also passed
for the fundamentals receipt and for canonical text on a text-dependent
program. The existing relocated [workflow test](../../../compiler/tests/compiler_capabilities/release/workflow.py)
now covers the missing-registry case whenever given a Runtime 2 stage.

## Remaining profile and syntax checks

- **Core.** Requalify the published Core support rows at a composed Runtime 2
  installation. Include source-library and detached archive consumers,
  descriptor generics, nested value carriers, incremental reuse, and negative
  module selection. The staged launcher convention supplies default authored
  vector and hash and the current staged module manifest starts with numeric.
- **Wide.** Requalify the exact twelve-module preview selection from R05 and
  the [offline module inventory](llvm_module_profiles.md). The optional staged
  filesystem, datetime, JSON scalar and process RSS publishers demonstrate
  bounded roles. They do not establish the complete wide module surface or
  the original profile switching and recovery matrix.
- **Syntax.** Standalone return-status reductions compiled from PHS, C++, JS
  and Python file extensions in this relocated stage. The
  [support matrix](support_v02.tsv) still requires composition rows H05–H07
  and the complete PHS horizontal and cross-module cases on the joined
  Runtime 2 candidate.

No full profile matrix was run on WSL.
