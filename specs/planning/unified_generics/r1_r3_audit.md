# R1–R3 — Native declarations and compiled library interfaces

Doc Status: planning

Baseline `caa366769`, branch `codex/unified-generics`. Discussion only. This extends the [bootstrap audit](boot_runtime_audit.md) and [runtime roadmap](runtime_roadmap.md). No change to source contracts or defaults. The initial string proposal defers inline storage. The existing runtime stays in service during qualification.

## Decision to make

Reuse ordinary preparation, call lowering, lifetime handling and native link collection. Distinguish the published source contract, the physical call convention and the object or library that provides the symbol. One public method can borrow one source operand and pass two machine arguments. A shared implementation can require fewer descriptors than its declaration has parameters. Neither case should change source arity.

Keep native declarations in trusted SDK metadata under runtime_next. Do not expose native symbols, raw addresses or role names to application name lookup, even through imports, qualified names, aliases, reflection, callbacks or generic forwarding. A public method can have a checked declarative mapping to a native symbol, an authored body, or an explicitly supplied custom implementation. Package selection is separate from permission to author bindings. Never let an application manifest assert SDK privileges. Coexist with the current publication using internal names and rejecting duplicate public names and roles. Only one provider binds a given canonical language identity in a build.

## Local object experiment

These are focused Linux x86-64 WSL probes, not benchmarks. PHP 8.5.7, XDEBUG_MODE=off, SCPP_GENERIC_VISIBILITY=shared to retain out-of-line calls. Used compiler/tools/lowered_ir.php in cpp, llvm and dump modes with a two-unit manifest like [the existing fixture](../../../compiler/tests/compiler_capabilities/unified_composition/module.json). Generated objects used Clang -O2, C++23, libc++, function and data sections and linker section GC. The two provider declarations were in ops.phs.

```php
function plusone(int $x):int { return $x+1; }
function pick<A,B>(A $a,B $b):B { $q B=$b; return $q; }
```

Compile ops once per backend with a caller returning pick<bool,int>(true,41). Freeze those two objects. Prepare each other application with the same provider source available, then discard its newly emitted provider and link the caller against each frozen object. C++ consumers used the existing runtime archive. LLVM consumers additionally used the current entry.cpp and cleanup.cpp support objects. No wrappers, symbol rewriting or edits to generated code. The experiment isolates the binary boundary. It does not demonstrate source-free preparation, unmodified SDK installation, arbitrary calling convention compatibility or independence from the current runtime.

| Caller case | C++ → C++ | C++ → LLVM | LLVM → C++ | LLVM → LLVM |
|---|---|---|---|---|
| plusone(41) | exit 42 | unresolved | unresolved | exit 42 |
| pick<bool,int> | exit 41 | exit 41 | exit 41 | exit 41 |
| pick<int,string> | abc | abc | abc | abc |
| pick<int,Hotel> with a string field | hotel | hotel | hotel | hotel |

Arrows run from consumer to provider. The record test assigns "hotel", copies through the generic, replaces the original name with "new", and prints the copy. String and record cases exited zero. All three sharing cases emitted byte-identical provider source within each backend. The integer-built object knew nothing about Hotel. Each provided one scpp_g_pick implementation with four physical arguments (only B needs a descriptor, followed by two input addresses and the output address). The ordinary C++ name was _ZN11scpp_scalar10fn_plusoneEl and LLVM requested fn_plusone. The inverse also failed. Stable linkage for exported functions is needed even for an integer.

A caller returning zero emitted plusone and no pick body. A record with just an integer also selected sharing in the dump. A second Hotel with both int id and string name produced a concrete hashed function in both emitters, not a call to scpp_g_pick. This is a physical eligibility failure for sharing, not rejection of the source type. The [provider qualification](../../../compiler/04_analyze/prepare/generics.php#L366) admits a single string field or one to three scalar fields on this route. The [private frame](../../../compiler/04_analyze/prepare/shared_generics.php#L24) also assumes 24-byte slots and a 2048-byte budget. Removing a predicate alone would be unsound. Keep the two-field case as a release test for future record support.

## R1 — Trusted C ABI metadata

- Reuse [compiler plans](../../../tools/api_generator/php/compiler_plans.php#L48), [layout probes](../../../tools/layout_probe/probe.cpp#L30), [runtime signatures](../../../compiler/types/runtime.php#L29), module checks, reference masks, prepared conversions, receiver selection, scoped cleanup and ordered argument evaluation. Existing role names cover specific language types, not allocator services.
- [Module availability](../../../compiler/04_analyze/prepare/prepare.php#L4158) is insufficient to restrict raw imports. Separate the internal native symbol table from ordinary published callables. Validate exact allowed consumers at publication. Start with one paired allocator provider with logical size, alignment, zero, failure and release rules. A role selects one qualified implementation statically. Plain malloc cannot service every alignment.
- Existing [runtime lowering](../../../compiler/05_backend/lowering/runtime_calls.php#L30) can freeze C++ lambda recipes. [LLVM runtime call emission](../../../compiler/05_backend/emit_llvm/function.php#L560) registers a generated adapter, assumes string storage and uses ptr or i64 operands. Reusing that path unchanged would still emit C++ for direct C calls. Carry exact physical result and argument types, attributes, linkage and unwind effects to ordinary call emission. Keep C++ adapters for declared custom operations. Do not infer native semantics from pointer spelling.
- Start with C scalars and pointers, target-qualified widths and extensions, opaque handles and borrowed bytes. Evaluate a projected receiver or argument once, retain until the call completes and check narrowing. Distinguish pointer plus length, terminated text, retained memory and initialized output. Defer unsupported forms with a publication diagnostic. Keep aggregate by-value calls, variadics and bitfields outside the first proof.
- [Native field reads](../../../compiler/05_backend/lowering/native_fields.php#L25) currently use an adapter. Probe full size, alignment, selected field types, offsets and constants. Use the actual C declaration for C++ and verified physical offsets for LLVM. Partial declarations never imply zero initialization, copyability or safe writes. Treat persistent MYSQL_BIND buffers separately from call-scoped SQL bytes.
- Verify denied direct and indirect user access, positive wrapper calls, version and layout mismatches, allocator pairing, embedded zero bytes, failure and lifetime. Inspect actual undefined symbols and generated adapter counts. An application entry currently depends on native support even when the algorithm is independent. Measure leaf and full executable dependencies separately.

## R2 — Compiled authored library

- Reuse [callable signatures](../../../compiler/03_parse/structures/functions.php#L7), ordinary symbol identity, declaration checks, prepared argument facts, lifetime contracts, [native inputs](../../../compiler/05_backend/cpp_bundle_assembly.php#L12), [C++ linking](../../../compiler/host/native_build.php#L89) and [LLVM linking](../../../compiler/host/llvm_build.php#L48). An archive on a link line does not publish declarations.
- [Manifest loading](../../../compiler/01_prepare_inputs/manifest.php#L75) automatically activates runtime and requires an entry. [Lowering publication](../../../compiler/05_backend/lowering/publication.php#L103) reads prepared files and an entry. Add a library output kind with explicit dependencies, exported declaration roots, no main and no automatic self-dependency. Initially exclude module-level executable initialization unless ordered initialization and retirement are defined.
- Generate interfaces from prepared declarations with stable package-qualified identities, overloads, aliases, visibility, defaults, effects, ownership, reference origin, layouts, lifecycle and call ABI. Reconstruct ordinary canonical symbols and watches without AST bodies or serialized object addresses. Keep private implementations private. Verify symbol uniqueness across modules with identical source names.
- Use explicit linkage on exported definitions where the physical signature agrees. Keep internal symbols unchanged. Use explicit destinations for nontrivial returns and qualify each ABI before claiming interoperability. Add a bridge only when physical conventions actually differ. Preserve failure paths through both emitters.
- Publish a relocatable matched SDK with interfaces, target facts, C++ declaration headers, archives, native link dependencies and backend support. Remove installed checks for [support sources](../../../compiler/05_backend/emit_llvm/bundle.php#L131) and [private filesystem headers](../../../compiler/host/native_build.php#L19) in favor of package evidence. Reject incompatible SDKs before use. Binary-only edits relink, physical changes invalidate dependent objects, semantic changes invalidate dependent preparation, and imported optimization bodies invalidate consumers. Test removal, failure and recovery against clean builds.

## R3 — Shared exports

- Preserve the [generic contract](../../metaprogramming_contract.md#shared-generic-implementations), descriptor projections, forwarding, copy/drop callbacks, checked width and result storage. [Current demand](../../../compiler/04_analyze/prepare/shared_generics.php#L209) walks authored declarations and summaries. [Caller visibility](../../../compiler/04_analyze/prepare/shared_generics.php#L286) is optional. [C++ emission](../../../compiler/05_backend/emit_cpp/generics.php#L197) already uses C linkage for shared functions.
- Root the shared implementation from the exported declaration even without local callers. Freeze and version the actual projected requirements per method, including transitive callees, receiver and method binders, operand permutation, callback convention, scratch bounds and lifetime. Keep descriptor operations valid after escape. Consumer preparation checks semantic constraints and physical supply independently. Optional inlining must never be needed for correctness.
- An exported operation advertised as available for every Element must support every admitted physical shape or fail publication with a reason. Do not pretend a consumer can instantiate from an archive alone. Declare source-backed instantiation separately where required, keep any specialization cache in the consumer project and defer its general implementation until justified. Distinguish mandatory instantiation from optional optimization. Never silently narrow existing source permissions.
- Repeat the frozen-object matrix with the provider sources absent from the outset. Add mixed managed records, wide and aligned records, generic record methods, two and three permuted descriptors, retained ownership, errors, nested vectors and hashes as physical layouts become available. Count owners, adapters, specializations, recompiled units and descriptor providers separately. A type-specific descriptor is not another implementation of the algorithm.

## Recommended sequence for review

1. Agree on the shared physical call facts, native authorization and initial supported shapes. Use direct scalar calls, a safe byte wrapper and one ordinary exported scalar as the first cross-backend proof. Test with the existing runtime still selected.
2. Prove a relocated, source-free ordinary library and a no-local-caller shared export before expanding the native catalog. Test four caller/provider pairings. Verify only the consumer knows the actual record.
3. Close physical descriptor gaps for the promised generic surface. Measure correctness, ABI compatibility, incremental equivalence, compile and execution costs before adopting this boundary for the authored runtime. Keep full library migration, embedded LLVM and a general instantiation cache out of this audit.
