# PHP compiler to native compatibility inventory

Doc Status: planning

Baseline `7aa4f364e`. The scan parsed all 148 tracked handwritten compiler PHP files (38,659 lines), including the C++ emitter, entry points and host. Tests, tools, examples, generated bindings and the LLVM backend are outside scope. PHP's AST distinguishes actual operations from PHP or C++ snippets inside strings. A separate token pass reads native-intent comments. The table counts source sites, including already-supported uses. Counts from different rows can overlap. An operation requiring a lifetime or type-flow proof cannot be counted as a confirmed incompatibility by syntax alone.

🔴 requires an architectural or compatibility decision. 🟠 has a credible solution with ownership, equivalence or protocol work. 🟡 has a bounded shared implementation or review rule. 🟢 is mechanically portable once the shape is known. Examples in the solution column describe the intended behavior, including proposed helpers.

## Progress tracker

Updated 2026-12-07 against the current worktree. The flag records difficulty. Completion records evidence for the compiler migration. **Open** means the audit identified a path and compiler-wide qualification is still outstanding. Occurrences stay fixed at the audit baseline so later updates use the same denominator. Update the completion cell when a batch or regression establishes a new result.

The 17 categories currently comprise two complete for their PHP scope, seven partial, six open, one deferred and one awaiting a decision. The collection ledger below and the [interface-key weak-hash regression](../../compiler/tests/weak_hash.phs) record the verified PHP classifications and native interface-key behavior.

| Flag | Completion | Category | Issue pattern | Proposed solution | Occurrences | Issue sample | Solution sample |
| - | - | - | - | - | - | - | - |
| 🔴 | **Decision needed.** Choose compatibility policy for in-process PHP providers. | PHP provider loading | A configured PHP script returns a live provider object to the compiler | Decide whether existing PHP providers must run unchanged. If so, host them in a PHP adapter process using the existing pipe protocol. | 1 direct variable-path load | `require $script` | Adapter owns the PHP object and serves `parse` and `generate`. |
| 🟠 | **Partial.** Strong interface keys and weak Fact values verified natively, including cross-view lookup and key release after pruning. PHP retirement, failed publication, recovery and all five weak canonical sites are covered. Native weak-key interning remains open. | Ownership and identity | AST parents, reverse indexes, weak keys and weak values need different lifetime guarantees | Choose the owner for each relationship. Use positions, identity maps or weak handles according to the required cleanup. | 47 object-ID calls, 18 object-container constructions, 5 weak-reference creations, 1 explicit GC checkpoint | `$reference_callers[spl_object_id($owner)] = $owner` | Forget the body’s site list on retirement; keep weak-key eviction separate from weak-value lookup. |
| 🟠 | **Partial.** Audited PHP collection families converted and tested, along with scalar-fact conversion and inspection. All 102 baseline non-collection unions now have dispositions. Native scalar-fact packing awaits measurement of the actual ported nodes. | Heterogeneous types | PHP unions and `mixed` cover AST alternatives, scalar facts, external data and failure sentinels | Use a shared interface for common behavior, a tagged value for closed alternatives, and validation at external boundaries. | 119 union/intersection type nodes, 27 `mixed`/`object` type nodes, 49 explicitly open collection hints | A constant can be `int`, `float`, `bool`, known null or unknown | One scalar-fact representation preserves all five states. |
| 🟠 | **Partial.** All 118 sites classified. Three record updates now use constructors. Retained-session recovery and polymorphic binding identity verified in PHP. Native parity for the two specialized clones remains open. | Snapshots and cloning | A local collection copy can require independent slots while retaining the same objects | Preserve value-copy semantics where mutation exposes them. Give cloned records an explicit copy/update operation. | 5 clone calls; 113 simple local assignments to screen for copies | `$expected = $old_heads`, then remove an exhausted key | A private cursor map changes while the old heads remain available. |
| 🟠 | **Partial.** All seven baseline serialization sites are behind purpose-specific methods. PHP keys checked against the prior recipes. Cross-compiler cache reuse remains a separate decision. | Persistent fingerprints | Cache identity depends on PHP serialization bytes | Preserve the byte recipe or version the format and deliberately invalidate old entries. | 7 serialization calls | Provider digest of `[$request, $signature]` | Golden fingerprints plus an old-cache reuse test. |
| 🟠 | **Partial.** The signature visitor owns its declarations. PHP no longer returns a closure borrowing the caller’s map. Compiled Simple C++ equivalents exercised for recursive header expansion and all 12 synchronous accumulator captures. Integration with the ported AST and type engine remains open. | Borrowing callbacks | A closure borrows an accumulator; one helper returns such a closure | Carry the accumulator through synchronous traversal or give a collector ownership of it. | 19 by-reference captures across 101 closure expressions; 1 directly returned borrowing closure | `signature_forward_collector(&$forwards)` | Traverse the signature with the caller’s forward-declaration accumulator. |
| 🟠 | **Open.** Qualify native provider exchange, locking and file publication. | Host and I/O | Process, pipe, lock and file calls depend on precise failure and cleanup behavior | Qualify shared adapters by operation family, including partial I/O, deadlines and atomic publication. | 22 process/socket/select/lock calls, 124 selected filesystem calls, 34 error-suppression expressions | Provider pipe exchange under a deadline | One exchange operation preserves partial writes, timeout and cleanup. |
| 🟡 | **Complete for PHP classification.** 368/368 selected declarations classified; 268 annotated. Executable PHP tokens matched and CPU/RSS were measured. Native storage belongs to the port. | Collection shape | PHP `array` alone leaves list, map, record and wire payload indistinguishable | Classify each producer together with all consumers. Reuse an existing precise PHPDoc where available. | 948 type mentions: 241 list, 388 array-generic, 319 other/no recognized inline hint | Emitter $partition_scopes | Give the field, its producer and its readers the same key and payload contract. |
| 🟡 | **Partial.** Fixed-shape record batches landed; 96 external-boundary declarations identified in the collection pass. Native wire parity remains open. | Records and wire formats | String-keyed literals include records already converted, ordinary maps and externally visible documents | Use records internally and preserve exact field names and omission rules at the boundary. | 207 literals with a literal string key, 48 JSON/object-inspection calls, 4 computed property reads | `project_source_stamp::fields()` | Keep the typed stamp and emit the existing `flavor`, `mtime` and `size` fields. |
| 🟡 | **Open.** Qualify key retention, collisions and iteration order by operation family. | Collection operations | Union, merge, spread, filter and sort differ in key retention, collisions and order | Define typed operations for those semantics and reuse them across the compiler. | 60 selected key operations, 15 additions with a literal array operand, 95 unpacks, 125 selected higher-order calls | `$result + $this->companions` | Left-biased ordered merge preserves the authored source on collision. This variable-only union is outside the 15. |
| 🟡 | **Deferred.** Checked completion in PHP; qualify native one-time writes across the 10 sites. | Two-phase construction | The parser initializes readonly fields after children or indexes are complete | Apply a checked one-time completion contract across the family. | 10 direct post-constructor writes to readonly fields on $this, including inherited fields | `attach()` sets `parent`; `complete()` publishes indexes | Reject a second attach and publish indexes after validation. |
| 🟡 | **Partial.** First-port scanner parity and benchmarks exist. Active-port integration and remaining regex consumers are open. | Tokenizer and regex | The same PHP regex family handles scanning, validation and text substitution | Use the native scanner for tokens. Qualify validators and substitutions separately. | 49 `preg_*` calls | Bulk tokenization using `preg_match_all` | Match token kind, byte span and first error byte before comparing CPU and RSS. |
| 🟡 | **Complete for the PHP compiler.** All six methods use direct walks, typed visitors or existing maps. PHP token scan found zero executable yields. Emission parity and cross-file cycle edit/recovery checked. | Generator traversal | Generator methods and delegated yields provide lazy, ordered walks | Use a typed visitor or explicit iterator where the consumer makes one pass. | 8 yields, 4 delegated yields | The cycle checker delegates traversal of indirect edges | Visit indirect, direct and closure callees in the existing order. |
| 🟡 | **Open.** Settle enum dispatch and ownership of process-wide state. | Nominal dispatch and state | Enum cases implement interfaces; local statics retain process-wide state | Use a typed strategy for enum dispatch and an explicit owner for canonical objects or once-only state. | 2 enums implementing interfaces, 6 function-local statics | `runtime_factory implements inferred_runtime_factory` | Preserve factory dispatch; let the signature registry own its canonical root. |
| 🟡 | **Open.** Classify reference parameters and qualify the two writable loops at their use sites. | Reference inputs and iteration | A PHP reference can represent an output, an accumulator or a scoped writable element | Keep stable reference parameters, use typed results where appropriate, and scope writable element borrows to the loop. | 284 reference parameters, 2 by-reference `foreach` bindings | `foreach ($parts as &$part)` | Update each vector slot and verify whether the alias is used after the loop. |
| 🟢 | **Open.** Qualify mechanical translations on compiler source. | Declaration syntax | Promotion, fresh object defaults and multi-catch need predictable translations | Expand fields and constructors mechanically; preserve default construction on omission and shared catch behavior. | 121 promoted parameters, 4 untyped parameters, 3 fresh-object defaults, 3 multi-catches | Parser argument defaults to `new type_availability()` | Construct a fresh value when the caller omits it. |
| 🟢 | **Open.** Verify the native compiler entry and conditional module linkage. | Module assembly | PHP includes assemble the compiler and generated registries | Link the equivalent native modules and preserve conditional module selection. | 167 include-family AST nodes overall, including the red provider site | `boot.php` loads scanner and parser units | Declare both in the native compiler build. |

## Batch decisions

1. **Collection representation across the compiler.** Start with the 319 other/no immediate hints and the 49 explicitly open hints. These sets are disjoint by the scan definition. Resolve each producer/consumer family once. Use four outcomes: typed list, typed homogeneous-key map, closed record/union, or external boundary. Keep a separate ownership decision wherever the map indexes AST objects. Of the 319, the C++ emitter accounts for 141, inputs 38, analysis 33, types 29, parsing 26, host 24, coordination 21 and tokenization 7. A missing inline hint can already be resolved by adjacent PHPDoc. Some existing generic hints can still be underspecified.
2. **Identity and lifecycle.** Treat reference callers, callable sites, traversal, weak interning and retirement as uses of the same ownership vocabulary. Keep weak keys and weak values separate. The held-reader regression verifies explicit retirement of outgoing lambda edges. Emitter binding names belong to one unit. Canonical specialization identity lasts while a caller owns the specialization.
3. **Boundary compatibility.** Group versioned bundle records, provider traffic and persistent fingerprints. Verify old caches, no-op work and byte-identical output. Decide the PHP provider compatibility requirement before replacing the host.
4. **Mechanical source translation.** Apply constructor, iterator, regex and host mappings by family after their shared semantics are tested. Avoid requiring edits to otherwise clear PHP just to spell native syntax.

## Ownership and identity exceptions

The PHP audit covered all 71 baseline occurrences. File-owned reflection attributes and pass-local identity sets can use an object ID while their owner keeps the object alive. Called-method demand, dependency subscriptions and reference-call roots have explicit retirement. A dispatch snapshot keeps its recipients alive until delivery completes. The host GC checkpoint applies to PHP reference cycles.

Two lifetimes needed code changes. A retained old session kept a retired closure’s outgoing calls registered in the live coordinator. Forgetting the body now removes those edges through its own site list. A reused C++ emitter carried binding names and collision sets across source units. Both maps now start empty for each unit. The [lifecycle regression](../../compiler/tests/retention/identity.php) fails on each former behavior independently.

The remaining native interning exception is weak **keys**. Callable-signature trie children use weak component keys with owned child nodes. Hash specializations and nominal pair contracts use weak component keys and weak canonical values. A strong interface key in a weak-value hash would prolong the component lifetime. Fixed-array shapes use a scalar key and a weak value. The PHP regressions check reuse, expiry and repopulation.

On dev002, 12 alternating baseline/candidate pairs each measured five changed builds after an initial build, pinned to one CPU. Each edit reparsed a file with 120 functions, each calling a local closure. With zero reference-return roots, median preparation CPU was 6.197 → 6.140 ms per edit. With 120 roots it was 6.229 → 6.216 ms. Median frontend CPU, including retirement, was 18.579 → 18.306 ms and 18.501 → 18.520 ms respectively. These measurements cover the synthetic workload.

## Borrowing callbacks

The baseline counted 19 captured variables by reference. Twelve belong to synchronous preparation and emission accumulators, four to recursive header expansion and its nested regex callback, two to declaration collectors subsequently changed to capture an object by value, and one to the returned signature collector. The latter now owns its ordered declaration map. PHP passes its bound visit method to the existing synchronous traversal. The native port can pass the visitor directly and call its method. Returning a callable whose borrow lifetime depends on an argument remains a deferred language feature.

The [PHP-flavor header expander](../../compiler/examples/header_expansion/inline_headers.phs) uses named recursion, a read-only file map, and one shared visited set and output string. The [native regression](../../compiler/tests/translated_header_expansion.py) compares byte output against PHP standalone inspection for cyclic and shared headers, missing headers, exact directive spelling and newline handling.

The remaining 12 captures occur in five callbacks. The [native collector implementations](../../compiler/examples/synchronous_accumulators/) take prepared type identities, spellings, and publication paths. Generator binding traversal contributes six captures, cross-unit and source-unit header walks contribute four, partition line slots and inline worker binding contribute one each. The [regression](../../compiler/tests/translated_synchronous_accumulators.py) compares a complete generator frame, its cross-unit include block, a source-unit collection include, and partition line substitutions and table bytes against PHP. It exercises duplicate and malformed markers and reverse destruction order. The worker fixture retains the outer scope after an invalid operand and compares recovered input identities with fresh binding. A separate [resident MT regression](../../compiler/tests/incremental_mt_workers.py) compares helper-only edits, failed retries, launch retirement and recovery with full PHP compilation.

## Snapshots and cloning

The [site ledger](probes/php_native_snapshot_sites.tsv) gives locations at `055dec8df`. Of the 113 simple local assignments, 65 select an existing object, 39 copy scalar values, and one publishes the candidate session as the current owner. Eight involve collections. This screen counts assignments between local variables. Copies from properties, including the module and source maps updated by `with_digests()`, fall outside its denominator.

| Collection assignment | Sites | Contract |
| - | -: | - |
| Independent slots | 4 | Duplicate-chain comparison advances a cursor while retaining old heads for unlinking. Named arguments reorder operands while retaining source order. Conditional preparation keeps separate guard maps across alternatives. Bundle validation strips the build field from a comparison copy. Preserve the identities of any object values. |
| Work queue drain | 2 | Called-method discovery and owner-header emission process the current batch while new work goes into an empty queue. The port can move the batch. |
| Read-only inventory | 1 | Bundle reuse reads the previous manifest. |
| Output inventory | 1 | Staged call lowering returns its setup statements through the caller's output slot. |

Three of the five clone sites update final records. Their constructors now receive all unchanged fields explicitly. Two operations need distinct native implementations. A private called-method instance shares its declaration signature but owns a separately parsed and parented body. Runtime input specialization preserves the concrete binding subtype and changes only its parameters and header.

The [snapshot regression](../../compiler/tests/retention/snapshots.php) retains the original session across a rejected source edit and a valid replacement. It checks declaration and body identity and compares recovered C++ files byte for byte with fresh emission. It also checks digest path replacement, sharing of unaffected records, the native build report and binding specialization. These tests establish the PHP oracle for the port.

## Heterogeneous types — scalar facts

The expression and local-declaration stores pair a canonical type with a known flag. Casts, local initializers, named constants and plain assignments evaluate under their destination type. Numeric consumers such as the entry-range check already request a concrete integer. String literal bytes live on source syntax. The PHP compiler now preserves the following contracts for the port:

- **Known without a scalar payload.** Literal null, explicit carrier sentinel literals, and an optional shared owner initialized from null can all have a known null payload. Keep the resolved type identity and known flag. A converted carrier value itself has no scalar fact. See [keyword settlement](../../compiler/03_parse/structures/common.php) and [shared-owner conversion](../../compiler/types/struct.php).
- **Conversion inputs and outcomes.** Destination handlers receive the conversion operation and the prepared source expression. Bool and integer sources can both select `numeric_floating`; each retains its source type through the call. A handler can still decline evaluation with `constant_evaluation::unavailable`. See [constant evaluation](../../compiler/types/definition.php) and [generated float conversions](../../compiler/generated/types/float64.php).
- **Inspection.** Both callers pass the expression type or the global destination type. The writer uses the existing scalar-kind capability to produce decimal integer strings, exact hexadecimal floats and JSON booleans. Null and unavailable retain their existing wire representation. See [inspection](../../compiler/host/compilation.php).

Six focused PHP tests passed. A two-file fixture produced byte-identical inspection reports and diagnostics against the pre-batch working tree on initial preparation, a broken callee and recovery. Each incremental result also matched fresh preparation. On dev002, 12 alternating pairs compared known and parameter-dependent inputs across 12 functions with 36 bool/float/int conversion chains each. Median preparation CPU per edit was 8.881 → 8.918 ms for known inputs and 7.664 → 7.719 ms for parameter inputs. Median process peak RSS was 82 MiB on both builds.

## Deferred parser diagnostic

An edit ending exactly at `function helper(` raises `OutOfRangeException` (“Token index outside list”) while the PHP-flavor parser reads the first parameter type at end of input. Reproduced on the audit baseline `7aa4f364e`. Close this debt when the incomplete declaration produces a source diagnostic at EOF and completing it in the next edit matches a fresh compile.

## Reproduction and limits

Run from the root of this revision with PHP 8.5 and ext-ast supporting schema 120:

```sh
php specs/planning/probes/php_native_audit.php
php specs/planning/probes/php_native_audit.php --sites > /tmp/scpp-native-sites.tsv
```

Each row in the TSV identifies a match and its file and line. Multiple matches on one line are distinct sites. The builtin inventory includes 1,994 direct calls matching 148 PHP builtin names on the audit host. Name matching does not establish native availability, overload selection or parity. The scanner also reports 1,041 empty array literals, including defaults and resets. Their shape comes from context.

The occurrence counts are a census of the listed syntactic patterns across the entire scope. Variable-only array unions, indirect calls, runtime key types, aliasing across calls, escaping through fields, relative cost and all possible ownership cycles require semantic review. For example, 113 local assignments is a reproducible screening set, not an estimate of required copies. The audit did not execute a translated compiler or benchmark proposed solutions.

## Collection pass on the 368 selected declarations

The [site ledger](probes/php_native_collection_sites.tsv) covers each original declaration once, using file and line coordinates at `7aa4f364e`. Multiple parameters on a line have separate entries. Its four classifications describe the outer representation; a list or map can still contain a closed union. The pass added 268 native-intent annotations, retained three existing precise annotations and preserved 97 representations. It also corrected existing descriptions at other consumers of the emitter declaration map.

| Representation | Sites | Disposition |
|---|---:|---|
| Homogeneous-key map | 180 | Added key and payload contracts. The scoped-fragment join accepts integer positions or symbol names; within a call the fragments and the sparse scope map use the same key type. |
| Ordered list | 90 | Annotated 87. The enum helper constant and two nonempty diagnostic lists already carried their contracts. |
| Closed record or tuple | 2 | Annotated the persisted file-stat decoder input. Preserved the positional parameter contract used in symbol-change detection. |
| External boundary | 96 | Preserved provider frames and caches, host/build/inspection reports, published manifests and process descriptors. The ledger names the protocol or owner at each site. |

### Ownership and native decisions

- A source retains its syntax and prepared declarations. Emitter global references and declaration requirements index existing declarations and canonical types for one emission. They borrow those values for that pass. The produced header paths, strings and staged statements belong to the emitter. Separate syntax and type maps share one sorted output key order.
- The dependency coordinator retains registered roots and per-body sites until the body is forgotten. Cycle-validation stacks, adjacency and signature groups use live node identity during the pass. Validation can add lambda roots to its private working roots. Native ownership must preserve that distinction when an old session remains alive.
- Position-indexed parser and selector lists keep their insertion order. Canonicalization builds child maps on the new nodes. Maps of names to positions do not own a second syntax node. The argument reorder functions preserve their input element type; their `T` describes a PHPDoc generic.
- A temporary prefix parser owns the probe position. The provider syntax map contains only parsed blocks. Preserve the present-null pending-site entry and the two canonical representations of an indirect callable signature.
- The wire and host families retain their existing conversion and cleanup boundaries. In particular, a process descriptor is a stream resource, and a published provider or bundle row is consumed by code outside its typed producer.

### PHP compiler measurement on dev002

Baseline `7aa4f364e` and the candidate used identical generated bindings on PHP 8.5.12 CLI, with Xdebug and CLI OPcache disabled. The synthetic PHP-flavor fixture declared 220 integer functions, each containing a conditional return, and called the last function from the entry. Each fresh PHP process compiled it six times through source collection, symbol publication, semantic preparation and standalone C++ emission. Runs used one pinned CPU, a discarded warm-up pair and 12 alternating measured pairs. Every run emitted the same SHA-256 digest. Measurements exclude Clang, linking, application execution and provider I/O.

| Measurement | Baseline median | Candidate median |
|---|---:|---:|
| Process user + system CPU, six compiles including startup and cleanup | 330.72 ms | 328.75 ms |
| Process peak RSS | 59,870 KiB | 59,648 KiB |
| Collection and publication CPU per compile | 23.558 ms | 23.593 ms |
| Preparation CPU per compile | 11.176 ms | 11.160 ms |
| Emission CPU per compile | 6.480 ms | 6.474 ms |

Phase timings came from a separate 12-pair run. The median paired whole-process CPU change was −0.19%. The differences do not establish a performance improvement. The test measures the annotated PHP compiler; native collection storage and ownership remain future work.

## Predictable compiler collection payloads

The implementation pass covers handwritten PHP compiler collections identified by the union, PHPDoc and collection-site inventories. The active compiler remains the PHP implementation. Use the same rule for new code in [compiler code style](../../compiler/docs/code_style.md).

| Family | Representation and behavior |
|---|---|
| Expression-provider parsing and reuse | The temporary parser owns one nullable probe position. A real block map holds syntax objects. File and block caches expose a common site map and serialization contract. |
| Runtime overloads | Separate maps hold fixed arities and type-selected arities. Selection still uses the argument at the published position, and an omitted selector can take the fixed route. |
| C++ declaration requirements and partition manifests | Syntax requirements and type requirements have separate payload types, with shared ordering and last-writer semantics. Each partition plan implements the same manifest record contract. |
| Reflection attribute arguments | One closed record distinguishes text, integer and boolean values. Preparation selects the variant. C++ publication reads its active field. |
| Prepared local writes, narrowed receivers and text formatting | Last-write facts share a scalar-fact contract. Narrowed views expose their target type. Text formatter inventories use the callable signature contract. |
| Dependency validation and worker roots | Reference graph nodes and call targets expose the operations used by traversal. Synchronous worker safety traverses a list of bodies. Weak canonical intersections and unions use separate lazily allocated maps. |
| Ordered syntax | Record members, interpolation parts, take outputs, switch/match clauses and generator cleanup scopes have one declared role per list. The original syntax objects and source order are retained. |
| Module inventories | The public PHP entry accepts both typed definitions and legacy module rows. Its lookup adapter supplies a typed definition for each reached module and preserves lazy validation of unreachable input. |

Deliberate exceptions include a present-null dependency contract for an ambiguous symbol, a null pending generation entry, and a cached missing runtime method. Checking only the payload for truth would lose information. Provider and bundle wire fields, CLI/inspection reports and process descriptors keep their public formats. The implementation and checks concern compiler state. Source-language boxed values and the choice of a native weak-key representation are separate contracts.

### Verification against `27db01035`

On dev002 all 118 standalone PHP compiler checks in the configured suite passed. The file/block provider comparison checked baseline cache import, site identity, companion bytes, zero no-op requests, moved blocks, a cross-file capture type edit and recovery. C++ partition and mixed-flavor reflection checks passed. The native reference-return test exercised cycle rejection, a signature mismatch and successful recovery. The optional module generator produced a fixed binding at arity one and a selector map at arity two on the same synthetic overload in both revisions.

On one pinned CPU, 12 alternating measured pairs followed a discarded warm-up. With 120 functions, median preparation CPU per edit was 6.156 → 6.127 ms with no reference-return roots and 6.169 → 6.103 ms with 120 roots. Median process peak RSS was 69,120 → 68,608 KiB and 69,376 → 68,864 KiB respectively. On the 220-function fixture, median emission CPU was 6.322 → 6.370 ms and the C++ digest matched on every run. These figures compare the working candidate to the commit and include earlier uncommitted changes. They do not isolate an individual conversion or measure native compiler memory.

## Non-collection union layout review

Run `php specs/planning/probes/php_native_audit.php --union-sites` for current locations, declaring contexts, roles and type spellings. Before the implementation batch, 148 handwritten files contained 102 explicit union type nodes. There are 22 property declarations, two promoted constructor parameters, 56 ordinary parameters and 22 method results. The older aggregate also counts intersections. The current three intersections express simultaneous capabilities, including one nested in a union. The census excludes nullable shorthand, inferred local variables, generated bindings and the LLVM backend.

| Family | Native layout proposal | Equivalence condition |
|---|---|---|
| Prepared scalar facts | One inline scalar payload and a state discriminator. Evaluate whether the existing type and flags can supply the discriminator before adding a byte to every expression. | Preserve unprepared, unknown, known null, false, zero, signed integer extremes and floating values. Keep the evaluator's unavailable outcome transient. |
| Authored syntax and prepared storage roots | Retain the actual node through the ownership contract of the field. Narrow only at the consuming operation. A union in an input signature can be an accepted set of node types without introducing a stored variant. | Preserve distinct authored and prepared roots, failed edits, reset, and single evaluation. |
| Name and call bindings | A nullable non-owning target reference where an existing target role suffices. For branches with different operations, qualify a closed binding kind with one active reference. | Preserve stable symbol indirection across edits, exact runtime or local target identity, and clearing on reset. |
| Runtime signatures, overloads and type capabilities | Use the shared operation where all accepted types provide it. Preserve distinct selection paths for overloads, inferred factories, and absent bindings. | An intersection must satisfy both capabilities. Test a failed selection and recovery with a different declaration. |
| Host and compatibility boundaries | Normalize filesystem outcomes at ingress only after checking how failure is consumed. Convert legacy snapshot rows at the bundle boundary. | The directory walker currently compares two realpath results directly. Two failures compare equal in PHP. Check that case explicitly before changing the sentinel. |
| Boxed key staging | Carry the existing index or field occurrence to the point that emits its key. Stage parent occurrences in root-to-leaf order and handle an omitted leaf for append. | Compare C++ bytes, key/RHS evaluation order, missing-key and throw behavior. The current unannotated local map admits string field names and expression objects. |

A local x86-64 Clang layout probe measured an 8-byte integer/double/bool union, aligned to 8 bytes. Adding a one-byte kind produced a 16-byte standalone record. A raw pointer plus a one-byte kind also occupied 16 bytes. These measurements exclude the containing AST node, reference-counted handles and interface views. Measure the actual containing nodes before deciding to add a stored tag. The boxed key path now stages the existing occurrences in evaluation order. No new syntax node is allocated for a field spelling.

### Applied dispositions

The [102-site ledger](probes/php_native_union_sites.tsv) names every original declaration, parameter or result, the type before and after the batch, and its layout rule. Locations refer to the pre-batch working tree on `codex/php-native-compatibility` at HEAD `27db01035`; the declaration and slot names are stable lookup keys. Regenerate the current count with the union-site command above.

65 declarations now use a single role, base type or nullable value. Of the 37 remaining explicit unions, 20 are narrow input contracts for operations that distinguish concrete syntax or capabilities, two are legacy manifest ingress points, one distinguishes a callable publication from a factory, and 14 carry scalar facts or evaluation outcomes. Only two of the 37 declare fields: the scalar fact on an expression and on a local. Preserve the existing known flag and the transient unavailable outcome until the native layout can be measured. A raw-pointer size does not establish a native owner or interface-handle size.

Name and call bindings retain their selected target identity. Resolving a stable symbol follows the current declaration; a selected method instance resolves its current implementation. Local callable values and explicit waits have no direct declaration. A closure owns its expression or block, and prepared break targets and indexed storage roots borrow their original syntax. These changes add no per-site PHP wrapper allocation for those bindings.

WSL focused checks exercised cross-file recovery, retirement, reference calls, checked writes, missing and removed leaves, nullsafe failure, closures and generated runtime method binding. Across four PHP, C++ and JS boxed-write fixtures all 28 emitted C++ source and header artifacts matched the pre-batch compiler byte for byte. The bundle regression distinguishes stale pinned identity, equal legacy content and an explicitly empty prior manifest. A simulated unresolved directory also reproduced both outcomes of the old output-directory comparison. The retained-frontend named-arguments fixture failed independently in both versions: Clang rejected conversion from `Translation_Diagnostic*` to `exception_payload*` in the generated shared-view adapter.
