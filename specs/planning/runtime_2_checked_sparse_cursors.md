# Runtime 2 checked sparse cursors

Doc Status: planning

The private staged compiler qualifies PHS generator traversal of
`SparseProbe<int,int>` through a single by-value producer input or its pinned
shared receiver field. The checked-in probe body uses the existing LP64
sparse owner and integer-pair product. The qualification source adds one
capacity observation and uses private linkage.

The host authorizes the exact provider source separately from the LLVM sparse
storage service. Ordinary projects and imported records cannot acquire that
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

The staged check records the exact outputs and diagnostics, inspects the
unoptimized LLVM for both bounds and checked projections, and checks
rejection and restoration of the staged output. Pinned native preview
backends provide the independent physical traversal oracle through explicit
checked provider calls. Both previews agree on the mutation, relocation and
abandonment traces, and preview LLVM also agrees on checked delivery.

This evidence is limited to the exact private PHS provider, plain integer
pair and existing scalar producer profile. Exported generic sparse archives,
ordinary launcher admission, managed or arbitrary element descriptors,
runtime-selected layouts, writable traversal, source-level synchronous or
async sparse `foreach`, arbitrary captures and the other source flavors
remain open. The ordinary private sparse method check continues to
qualify storage independently of cursor traversal.
