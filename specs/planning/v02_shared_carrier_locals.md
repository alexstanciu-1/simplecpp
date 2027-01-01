# SG51–SG58 independent local storage and carrier delivery

Doc Status: planning

Baseline ce0b85512 on codex/writable-projections. Follow the generic,
carrier and evaluation contracts for PHS, Runtime 2 and LLVM 2.
Keep the native port on hold. Retain the SG43–50 physical maps,
projected delivery facts and explicit specialization.

## Planned gates

P refers to compiler/04_analyze/prepare and L to compiler/05_backend/lowering.

| Gate | Decision owner | Verification |
| --- | --- | --- |
| SG51 | Inspect signature and local preparation, stage SDK and reproduce | Separate A and B files and compare ordinary, shared and explicit modes |
| SG52 | P/operation_requirements and prepare classify self-contained locals | Vary only the declared result and preserve conversion and observation rules |
| SG53 | P/storage_requirements, input_requirements and record_projection publish payload requirements | Named, literal, selected and call producers, checked and nullable state |
| SG54 | L/optional_records, field_places, handlers and records initialize, extract and forward | Observe success, absence, error, take and lazy arms once |
| SG55 | P/signature_requirements and committed provider maps | Permute binders and independent inputs, preserve compact baselines |
| SG56 | Existing descriptor and carrier cleanup | Managed values, partial failure, cancellation, LLVM verification and Valgrind |
| SG57 | Generic comparison and edit fixtures | Definition counts, unchanged callers, failed edits, repair and fresh equivalence |
| SG58 | CMake, inventories and qualification | Strict scans, dev002 supported default and shared/storage matrices at 24 jobs, commit and push |

## Baseline

With an identical checked vector local, extraction and caller, the plain
vector result failed at element.local_type and the checked vector result
printed 7. A scalar result also failed in preparation. Symbolic checked
and nullable inline locals under an integer result failed there too.
The named symbolic owner under a checked vector result reached lowering
and failed on the name used for extraction. The local classification
excluded aggregate carriers. A matching enclosing result could instead
supply an incidental binder and layout. The lowering implementation used
that result's payload and layout even for independent local occurrences.

## SG52–SG55 decisions

A closed carrier now derives ordinary local eligibility from its payload
after the symbolic check. The existing declaration mark and initializer
publication are reused. The result convention no longer determines
whether the local can use ordinary storage. The fixed vector, checked
vector, integer, nullable integer and checked integer result variations
all delivered 7.

An open carrier retains ordinary state and error handling. Its payload
uses the existing compact owner contract and an operation-owned provider
request. The full wrapper selects its layout. The same payload can occur
under both wrappers in one body. The previous single payload field,
derived only from the enclosing result, could select the wrong layout.
A direct checked call could even receive a 24-byte destination for its
32-byte result. An absent nullable call and an error result now fail at
the success check before accessing the payload.

Preparation promotes a provisional plan only when an operation needs
projected storage. Captures and locals now share the promotion path and
preserve earlier binder demands. The existing summary commits physical
places after operation publication. No new traversal, fallback to
specialization or change to the 60 baseline physical signatures was
needed. The retained comparisons include unused leading storage, a fixed
callable, and swapping the payload and independent byte binder positions.

L/optional_records and handlers now use a layout-specific descriptor for
both local and pending storage. Extraction checks presence once and
acquires through the payload descriptor. Direct calls first receive the
whole wrapper. Coalescing evaluates only the selected source. The same
owner access supplies a live receiver for indexed reads and writes.
The checked take operation publishes its input and output obligations
for statements and expressions. Fresh projected destinations start with
a guarded empty owner. A successful take replaces it, so taking again
from a copyable result observes the original state.

## SG56 and SG57 evidence

Nullable reassignment completes the next value before detaching the old
owner, publishes the replacement and retires the detached owner. Managed
string snapshots remained independent after replacement and indexed
writes. A failure during the second element preserved the prior vector
with trace `Xstop|1|true`. Item replacement produced `D42D22`. Cancellation
preserved the prior caller value. Focused Valgrind checks covered the
12 shared boundary cases, six replacement cases, repeated take, error
observation, managed extraction, selected outcomes and pending returns.
The fallback trace `LLF` shows two calls and one fallback across presence
and absence.

Eleven retained edits matched fresh compilation with 12 distinct verified
LLVM units. The caller stays unchanged as the body switches between fixed
and symbolic locals, swaps same-arity field addresses, uses both fields,
changes the carrier, fails and recovers. The test checks physical provider
order, call arity and emitted field identity.

## Boundaries

Result reassignment, whole-result copying and unobserved indexing retain
their source diagnostics. A directly initialized local such as
`$r result<vector<int>> = new Exception("bad");` is subject to ordinary
initializer conversion rules. The string and symbolic equivalents failed
before lowering in all three modes. A helper returning the error and a
local observing that result are covered. This work reuses the supported
single compact owner payload. It does not publish new keyed or arbitrary
nested carrier layouts, result parameters or a broader source contract.

## SG58 qualification

The supported dev002 scope follows SG50. The default Clang preset with
the host flag override and PHP 8.5 published the Runtime 2 SDK. At 24
jobs all 135 SDK default tests passed in 14.06 seconds. All 43 on-demand
shared and storage suites passed in 163.52 seconds. They include the
previous SG43–50 controls, 120 local carrier comparisons and 36 boundary
comparisons. Nine local comparisons require source diagnostics. The
executable cases check LLVM, observed behavior and definition counts.

The first supplemental run saw the old retirement ledger. After staging
the reconciled inventories all 15 supplemental checks passed. Both strict
scans covered 467 units with zero migration sites or errors. Style passed
on 723 PHP files. The inventories cover 216 static decisions, 175 route
reasons, 1,651 live and 366 retired sites. Both location checks were clean.

The focused preparation sample measured 1.038 ms before and 1.062 ms
after, with process peaks of 21,015,632 and 21,025,136 bytes. These are
frontend samples only. No end-to-end performance claim is implied.
Five dev002 preparation medians ranged from 0.625 to 0.878 ms with a
21,238,712-byte process peak. All ten default cases over three seconds
under load passed in isolation. The same seven pre-existing suites as
SG50 remained above three seconds. No existing test was moved.
