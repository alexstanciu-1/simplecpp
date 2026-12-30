# R03 generic and language composition

Doc Status: planning

Baseline and rollback point `c360f4e1b`. The [scope table](support_v02.tsv) was introduced at `111622753` before compiler changes. This report covers integrated implementation `4ea7daab2` on dev002, PHP 8.5.12 and Clang 18.1.3. See the [replay commands](../../../compiler/tests/compiler_capabilities/release/README.md). All generated applications stayed outside Git.

## R03.1–2 · First checkpoint

Each scope row identifies the contract, flavor, profile, targets, required capability and expected disposition. The witness column points to a family of independently asserted examples. The table defines the preview scope. A passing example alone cannot establish closure over arbitrary programs. The only approved language expansion was ordered authored data struct parameters beyond two. Scope remains reviewable until Beta.

We compared the same 4,518 IDs from 48 suites through the installed all-module SDK. Both application emitters participated. Every count below represents a source case once.

| R02 installed outcome | Cases | R03 installed outcome |
|---|---:|---|
| Fully shared | 2,264 | Fully shared |
| Local specialization | 2,163 | Same local specialization classification |
| Reference storage conversion failed during lowering | 56 | Runs with local specialization |
| Three-parameter record rejected | 3 | Fully shared |
| Expected source rejection | 32 | Same expected diagnostic |

Running the checkout publication probe alone gives a materially different answer. It reports 4,410 shared, 76 unpublished and 32 restricted. Of those 4,410, the installed provider executes 2,143 using some local specialization. All 76 formerly unpublished cases run in the wide SDK. The legacy probe checks emission, not execution.

## R03.3–5 · Second checkpoint

- G01–G02. [Record parsing](../../../compiler/03_parse/structs.php) checks binder identity. [Resolution](../../../compiler/types/resolution.php) walks all argument sites in declaration order. Built-in family arities remain unchanged. The retained graph exposes the selected binding after a declaration disappears and returns. Records of arity 3, 4 and 6, an additional method binder, repeated arguments and permutations produced six shared LLVM definitions and zero concrete record bodies in the arity fixture. Seven invalid revisions checked deletion, duplicate, missing, extra and bare arguments, late constraint failure and nominal identity.
- G03–G04. Narrow enum references previously used a normalized local word against a narrower field. [Addressable storage](../../../compiler/05_backend/lowering/declarations.php) now uses the enum storage width for both. Ordinary calculation words remain normalized. All 4,486 admitted cases executed in 572 grouped programs per backend. All 32 negative cases stopped in preparation.
- G05 and E06. Five generic exports were compiled to an LLVM library, then its sources were removed. Both backends linked the published symbols. Four clients check alias independence, checked failure, rollback, final release, nested optional records, repeated arguments and forwarding through a vector of maps of vectors. A 2,048-byte inline owner and a record containing two such owners plus text survived repeated generic copies. No concrete generic implementations appeared in those LLVM clients. This does not lift the individual inline owner budget.
- E01–E05. Each profile exercised 83 family entries across two overlapping sets and ten operations, including read-only traversal, destination reuse and writable traversal. The probes check both emitters. Execution is sampled separately through the grouped Element clients.

| Element profile | Emitted | Missing publication | Restricted | Unexpected |
|---|---:|---:|---:|---:|
| Core | 700 | 110 | 20 | 0 |
| Wide with numeric and JSON imports | 810 | 0 | 20 | 0 |

The 110 exclusions are eleven spellings across ten operations. They include six integer widths, three nullable forms and two JSON types. Both sets intentionally include the same noncopyable unique owner. Its 20 denials exercise the Element requirement. Oversized owners retain independent preparation diagnostics.

## R03.6–7 · Third checkpoint

On the installed SDK, the initial C++ reference ran all 29 applications. Default LLVM ran 24. The five gaps affected owned strings, numeric payloads, nullable results, generalized results and value storage. The [producer](../../../runtime_next/string/independent.php) now publishes the additional fixed conversion, comparison, truth and arithmetic operations. [Carrier lowering](../../../compiler/05_backend/lowering/carriers.php) snapshots operands in order, compares the active alternatives and extracts native payloads on the payload edge. Integral exponents use the common normalized word. The default continues to reject unavailable services.

H01–H04 passed per backend with 29 base observations, 107 extra execution traces, 106 generated write and alias states over nine destinations, one additional peer comparison program and 18 expected diagnostics. H05–H07 cover one mixed-source application using declarations from C++, JavaScript and Python flavors with a PHP-flavor caller. This does not establish generic syntax parity. P01 passed 148 projects across the standard and reference providers and both emitters, 592 observations. These offline checks do not qualify live external services.

### Sharing inventory

| Unit of measurement | Count |
|---|---:|
| Isolated cases with exclusively shared algorithms | 2,267 |
| Isolated cases containing local specializations | 2,219 |
| Shared body occurrences across isolated positive probes | 3,039 |
| Concrete local body occurrences across those probes | 2,705 |
| SDK collection methods and additional shared helpers | 23 + 3 |
| LLVM physical copy and drop definitions across 572 groups | 2,145 + 2,111 |
| Distinct copy and drop symbol spellings | 39 |
| Application C++ objects or generated adapter bindings in the default grouped builds | 0 |

The counts use different denominators. A shared SDK operation can be called from a concrete user function. Local bodies fall into three observed contexts, 2,518 with an authored collection parameter, 140 with a collection field on the receiver and 47 with a collection as a type argument. The route fingerprint guards the exact case inventory. These labels identify where the fallback appears. They do not prove which internal planner predicate failed for each body.

[Receiver qualification](../../../compiler/04_analyze/prepare/element_contract.php) and [call binding](../../../compiler/04_analyze/prepare/generics.php) still recognize native dense and table layouts. Installed collection records carry semantic roles but those roles alone cannot supply every abstract operation to the enclosing function. Review forwarding the published method requirements before promising complete sharing. Local specialization remains visible even when the SDK algorithms are shared. G06 source-dependent exports stay deferred. P02 forced specialization remains experimental.

## R03.8 · Integrated qualification

- Core SDK `de415304614dd3c29f1a331f5d4913b441e436a324ef9c32ddb5ec7abf1702d8`.
- All-module SDK `21fdf80359d3399df2c726cca9f7f809b0fe36a9072719368ac7cf42c0d9fc44`.
- Both default suites passed with `ctest --preset default -j24`. Core passed 986/986 in 109.15 s. All modules passed 1,056/1,056 in 125.53 s. These are test wall times, not compiler performance measurements.
- 260 retained versus clean composition edits across both backends. The separate installed arity test compares retained LLVM bytes with clean LLVM output through successful edits and recovery. No-op replay neither compiled nor linked.
- 28 instrumented Element executions including the failure checks. Eight additional instrumented physical clients exercised the application and library, with ASan on IR and ASan/UBSan on C++ sources. The physical clients used ordinary SDK archives. The checked exception on both targets needed the existing trace-qualified libc++abi allocator mismatch retry. No global suppression was used.
- R04 should improve missing-module guidance for `json_document` and `json_pull_reader`. They report unknown parameter types in core. R05 and R08 still need clean-host discovery and packaging. This run does not requalify every historical scalar combination, deployment environment or performance budget.

### Implementation accounting

Against R02 through `4ea7daab2`, pair removed and added lines within each zero-context diff hunk and count unmatched lines separately. Exclude this report and later documentation edits.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 68 | 39 | 21 |
| SDK producer | 34 | 21 | 0 |
| Tests | 733 | 19 | 2 |
| Contracts and initial support table | 22 | 2 | 0 |

The arity and storage changes use the existing owners.

```php
return self::constraints($c, array_keys($parameters));
```

```php
if ($type instanceof enum_type_definition) return self::integer_layout_kind($type->storage());
```

Three independent worktrees covered arity, physical qualification and horizontal coverage. The coordinator owned scope, installed baseline, enum storage, route checks, review and integrated verification. Parallel work exposed the five publication gaps during the generic replay. There was no serial control run for a speedup estimate.
