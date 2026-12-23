# Goal 4 — Carrier composition and runtime states

Doc Status: planning

2026-12-17 · Compiler at `bda06d878` · [Reproduction](../../../compiler/tests/compiler_capabilities/scalar_writes/README.md#carrier-composition-and-runtime-states) · [Plain decisions](plain_scalar_writes.md) · [Coverage architecture](coverage_architecture.md)

## Review first

**Seven admitted writes fail in shared lowering.** A plain byte field,
static property or qualified global cannot receive an implicitly checked
nullable byte in the tested assignment. This reproduces in all five
instance receiver forms. Locals and writable reference parameters work.

```php
struct A { public byte $v; }
$a A = new A();
$a->v = (byte)4;
$a->v = operand();
function operand(): ?byte { echo "R"; return (byte)2; }
echo (int)$a->v;
```

Preparation selects `extract|identity`. The expected output is `R2`.
Both emission requests stop in shared lowering. A named nullable byte
reproduces the problem with either a present or absent value. An explicit
byte cast or a nullable destination passed the focused lowering controls.

The [field operand selector](../../../compiler/05_backend/lowering/numeric.php)
routes u8 to [byte_operand](../../../compiler/05_backend/lowering/strings.php),
whose conversion switch lacks extraction. The ordinary word path already
handles checked extraction before conversion. Review routing these writes
through that path, including absence, aliasing and failed publication.
No source change appears necessary.

**5,280 intended rejections have a different diagnostic.** All five instance
receiver forms reject compounds on bool and nullable bool fields with a
result RHS. [Field preparation](../../../compiler/04_analyze/prepare/prepare.php)
selects the direct path for numeric payloads and applicable append operations.
A boolean field falls through to the [result restriction](../../../compiler/03_parse/structures/common.php).
It advises extraction, although extracting the payload would still leave
an unsupported boolean compound. This is 5 receiver forms × 2 targets × 44
result shapes × 12 operators. The stage and location agree. The harness
keeps the reason mismatch visible. Review whether to diagnose the payload
operation consistently across destinations.

## 1. Publication and source policy

The [formation census](../../../compiler/tests/compiler_capabilities/scalar_writes/carriers.php)
uses typed producer returns and inferred local bindings with optional numeric
widths enabled as needed. Authored results can be available through composition
even when no named native specialization exists. The independent expectation
is frozen against the reviewed publication. Adding a specialization will
trigger a formation mismatch until the table is reviewed.

| PHS shape | Candidate | Available | Unpublished | Restricted |
|---|---:|---:|---:|---:|
| Plain | 9 | 9 | 0 | 0 |
| Nullable | 9 | 7 | 2 | 0 |
| Three result protocols with plain payload | 27 | 25 | 0 | 2 |
| Three result protocols with nullable payload | 27 | 19 | 6 | 2 |
| **Total** | **72** | **60** | **8** | **4** |

The publication lacks `?int8` and `?int16`. These two omissions also block
all six enclosing result shapes. Eligibility of the plain signed widths was
confirmed. The [sentinel rule](../../error_values_and_take.md#php-result-operations)
forbids bool and nullable bool in each of the two boolean sentinel protocols.
Ordinary `result<bool>` and `result<?bool>` remain eligible. All 72 formation
outcomes matched, including 60 native runs per backend.

The [result destination controls](../../carrier_slice.md#source-result-use)
reject 44 available result shapes in 18 local write forms and five declaration
contexts apiece. All 1,012 rejections occurred in preparation. The declaration
controls exercise reference parameters, struct and class fields, static
properties and namespace globals. They prevent counting invalid places as
operator failures.

## 2–5. Permissions, nullable writes and result reads

The [four responsibilities](../../type_use_modifiers.md#carrier-capability-responsibilities)
split the work. The result owns successful access. Nullable owns presence.
The [payload table](../../../compiler/tests/compiler_capabilities/scalar_writes/plain.php)
owns eager operator admission, execution and scalar conversions. Writable
storage adds rewrapping where needed. A result cannot authorize plain
replacement or lazy fallback. Plain and nullable RHS values use ordinary
assignment permissions, including same-carrier state copying.

The observer compares explicit result projection independently of nullable
extraction. A native result may encode the check in the conversion bit.
An aggregate records the original result on the operand before selecting
the inner conversion. A successful nullable result consequently has two
independent checks. The first audit exposed a mistaken assumption that
both representations use the same conversion bit. The corrected observer
uses both evidence sources, preserving the independent expected checks.

Each place starts with 18 potential destination shapes, 72 RHS shapes,
14 binary spellings and four unary updates. Of 18,216 candidates, 1,008
have a forbidden sentinel payload and 3,704 further cases require an
unpublished nullable specialization. Forbidden RHS shapes are counted first
when both reasons apply. These are counts of excluded combinations, with
formation tested separately. The remaining 16 destinations by type and 60 RHS
shapes produce 13,504 executable source probes for each of the nine places.

| Form | Programs per place | Expected rejection | Expected admission |
|---|---:|---:|---:|
| Plain replacement | 960 | 930 | 30 |
| Arithmetic and remainder | 4,800 | 1,840 | 2,960 |
| Power | 960 | 272 | 688 |
| Bitwise | 2,880 | 1,440 | 1,440 |
| Shifts | 1,920 | 768 | 1,152 |
| Concatenation | 960 | 960 | 0 |
| Lazy fallback | 960 | 946 | 14 |
| Prefix and postfix | 64 | 8 | 56 |
| **Total** | **13,504** | **7,164** | **6,340** |

All 121,536 write decisions reached the intended admission or rejection.
The 9,801 plain controls are included in this count. Every admitted case
was scheduled independently for C++ and LLVM. A blocked source stays in
the denominator even when isolated from its build group.

## 6–7. State, order and lifetime

All [597 additional behavior probes](../../../compiler/tests/compiler_capabilities/scalar_writes/states.php)
matched on each backend, including 183 expected process failures. These
are deliberate state partitions rather than every possible input value.

- Present zero or false skips a counted fallback. A same-carrier or null
  fallback can leave the destination empty. Copying an empty nullable
  preserves absence. Extracting it into a required int fails before storage.
- The result helper observes actual success before forwarding. Success with
  zero, success with null, a structured error, false and true sentinels are
  separately visible. A reached eager failure prevents the final store.
- An absent destination prevents RHS evaluation. A present byte at 255
  wraps on an increment or same-width addition. A wider RHS instead
  triggers checked write-back. Division by zero preserves the old value.
- Consumed steps distinguish old and new values. A captured field compound
  result survives a later field overwrite. Selected receiver identity,
  snapshots and mutations during exceptional exits have independent traces.

## 8. Verification and limits

The nine place partitions, formation probes, restricted destinations and
state traces have separate denominators. The PHP harness retains sources
and raw results under private temporary directories outside Git.
LLVM modules were verified before linking. Native outcomes include exit
status and both streams. The larger C++ exception batch initially exceeded
the build timeout. Smaller batches of 85 completed successfully.

Six existing capability fixtures passed on dev002. [Scalar fields](../../../compiler/tests/compiler_capabilities/scalar_field_writes.phs)
and [globals](../../../compiler/tests/compiler_capabilities/global_writes.phs)
cover receiver replacement, lazy fallback and failed stores.
[Numeric payloads](../../../compiler/tests/compiler_capabilities/numeric_payloads.phs)
and [nullable results](../../../compiler/tests/compiler_capabilities/nullable_results.phs)
cover ordered reads and nested state. [Generalized results](../../../compiler/tests/compiler_capabilities/generalized_results.phs)
and [carrier arguments](../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)
cover related transfer and admission rules. These fixture passes are separate
evidence. The pilot and plain stage replays also passed.

Scope is PHS scalar writes. Shared, unique and value are receiver modes.
The table does not establish ownership transfer, weak receiver admission,
all expression contexts, arbitrary alias graphs, string operations, indexed
storage, generics, mixed, dynamic, other source flavors or uint64 arithmetic.
Publication and lowering are stage gates. The harness does not independently
prove every binding or intermediate cleanup instruction.

### Final replay

| Main write table | Cases |
|---|---:|
| Rejected at the intended stage and location with the expected reason | 59,196 |
| Rejected at the intended stage and location with the boolean diagnostic difference | 5,280 |
| Admitted and blocked in shared lowering | 7 |
| Executed and matched on both backends | 57,053 |
| **Total** | **121,536** |

Each backend accounted for all 57,060 required executions. The seven blocked
programs remain red in the runner. No executed program differed from its
oracle. All 9,801 overlapping plain cases agreed with Goal 3. Including
formation, restricted destinations and the separate state traces gives
123,217 probes and 57,710 completed native executions per backend.

The final review checked saved inputs and byte-compared the backend result
files. For the main table, hash the concatenated raw results.json files in
PLACES order, including blocked records. The state table is hashed separately.

| SHA-256 scope | Digest |
|---|---|
| Write stage observations | `ce519a9700d1e3b46aa7439901b1b890982d53c4574481829e18b8fa9d79b462` |
| Write outcomes, either backend | `5c2ec22e76278e87876158028879f9632c5693b7034a26ca0bd651b2f85d4102` |
| State outcomes, either backend | `d412cf5f09965f9a5da219b54fd6601df8e8b8137b2a9dc2e0d2b39606565d7e` |
