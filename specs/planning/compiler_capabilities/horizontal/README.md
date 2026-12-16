# Horizontal semantic audit

Doc Status: planning

[Goal E](goal_e.md) supersedes the write and async findings below. [Goal F](goal_f.md) completes the two writable inline reference probes. [Qualified global mutation](qualified_globals.md) adds a ninth destination to the write sweep. [Generator finalization](generator_finally.md) closes the remaining exploratory preparation stop. The original measurements remain as the baseline.

Reviewed at `67005859a` on dev002. [Program progress](../progress.md) · [Stage checklist](../audit_checklist.md) · [Family matrices](../matrices/README.md)

**Decision requested** — review field mutation first. The same nullable value
that works in a local or reference can pass preparation in a field and fail
shared lowering. The second priority is the async return boundary. Both issues
span families. No compiler, metadata, generated output or language contract
was changed in this audit.

## Scope and evidence

All nine passes sampled the supported surface. The broad matrix is PHP flavor.
The async controls also exercise C++, JS and Python source. C++ and LLVM below
refer to output backends. Authored generics, vectors, hashes, mixed and dynamic
are excluded. Built-in carriers, fixed arrays and typed cursors remain in scope.
Joined batches return a vector even when used as statements, so the complete
[join protocol](../../../compiler_entry_v0_2.md) depends on an excluded family.
No independent segment or joined-worker execution claim is made.

| Independent evidence set | Observed outcome |
|---|---|
| [PHS matrix](matrix.tsv) | 1,679 source rows. 1,162 expected rejections (1 parse, 1 publication, 1,160 preparation), 482 admission and emission matches and [35 native matches](native.tsv). All runtime obligations in this subset were executed. |
| [Owner extensions](owners.tsv) | 12 rows, including 1 parse and 7 preparation rejections with exact diagnostic fragments. The 4 positives passed standalone native checks in [boundary.tsv](boundary.tsv). |
| [Cross-family probes](cross.tsv) | 146 rows. 33 intended negatives rejected in preparation. 9 exploratory cases also stopped there. 2 stopped in shared lowering and 5 at LLVM emission. [All 97 dual emissions](cross-native.tsv) passed their runtime oracles. |
| [Write sweep](writes.tsv) | 624 rows. 188 preparation rejections, 125 shared lowering failures and [311 dual native matches](writes-native.tsv). |
| [Standalone applications](boundary.tsv) | 46 rows, including controls and reruns. 25 dual native matches, 11 C++ native passes blocked at LLVM emission and 10 early stops on both paths. |
| [I/O-enabled applications](io.tsv) | 4 rows. Shared stream state and invalid-mode failure passed both backends. A missing module and direct handle presence rejected. |

The sets overlap. Do not sum them or infer a percentage of the language.
The stage comparison checks prepared facts wherever the matrix specifies them.
Rejection matches in the main matrix establish the stage, not diagnostic equivalence.
The 482 emission-only rows have no native oracle here. The source matrix has
1,733 rows. 39 have no executable source and 15 source rows use excluded
families. The replay applies the [existing null-cast correction](../phs-conformance-matrix/run_probe.py)
without modifying the historical table. The other passes add independent
witnesses, including source for four otherwise contract-only owner groups.

## Nine passes

The IDs below refer to [cross.py](cross.py), [boundary.py](boundary.py) and the
[original matrix](../phs-conformance-matrix/cases-expected.tsv). A positive
observation establishes only the tested spelling, destination, profile and path.

| Pass | Verified behavior | Boundary or finding |
|---|---|---|
| 1. Formation, composition and declarations | Class defaults, enum globals and optional enums, nominal upcast, named construction, trait requirements, aliases and diamond resolution. The matrix exercises parse and symbol diagnostics. | Nested ownership, nullable explicit handles, nested results, result fields including static properties, result parameters and uninitialized required handles reject. A required class payload works in a payload enum and retains identity. An inline struct payload rejects under the [published list](../../../compact_layout_types.md#enum-cases-with-payloads). |
| 2. Operators | 864 binary, 432 comparison and 24 unary matrix rows. Numeric and text reads, sentinel identity, nominal equality and explicit weak locking work. All three result protocols compare to nullable float in both orders. | Enum ordering and direct weak member access reject. A readable narrow payload does not automatically acquire update support. |
| 3. Conversions | 246 executable conversion rows. Checked narrowing, plus-prefixed text, nullable text casts, scalar formatting and checked result casts have positive witnesses. Failed integer write-back has an exact failure witness. | A typed text local and an argument have different permissions. Only the documented PHP `result<?int>` local exception permits the tested two-level extraction. The float analog rejects. |
| 4. Assignment and updates | 48 matrix update rows and the destination sweep below. Local and reference compound updates, narrow scalar fields, aliased string RHS and reference updates exercised. | 125 late failures. A nullable byte RHS also shows a separate preparation restriction. |
| 5. Calls | Free, static and instance calls, constructors, default arguments, closure calls, writable owner references, reference returns and guarded `take` on five record forms passed. | Writable inline parameters remain deferred. Direct member access on an unextracted result and passing a result as an ordinary argument reject by [contract](../../../carrier_slice.md#implicit-checked-payload-access). |
| 6. Storage, access and lifetime | Inline and value copies isolate fields. Shared and class copies retain aliasing. Weak expiry, static optional owners, closure retention, fixed-array reads, unique rollback and stream aliases have native witnesses. | Unique copies and repeated consumption reject. Namespace-global text mutation rejects in preparation. Static string append reaches lowering. Direct `isset(file_stream)` rejects even with I/O enabled. No implicit presence grant is assumed. |
| 7. Control structures | Short-circuit, loop break and continue, owner selection, nullable fallback including present false, switch, exhaustive enum match, payload binding and generator traversal passed. | Scalar results reject PHP fallback recovery. A successful absent optional delegates fallback for all three result protocols. Generator `try/finally` rejected in the bounded producer implementation. |
| 8. Failure, cleanup and suspension | Direct never, forwarded void, exceptions, destructor unwind, rollback, checked operand order, generator iteration and owned arguments across suspension passed. The rollback witness printed `PCFOP`. A failed left result printed only `L` and exited 1 with `carrier_no_value`. | Runtime guards bypass source catches as [specified](../../../exceptions_v0_2.md). Awaited fresh unique results encounter a named-move diagnostic. Task variables are intentionally unavailable. |
| 9. Representability | Scalar and enum async controls, strings, synchronous plain records, optional record extraction and result-wrapped weak and shared handles passed. | Async transport and shared lowering diverge as detailed below. No incorrect output was observed among applications that reached execution with an oracle. |

## Write sweep

[Source generator](writes.py) · [Stage ledger](writes.tsv) · [Runtime observations](writes-native.tsv)

Each place has the same 78 cases. The integer set covers assignment, eleven
arithmetic, bitwise and shift compounds, prefix and postfix in both directions.
Float includes negative remainder and power probes. Text uses assignment and
append. Nullable destinations also test `??=`. The sweep observes statement
writes, with distinct probes for eligible expression uses elsewhere in the
project. It does not assert that every rejected combination ought to work.

| Place | Preparation rejected | Failed shared lowering | Both native oracles passed |
|---|---:|---:|---:|
| Local | 19 | 0 | 59 |
| Writable reference | 23 | 0 | 55 |
| Inline struct field | 19 | 24 | 35 |
| Inline class field | 19 | 24 | 35 |
| Ordinary class field | 19 | 24 | 35 |
| Shared struct field | 19 | 24 | 35 |
| Unique struct field | 19 | 28 | 31 |
| Static property | 51 | 1 | 26 |

**120 nullable field failures.** Each of the five instance receiver forms
has 15 failures on `?int`, 8 on `?float` and 1 on `?string`. Plain field
assignment works. The [compound preparation](../../../../compiler/03_parse/structures/common.php#L568)
can select extraction and wrapping, but [field selection](../../../../compiler/04_analyze/prepare/prepare.php#L1765)
only recognizes direct numeric or string destinations for its normal receiver
and borrow handling. [Numeric lowering](../../../../compiler/05_backend/lowering/control.php#L137)
tests the whole field type. [String append](../../../../compiler/05_backend/lowering/strings.php#L515)
requires an identity left conversion. Any support decision must cover receiver
selection and unique borrow safety before changing lowering.

```php
struct Box { public ?int $v; }
$x Box;
$x->v = 2;
$x->v += 3;  // Prepared, then unsupported property compound in shared lowering.
```

**Four unique conditional stores.** `??=` fails for unique fields containing
`?int`, `?byte`, `?float` or `?string`. The [conditional store](../../../../compiler/05_backend/lowering/function.php#L430)
requests a place and fails on the field expression. The other four receiver
forms emit and execute. The sweep starts with present payloads. Separate
cross probes start with absent inline fields. Writable reference `??=`
rejects during preparation.

**One static append.** A plain static string accepts assignment. The append
passes preparation but neither the numeric static path nor the instance
append path handles it. The [static contract](../../../static_members_v0_2.md)
explicitly describes numeric updates. Decide on text append support or a
preparation rejection. Do not silently expand the contract.

**Separate RHS policy question.** Both successful alternatives print 6.
Each line below is an independent continuation of the declarations.

```php
$a int = 4;
$b ?byte = (byte)2;
echo $a + $b;     // Works.
$a = $a + $b;     // Works.
$a += $b;         // Preparation rejects.
```

[Compound preparation](../../../../compiler/03_parse/structures/common.php#L574)
asks both sides for `update_operand`. The right side needs a read. Review
whether ordinary checked read permission should suffice, keeping explicit
result restrictions and the left destination's write permission independent.
For a narrow nullable destination itself, both `?byte` and module-enabled
`?int32` read and coalesce but reject compound and step writes. This is a
publication decision, separate from the late failures.

## Async return and blocking bridge

[Standalone controls](boundary.py) · [Exact observations](boundary.tsv) · [Async contract](../../../async_await.md)

| Returned value | Direct await | Blocking bridge |
|---|---|---|
| Integer, string | Both run | Both run |
| Backed enum | Both run | Unmeasured |
| Nullable integer | C++ runs, LLVM emission fails in all four source flavors | C++ runs, LLVM emission fails in PHP |
| Record with string field | C++ runs, LLVM emission fails | C++ runs, LLVM emission fails |
| Shared struct, weak struct, `result<int>` | C++ runs, LLVM emission fails | Both fail shared lowering |
| Ordinary class | C++ runs, LLVM emission fails | Unmeasured |
| Plain integer-only struct | Both fail shared lowering | Unmeasured |
| Unique struct | Both reject during preparation | Unmeasured |

The 11 LLVM-only stops share the [owned task result check](../../../../compiler/05_backend/emit_llvm/unit.php#L138)
and [signature classification](../../../../compiler/05_backend/lowering/scalar_ir.php#L349).
The Python probe checks completion and exit status, without printing the
payload. The other three optional probes print 7.

Shared lowering separately fails for three blocking calls and the plain
record signature. A synchronous return of that same record works, as does a
plain record local kept across suspension. Review the [async signature filter](../../../../compiler/05_backend/lowering/scalars.php#L46)
and [blocking call handling](../../../../compiler/05_backend/lowering/calls.php#L222)
before implementing LLVM transport. A typed and an inferred fresh unique
await both hit the [named transfer restriction](../../../../compiler/types/struct.php).
The synchronous fresh result works. Decide whether async unique delivery is
admitted and define cleanup on abandonment before granting any new transfer.

## Review order

1. Settle nullable instance writes as a family, including evaluation order,
   aliasing, checked failure and conditional writes through unique owners.
   Preserve early rejection where an operation is intentionally unavailable.
2. Decide the read-only RHS rule, narrow write publication and static text
   append independently. These decisions can change source admission.
3. Align direct await and the blocking bridge in preparation and shared
   lowering, then address LLVM owned result delivery and cleanup.
4. Keep separate follow-ups for full class and interface coverage, resources
   beyond streams, complex callbacks, incremental changes and broader
   cross-flavor parity. These samples cannot close those entire families.

## Reproduction

Run from the audited checkout root on dev002 with the default CMake preset
configured and built, PHP 8.5, Clang with libc++, and `opt-18`. Set the
toolchain environment as for the capability suite. Run the last line from
a separate build checkout configured with `cmake --preset default -DSCPP_ENABLE_IO=ON`
and built with `cmake --build --preset default`. Keep `H` pointing to the
original evidence directory. The scripts overwrite only audit evidence and
use temporary applications. They do not update the historical PHS matrix.

```bash
export XDEBUG_MODE=off
H="$PWD/specs/planning/compiler_capabilities/horizontal"
python3 -B "$H/audit.py"
python3 -B "$H/native.py"
python3 -B "$H/cross.py" --native
python3 -B "$H/writes.py" --native
python3 -B "$H/boundary.py"
# From the I/O-enabled checkout
python3 -B "$H/boundary.py" --io
```

The matrix runner uses the existing observer and comparison functions.
For standalone applications, `generate` records a failed compiler invocation.
Read its diagnostic to distinguish admission, lowering and emitter failures.
Output columns describe the runtime oracle if execution is reached. A
rejection has no observed output. Native grouped checks compare exact bytes
and exit status and verify LLVM IR. Write witnesses append a destination read
to the source that emitted. The scripts report observed gaps without changing
language expectations. Both dev002 checkouts matched the local digest of
215 tracked frontend, type, backend and matrix inputs.
