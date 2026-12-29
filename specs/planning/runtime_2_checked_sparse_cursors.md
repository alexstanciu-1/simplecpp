# Runtime 2 checked sparse cursors

Doc Status: planning

The staged LLVM 2 compiler qualifies PHS generator traversal of
`SparseProbe<int,int>` through a single by-value producer input or its pinned
shared receiver field. The checked-in probe body uses the existing LP64
sparse owner and integer-pair product. The qualification source adds one
capacity observation and uses private linkage.

The installer publishes the provider as a content-addressed source generation.
An application selects it through the installation's `runtime::sparse-cursor`
catalog entry. The compiler checks the target ABI, package service and source
digest. It rechecks the digest on the bytes loaded for preparation and pins
the compiled source unit in the LLVM build manifest.

The host authorizes the exact provider source separately from the LLVM sparse
storage service. Application code and imported packages cannot acquire that
authorization by declaring matching methods. Preparation validates the
concrete argument types and the checked provider methods. Common lowering
verifies the physical sparse owner, its integer relocation-plan buffer and
the product layout. The existing producer frame stores the owned capture or
pinned shared receiver, traversal position and initial extent. Each advance
uses the provider's current live-slot search. Both qualified frame forms
retain the original and current bounds. The provider checks both extent and
occupancy before projecting a key or value. No slot address crosses suspension.

The staged fixture compares two cursors over the same initial rows. The
private capture still yields removed and replaced rows with their original
values. The live cursor skips a tombstone and observes a reused slot's
replacement. Growth relocates an entry past the initial traversal extent, so
the live cursor stops without delivering it. Abandonment drains each inner
guard and finally before outer cleanup. Checked byte delivery rejects 300,
retires the now-closed producer, and leaves 10 in the caller's prior output.

The isolated and ordinary launcher checks record the outputs and diagnostics,
inspect LLVM for both bounds and checked projections, and verify rejection
and restoration of the staged output. The launcher check exercises debug
and release. Damaged, missing and service-incompatible provider inputs
preserve the prior executable. Republishing changes the pinned generation
and returning to the original generation restores its emitted artifacts.
Pinned native preview
backends provide the independent physical traversal oracle through explicit
checked provider calls. Both previews agree on the mutation, relocation and
abandonment traces, and preview LLVM also agrees on checked delivery.

The detached launcher fixture relocates a published SDK with its publisher
and seed removed. In debug and release, a single private cursor skips a
removed slot and yields the surviving row. The LLVM manifest pins the
selected provider source generation, and the frame uses the same checked
live-slot protocol. An ordinary archive with the same package name works as
a path dependency. Selecting it at the runtime sparse catalog entry fails
before linking and preserves the previous executable and LLVM manifest.
Restoring the source generation reproduces the prior outputs and artifacts.

The installed source receipt authorizes sparse operations on a verified
source unit. A detached native archive would need an independently verified
binding from the selected generation to the concrete provider specialization,
checked traversal entries and owner copy and drop behavior. The consumer
would also need an archive pin in its build manifest and validated physical
facts for its frame. The current ordinary archive metadata supplies no such
binding.

This evidence is limited to the explicitly selected PHS source provider,
plain integer pair and existing scalar producer profile. Exported generic
sparse archives, managed or arbitrary element descriptors,
runtime-selected layouts, writable traversal, source-level synchronous or
async sparse `foreach`, arbitrary captures and the other source flavors
remain open. The ordinary private sparse method check continues to
qualify storage independently of cursor traversal.
