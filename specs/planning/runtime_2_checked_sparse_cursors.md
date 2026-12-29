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

On `0e3f38f0e`, the relocated source control passed with exact provider pin
`1c76473dc1e3a92b70be4c235448c0ca0ca4d84d8e3d419064f56b575205864b`.
The checked provider can produce the existing legacy `physical32` projection
metadata with all four ordered traversal entries. The Runtime 2 tagged
publisher and ordinary package verifier both reject this layout at
`Invalid Runtime 2 record interface: SparseProbe`. The current typed cursor
authority still requires the installed source declaration. Separately
linking the extracted provider methods into consumers prepared with that
source reproduced `5:15` in Debug and Release. This verifies physical linkage
and leaves installed archive type admission open.

Alpha approves a detached archive for the verified `SparseProbe<int,int>`
specialization. The receipt must bind the ordinary pinned archive generation
to the concrete specialization, physical shape, four checked traversal
entries, and owner copy and drop operations. Preparation verifies those facts
before common lowering uses them. The archive witness must run in installed
LLVM 2 Debug and Release with the provider source removed. It must cover
by-value snapshots and alias mutation through borrowed traversal, including
removal, slot reuse, relocation, and reset. A mismatched receipt must preserve
the warm executable and manifest. Restoring the verified generation must
recover the application.

The current source-provider control on the corrected Core SDK at compiler
`3038b78c232d94bce22050ea78b14adf0e47b0c2` uses source publication
`c4a7b86df57326c13761f15fcc096fb577f42d2fb01d16d116d13ec234ac0b7e`.
Both installed modes matched the nine synchronous cases against both native
previews. Seven snapshot and five alias-mutation allocation denials per mode
left zero counted live allocations under ASan and UBSan, with leak detection
disabled. The existing installed provider integrity, edit, and restoration
controls also passed. This is the source control for the detached archive.

## Ordinary synchronous PHS traversal

The installed launcher at `55ebbb744` rejected `foreach` over a separate
unit's by-value `SparseProbe<int,int>` parameter with
`Foreach requires an iterable collection`. Ordinary read-only PHS traversal
now uses the same verified source provider and copied integer keys and
values. Common lowering keeps the original extent, validates that the
provider advanced and rechecks the live extent before the provider
projects an occupied slot. The ordinary loop uses lexical cleanup without
a producer frame. LLVM inspection found the progress and both bounds in
each consumer, followed by checked provider reads.

With provider pin `1c76473dc1e3a92b70be4c235448c0ca0ca4d84d8e3d419064f56b575205864b`,
the installed Debug and Release launcher matched six cross-unit outcomes.
A private snapshot retained its old rows while an aliased source changed.
The pinned shared field observed a reused slot, stopped at the original
extent after relocation and stopped when reset. The fixture also checked
`break`, `continue`, guard destruction and `finally`. A failed cast of a
row value preserved 10 in the prior byte destination. Provider damage
preserved both warm executables and manifests. Application edits and
restoration matched fresh builds. Both executables linked only libc.

Independent preview C++ and preview LLVM comparators used explicit checked
provider calls against native archive publications
`7dee52feaf42e5738a72d2b701e7a7e0449d21062629ab469ce4df92d523c3d7`
and `96202ecb2c3c76359771c5af107210a6eb3aa6e096a1aa300ba4a2c082f7bbb5`,
respectively. Both matched all six outcomes. In each installed profile, ASan
and UBSan plus the counted allocator exercised all seven allocation denials
on the snapshot path and all five on the aliased mutation path. Each run
ended with zero outstanding counted allocations. LeakSanitizer was disabled
in the local environment.

### Const-reference traversal

At `6a933ed45`, passing `const SparseProbe<int,int> &$table` across source
units and iterating it failed with `Cannot write through read-only reference:
table`. Preparation now admits the four synthesized reads under the existing
verified source provider receipt. It checks each method's prepared receiver
effects, including forwarded calls. The ordinary method rule still rejects
written method calls through a const view. Both profiles reject republished
provider generations with a direct or forwarded write from the capacity
observation and preserve the prior executable and manifest.

The const view borrows the caller's whole slot. In three additional traces, a
writable parameter borrowed the same field and removed the current row. The
body still received its copied key and value. The next visit observed a reused
slot, or stopped after growth relocated the remaining row beyond the initial
extent, or stopped after reset. Debug and Release kept progress and both
extent comparisons before checked slot reads in the emitted LLVM. A failed
cast through a const view preserved the prior byte destination and unwound
through `finally`. Both native preview comparators matched all nine traces
using explicit checked calls on the writable alias for the const-view loops.

The evidence covers the explicitly selected PHS source provider and its
plain integer pair. Generalized sparse archive export, managed or arbitrary
element descriptors, runtime-selected layouts, writable iteration,
async sparse `foreach`, arbitrary suspended
captures and the other source flavors remain open. The private sparse
method check continues to qualify storage independently of traversal.

## Detached archive publication

The installed sparse publisher accepts `--archive` for the same catalog
entry. The ordinary package interface binds one archive's digest, the
tagged ABI, the exact `SparseProbe<int,int>` specialization, the physical
owner and integer-pair layout, the four checked entry identities, and the
compiler-generated owner copy and drop contract. The installer remains the
authority for that receipt. The loader rechecks the exact generation and
the LLVM manifest pins the verified archive in its link inputs. Preparation
rebuilds the declaration-only header and common lowering keeps progress,
initial extent, live extent and cleanup. Written methods through a const
view still reject. Lowering uses the existing 40-byte owner with a 24-byte
sparse header and 16-byte relocation plan, with two eight-byte row words.

The relocated SDK passed nine synchronous and four generator traces in
Debug and Release after the publisher, seed and old source generations were
removed. Link manifests contain a verified static archive and an empty
declaration interface unit. The executables depend only on libc. An ordinary
path dependency cannot select the receipt. A missing receipt, a corrupted
archive and re-pinned receipts with mismatched specialization, layout,
ownership, archive digest or traversal entries preserved both previous
executables and LLVM manifests. Restoring the original selection recovered
the LLVM artifact hashes and byte-identical executables. Instrumenting the
same published IR with ASan and UBSan passed seven snapshot and five aliased
mutation allocation denials per profile with zero tracked live allocations.
LeakSanitizer was disabled in WSL.

[Detached archive qualifier](../../runtime_2/qualification/sparse/check_archive.py)

## Stock source and detached archive replay on `db230d59a`

A fresh stock Core installation from
`db230d59a40ffa81a08092093037b2ca601eb8fc` with
`--boxed-sdk --cooperative-async` matched all 341 compiler inputs. It
registered `runtime::sparse-cursor` for explicit application selection,
with source receipt
`c4a7b86df57326c13761f15fcc096fb577f42d2fb01d16d116d13ec234ac0b7e`
and source hash
`b9e8dbdc2b2b00d6395338a3635ed7e69695f6b9b0c484983b733b975e1ce51a`.
The ordinary installed source qualifier passed both build modes. Omitting
the module, supplying an unsupported specialization, damaging source
or receipt, and attempting to select the provider from a library all
preserved the previous products.

Running the shipped publisher with `--archive` selected
`6b9ff41f528d50faa4027d9d9c0224b1f2965ae613eb45504e257dde3f2c1035`
with archive
`a282246967e90a41bfb82490816ccc5cc5ce4246462b95749a6acf1e08e122c4.a`.
The stock catalog stayed
`ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`.
The nine synchronous and four generator traces passed per build mode after
relocation and removal of the seed, publisher, and source generations.
Re-pinned layout, ownership, archive and entry mismatches, archive damage,
and untrusted selection preserved both warm products. This run used the
existing descriptor and mismatch controls and did not rerun allocation
instrumentation.

The additional two-unit witness returns an owned `SparseProbe<int,int>`
from a producer. Both installed provider forms and both pinned native
previews matched these outcomes. The native comparison uses the same
source operations with traversal expressed as explicit checked provider
calls. The direct temporary is named once before those calls.

| Case | Exit | Stdout | Diagnostic |
| --- | --- | --- | --- |
| Replace the caller's prior value and walk the returned rows | 0 | `\|0:10\|5:15` | |
| Producer throws while preparing the replacement | 1 | `\|0:90` | `producer denied` |
| Walk a returned temporary and observe the original value in `finally` | 0 | `[0:10][5:15]\|0:90` | |

Switching source → archive → source → archive via the ordinary publisher
in the same SDK and application directories preserved those three
outcomes in Debug and Release. Each restored provider matched its earlier
executable bytes, source map, LLVM artifact hashes and link inputs.
The separate detached run established that the archived client needs
no provider source. A neighboring `result<SparseProbe<int,int>>`
return was denied at specialization by both native emitters and both
installed provider forms. No native-positive transfer gap was observed
in these cases. No installer default, descriptor or application selection
changes accompany the replay.

```bash
WORK=/tmp/scpp-r2-sparse-stock-replay.IzG3879X
XDEBUG_MODE=off python3 -B runtime_2/qualification/sparse/check_installed.py \
  "$WORK/source" /tmp/scpp-r2-stock-sparse-recheck --installed
XDEBUG_MODE=off python3 -B runtime_2/qualification/sparse/check_archive.py \
  "$WORK/core" /tmp/scpp-r2-detached-sparse-recheck
```

[Source replay](/tmp/scpp-r2-sparse-stock-replay.IzG3879X/source.log) ·
[Detached replay](/tmp/scpp-r2-sparse-stock-replay.IzG3879X/archive.log) ·
[Native and installed return comparison](/tmp/scpp-r2-sparse-stock-replay.IzG3879X/return-probe.log) ·
[Retained provider switching](/tmp/scpp-r2-sparse-stock-replay.IzG3879X/switch.log) ·
[Stage attestation](/tmp/scpp-r2-sparse-stock-replay.IzG3879X/attestation.log)
