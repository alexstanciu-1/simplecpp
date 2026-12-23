# R2 — Authored libraries as source and compiled dependencies

Doc Status: planning

Baseline `ac689e7bb`. Audit and implementation plan. The decisions below supersede the manifest export proposal. See [R1 results](r1_results.md), the [earlier object experiment](r1_r3_audit.md) and [private ABI contract](../../native_abi.md).

## Local probes

Provider lib/ops.phs defines `function plusone(int $x):int { return $x+1; }`. Consumer app/main.phs contains `return plusone(41);`. Used PHP with Xdebug off, target 31, compiler/tools/lowered_ir.php, Clang, ar and nm. These are preparation and object observations on WSL, not runtime benchmarks.

| Selection | Observed |
|---|---|
| Provider alone with sources and no entry | Entry requires exactly one root-level main source |
| Application manifest selecting lib by path with its own sources list | Unknown function plusone |
| Dependency with artifacts containing a real archive defining fn_plusone | Same preparation diagnostic |
| Direct Program_Loader::modules with explicit source lists for both modules and an app to lib edge | Program_Frontend::prepare succeeded with lib/ops.phs and app/main.phs |
| Both files listed in the application | C++ and LLVM emitted separate calls and definitions |
| Object symbols for that last case | C++ exported _ZN11scpp_scalar10fn_plusoneEl and LLVM exported fn_plusone |

The last comparison explains the earlier cross-backend link failures for ordinary functions. The previous generic object successes relied on provider sources during consumer preparation. They do not prove an installed interface.

## Reuse and gaps

1. [Manifest activation](../../../compiler/01_prepare_inputs/manifest.php#L77) adds runtime unconditionally and fills the root source inventory only. [Program_Loader](../../../compiler/01_prepare_inputs/program.php#L92) already handles multiple source owners, dependency ordering and canonical paths. Opt in to authored libraries explicitly. Do not start discovering private sources in existing artifact-only dependencies. Keep application startup semantics. A library root can have no entry. Reject executable top-level initialization and global state in the first profile.
2. [SDK authorization](../../../compiler/01_prepare_inputs/modules.php#L71) currently selects only the entry. Moving R1 source into a dependency loses access. Bind each qualified package to its canonical owning module and allowed units, including incremental reuse. Collect native dependencies once per provider in dependency order. A consumer importing its public declarations never inherits native visibility. Verify copied manifests, aliases, siblings and transitive consumers.
3. [Publication](../../../compiler/compiler/symbols.php#L37) and [dependency watches](../../../compiler/compiler/dependencies.php#L87) can serve either input. Direct multi-module preparation currently shares a scope. Derive the same public surface from individual source declarations for source and artifact consumption. Select declarations by resolved identity and reject collisions or private types leaking through signatures. Emit canonical public signatures after preparation, including parameter names, modes, effects and stable type identities. Never serialize AST identities, absolute paths or SDK privilege.
4. [Prepared programs](../../../compiler/04_analyze/prepare/structures.php#L140) own an entry. [Lowering publication](../../../compiler/05_backend/lowering/publication.php#L101) visits source bodies. [Ordinary calls](../../../compiler/05_backend/lowering/calls.php#L415) expect a declaration and a signature indexed by object identity. The [minimal callable interface](../../../compiler/03_parse/structures/functions.php#L7) alone is insufficient. Intern imported declarations in the session, register their physical signatures without scheduling bodies and converge before ordinary argument delivery. Preserve the same external convention for source exports. Keep caller-selected projections and private helper conventions internal.
5. [Bundle inputs](../../../compiler/05_backend/cpp_bundle_assembly.php#L12) already collect artifacts. Reuse object production and incremental tracking in the [C++](../../../compiler/host/native_build.php#L141) and [LLVM](../../../compiler/host/llvm_build.php#L48) builders. Add a static archive output without startup, entry or consumer support objects. Resolve transitive links at final application link. Keep [LLVM support inventory](../../../compiler/05_backend/emit_llvm/bundle.php#L132) and checkout-only toolchain requirements separate from relocating a library. A relocatable library does not establish a relocatable compiler SDK.
6. Publish interface and archive together with schema, ABI version, target facts, link requirements and artifact digest. Separate the public semantic fingerprint, physical call fingerprint and implementation digest. Body-only changes relink consumers unless bodies were imported for optimization. ABI changes refresh callers. Signature changes replay watched uses, including missing names. Reject incomplete or incompatible packages and preserve the last successful generation. Ensure released archives drop removed objects.

## Agreed publication rules

1. Top-level declarations are internal to their owning module by default. Preserve visibility across files of that module and the existing rules for locals and globals.
2. Place `export` on each exported declaration. No block, namespace-wide or wildcard export.
3. The model covers functions, structs, classes, enums, interfaces and generics as their publication support arrives. Diagnose unsupported forms explicitly.
4. Existing member visibility still applies. A public member cannot publish an internal owner.
5. Reject public signatures exposing internal types, including through aliases and composed types.
6. Dependencies do not implicitly re-export declarations. An import or qualified name grants no additional visibility.
7. Keep exports as independent compilation roots even without local callers. Retain the private dependencies they require.
8. The manifest selects product, sources and dependencies. It has no second list of public names.
9. Generate the interface entirely from prepared facts and the agreed physical ABI. Keep source visibility independent of native symbol linkage.
10. Enforce identical public lookup, type checking and diagnostics for source and compiled dependencies.

Example in the PHP flavor, split across two files of one library if desired.

```php
namespace Math;

function helper(int $x): int { return $x + 1; }
export function plusone(int $x): int { return helper($x); }
```

Only `Math\plusone` is published. A different module cannot call `Math\helper` even if it declares the same namespace. The unchanged historical probe above intentionally lacks the new modifier.

## One proposed goal with four acceptance stages

Start by updating [namespace visibility](../../namespaces_v0_2.md), [frontend rules](../../compiler_frontends.md) and the module and ABI contracts. Record the compatibility change and check existing source dependencies before enabling it. Preserve existing application startup, generated runtime selection and R1 privileges. Reuse ordinary symbol publication, preparation, call lowering and object builds.

### R2.1 — Source library and visibility

Add a library product without main or automatic self-dependency. Reject executable module initialization and module state for this profile. Start with individual exported free functions, fixed by-value int inputs and int results. Use the existing frontend declaration paths with one common export fact. Document supported spellings per flavor and diagnose unsupported ones. Never silently ignore a modifier.

Test cross-file private calls, import aliases, qualified names, two modules with identical private names, duplicate visible names, indirect dependencies, removed exports and inaccessible signature types. Repeat with the R1 leaf. Authorize native bindings only in the owning SDK units. A source consumer must pass before archive work starts.

### R2.2 — Provider output

Publish a static archive, versioned generated interface and relocatable dependency manifest as one matched generation. Exclude main and startup objects. Use stable module-qualified external identities and verified signatures. Apply C linkage only where compatible. Keep private helpers distinct across archives. Verify exported roots with no local caller, inspect native symbols and check that private names and raw SDK imports are absent from the interface.

**Checkpoint before R2.3.** Freeze one provider per backend. Verify both publish the same public semantic contract and compatible physical calls. If the signatures disagree, resolve the difference at the provider boundary before building the importer.

### R2.3 — Source-free consumption

Relocate the package and start a fresh consumer process without provider sources, build cache or private qualification metadata. Reconstruct canonical declarations without bodies. Test C++ and LLVM consumers against both archives, plus source controls. Require result 42 for plusone(41), exact R1 leaf output, the same visibility diagnostics, one startup and one provider implementation. No synthesized source stubs, source fallback or native access inherited by the consumer. Resolve transitive link dependencies even when their declarations are hidden.

### R2.4 — Incremental correctness and measurements

Compare clean and warm builds, body-only changes, export additions and removals, signature edits, dependency reordering, stale or mismatched artifacts, failed publication and recovery. Verify object reuse, relink decisions and fresh output equivalence. Run grouped permanent tests, sanitizer checks and the default suite on dev002. Report build and relink times, executable and archive sizes, hot call cost, implementation and adapter counts, residual dependencies and baseline failures.

Use the R1 leaf for a bounded byte operation inside the library. It passes a literal to write and exports only a scalar signature. This does not prove a borrowed string crosses a module boundary. If the existing contracts prove a safe read-only byte projection, measure it separately. Otherwise document the missing lifetime or ABI guarantee and defer it. Never reinterpret a by-value string as a borrow to pass a test.

## Scope and escalation

The four stages share one acceptance matrix. No intermediate user approval is needed for routine implementation. The first profile exercises nonthrowing scalar examples. Check failure behavior before publishing a function and reject unsupported boundaries. Discuss any new exception protocol, implicit ownership conversion, automatic re-export or change to existing application permissions beyond the agreed visibility rules. Keep public managed layouts, callbacks, module initialization and dynamic libraries for later. Generic binary exports belong to R3.

Implementation and measurements are recorded in [R2 results](r2_results.md).
