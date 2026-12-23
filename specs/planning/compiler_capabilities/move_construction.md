# Composition 1.4 — Move construction and ownership transfer

Doc Status: planning

The inventory and proposal below describe the pre-change baseline at `174d743d8`. See [M1–M10 verification](#m1m10-verification) for the implemented scope and measurements.

## The question preparation needs to answer

Given a source occurrence and a destination, can we begin a lifetime there, who owns cleanup afterward and what may still be observed at the source? Keep these decisions distinct.

- A fresh expression can sometimes construct directly into the final slot, even for an immovable payload.
- An ordinary read of existing storage needs a copy when the destination owns a second value. A reference can borrow under its own lifetime rules.
- An explicit transfer can empty an owner, close a cursor or consume a protocol. The family owns the postcondition.
- A hidden transfer may implement an already legal operation only when the old value cannot be observed. Cleanup, pins, references, captures, failure and suspension count as observations.
- Replacing a live destination, relocating bytes and passing a value across threads each require independent permission.

## Evidence by stage

1. [Parsing](../../../compiler/03_parse/parser.php#L2583) recognizes move with weak and lock. Collection binds names and parameter modes. The [ownership node](../../../compiler/03_parse/structures/structs.php#L688) checks writability and recognizes unique directly. Preparation can override that check with a verified boolean.
2. [Generic binders](../../../compiler/04_analyze/prepare/generics.php#L256) publish Copyable, Equatable and DefaultConstructible. There is no source promise for consuming an arbitrary T. [Storage facts](../../../compiler/types/definition.php#L95) track native nonthrowing move construction and assignment separately, including unknown evidence and in-place-only storage. Absence of a nonthrowing guarantee cannot distinguish a throwing operation from a missing one.
3. [Identity conversion](../../../compiler/types/definition.php#L1574) exempts direct local returns from the copy check. Existing parameters normally require Copyable. The result is identity in both cases. [Move preparation](../../../compiler/04_analyze/prepare/prepare.php#L2447) handles selected unique slots, exact result forwarding and matching cursors. [Unique conversion](../../../compiler/types/struct.php#L1189) and [cursor conversion](../../../compiler/types/generator.php#L64) enforce their own source forms.
4. [Last-use analysis](../../../compiler/04_analyze/prepare/transfer.php) proves a narrow set of field assignments. The generator publishes private_value_transfer_type from transfer_assignment for [strings](../../../tools/api_generator/php/render_compiler.php#L566), [vectors](../../../tools/api_generator/php/render_compiler_vectors.php#L71), [hashes](../../../tools/api_generator/php/render_compiler_hashes.php#L27) and [boxes](../../../tools/api_generator/php/boxed_dispatch.php#L242). This is a private replacement optimization. [Native recipe checks](../../../tools/api_generator/php/concrete.php#L31) independently test native operations.
5. [Return lowering](../../../compiler/05_backend/lowering/returns.php) selects different paths for cursors, records, sequences, text and owners. [Optional records](../../../compiler/05_backend/lowering/optional_records.php#L441) already distinguish copy and consume. [Cleanup](../../../compiler/05_backend/lowering/cleanup.php) must respect pending returns, live alternatives and unwinding.
6. In emitted unoptimized code, returning a local string literal binding used C++ `return s0;` and LLVM `scpp_string_copy` followed by cleanup. Returning a string parameter used C++ `return p0;` from a reference-shaped input and LLVM copy. Returning a shared parameter retained twice and released once in both paths. Explicit unique forwarding took the incoming handle and then the local slot. These are optimization candidates. There is no timing claim or proof of redundant machine instructions.

## Family inventory

| Family | Current behavior and boundary |
|---|---|
| Integers, float, bool, null, void, never, sentinel markers | Value delivery needs no visible source change for scalar words. Explicitly typed null returned. Null inference, void and never parameters remain restricted. Sentinels belong to protocol construction. uint64 keeps its compatibility scope. |
| Strings, both text builders | Ordinary value copies and returns emit. A private string may transfer. Preserve pinned data, borrowed views and the independently editable builder contract. |
| Integer and payload enums | Both representative returns emitted. A payload enum needs the active alternative's operation and partial-construction cleanup. Its inactive cases cannot be touched. |
| Inline structs and value classes | Stored members and bases contribute native evidence. Managed records can copy individual fields on return. A record with a unique field is forbidden. Adding move-only aggregates or authored move hooks is separate language work. |
| Shared classes, shared and weak | Copy retains a handle or observation. The handle can transfer independently of a payload's move construction. Moving an observation must never acquire a strong reference. No public move syntax for these handles today. |
| Unique | A fresh owner can deliver directly. A named owner requires explicit move, including a return. A writable reference can be drained. A readonly reference rejects. The source remains a valid empty handle. Self-replacement, receiver selection and later-argument failure need their existing guarantees. |
| Nullable | Preserve absence. Transfer only the live payload if present. Nullable records reuse member facts. Scalar and text optionals have narrower physical evidence. No general public move. |
| All three result protocols | Whole copies remain forbidden. Copyable results support ordinary exact forwarding. Named move-only results require exact return move. A successful take consumes and a failed take preserves the failure. Keep the existing flow analysis and distinguish empty success from failure. |
| Fixed arrays, segments and other views | Fixed-array local copy emitted. General by-value signatures are restricted. Segment borrows cannot escape join. A borrow cannot authorize taking the backing allocation. |
| Vectors and hashes | Moving a container's storage and relocating its elements are different operations. Preserve current element and key constraints, pins, iteration and publication. No nested publication expansion follows from this audit. |
| Mixed and dynamic | Same-type return and copy emitted. Preserve mixed detachment and dynamic alias semantics. A private transfer does not grant move syntax or permission to consume aliased storage. |
| Callbacks, closures, owned functions | Borrowed callback input emitted and its return was rejected. Owned callable return emitted. Capture ownership, environment lifetime and reference escape remain independent. |
| Generators, async and joined workers | Moving a named owned cursor closes its source and transfers the continuation and cleanup. Borrowed cursors reject. Direct producer call as a cursor return or owned input rejected under current rules. Awaited output uses task storage. Joined worker admission stays governed by CP11. |
| Exceptions, JSON, regex, filesystem, stream I/O, process, curl, FastCGI, mysqli and desktop | Native evidence and signature lowering vary independently. Retaining a handle does not bypass database binding, UI affinity or close rules. See provider sweep below. |
| User generic functions, records, methods and imported declarations | Constraints cannot currently express ownership forwarding. Concrete specialization may discover an operation the symbolic body never proved. Imported operations need an explicit provider contract and usable physical recipe. |

## Local probe evidence

Temporary PHP-flavor programs used expanded module metadata. Each passed through Program_Frontend, shared lowering, then both unit emitters when admitted. These probes did not compile or execute native binaries. Counts below describe separate, overlapping sweeps.

| Probe on 44 representative spellings | Both emit | Frontend rejection | Shared lowering failure |
|---|---:|---:|---:|
| By-value parameter returned directly | 34 | 8 | 2 |
| Explicit move of that parameter on return | 2 | 42 | 0 |
| Infer a local from the parameter and return the local | 33 | 9 | 2 |

Only unique and cursor reached emission in the explicit parameter-move row. Result parameters are forbidden, so local result forwarding was tested separately. The rejection counts include deliberately invalid signatures and do not count missing features.

The provider sweep used all 33 nonnumeric names in the expanded registry's required-module mapping. All reported source copy and unknown native nonthrowing move construction. For each type X, test a by-value parameter with unused input, local copy from input, direct return of input and return by value from a reference parameter. All 132 prepared. 108 emitted on both paths and 24 stopped in shared lowering.

- Eight types failed only the two return probes. These were regex_nullable_offset_capture, regex_offset_capture, curl_response, fcgi_request, mysqli_transaction_state, function_fragment, process_output and file_stamp.
- json_pull_reader and json_parse_error also failed both input-only probes. The failures were at signature or parameter lowering. These tests do not establish that each provider supplies an ABI for every requested form.
- No tested provider needed public move syntax to reproduce the failures. Resolve these as signature delivery work and retain the independent copy and confinement contracts.

### A symbolic body with a late failure

```php
function make<T>():T where T: DefaultConstructible {
    $v T;
    return $v;
}
```

The declaration was admitted. A string instantiation emitted. Default construction alone also worked for unique<S>. Instantiating the return with unique<S> failed because a named unique needs explicit move. Changing the body to return move($v) failed against symbolic T. By contrast, a by-value T parameter returned directly requires Copyable during symbolic preparation.

## Original proposal

1. Define an internal delivery decision for fresh construction, copy, borrow and consumption. Keep availability, source postcondition and native exception guarantees independent.
2. Derive the available operations from existing capabilities, including members and active alternatives. Preserve unknown evidence for imported and symbolic values. Leave immovable values expressible internally.
3. Route existing unique, cursor and result checks through that decision. Keep each family's rules for empty, closed and consumed sources. Preserve all existing worker and lifetime restrictions.
4. Decide the generic contract before changing admission. Prefer explicit move for named move-only ownership, including by-value parameters. Ordinary copyable returns can still optimize privately. Decide whether a new generic promise must consume or can fall back to copying, and what code may observe after a generic transfer.
5. Repair the provider signature gaps as a separate group. Establish which signatures are contracted and make any unsupported operation reject during preparation. Review any proposed source restriction first.
6. Unify private last-use proofs only after permission is established. Evaluate snapshots, captures, finally, return staging, aliases, cancellation, self-move and failed later arguments. Compare optimized output before claiming a reduction.
7. Verify grouped cross-family behavior, generated metadata validation, incremental invalidation and recovery, both native backends, compile time, memory and runtime cost on dev002.

The proposal preceded the [adopted source contract](../../metaprogramming_contract.md#move-construction-and-delivery).

## M1–M10 verification

The approved implementation keeps Storable implicit. Explicit transfer requires a writable source and a permitted operation. A named ordinary return still requires Copyable unless explicitly moved. Existing cursor, unique and result protocols keep their own postconditions.

| Slice | Implemented boundary |
|---|---|
| M1 | Published source delivery, postconditions and generic requirements before compiler edits. |
| M2 | Classified construction, existing-value copy, borrow and consumption. Kept native exception evidence separate. |
| M3 | Added independent Movable constraints to symbolic checking, forwarding and concrete binding. |
| M4 | Derived eligibility through stored members, alternatives, optional payloads and handle storage. Kept in-place-only values out. |
| M5 | Tracked possible consumption through joins, handlers and finalizers. Whole replacement restores availability. Checked earlier argument borrows at invocation. |
| M6 | Prepared ordinary, empty-owner, closed-cursor and consumed-result postconditions. Removed the blanket direct-local copy exemption. |
| M7 | Lowered prepared moves through existing representation operations, keeping ABI and layouts intact. |
| M8 | Shared module delivery through generated native_module_value and module name publication. Unified reader lifetime handling. |
| M9 | Used direct synchronous string return transfer on explicit moves and immediately returned private locals. Kept saved, suspended and observable copies conservative. |
| M10 | Added grouped positive, negative, incremental and provider tests. Compared CP11 and candidate on dev002. |

### Delivery probes

The overlapping PHP-flavor sweeps use the baseline shapes above. Each admitted probe went through preparation, shared lowering and both unit emitters. The cross-family sweep also compiled and linked all 108 admitted functions in one program per backend. The module program compiled and linked four functions for each of 33 providers, covering value return, return from reference, explicit move and a nested call. Both programs exited successfully with empty drivers. These are native compile and link checks. Runtime assertions come from the grouped programs below.

| 44 spellings | Both emit before | Both emit after | Rejected in frontend after | Lowering failures after |
|---|---:|---:|---:|---:|
| Direct return | 34 | 36 | 8 | 0 |
| Explicit move | 2 | 37 | 7 | 0 |
| Local copy and return | 33 | 35 | 9 | 0 |

All 132 module probes emitted on both backends, up from 108. The 24 formerly failing signatures span ten provider types. No change to worker admission, result parameters or collection publication was needed.

- [Grouped moves](../../../compiler/tests/compiler_capabilities/value_move.phs) exercise forwarding, ordinary reinitialization, self-replacement, later argument failure, finally, scalar and managed payloads, active and absent alternatives, generic records, owners and collections. [Storage checks](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) include rejection and valid → invalid → valid incremental edits, fresh equivalence and zero preparation on the final no-op. Isolated default runs took 1.97 and 1.99 seconds respectively.
- Expanded provider tests passed for [imported handles](../../../compiler/tests/compiler_capabilities/imported_copy.py) and the [JSON reader](../../../compiler/tests/fixtures/lowered_ir/json_module/reader.phs). The existing JSON module test took 4.09 seconds in isolation. The separate compiler_json_native fixture still declares result parameters and fails during preparation on both baseline and candidate.
- Root default presets and `ctest --preset default -j24` on dev002 gave 963/989 against 962/988. Identical 26 failing names. The final extra enum, generic record, self-replacement and rejection assertions were rerun in the focused groups. No new normalized PHP style findings. Generator verification passed for 39 local and 55 expanded artifacts. Expanded generated changes comprise 33 class declaration edits and 35 registry lines, with no new per-type dispatch branches.

### Measurements

On the Ryzen 9 5950X, alternating versions pinned to CPU 7, 18 PHP processes per fixture and version, one warmup then ten timed preparations per process. Reported time is the median of process upper medians. These timings exclude collection and native compilation. Memory records PHP process peaks. All 19 emitted files for these fixtures matched byte for byte.

| Preparation | CP11 | M10 | Change | Peak bytes before → after |
|---|---:|---:|---:|---:|
| Value storage | 6.682 ms | 6.710 ms | +0.4% | 15,924,720 → 15,967,224 |
| Authored generic records | 13.574 ms | 13.914 ms | +2.5% | 16,540,168 → 16,582,752 |

The runtime probe passed a 47-byte string through a by-value function containing `$y = $x; return $y;` one million times, reassigned the returned value and checked the final text and counter. Clang 18, libc++, -O2, reused runtime archives, no LTO. Alternated executables on CPU 9 with two warmups and 18 measured processes per version and backend. Wall time includes process startup. This measures the private return optimization only.

| Median ns per iteration | CP11 | M10 |
|---|---:|---:|
| C++ | 52.32 | 52.57 |
| LLVM | 75.61 | 53.78 |

C++ interquartile ranges overlap. The optimized LLVM module fell from 6,504 to 5,716 bytes of textual IR. Static string copy calls fell from six to four with two move constructions replacing them across the function and inlined code. C++ optimized IR stayed at 11,020 bytes. No end-to-end build speed claim.

### Remaining gaps

- Explicit consumption does not guarantee a zero-copy implementation. Some hash, optional, managed record and boxed transfers can still copy. Keep optimizing only when snapshots, pins and cleanup remain equivalent. The reader path can default-construct before assignment.
- Authored destructors and transitive custom cleanup need an explicit safe transfer recipe. Exception has no ordinary move proof. No source move hooks, generic result parameters or new public immovable syntax were added.
- An outer ordinary value cannot be repeatedly consumed inside a loop even if a particular loop might restore it. More precise recovery needs a back-edge proof.
- The provider inventory exercises signatures broadly. Full resource-dependent runtime coverage and broader private last-use proofs remain separate work. The observed generic preparation overhead merits tracking.
