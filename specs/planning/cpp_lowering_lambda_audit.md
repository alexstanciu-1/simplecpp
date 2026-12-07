# Billing-small C++ expression and declaration audit

Doc Status: planning

Audited 2026-12-04 against the billing-small export for 87a725e91. The export
contains 233 translation units and 389 headers. Counts are lexical sites in
generated source. Comments and literals were masked for the expression census,
nested bodies counted separately and each counted lambda checked for immediate
invocation. Header counts below refer to unique generated files unless noted.

| Generated unit group | Units | Eager binary operand snapshots | Call or construction arguments | Coalescing | Collection initialization |
| --- | ---: | ---: | ---: | ---: | ---: |
| Model, entry and other | 97 | 1,792 | 0 | 0 | 0 |
| CSV | 93 | 1,625 | 766 | 0 | 0 |
| Handwritten billing | 26 | 714 | 185 | 171 | 1 |
| Billing workflow tests | 17 | 180 | 167 | 0 | 36 |
| Total | 233 | 4,311 | 1,118 | 171 | 37 |

All 5,637 counted expressions use the generated `[&]() ... {}()` form in a
.cpp. Each binary wrapper introduces two snapshot declarations. Its result is
boolean at 2,584 sites, string at 1,658, float64 at 44 and int64 at 25.
A result type alone cannot establish that its operands may be spelled directly.

## Candidates in order of experiment

1. **Nullable scalar field compared to a literal.** Across 93 models there
   are 372 copies of the precise shape in Product.cpp, comparing
   `scpp_self.orm_expect_existing` to true or false. A small inline nullable
   boolean equality operation could take the carrier once and test presence
   and value. For this scalar carrier also compare direct presence and value
   reads of the stable self field. Exercise absent, true and false, including
   the outer short circuit. Limit the direct rule to a stable receiver.
   The 93 comparisons between the nullable Id and persisted Id need a
   two-carrier truth table. See compiler/types/carrier.php and the binary
   fallback in compiler/05_backend/cpp/emit.php.
2. **Nested expressions in CSV.** 766 field writes each emit a replacement
   call wrapper and two concat wrappers for surrounding quotes, or 2,298
   closures (40.8% of the entire sample). TaxExemption.csv.cpp contains a
   minimal example. For a compiler-side experiment, lower the ordered
   initializations into a block at the append statement, keeping temporaries'
   original destruction boundaries and the original evaluation of the
   receiver. Compare with one reusable quoting function in the OpenM3
   generator as a separate application-side experiment. The compiler rule
   should also apply to ordinary handwritten statements. Check embedded
   quotes and NUL, empty values, a throwing producer, mutation of a sibling
   input, and that gated code still executes only on its original path.
3. **Constructor defaults and moved temporaries.** 167 argument wrappers
   containing generated defaults account for 1,369 named default temporaries.
   All 1,369 initialize from `{}`. The call emitter creates a variable and
   casts it to an rvalue even for omitted scalar defaults. Try a typed
   prvalue at a known by-value parameter first for trivial, nonthrowing
   defaults. Retain sequencing for explicit named arguments and defaults
   with observable construction, movement or destruction. usage_intake.cpp
   alone declares 109 of these defaults.
4. **Typed vector definitions in headers.** The 93 concrete vector headers
   occupy 484,443 bytes and contain 1,209 inline member definitions.
   Dev002 Ninja dependencies show 857 object/header pairs across 160
   objects, up to 38 such headers in one object. The shared PCH contains
   none of these concrete headers. Test moving identical capacity and
   traversal operations into the existing typed base where the layout and
   API allow it. Compare against out-of-line definitions for cold methods.
   Measure selective rebuilds, inlining and runtime performance. Emitting
   methods only on demand also requires persisted dependencies and stable
   definitions across translation units.
5. **Leave conditional and lifetime-sensitive paths for a separate proof.**
   170 coalescing wrappers start by retaining the receiver and one binds a
   local carrier. Substituting a call that eagerly evaluates the fallback
   changes behavior. Loops also emit 197 iteration limit/position setups.
   Initializing the counters once from the source limit and zero is a
   smaller experiment. Preserve the captured limit, owner lifetime and the
   cleanup on exit. There are also 6,902 maybe_unused attributes in .cpp
   files. Removing those has low priority given their diagnostic purpose
   and the lack of timing evidence.

## Qualification and acceptance

The current native probe tests integer divide and remainder with effectful
arguments, including zero-divisor failures. It records which operand ran first
and checks single evaluation. Either observed order qualifies. The eager
binary amendment permits native order, subject to defined C++ execution,
single evaluation, conversions and any enclosing expression's contract.
The observation cannot license a general left-to-right guarantee for C++
calls. Recheck a proposed emitted shape with aliased arguments, a throwing
conversion, competing effects, and owner destruction. Keep an ordered block
where the source requires an order. See specs/expression_evaluation.md,
compiler/docs/direct_lowering.md and compiler/docs/arithmetic.md.

Existing dev002 Clang traces at -O2 -j10 give per-object frontend times of
221 ms for usage_intake.cpp (60 lambdas), 216 ms for remittance.cpp (55),
199 ms for bank_import.cpp (17), and 118 ms for returns.cpp (67). These are
individual compiler invocations from the current-2 compile-only trace
directory. The five edited objects have their latest edit traces and the
other objects retain cold traces. Counts and durations alone cannot isolate
cost. Use usage_intake for constructor defaults, returns/remittance for
real edits, and a CSV unit for the nested expression experiment.

Change one shape per trial. Compare generated sites and bytes, per-unit
Clang frontend traces, untraced cold and five-file resident/restarted build
times on dev002, and native execution. Retain the five-object, one-link edit
and zero-action no-op checks. No alternative lowering was benchmarked in
this audit.

## Implemented experiments on billing-small

The nullable-bool carrier compares a literal with one evaluation of the
carrier. A synchronous append to a named local can evaluate an exact string
concatenation in nested statement blocks. Each operand has its own scope so
a call finishes destroying its argument temporaries before the following
operand runs. The native regression checks aliasing, a receiver reassigned
by the RHS, embedded NUL, exception order and observable destruction.

An omitted field with a trivial prepared type and an implicit default can
pass a typed value-initializer directly to its constructor. The other
defaults still use the existing sequencing. Concrete vector headers import
enabled capacity and standard traversal operations from their shared base.
Typed factories and configured traversal spellings remain available.

### Matched normal builds on dev002

Three paired trials at Clang -O2 and Ninja -j10 alternated the order of the
baseline and combined compiler. Each cold application build started with an
empty output tree, the existing generated OpenM3 model and a prebuilt
Simple C++ runtime. The five edited bodies were carrier_manifest,
contract_calendar, milestone_billing, remittance and returns. Each edit
replaced ten single-line exceptions with twenty lines carrying a changed
message. Timings are observed milliseconds, medians within each arm.
The native interval includes the link.

| Build | End to end, before → after | Native, before → after | Link, before → after |
| --- | ---: | ---: | ---: |
| Cold | 7,385 → 7,131 | 5,516 → 5,265 | 119 → 116 |
| Five-file resident edit | 1,023 → 989 | 853 → 816 | 114 → 118 |
| Reverse while resident | 992 → 965 | 841 → 815 | 117 → 119 |
| Reapply after restart | 2,759 → 2,655 | 844 → 812 | 117 → 116 |
| Resident no-op after restart | 97 → 96 | 7 → 8 | — |

Every edit compiled exactly those five objects and linked once. Other
objects and the PCH retained their file identities and timestamps. The no-op
performed zero Ninja actions. Every executable printed the expected workflow
success line. The benchmark checked the edited messages in the binary and
verified the runtime archive's digest, identity, size and timestamps across
each sequence. Three runs measure this fixture on this machine and support a
modest combined improvement.

### What changed the Clang workload

Each row adds one experiment to the preceding row. These counts use the same
five-file edit in every arm. Vector bytes and inline definitions cover the
93 concrete vector headers. The shared base is included in total C++ bytes.

| Enabled through | Lambdas | Named constructor defaults | Vector inline definitions | Vector header bytes | All generated C++ bytes |
| --- | ---: | ---: | ---: | ---: | ---: |
| Baseline | 5,637 | 1,369 | 1,209 | 484,443 | 4,436,482 |
| Nullable bool comparison | 5,265 | 1,369 | 1,209 | 484,443 | 4,381,798 |
| Scoped string append | 2,967 | 1,369 | 1,209 | 484,443 | 4,474,484 |
| Trivial constructor defaults | 2,967 | 1,318 | 1,209 | 484,443 | 4,470,760 |
| Shared vector operations | 2,967 | 1,318 | 279 | 163,962 | 4,154,363 |

The append spelling added 92,686 bytes of scoped, indented statements while
removing three lambdas per CSV field. All 51 qualifying constructor defaults
were float64. The remaining defaults keep their prepared lifetime and
evaluation order.

Median milliseconds of Clang's Total Frontend event across three sequential
replays of each object's Ninja command with its PCH. Profiling ran separately
from the untraced parallel builds. These numbers measure individual translation
units and cannot be summed to predict user wait time.

| Unit | Baseline | Bool | Append | Defaults | Vector |
| --- | ---: | ---: | ---: | ---: | ---: |
| Product.cpp | 47.1 | 46.0 | 47.0 | 45.9 | 45.5 |
| TaxExemption.csv.cpp | 44.3 | 44.1 | 41.4 | 43.3 | 40.5 |
| returns.cpp | 114.7 | 116.5 | 117.1 | 116.1 | 109.2 |
| remittance.cpp | 212.2 | 209.6 | 214.2 | 208.6 | 163.3 |
| bank_import.cpp | 188.5 | 187.2 | 183.4 | 184.4 | 133.7 |
| usage_intake.cpp | 200.4 | 203.1 | 200.8 | 202.4 | 160.0 |

Sharing vector operations gave the largest measured frontend improvement
on the handwritten units. Removing the nullable wrappers and a limited set
of trivial defaults gave clearer output with small, variable timing effects.
The field-layout check on the clean export also passed. Adding and reverting
a BillingRun field rebuilt four objects each time, verified the new default
17 from native code, and restored the original generated contents.

The separate executable measurement alternated before and after at every
launch, reversing the starting arm, in seven batches of 40 pairs. The
median batch mean including process startup and output collection was
2.403 ms before and 2.415 ms after. Batch means overlapped substantially.
This workload establishes no material execution-time difference.

The dev002 default suite passed 756 of 757 tests. The outstanding
compiler_launcher_native help-output assertion also failed on the baseline.
The focused native carrier, scoped append, generator parity and compiler
style checks passed. The Windows export was refreshed from the verified
unedited model. All 622 generated files matched by checksum.

## Nullable defaults and exact numeric comparisons

The baseline for these measurements already contains all four preceding
experiments. Defaults-only emits an absent nullable int64, float64 or string
directly at the generated data constructor call. Its empty carrier has no
payload, allocation or observable cleanup. Explicit field initializers keep
their existing sequencing. The combined compiler also lowers exact nullable
int64/float64 equality against a numeric literal, or a numeric local paired
with a field on a local receiver, to one carrier operation. Presence is tested
before extraction. Mixed-type conversions retain the prepared comparison.

Three dev002 billing-small trials per arm used Clang -O2 and Ninja -j10,
rotating arm order. Each cell gives median elapsed milliseconds as
end-to-end / native including link / link. The edit set and executable
checks are the same as in the preceding experiment.

| Build | Baseline | Defaults only | Defaults and numeric comparisons |
| --- | ---: | ---: | ---: |
| Cold | 7238 / 5312 / 118 | 7258 / 5277 / 117 | 7174 / 5245 / 112 |
| Five-file resident edit | 1000 / 824 / 116 | 994 / 811 / 118 | 1005 / 822 / 112 |
| Reverse while resident | 972 / 825 / 109 | 969 / 808 / 112 | 979 / 828 / 117 |
| Reapply after restart | 2632 / 813 / 111 | 2702 / 814 / 115 | 2724 / 833 / 115 |
| No-op | 97 / 7 / — | 97 / 7 / — | 97 / 7 / — |

Every edit compiled the expected five objects and linked once. Each no-op
performed zero actions. Each sequence preserved its runtime archive. The
workflow executable passed at each stage. Resident edit ranges overlap
(993–1012 ms, 985–996 ms and 991–1017 ms respectively).

The following are Clang trace milliseconds of frontend / LLVM backend work.
Each object was replayed three times with its own PCH. The five-object row
sums the per-object medians. Usage intake is outside that edit set.

| Objects | Baseline | Defaults only | Defaults and numeric comparisons |
| --- | ---: | ---: | ---: |
| Five edited objects | 609.3 / 1833.9 | 606.3 / 1808.7 | 606.0 / 1818.0 |
| usage_intake.cpp | 163.1 / 622.9 | 161.1 / 599.7 | 157.5 / 591.4 |
| returns.cpp | 108.8 / 516.0 | 108.4 / 513.9 | 107.5 / 516.9 |

Across the clean 622-file billing export, named constructor defaults fell from
1,318 to 406. There are 43 numeric helper calls and 42 fewer immediately
invoked lambdas. Total C++ source and header size fell by 79,120 bytes
(1.9%). All 622 files in the refreshed Windows export matched by checksum.

Usage intake dropped from 109 named defaults to 40 and from 60 lambdas
to 42. Returns dropped from 38 defaults to 16 and from 67 lambdas to 65.

### Owner lifetime in optimized returns.cpp

Replaying the Ninja compile with -S -emit-llvm preserved the production
-O2 flags and PCH. Application handle retain and release were inlined into
non-atomic loads and stores on application_control.count. Counting add-one
and subtract-one instructions whose results feed stores tagged for this
specific control-block field found 94 increments and 156 decrements across
the unit, including generated helper bodies. Of these, fn_add_return_line
contained 7 and 13. Both the baseline and combined compiler produced those
counts. Static branch sites include normal and unwind paths, which can be
mutually exclusive.

At the fn_issued_line call, the caller copies the live invoice into
owner_Invoice::require's by-value parameter. Optimized IR still checks
counter overflow and increments the strong count before invoking require.
On normal return it conditionally releases the parameter if its pointer is
still live. The out-of-line require checks the pointer and returns the owner
by move. The caller transfers the returned control/view pointers into the
fn_issued_line argument and clears the moved-from owner without a second
increment. Release paths check for the last strong owner, destroy the
payload, then release the associated weak count. The interesting experiment
is the checked by-value boundary across translation units; any change must
preserve the empty-owner failure, unwind cleanup and by-value lifetime.

### Single-site checked borrow experiment

An isolated billing compiler emitted one private implementation of issued_line
taking a const reference to the invoice owner. The existing by-value entry
delegated to it. Only add_return_line called the private entry directly with
its local invoice. This local holds a strong snapshot of OriginalDocument,
remains in scope across the synchronous call and cleanup, and cannot be
reassigned by the callee. The private entry checks the control pointer and
throws ownership_empty_access on an empty handle. The selected invoice line
still returns by value. The foreach receiver retains its own lifetime protection.

With the original Ninja -O2 flags, add_return_line calls the private entry
directly. The baseline separately increments the strong count and invokes
owner_Invoice::require before calling issued_line. The prototype removes
that call and its retain. The private entry's empty-owner branch survives.
The caller's strong increment/decrement sites fell from 7/13 to 6/10,
and the entire unit from 94/156 to 93/153. Multiple decrement sites
cover mutually exclusive cleanup paths.

Native probes linked each variant with the billing objects. An empty invoice
raised the expected runtime error. A successful lookup returned the same
line allocation with one new strong reference, released on leaving scope.
A duplicate position threw the expected billing exception during iteration.
Invoice and line counts returned to their expected values after unwinding.
Weak locks expired after the last strong owners were released.

| dev002 -O2 -j10, observed median ms | Baseline | Private checked borrow |
| --- | ---: | ---: |
| Cold application build | 7136 | 7113 |
| Five-file resident edit | 1006 | 999 |
| Resident reverse | 966 | 959 |
| Reapply after restart | 2686 | 2650 |
| No-op | 98 | 96 |
| returns.cpp Clang frontend | 108.1 | 107.3 |
| returns.cpp LLVM backend | 507.2 | 500.4 |

Three alternating build pairs ran the usual five-file edit. Each edit built
the five expected objects and linked once. Each no-op had zero Ninja actions.
The PCH was reused on edits and the runtime archive was untouched in each
sequence. All billing executables passed. Five separate paired object traces
measured the frontend and backend phases. Resident timings ranged from
980 to 1026 ms for the baseline and 980 to 1028 ms for the borrow. This
supports the ownership optimization at this site, with an inconclusive
five-file latency effect. The experiment used a fixture-specific emitter
in an isolated checkout; production lowering would need to establish the
lender's lifetime and absence of mutation or escape for each eligible call.

**Deferred debt.** Keep the by-value owner boundary in production. Revisit
checked borrowing when a runtime profile shows significant owner traffic
across hot calls. Use the invoice case to validate lender lifetime, empty
access and unwind cleanup before generalizing the optimization.
