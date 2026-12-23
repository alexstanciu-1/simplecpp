# R05 developer workflow

Doc Status: planning

R04 baseline `5f590f9c2`. R05 implementation and tests through `dfbbcb2d9`. See the [contract](../../developer_workflow.md), [developer guide](../../../compiler/docs/developer_commands.md) and [public workflow qualification](../../../compiler/tests/compiler_capabilities/release/workflow.py).

## Stages 1–3 · Checkpoint one

The repository launcher exposes version, help, nearest-manifest discovery and installed SDK selection. The host chooses the adjacent sdk directory when present, otherwise the checkout's standard SDK. It verifies selection and the pinned files before using the generation's layout facts. The application cannot select the backend or runtime through its manifest. The explicit development CLI and native reference remain available.

Both CLI surfaces call the same program service. The public check stops at the same preparation boundary as a build. In `compiler/host/program.php` the build retains the ordinary library graph.

```php
$session = $libraries->session($path, $generated);
if ($check) {
    (new Program_Frontend())->prepare($session, Native_Target::load($facts));
    return null;
}
```

A relocated checkout-free compiler and SDK built from a subdirectory of a project containing spaces. The product printed hello. No toolchain JSON, manual SDK pin, target facts path or backend argument was supplied.

## Stages 4–5 · Checkpoint two

The debug and release profiles have independent work and product paths. The original source scan traversed the private cache and rejected the native generation symlink on an unchanged build. Project_Changes now skips .scpp in its ambient walk. Named inputs still have explicit watches. The replay checked unchanged IR and object mtimes, executable bytes and mtime, isolation between profiles, error recovery and success-only invocation.

Standalone files and stdin use disposable ordinary project manifests. The runner verified argument boundaries, an empty argument, a compiler-looking application argument, environment lookup, stdout, stderr, status 17 and temporary cleanup. The environment function existed in the SDK implementation but lacked an independent LLVM binding. The producer uses the existing CLI metadata in `runtime_next/string/independent.php`.

```php
foreach ($plan['cli_helpers'] ?? [] as $helper) {
    if (is_file("$dir/" . $helper['header'])) array_push($keys, ...$helper['keys']);
}
```

## Stages 6–8 · Checkpoint three

The public test command builds an ordinary nested executable module. The CLI creates a starter and refuses to overwrite an existing destination. Checked failure paths include malformed usage, missing tools, missing test module, missing SDK selection, a rejected source edit and restoration. The unknown-name diagnostic now retains the entire source token. A regression in dispatch after extracting the execution helper was fixed and the test checks exact starter output.

The integration replay ran 38 command invocations per profile in relocated directories with spaces. The full C++ application emitter was removed. It included PHS, C++, JS and Python syntax subsets, source and archive dependencies with descriptor generics and nested maps and vectors. The filesystem sample ran with the wide SDK and gave an expected missing-module diagnostic with core. The launcher inherited the host's PATH and system library environment. R08 must still test a clean machine and distributed package.

| Profile | SDK generation |
| --- | --- |
| Core | `667d9063d76d878ed1bc234f6dca080f5f861b58654785a64c8f9103094850f3` |
| Twelve modules | `e3a81297b6c9d5d89c9b15ff0a06d63fd4869186101ffca177be176a3997ba7a` |

## Boundaries for review

- A source library dependency can require native publication during check. The application itself is only prepared. Splitting dependency verification from publication would require a reusable in-memory library interface.
- Debug uses -O0 and -g. LLVM line tables and source-level stepping remain separate. The launcher reports a development version, not a signed package identity.
- Standalone diagnostics may name the temporary copy. Single-file mode uses the default SDK without project dependencies. The PHP host replaces itself for project execution when pcntl_exec is available. Temporary programs use a child process for cleanup. Signal behavior across all hosts remains unqualified.
- The explicit test module uses exit status. Test discovery, package management, install and update tooling are outside this goal. Keep compiler-owned directories private and clean only between builds.
- The previous R04 reliability and SDK integrity matrices remain separate checks. Repeat them for release qualification. No Alpha approval is inferred.

## Verification

On dev002 Linux x86-64, PHP 8.5.12 and Clang 18.1.3, both source trees matched the candidate's changed implementation and test files by SHA-256. Root default preset and the wide configuration used 12 build jobs. Sequential `ctest --preset default -j24` runs passed 988/988 core in 84.68 seconds and 1,058/1,058 wide in 111.44 seconds. The local smoke test and compiler style check passed across the CLI and 543 PHP files.

### Developer command wall time

Five sequential samples per profile after the full suites completed. Medians in milliseconds include launcher startup. Each iteration cleaned the project, checked the starter, built debug, repeated the build, changed the return value, rebuilt and ran the unchanged edited program with its exit status checked. SDK archives and OS file caches were warm. No retained frontend, four native jobs, ordinary Clang -O0 -g, system ld, no application PCH. Separate traced edits on both profiles invoked clang++ -x ir -c once each. The driver handled compilation in process without a separate cc1 invocation. No C++ emitter was present.

| Command | Core | Wide |
| --- | ---: | ---: |
| Version | 85 | 94 |
| Check | 107 | 226 |
| First build after check | 452 | 571 |
| Unchanged build | 268 | 385 |
| Edit and build | 359 | 478 |
| Unchanged run including build check | 261 | 386 |

These measurements characterize interactive latency. They do not attribute individual LLVM or linker phases. The unchanged product checks prove reuse despite substantial fixed command costs. R07 should separate startup, SDK verification and tool qualification before choosing optimizations.

### Change accounting

Relative to R04, zero-context Git hunks count paired lines as changed. Compiler includes the launcher, tests include CMake registration and documentation includes ignore rules.

| Area | Added | Changed | Removed |
| --- | ---: | ---: | ---: |
| Compiler | 255 | 30 | 0 |
| Tests | 240 | 0 | 0 |
| SDK producer | 3 | 0 | 0 |
| Documentation | 189 | 4 | 0 |
