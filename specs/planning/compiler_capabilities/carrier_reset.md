# Composition 1.5C — Carrier reset and retirement

Doc Status: planning

CR1–CR5 implemented. [Verification](#verification-on-dev002) and [eligibility](#eligibility-at-the-cr6-boundary) close this pass. CR6 requires review. The original audit sections describe the baseline at `91c5b1b55` after F1–F11.

## Baseline observations

A nullable record with two last strong references exposes both ordering and transfer problems. This PHP-flavor program was emitted, compiled and run on dev002 with Clang 18, libc++, -O0 and the expanded publication, using each backend.

```php
class A {public function __destruct(){echo "A";}}
class B {public function __destruct(){echo "B";}}
struct Pair {public A $a; public B $b;}
function pair():?Pair { $p Pair; $p->a=new A(); $p->b=new B(); return $p; }
function end_scope():void { $x=pair(); echo "s"; }
function clear():void { $x=pair(); echo "c"; $x=null; echo "!" ; $x=null; echo "!"; }
function transfer():void { $x=pair(); $y=move($x); echo "m"; $y=null;echo "!"; }
end_scope(); echo "|"; clear(); echo "|"; transfer();return 0;
```

| Path | C++ and LLVM | Expected under the current contracts |
|---|---|---|
| Scope exit | `sBA` | `sBA` |
| Clear twice | `cAB!!` | `cBA!!` |
| Move then clear destination | `m!BA` | `mBA!` |

The repeated clear did not double-drop. With a Pair destructor printing P, the first clear printed PAB after the marker, while normal scope exit printed PBA. Replacing a present optional also released A before B. Explicit move of this destructor-bearing variant correctly stopped at Movable checking. Keep ordinary live-record assignment memberwise.

[Optional values](../../type_use_modifiers.md#optional-values) require destruction on reset. [Destruction order](../../destructors_v0_2.md#ownership-and-ordering) requires the body before members, in reverse declaration order. A [physical snapshot](../../metaprogramming_contract.md) must preserve observable destruction effects.

- [Backing storage and presence](../../../compiler/05_backend/lowering/optional_records.php#L87) initialize managed backing members even for absent storage, then arm the authored destructor under a presence flag. Empty backing storage must remain unobservable. Constructing a fresh allocated reader here would break that assumption.
- [Reset](../../../compiler/05_backend/lowering/optional_records.php#L348) builds an empty record, retires the old logical payload and copies selected empty fields in **forward** order. It has a handwritten list of member kinds. It can build the empty temporary even when already absent. [Publication](../../../compiler/05_backend/lowering/optional_records.php#L497) overwrites live backing fields after retiring the authored body.
- [Member transfer](../../../compiler/05_backend/lowering/record_values.php#L123) retains shared and weak fields even on the consuming path. The optional transfer then clears source presence. The emitted LLVM still contained retain calls and released the source fields at scope exit. Source unavailability and physical relinquishment are separate obligations.
- [Result transfer](../../../compiler/05_backend/lowering/optional_records.php#L427) can take direct handles. Test nested ownership inside records separately. The trace above demonstrates an optional-record issue. It does not prove a failure in every result delivery.

## Which operation is being requested?

| Request | Responsibility |
|---|---|
| `clean($x)` | Restore a supported binding's language default. The provider grants default_reset. This does not imply a public default constructor or a collection clear. |
| `unset($x)` | Clear an eligible binding to absence. Borrow, alias and reference restrictions still apply. The weak-field form is a separate place permission. |
| `$x = null` | Apply an admitted assignment conversion. A successful result containing null is still a success. |
| Retire or replace a live payload | Run its authored cleanup once if applicable, then end its managed members in reverse order. Protect the old value during throwing acquisition where required. |
| Move or take | Transfer the selected ownership and leave a safe source. Preserve the protocol-specific postcondition and failure behavior. |
| End storage | Drop only live alternatives, including on unwind. This does not require the ability to construct a default T. |

[Preparation](../../../compiler/03_parse/structures/common.php#L429) checks clean and unset separately. [Local reset](../../../compiler/05_backend/lowering/storage.php#L36) starts by requiring a scalar place. [Local allocation](../../../compiler/05_backend/lowering/function.php#L166) looks for plain assignments, so a reset alone can miss materialization. Optional aggregates use a different local table. [Direct carrier clear](../../../compiler/05_backend/lowering/carriers.php#L226) clears scalar words or delegates to nullable string. The normal null-assignment path already handles more shapes.

## Family inventory

| Family | What works and where the boundary lies |
|---|---|
| Integers, float, bool, integer enums | Split optionals clear tags and words. Enum field control requires an explicit case. Integer and bool clean can fail when no writable place was reserved. Keep uint64 compatibility restrictions. |
| Null, void, never | No independent payload reset for no-value or no-continuation types. A null literal may select a legal empty state. |
| Strings | Owned string clean and direct nullable clear have native paths. A record with string can stage. A record with ?string fails the combined gate. String pinning and aliases must survive release of one owner. |
| Structs, value classes and payload enums | Top-level optional records and payload enum controls can accept null assignment while unset stops in lowering. A record with an authored destructor can be optional, but nesting a destructor-bearing record loses staging. Restricted unions and polymorphic layouts have independent limits. |
| Shared classes, shared, weak, unique | Shared and weak fields contribute staging, irrespective of pointee staging. Only the strong hold keeps a target alive. Weak unset and explicit shared unset emit. Null assignment to weak and explicit unset or null assignment to unique reject in the tested controls. Unique transfer empties its source. Unique fields still require move-only aggregate support. |
| Nullable composition | Optional scalar fields preserve staging. Optional record fields deliberately strip it. Explicit nested nullable and nullable ownership remain restricted. Optional class syntax can describe an existing handle's absence. |
| Result, result_or_false, result_or_bool | No public whole-result reset. Preserve diagnostic versus sentinel failure, successful empty handles, successful null and consumed sources. Failure must preserve a take destination. Native result default success and native sentinel reset are ABI semantics, not an instruction to manufacture T on source failure. |
| Published values and handles | F1 supplies checked layout, construction, move and drop for 33 types. All 33 can be ordinary fields. None confers carrier staging. A directly published optional wrapper is a separate question. The allocating reader illustrates why resetting by default construction is insufficient. |
| Vectors, fixed arrays, views | Selected vectors stage, depending on element transport. Float and nullable-element vectors and fixed byte array field controls fail staging. Some vector fields already fail plain lowering. Borrowed segments retain their own restrictions. |
| Hashes | Native storage facts alone do not grant staging. Direct optional hash null assignments emitted in two controls. Their unset paths failed. Key deletion and clearing a binding have different semantics. |
| Mixed and dynamic | Clean resets one binding to boxed null. Dynamic aliases keep the original object. Whole unset is restricted. Neither grants record staging. |
| Callables, generators, async, resources | Owned callable clean and unset emitted. Borrowed callbacks cannot gain ownership through reset. Cursor close and task completion, cancellation or release follow their own lifetimes. No public reset is inferred. Generator, async and borrowed-view paths have no new execution proof here. |
| Builders, Exception | Retain the F1 deferred field boundaries. Special exception storage and result diagnostics remain distinct. |
| Generic and imported declarations | A constraint on copying or default construction alone cannot prove reset. Check concrete operation requirements after substitution and publication. No new public constraint proposed. |

## Probe ledger

Temporary PHP probes on dev002 used the expanded publication and checked preparation, lowering and both emitters. Counts below describe the exact shapes. They do not measure total language coverage. Parsing and binding failures are grouped with preparation stops. Generated probes stayed outside Git.

- 75 candidates including all 33 providers, six shapes each. Plain record field declaration, nullable record initialized from a parameter then cleared twice and refilled, direct optional parameter cleared, and one success return for each result family enclosing the record. Of the 75 fields, 62 emitted, five stopped in lowering and eight stopped earlier. For nullable records 21 emitted, 46 stopped at the staged-storage requirement and eight stopped earlier. Each result family also emitted 21 and reported 46 unavailable specializations plus eight earlier stops. The direct parameter control emitted 21, stopped 53 early and failed once in lowering. Candidate syntax included intentionally unsupported or invalid compositions.
- 441 action probes across 77 raw spellings and 70 optional spellings compared clean, unset and null assignment. Of the 70 optional locals, 21 unset operations reached lowering. Eight emitted and 13 failed there. The failures were payload enum, struct, destructor-bearing struct, value class, vector of int, two hashes, json_parse_error and five optional handles (fcgi_exchange, process_channel, ui_event, ui_window and webview). For 12 of these 13 the same local accepted null assignment through both emitters. Optional json_parse_error also fails null assignment. Its by-value parameter already fails without reset.
- 232 paired controls tested 29 candidates in local and by-value parameter positions with no operation, clean, unset or null assignment. Six additional field controls separated invalid defaults and nested staging. Twenty scalar place probes checked literal initialization, prior assignment, writable reference and by-value parameter. For int and bool, a prior ordinary assignment or a writable reference made clean emit. Without it, lowering stopped before the scalar reset dispatch. Float and string emitted in all four controls. Vector of bool, vector of float and hash of string to string reached the unsupported clean dispatch even with valid storage.

## Agreed sequence

1. Lock down the observable traces, empty-to-empty idempotence, self-assignment, failed acquisition and failure-preserving take. Run the existing matrices before widening admission.
2. Prepare reset intent and writable-place requirements. Share physical clearing between legal null assignment and unset. Keep clean and field-unset permissions independent. Fix storage reservation and isolate missing parameter transports.
3. Give record storage a shared reverse retirement plan covering nested members, normal exit, replacement and unwind. Keep logical presence separate from physical initialization. Avoid construction of a default payload to represent absence.
4. Distinguish copying, consuming and committing a private stage. Transfer strong and weak holds on consuming paths and verify release timing with a last owner and surviving observers.
5. Split the [combined STAGE requirement](../../../compiler/types/definition.php#L113) into the evidence needed for live retirement, transfer into inactive storage and safe replacement. Derive plans on canonical types, with no runtime per-field dispatch. Preserve compact existing storage where it suffices. Review [nullable admission](../../../compiler/types/resolution.php#L289) and [result eligibility](../../../compiler/types/carrier.php#L576) separately.
6. Review new publication after the existing paths pass. Start with nullable strings and nullable record members, then all eligible provider profiles together. Review collection transports, move-only aggregates and authored nested drops independently. Keep new source permissions subject to agreement.

## Implementation

- CR1 clarified [absence](../../type_use_modifiers.md#optional-values) and [retirement](../../destructors_v0_2.md#ownership-and-ordering). The [grouped move fixture](../../../compiler/tests/compiler_capabilities/value_move.phs) includes last-owner order, an observer, nested transfer, self-copy, throwing acquisition, repeated clear and collection controls. JSON and UI fixtures use initialized provider values.
- CR2 prepares a [reset intent](../../../compiler/03_parse/structures/common.php#L429), forgets it on invalidation and reserves writable scalar places. [Local reset](../../../compiler/05_backend/lowering/storage.php#L36) selects the original binding, including the optional record table. Native null assignment and unset share inactive slot operations. The nullable diagnostic uses the same module-value transport as resource handles.
- CR3 checks presence before [retirement](../../../compiler/05_backend/lowering/optional_records.php#L348). It clears the live state, runs any authored body and recursively releases managed fields in reverse declaration order. The emitters reuse inline cleanup operations. Certain collection fields still use inert temporary record backing to supply element-specific empty storage. No source constructor runs there.
- CR4 [member transfer](../../../compiler/05_backend/lowering/record_values.php#L125) takes strong and weak holds when consuming an owned stage or moved source. Copying continues to retain. The destination survives a failed acquisition.
- CR5 [storage facts](../../../compiler/types/definition.php#L113) intersect three independent proofs through record composition. The native-port annotation grows from 16 to 32 bits for the packed integer. PHP retains one integer. [Incremental checks](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) remove each proof separately and exercise a field edit from string to nullable string and back, including failed publication, recovery and no-op preparation.

## Eligibility at the CR6 boundary

These facts describe a member of an enclosing record. A missing proof leaves the whole replacement plan unavailable. Standalone carrier publications and protocol rules remain independent.

| Member profile | Stage private copy | Retire to inert backing | Transfer to inactive storage | Enclosing replacement |
|---|---|---|---|---|
| Supported scalars, owned string, ordinary eligible records, copyable owner handles | Yes | Yes | Yes | Yes |
| Supported vector storage with all three proofs | Yes | Yes | Yes | Yes |
| Nullable string | Unproven | Yes | Unproven | No |
| Generated managed module values | Yes | Unproven | Yes | No |
| Nullable inline record, nested authored drop, restricted union or polymorphic layout | Withheld | Withheld | Withheld | No |
| Unique ownership | No copy | Separate owner path | Separate owner path | No |

The 75 candidates tested one field inside a record. The same 21 field profiles emitted for the nullable record and each of the three result families. They were int, float, bool, byte, compatibility uint64, string, nullable int/float/bool, nullable integer enum, plain struct, class, optional class, value class, shared and weak struct handles and vectors of int, string, bool, struct and shared struct. This is evidence for particular field declarations and return shapes. It grants no new arithmetic, copy or nesting permissions.

| Shape out of 75 | Both emitters | Frontend stops | Lowering stops |
|---|---:|---:|---:|
| Plain field | 62 | 8 | 5 |
| Direct optional parameter clear | 22 | 53 | 0 |
| Nullable enclosing record | 21 | 54 | 0 |
| Each enclosing result family | 21 | 54 | 0 |

For nullable records 46 candidates lacked a complete plan and eight stopped earlier. Each result family reported 46 unavailable specializations and eight earlier stops. Review nullable string staging and transfer first. Provider retirement needs proof of inert backing even for providers whose ordinary default constructor allocates or throws. No CR6 publication is included.

## Verification on dev002

Expanded publication, PHP 8.5, Clang 18. Compare each probe with the baseline, including diagnostic text. The matrix checks frontend decisions, shared lowering and both unit emitters. Execution coverage comes from the grouped programs and separate traces.

| Probe set | Cases | Frontend stops | Both before | Both after | Remaining lowering failures |
|---|---:|---:|---:|---:|---:|
| Eligibility | 450 | 277 | 167 | 168 | 5 |
| Actions | 441 | 360 | 59 | 80 | 1 |
| Paired controls and fields | 238 | 124 | 79 | 112 | 2 |
| Scalar places | 20 | 1 | 13 | 19 | 0 |
| Total | 1,149 | 762 | 318 | 379 | 8 |

All 61 differences moved from lowering failure to emission. All 21 admitted optional-local unset shapes now emit, up from eight. The five field failures are vector of float, vector of nullable int, both text builders and Exception. Three rows use a by-value vector of nullable int, including the control without a reset. Prior replacement, class, control and provider ledgers (600, 876, 520 and 756 rows including controls) matched their existing results exactly.

Both backends printed `sBA|cBA!!|mBA!` for the opening program. The authored-body probe produced `PrPPBA!PBA|PsPBA|PcPBA!!|`, including the separate temporaries. The grouped program printed `BA1BA2BA3BA45BA6BA78BA9FAD2D2` on both backends under AddressSanitizer with leak detection. Clang used -O1 with address and undefined behavior sanitizers, marking 38 LLVM definitions for address instrumentation. Prebuilt archives were reused. Undefined behavior instrumentation covers Clang frontend input, with no equivalent claim for pre-existing IR.

The default preset with 24 test jobs passed 963 of 989 tests. The same 26 failed at baseline. All eight expanded focused tests passed. The final incremental assertion was added after the full run and passed in the focused storage rerun. PHP syntax and whitespace checks passed with no new compiler style findings.

## Measurements

On dev002 a PHS loop filled and cleared a nullable record containing a long string and a shared class handle one million times, checked absence and printed the iteration count. Clang 18.1.3, x86-64, libc++, -O2, no debug information or LTO, GNU ld 2.42, no PCH or compile cache. Both versions reused the same runtime and LLVM support archives.

An initial unconditional retirement raised C++ from 32.59 to 35.10 ns and LLVM from 35.69 to 39.48 ns per cycle. The final branch skips member retirement when already absent. Alternating the builds on CPU 9 for 18 measured executions each gave the following process-inclusive results.

| Backend | Baseline median ns (quartiles) | CR1–CR5 median ns (quartiles) | Emitted bytes before → after |
|---|---:|---:|---:|
| C++ | 32.00 (31.75–32.36) | 31.60 (31.50–31.94) | 9,949 → 10,045 |
| LLVM | 34.90 (34.82–35.47) | 35.11 (34.98–35.43) | 9,763 → 9,807 |

Fresh sequential builds on CPU 8, median ms of three measured builds per backend after warmup. Each executable passed. Clang trace backend time includes optimization and code generation. Optimization is a subset. Wall times include driver and process overhead.

| Backend | SCPP process | Clang frontend | Backend | Of which optimizer | Link | Native wall | Total wall |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ before | 106.82 | 25.56 | 20.69 | 12.03 | 48.97 | 117.35 | 224.30 |
| C++ after | 106.67 | 25.71 | 20.85 | 12.23 | 48.69 | 116.96 | 223.57 |
| LLVM before | 107.27 | — | 14.54 | 7.21 | 48.15 | 83.65 | 190.93 |
| LLVM after | 107.05 | — | 13.15 | 6.29 | 47.88 | 81.27 | 188.17 |

On CPU 7 the median of 18 PHP preparation samples per version (each a median of ten warmed preparations) changed from 6.849 to 6.840 ms for storage and 13.950 to 13.989 ms for generic records. PHP peaks rose by 6,576 and 6,552 bytes respectively. Generic output was byte-identical. The larger storage fixture grew from 180,757 to 195,766 emitted C++ bytes and 363,150 to 378,671 LLVM bytes. Repeated guards and member operations remain candidates for future consolidation. These samples establish comparable timing on the measured workloads only.
