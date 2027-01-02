# C02 · Common call resolution

Doc Status: planning

Continue [C01](v02_generic_convention_migration.md) from `096909f48`
on `codex/compiler-stage-skeleton`. Target v0.2 PHS, Runtime 2 and LLVM 2.
Keep the native port separate. Each increment extracts the existing behavior,
transfers the decision to its owner and passes its checks before commit.

## Contracts

Keep source occurrences and argument packs on the existing invocation.
Preparation resolves targets, source slots, conversions, default obligations,
reference validity, effects and watches. Source order controls evaluation even
when physical positions differ or disappear. Lowering settles representations,
providers, addresses, owner snapshots, transfer, cleanup and results with the
existing signature and instruction structures. LLVM encodes those choices
and checks consistency. Preserve explicit specialization and the C01 join.
No second syntax traversal, per-call parallel AST or uniform boxing.

## Increments

Paths under compiler use P for 04_analyze/prepare, L for 05_backend/lowering
and E for 05_backend/emit_llvm_2. The semantic agent owns P, the physical
agent owns L delivery and the emission agent owns the lowered instruction
boundary and E. Integration owns tests, inventories, reviews and commits.

| Step | Files and transfer | Verification before commit |
|---|---|---|
| C02.1 | tests/generic_operations/shared_call_resolution.py and CMakeLists.txt. Freeze the decision inventory and observable order. | Three modes, real definitions, diagnostics, opt verification, signature and module equality. |
| C02.2 | P/functions.php, calls.php, generics.php and closures.php. Share semantic parameter queries with constructors and callable views. | Fixed and symbolic parameters, modes, defaults, labels and invalid calls. |
| C02.3 | P/calls.php, arguments.php, prepare.php and existing invocation structures. Bind once using the prepared permutation. | Written order, omitted slots, reference aliases, conversion effects, retained calls. |
| C02.4 | P/runtime_calls.php and common argument checks. Review types/runtime.php and collection adapters. | Published and authored signatures, hybrid collections, module and provider restrictions. |
| C02.5 | L/call_requirements.php, signatures.php, calls.php and call binding. Consume mapped inputs across ordinary and shared paths. | Reordering, forwarding, omitted places, multiple binders and callback delivery. |
| C02.6 | L/arguments.php, calls.php, input_requirements.php and cleanup.php. Consolidate staging and owner delivery. | Repeated sources, later failures, rollback, mutation isolation, destructor traces and Valgrind. |
| C02.7 | L/scalar_ir.php and scratch planning, E/calls.php, descriptors.php and signatures.php. Bind physical choices before LLVM encoding. | Callback descriptors, staged rollback, indirect targets, verified ABI and IR. |
| C02.8 | Stage guides, inventories and dependency policies. Review the six pending actions and document remaining limits. | Supported SDK defaults, compiler checks, shared and storage matrices and measurements on dev002. |

Through C02.7 use focused local checks only. Compare the 60 signature
observations, 12 Unit LLVM modules and retained graph edits throughout.

## Baseline decision inventory

* P/functions.php resolves authored signatures. P/calls.php resolves targets
  and binds arguments. Named_Arguments owns written-to-formal positions.
  Runtime adapters repeat some checks and add provider constraints.
* L/call_requirements.php derives projected edges. L/calls.php combines
  dispatch, physical ordering, conversion and delivery. L/arguments.php
  already owns ordinary staging. Preserve that existing work.
* E/calls.php consults scratch metadata and derives a rollback. E/descriptors.php
  binds callback inputs. E/signatures.php encodes the result ABI.

## Evidence

### C02.1 Freeze call resolution and delivery controls

All 12 comparisons passed. Written order produced M4M2B234 with an omitted middle parameter. The vector snapshot preserved the original value and the callback ran exactly once. Invalid labels stopped in preparation in all modes. Successful programs verified with opt and matched the expected definition counts. The 60 signature observations, 12 module hashes, graph edits, visit counts and strict inventories passed.

### C02.2 Publish common semantic argument queries

Declared functions, lambdas, typed callbacks and data constructors now publish input type, passing mode, accepted arity and variadic position. Named defaults stay with their declaration. A generic binding supplies substituted types. The invocation distinguishes written arguments from appended defaults in either direction. The standard gate and named omission probe passed with fewer type and expression dependencies.

### C02.3 Bind written arguments and references through one permutation

Moved value, reference and pack binding into Preparation_Arguments. Inference, projection edges, reference origins and default-effect checks consume the same forward and reverse mapping without treating an omitted slot as a written operand. The baseline, retained call edits and inferred out-of-order input checks passed.

### C02.4 Share published and authored argument preparation

Fixed published signatures and source declarations now supply input type and accepted arity. Contextual preparation shares callback and expression-use rules. Provider-specific overloads, retained slots and synthetic receivers keep their own checks. Named str_repeat and its missing-argument diagnostic passed in all three modes. Focused constructor, lambda, source variadic and typed callback checks passed. Variadic typed callbacks remain restricted at type resolution as on the baseline.

### C02.5 Reuse prepared formal slots and mapped physical views

Sixteen lowering files now consume shared slot or parameter queries. The definition and forwarded signature use the same validated view count. Constructor default tails and whole-field lists still use the full permutation. Named methods, inferred inputs, a shared relay and all baseline checks passed. Extended the inventory phase grammar to admit the eight C02 steps.

### C02.6 Separate ordered capture, owner guards and physical delivery

The original argument loop now delegates layout-specific delivery, staging and default ordering. Ordinary and projected captures share staging and nullable delivery. Element snapshots use one guard registration helper. Four verified executables passed Valgrind with all leak kinds checked. Observed row alias 4|D46|6D6, later failure M1Xstop|4D4, callee exception BD6stop|4D4 and repeated vector 32|2. The checked conversion fault retired the original exactly once. The baseline gate passed.

### C02.7 Bind indirect targets, callback adapters and staged rollback in lowering

Lowering reserves staged storage before construction and arms cleanup after success. LLVM checks the final frame and encodes the bound target. The string relay passed all three modes. Its first failure edge released the reserved output once, while the direct return left caller output untouched. Valgrind passed. Seventeen callable edits matched fresh builds and 12 distinct modules verified. Invalid physical instructions fail before rendering. The baseline gate passed.

### C02.8 Audit and qualification

The inventory now records 150 verified actions and 18 pending. The six
completed actions are function_signature, preparation call, bind_arguments,
runtime_call, call_requirements and emission call. The original C01
signature and module evidence stayed identical at every increment.
The stage check covered 3,500 declarations and methods. Both dependency
scans passed across 517 PHP units and templates, with 256 static decisions,
174 route reasons and 1,797 live contract sites accounted for.

#### Boundary review

The semantic call is a view of existing occurrences. The small interfaces
in [abstract.php](../../compiler/03_parse/structures/abstract.php) let a
declaration supply source modes and defaults while its generic binding
supplies substituted types. Function and lambda declaration checks use
the same default query as callers. Preparation preserves written operand
order, including the argument that supplied inference.

```php
$slot = $call->formal_slot($index);
if ($variadic !== null && $slot >= $variadic) $slot = $variadic;
$type = $inputs->parameter_type($slot);
```

[Lowering](../../compiler/05_backend/lowering/arguments.php) keeps source
positions, physical places and extra service operands separate. The main
argument loop shrank from about 470 lines to 178. Eleven sites share the
element guard helper. Staged scratch must already be reserved when the
call instruction is built.

```php
$step = new scalar_instruction($op, $result, $arguments, $callee, $indirect, $drop,
	($op === scalar_opcode::call) && isset($this->staged_storage[$result]));
```

[LLVM calls](../../compiler/05_backend/emit_llvm_2/calls.php) consume
`load_target` and `staged_result`. They still encode adapter addresses,
result extraction, the failure branch and final scratch agreement.

Provider restrictions remain explicit. Runtime overload selection can
inspect a synthetic receiver and retained slot contracts before common
argument preparation. Typed callbacks require positional arguments.
Shared indirect calls require a qualified adapter. Narrow references
cannot bind to wider storage. The existing diagnostic for typed variadic
callbacks was reproduced with an integer tail on the starting SDK. This
pass does not expand that language surface.

#### Verification

The local gate passed at every increment. Eleven extra focused probes
checked arity diagnostics, variadic input, named lambda calls, published
string calls, class construction and data fields omitted before required
fields. Prepared access, physical ABI, provider resolution and physical
qualification passed. Five Valgrind checks covered the traces above.
The final local and dev002 staging manifests matched for 4,873 files
before guide and evidence updates. On dev002 all 153 Runtime 2 SDK
defaults passed in 16.19 seconds and 16 supplementary checks passed in
1.60 seconds at 24 jobs. This selection excludes retired backends and
unrelated targets.

All 53 on-demand shared and storage tests passed in 221.92 seconds.
The new matrix covers seven cases in three modes. All 16 slow defaults
passed in isolation. Seven remained above three seconds as in C01.
Generic policy took 3.71 seconds, projection effects 6.48, methods 6.24,
ensure 3.89, generics 3.53, loop 4.86 and roots 4.10. No thresholds changed.

Five preparation probes reported medians of 0.636–0.657 ms and a process
peak of 21,724,888 bytes. The C01 range was 0.643–0.661 ms and 21,709,072
bytes. These small fresh relay measurements do not establish an overall
performance change.

#### Changes since 096909f48

Paired lines within zero-context hunks count as changes. Compiler tooling
includes the two policy files. Documentation includes inventory locations.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and tooling | 1,269 | 232 | 709 |
| Tests and registration | 54 | 3 | 0 |
| Documentation and inventories | 210 | 369 | 0 |
