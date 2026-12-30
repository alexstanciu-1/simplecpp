# R03C · Owned collection temporaries and fresh results

Doc Status: planning

Compare [R03B](r03b_results.md) at `fc885e5ea` with `bfde0c70e`. The two remaining cases already executed. R03C changes how the compiler shares their implementations. Language permissions, SDK exports, native ABI and the shared activation budget stay fixed. See the [replay commands](../../../compiler/tests/compiler_capabilities/release/README.md).

## C1–C2 · Identify owners and bind physical requirements

The installed matrix retained all 4,518 suite and case identifiers. Only `basic/nested/read` and `basic/vector/project` changed route. The new [owner application](../../../compiler/tests/compiler_capabilities/release/owned.phs) also exercises map and vector compositions in both orders, three nested vectors, a record method and forwarding across functions.

The ordinary call graph carries child descriptors by argument or receiver field and declaration-order path. A separate result position describes the whole collection. Only requested projections enter the private signature. Checkpoint one shared grow and relay, leaving eleven concrete definitions in the then-current fixture on each backend.

## C3 · Keep the temporary alive

A nested read acquires one complete temporary with ordinary cleanup. Its fields can be borrowed until that scope ends. The physical record walker supplies offsets for standard collections composed entirely of compact headers. The path does not infer a layout from the names of the source types. Checkpoint two had eight shared and five concrete definitions per backend.

## C4–C5 · Construct and deliver a fresh owner

The private initialization operation constructs an empty owner or transfers a live owner into inactive storage. Transfer leaves an empty source for ordinary cleanup. A throwing builder cannot commit a partial value to an existing destination. The caller still stages replacement if the input aliases that destination. No public binary export needs a new parameter.

Checkpoint three shared every admitted installed case. Both grouped fixtures emitted eleven shared definitions each on each backend. The final owner fixture adds managed record and additional type instantiations relative to the earlier checkpoints. For the before and after counts below, R03B compiled the same final owner source in one file. R03C passed both single-file and separate caller and definition builds. The split uncovered a missing C++ header when a forwarding unit used an element layout without owning any typed buffer. Rendering the physical parameter now registers the header for imports and definitions.

## C6 · Implementation counts on dev002

| Measurement | R03B | R03C |
|---|---:|---:|
| Installed cases using only shared bodies | 4,484 | 4,486 |
| Installed cases with local specializations | 2 | 0 |
| Expected rejections | 32 | 32 |
| Shared body occurrences across isolated positive probes | 5,738 | 5,740 |
| Concrete body occurrences across isolated positive probes | 2 | 0 |
| Original grouped application, shared / concrete per backend | 10 / 1 | 11 / 0 |
| Owner application, shared / concrete per backend | 0 / 15 | 11 / 0 |
| LLVM physical copy / drop definitions in 572 programs | 2,201 / 2,157 | 2,202 / 2,158 |
| Distinct copy and drop symbol spellings | 39 | 39 |

Isolated probes count the same algorithm repeatedly. The owner application demonstrates actual reuse across types. Its five physical initializer targets on each backend are separate from the eleven algorithms. The matrix added one string copy and one string drop definition. The collection archive still supplies 23 exported and three private shared implementations.

## Verification

- Installed SDK, 48 suites and 572 grouped programs per backend. The default LLVM path checks the absence of application C++ objects, generated adapters and bindings. The separate checkout reference reported 4,410 shared, 76 unpublished and 32 expected rejections.
- Core Element coverage retained 700 admitted, 110 unpublished and 20 restrictions. All modules retained 810 admitted and 20 restrictions. Both backends passed 106 state and alias checks and 18 negative diagnostics each. All 148 offline projects passed across providers and backends.
- All 260 composition edits passed. The installed arity replay checked changes, failures and recovery. A split-file owner replay changed an index and an early return, removed a called function and restored it. Successful retained LLVM IR matched fresh IR byte for byte. Fresh C++ and LLVM executed the same programs. The final no-op compiled and linked nothing.
- Both grouped applications passed ASan on LLVM and ASan/UBSan on C++ without retries. They cover managed payload survival, rollback, aliasing, early return and discarded results. The separate bounds invocation checked the exact failure. The ten physical and 28 Element sanitizer runs used prebuilt SDK archives. Only the intentional checked exception in the physical fixture used the trace-qualified host libc++abi retry on both backends.
- Final `ctest --preset default -j24` runs passed 986/986 core in 236.84 s and 1,056/1,056 all modules in 126.75 s. An earlier overlapping run timed out starting private MariaDB. The imported-copy test passed in the full rerun and separately in 4.38 s. Core timings include overlapping work. The final split-file fix was followed by both full suites and another 1,144 successful grouped executions with identical provider and physical hook inventories.

## Remaining limits

The zero count applies to the installed matrix. The oversized [exchange](../../../compiler/tests/compiler_capabilities/release/physical_replace.phs) still selects a concrete implementation because two simultaneous scratch values exceed 2,048 bytes. The new owner projection requires a qualified compact standard layout. Inline or wide headers and arbitrary authored layouts need separate evidence. The fresh path targets empty local initialization and named returns of that same collection type. Arbitrary literals, whole-owner assignments and builders requiring more complex control flow can still need typed implementations. No runtime speed or binary size claim follows from these counts.

## Compiler excerpts and accounting

[Preparation](../../../compiler/04_analyze/prepare/record_projection.php) records the required physical operation.

```php
$this->providers['init'] = ['result', generic_projection::initialize];
```

[Lowering](../../../compiler/05_backend/lowering/field_places.php) projects the live owner using the qualified offset.

```php
$this->function->instructions[] = new lowered_owner_member($owner, $offset, $address);
```

Pair additions and deletions within zero-context hunks against `fc885e5ea`. Count Markdown as documentation and exclude unrelated edits.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 179 | 38 | 1 |
| Tests | 79 | 16 | 1 |
| Documentation | 71 | 4 | 0 |
