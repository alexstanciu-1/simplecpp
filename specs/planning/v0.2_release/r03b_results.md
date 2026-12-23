# R03B · Sharing collection algorithms

Doc Status: planning

Compare [R03](r03_results.md) at `878ca2616` with the integrated compiler at `1d75bb172`. The [replay commands](../../../compiler/tests/compiler_capabilities/release/README.md) use the installed SDK on dev002. The source contracts, package ABI, provider selection and public constraints are unchanged. Generated probes and build products stay outside Git.

## R03B.1–2 · Classify and qualify

The original 2,705 concrete body occurrences comprised 1,723 missing summaries, 949 forwarding cases and 33 whole-value storage cases. The matrix now records the enclosing context separately from whether the owner had a summary and whether it had call edges. An edge alone cannot identify the failing graph predicate.

Checkpoint one admitted all 33 bounded whole-value cases using existing composed record storage. A saved value and its staged replacement must fit simultaneously. The independent physical fixture still specializes one exchange of an oversized Block containing an inline managed buffer. Its two live copies exceed the shared activation budget. This case is outside the 4,518-case matrix.

## R03B.3 · Carry method requirements

Checkpoint two had 2,942 exclusively shared positive cases, 1,544 with local bodies, 4,009 shared body occurrences and 1,731 concrete occurrences. All 336 focused backend executions passed. A projected method can operate on internal buffers without forcing the caller to use a direct buffer calling convention. The prepared read selects the method. The ordinary graph propagates its providers.

## R03B.4–5 · Writes, fields and iteration

Writable collection parameters and nested receiver fields brought concrete occurrences to 702. The existing receiver owns the buffers. Independent places can be forwarded to borrowed operations. A by-value call that needs a whole collection snapshot cannot substitute those addresses for ownership.

Checkpoint three used the ordinary bounded loop with prepared size, key and value calls. Owned iteration registers descriptor cleanup. Borrowed iteration checks the live prefix before taking the slot address. Removal may discard a fixed scalar result. Both the intermediate and final traversal runs passed 1,144 grouped backend executions each.

## R03B.6 · Integrated comparison

All 4,518 suite and case identifiers match. All 2,267 previously shared cases stayed shared, 2,217 changed from local to shared, two stayed local and 32 remained expected rejections. Neither of the two remaining local cases failed execution.

| Measurement | R03 | R03B |
|---|---:|---:|
| Exclusively shared cases | 2,267 | 4,484 |
| Cases with a concrete local body | 2,219 | 2 |
| Shared body occurrences across isolated positive probes | 3,039 | 5,738 |
| Concrete body occurrences across isolated positive probes | 2,705 | 2 |
| Shared definitions in the separate multi-type application per backend | 1 | 10 |
| Concrete definitions in that application per backend | 21 | 1 |
| LLVM physical copy definitions across 572 programs | 2,145 | 2,201 |
| LLVM physical drop definitions across 572 programs | 2,111 | 2,157 |
| Distinct copy and drop symbol spellings | 39 | 39 |

The matrix compiles independent probes. The same algorithm can count repeatedly. Sharing removes 2,703 concrete occurrences but the total body count drops by only four. The [grouped application](../../../compiler/tests/compiler_capabilities/release/sharing.phs) measures reuse within one build across concrete types. The additional 102 physical definitions comprise 46 narrow copy/drop pairs and ten required-value copies. No new hook spelling appeared. Definition counts alone establish neither execution speed nor binary size.

### Remaining specialization decisions

- `basic/nested/read` reads through a temporary inner vector. A projection must keep that temporary alive across the second read and unwind both operations safely. The separate grouped application exercises the same limit through a vector of maps of vectors.
- `basic/vector/project` owns a fresh local collection, appends in a loop and returns it. Sharing needs inactive construction, rollback and final transfer for a complete collection. A borrowed set of field addresses does not supply these guarantees.
- The [oversized exchange](../../../compiler/tests/compiler_capabilities/release/physical_replace.phs) remains a deliberate storage guard. Keep its regression independent of those two ownership cases.

The SDK hashes match R03 for both profiles. The installed application matrix checks 572 programs on each backend, exact positive projection inventories, diagnostics and the absence of application C++ objects, bindings and generated adapters on the default LLVM path. The native reference keeps its separate table and entry expectations.

### Verification on dev002

PHP 8.5.12 and Clang 18.1.3, both default suites with `ctest --preset default -j24`. Core passed 986/986 in 93.64 s. All modules passed 1,056/1,056 in 118.01 s. These times measure suite wall time. The native reference matrix overlapped part of the core run. No runtime speed claim follows from these measurements.

- The collections archive still defines 23 exported shared methods and three local shared helpers. The reference publication probe reported 4,410 shared, 76 unpublished and 32 expected rejections. Its 48 suites check preparation and emission. Installed builds additionally execute the grouped programs.
- The Element matrix retained 700 admitted, 110 missing publications and 20 restrictions for core. With all modules it retained 810 admitted and 20 restrictions. The horizontal replay passed on each backend, including 106 generated state and alias checks and 18 negative diagnostics. The cross-flavor program and 148 offline projects passed, the latter across both providers and both backends.
- All 260 retained versus clean composition edits passed. The installed arity replay checked record changes, seven errors, recovery and no-op reuse. An additional two-file replay of the sharing fixture changed a projected read to a helper call, edited a loop, removed a helper and restored it. Successful retained LLVM output matched clean IR byte for byte and fresh builds ran on both targets. The final no-op neither compiled nor linked.
- Sanitizers covered 28 Element runs, ten physical clients and both builds of the multi-type application. IR used ASan and C++ used ASan/UBSan. SDK archives were prebuilt. The intentional checked exception required the existing trace-qualified host libc++abi mismatch retry on both targets. Neither grouped application needed it.

### Compiler excerpts and accounting

[Projected method calls](../../../compiler/04_analyze/prepare/shared_generics.php) distinguish the callee's own field convention from a direct collection input.

```php
if (!$child->record && !$edge->same_receiver && $edge->collection !== ($child->collection !== null)) return null;
```

[Preparation](../../../compiler/04_analyze/prepare/element_contract.php) records the address requirements of a borrowed iteration. [Lowering](../../../compiler/05_backend/lowering/elements.php) shares its checked address operation with initialized reads.

```php
if ($s->mode !== iteration_delivery::owned) {
    return $this->record->require_buffer($type, $this->binders) && $this->record->require_slot($type, $this->binders);
}
```

The [physical storage check](../../../compiler/types/physical_storage.php) charges worst-case alignment for each simultaneous temporary.

```php
return $layout && $layout[0] + $layout[1] - 1 <= intdiv(Generic_Capabilities::FRAME_BYTES, $count);
```

Line accounting pairs additions and deletions within zero-context hunks against `878ca2616`. Markdown is documentation. Generated sources and unrelated working tree edits are excluded.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 87 | 13 | 4 |
| Tests | 215 | 11 | 0 |
| Documentation | 90 | 3 | 0 |

The physical-storage and independent coverage agents worked in sibling worktrees. I reviewed and integrated their commits before completing projection and traversal work. The independent fixture measures the distinction between shared SDK calls and a shared caller. Parallel work overlapped fixture development and qualification. There was no serial timing control to quantify speedup.
