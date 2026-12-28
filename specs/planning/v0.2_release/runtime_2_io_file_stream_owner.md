# Runtime 2 source file stream owner and falseable carrier

Doc Status: planning

The isolated I/O branch starts at joined
`8f8c630e4236acac7b8f1d196581c8dd57ce9c4e` with the private buffered
stdout selection. This proof connects an authored nominal
`file_stream` and `result_or_false<file_stream>` to real libc streams
inside one private ordinary archive. The proof exports only the
existing supported bool/string signatures. The public `io` alias
remains absent.

## Representation and lifecycle

A source-file proof declares `file_stream` as a nominal inline struct
with one private shared owner. Its owner body has one private
pointer-sized token. Layout is eight bytes at alignment eight for the
handle field and 32 bytes for the v3 allocation, including its 24-byte
owner control. The provider reuses normal v3 copy, active-alternative
replacement and final-release cleanup. There is no separate C++ runtime
owner in the Runtime 2 product.

The existing `authored-false-inline-record` path provides the tagged
return and first-out delivery. Its 24-byte carrier has a presence word,
the owned inline handle and the alternate word. Successful unopened
has presence set and a null handle. Ordinary false has clear presence
and constructs no live handle. The tagged return word is independent
of both and propagates cleanup and caller value preservation through
the existing failure route.

The preview source rules come from the
[stream API](../../stream_process_curl_modules.md#stream-io).
The preview PHS compiler rejects a bare `$stream file_stream;` as
requiring an initializer or `DefaultConstructible`. The internal
qualification uses an authored default solely to construct and test a
successful unopened payload. The preview's generated native C++
`result_or_false_file_stream` admits that same distinction when given
a default-constructed native handle. Extracting it and closing it
raises native `ValueError("stream is closed")`. That native C++ witness
passed independently. The nominal carrier's Runtime 2 storage size
is an observation for this experiment and carries no commitment to
the preview C++ storage layout or its use of atomic references.

The trusted publisher validates Linux x86-64 `fopen` and `fclose`.
Mode validation occurs before opening. The pathname NUL check occurs
before state allocation, and the empty shared owner is reserved before
calling libc on valid input. A failed open returns ordinary false and
retires the empty owner. Explicit close clears the state before
`fclose`; all owners observe closure. Final release closes exactly
one still-live owned stream. The token never crosses an ordinary
library signature.

## Installed verification

Select a disposable stdout target with
`python3 -B runtime_2/qualification/io_stdout/select_target.py "$stage" --file-stream-proof`
before compiler metadata and canonical text publication. The
[owner qualifier](../../../runtime_2/qualification/io_stream_owner/check.py)
publishes the proof archive, removes its build tree and consumes the
archive through the relocated ordinary launcher in debug and release.

| Case | Runtime 2 result | Matched preview observation |
| --- | --- | --- |
| Valid regular path, absent path, NUL path, fresh output file | Successful live, ordinary false preserving previous handle, ordinary false before libc open, and successful live followed by final release | Same PHS state checks and three host opens total. NUL never reaches `fopen`. |
| Explicit close through alias | Shared state becomes closed, and only one native close occurs | Same PHS result and host call count. |
| Operation on a closed or unopened stream | Exit 1, stdout `finally`, stderr `stream is closed\n`, no root catch | Closed alias matches native PHS. Unopened matches the published native C++ exception. |
| Invalid mode | Exit 1, stdout `finally`, stderr `unsupported stream mode\n`, no native open | Native PHS agrees, including the root catch behavior. |

The ordinary launcher links the exact archive without a native adapter,
application C++, or fallback. A host test interposer observes the
libc calls on the already-linked programs. A same-source no-host
two-unit probe also exercised returning the typed value from one
source unit and extracting it from another. That checks the normal
source ABI linkage but supplies no detached nominal declaration.

| Artifact | SHA-256 |
| --- | --- |
| Private proof generation | `793e69f3ab70975a974750147707a16049de765531c6387da0487dace44c12fc` |
| Archive | `c5f79eccb2265b82bf3976bc71857982d924ffeb6e6222bf17fbfa8907c4b6ff` |

## SDK Publication overlap

Changing the two-unit producer to
`export function provider(int $mode): result_or_false<file_stream>`
makes the installed library build reject `Unsupported export: provider`.
[Ordinary signature preparation and verification](../../../compiler/types/library.php)
only know the closed library value set. The current [record header
publisher](../../../compiler/types/library_record.php) reconstructs the
specialized generic-buffer record interfaces, without a nominal opaque
owner row. Both remain untouched by the proof.

The shared decision is a validated, package-owned canonical identity
for the nominal handle and a checked-return interface row that specifies
which pre-existing carrier transport the consumer may use. A loader must
validate owner lifetime, ABI, declaration origin, and exact target and
package generation before constructing any consumer type fact. The same
decision governs detached nominal results for file stamp and JSON, with
their respective payload lifetimes. Public aliases, module activation,
nominal declaration reconstruction, general file cursor operations, and
Unix endpoints remain separate work.

The joined source commit `b0975d79e` repeats the installed proof. Its
publication is `4c690675d5f393a82b596ae529a96d228071ce5d103431f4254e13d0af3f704c`
with the same archive SHA-256 as the isolated provider above.

The nominal publication gate must exercise three boundaries in addition to
this lifecycle proof. The SDK must reconstruct the canonical source
identity for the exact provider before body preparation, lower the existing
first-out tagged return using the validated producer layout, and let the
consumer own and release the returned payload after the provider source is
removed. Compare with the same-source build. Reject an unknown nominal
identity, a layout or lifetime contract mismatch, and a stale provider before
replacing the prior consumer build. Use the same published function signature
for producer and consumer so a nominal return cannot silently become an
unqualified pointer or an arbitrary structurally equivalent record.

## Detached nominal checkpoint

The opaque record profile now carries `result_or_false<file_stream>`
across an installed signature and accepts a synchronous readonly
`file_stream` borrow for close. The descriptor exposes one nullable
shared owner without publishing the provider's state class or methods.
The archived producer supplies the final-release descriptor. Simple C++
implements mode validation, alias state and cleanup with the existing
qualified libc bridge.

The selected proof installed publication
`eb383448d81837d5db7def34b138fb2f1f1ca8edb786dcf317edc3aec67573e4`,
archive `31b50432385225860d00b54352ef8ca58cc23566fdbe046e34b1427771c139c7`.
Relocated debug and release applications forwarded the typed result across
source units, retained an alias after a failed open, observed explicit
close through both handles, and released a final live stream exactly
once. The interposer also checked a returned, successful unopened
handle. Construction without an initializer, access to the private
owner and mismatched archive record metadata were rejected. Restoring
the matching publication recovered the installed build.

Public `runtime::io` needs normal catalog activation, the public names
and the remaining stream operations. This checkpoint exercises nominal
transport through the existing private file-stream target.

## Public I/O selection

On joined `d5d4f8754`, `publish_io.php` activates the normal
`runtime::io` alias without changing the base target ABI. PHP `fopen`
and `fclose`, and `io_open` and `io_close` through the general API,
use the shared authored stream provider. The compiler reserves their
non-root diagnostic states only for validated I/O publication and
selection. Clients without the I/O grant retain the base diagnostic table.

The [installed public qualifier](../../../runtime_2/qualification/io_stream_owner/check_public.py)
verified both aliases in debug and release after removing the provider
source. It checked ordinary false, prior destination retention, exact
shared close and final-release counts, invalid mode and closed-stream
unwinding, absence of private names, libc-only linking, and archive damage
and recovery. Publication
`2b7a27d95b174e93a45a4ab319580321db671949e6c7425e9974d0e636966545`
contains archive `917674f80af9a96e55c8ee2fbb1e9c615d2e2906368d49a338f6899625267451`.
The remaining stream operations still gate full Wide coverage.
