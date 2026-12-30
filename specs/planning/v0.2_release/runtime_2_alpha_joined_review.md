# Runtime 2 Alpha joined review

Doc Status: planning

This review branch starts at coordinator commit `e7f402860`. It brings the
committed worker code into one checkout before Alpha promotion review. The
default compiler and runtime selection on the production branch still requires
its own approval and qualification.

[Qualified Alpha text-build integration](#qualified-alpha-text-build-integration)
· [Prior Alpha go/no-go](#alpha-go-no-go)
· [Optimized product and qualification evidence](#optimized-candidate-functional-result)
· [Prior frozen qualification and rollback evidence](#frozen-alpha-functional-qualification)

| Area | Joined code | Qualification boundary |
| --- | --- | --- |
| Results and generics | Fixed-prefix derived exceptions through existing result layouts and descriptor-driven Integer forwarding | Cross-unit result identity, cleanup order, final release and installed Integer forwarding have focused gates. All five preview Result dispatch modes now pass through the installed launcher in debug and release. A failed PHP scalar Result Elvis preserves the prior destination and skips the fallback. |
| Collection cursors | Producer-specific typed frames, dense vector snapshots, live vector fields and four-buffer integer hashes | The stable private vector may omit the current-extent check. A mutating or live receiver and every hash cursor keep checked reads and both extent checks. The trusted LP64 integer-pair sparse fixture passed copy, relocation, tombstone reuse and failed checked reads. A staged trusted-provider harness also passed source-level private and borrowed sparse cursors across removal, slot reuse, relocation, and rejected byte delivery. The ordinary launcher can explicitly select and pin the checked sparse source provider. Pin rotation, corrupt and missing provider rejection, and restoration passed in both profiles. General sparse adapters, archives, managed and runtime-selected layouts remain open. |
| Nullable collections | Compact vector and hash owners with exact synchronous whole-slot borrows | The unchanged preview borrow fixture passed in debug and release. A cross-unit test shares a readonly and writable vector slot alongside a value snapshot, then clears a borrowed hash field through a throwing call. Both witnesses passed ASan, UBSan and leak detection. Compact nullable integer vector elements now use the same 16-byte layout in a vector or hash. All 37 modes of the unchanged nullable collection fixture, including nullable string byte access, match installed preview expectations in debug and release. Canonical string emptiness uses byte length and keeps checked failure on absence. |
| Boxed tables | Materialized v5 and the separate packed-history SDK | Focused qualification covers mixed copy-on-write, dynamic aliases, boxed JSON, fields and record Elements, keyed literals, plain indexed writes and compounds, and detached by-value and reference calls. Earlier catalogs retain their own ABI. Append and the explicit boxed SDK installer pass focused checks. Default activation and the remaining boxed API rows remain open. |
| Cooperative async | Authored scheduler and direct LLVM 2 frames for words, staged unique, string, and Result values | All eight unchanged managed modes passed through the ordinary installed launcher in debug and release with explicit private profile selection. The canonical text unit and optional text archive keep independent pins. Heap-backed text and failed `result<string>` delivery passed both `await` and `async_wait`, including a suspending `finally` that replaces a pending exit. The nine text delivery modes also passed ASan, UBSan and leak detection. Nullable text passed eight further installed cases in debug and release, preserving absence, present-empty, heap text and the prior destination when a suspending finalizer throws. Ordinary opt-in SDK installation now preserves the existing source and manifest admission. The approved permanent host-wait policy now retires suspended frames and raises a checked caller error. Installed catch, synchronous finally, prior destination and ordinary wake behavior passed focused checks. |
| R04 | Qualified POSIX host bridge, authored admission and partitioning, scalable worker frames, and authored result delivery | Installed fixed segment batches dispatch through the authored process pool. A three-job batch built by the installed launcher preserves the prior inputs and result on second-thread startup failure, reuses the already started worker on retry, and joins both workers once at shutdown. The injected-failure probe runs the same built executable with a host observer. Runtime-sized fixed-width vector grants now use ordered, checked snapshots with one stable allocation per nonempty repeated entry. Installed runs passed serial, sleep and active waits, zero jobs and snapshot overflow before dispatch. The isolated slab qualification matched 46 native cases and balanced 144 injected allocation failures. The installed fixed-batch proof with a private observer forced completion 2→1→0 in both wait modes. Errors 1 and 2 were released exactly once before error 0 was selected. Error 0 was released after reporting. A failed result allocation after join preserved the prior result and committed writes. Canonical integer-vector batches now accept published `segment_range` grants. The installed range proof covers checked partitioning, ordered arguments, late backing growth, zero bounds, and both wait policies. Plain inline-record vector grants passed 18 focused outcomes across sleep and active waits. The installed pool snapshots numeric and Boolean inline bindings. Canonical hash grants for integer and text keys with scalar or plain inline record values pass focused checks. Managed value layouts remain open. |
| R05 launcher | Catalog-independent help and version, with normal compile diagnostics | The relocated launcher reported a missing type registry through the JSON diagnostic and resumed execution after restoring the same registry. Full Core and Wide parity remain open. |
| Core publication | Verified Core fields generation bound for ordinary installed source libraries | The relocated generic client passed from source and detached archive. The selected fields generation was verified, and corrupt or mismatched archives failed before execution and recovered after restoration. Full Core and Wide matrix qualification remains open. |
| Wide queue | All twelve published module aliases available for selection | The selection witness and installed composites passed. Remaining API coverage and frozen-matrix replay are tracked in the [Wide report](runtime_2_r05_wide_queue.md). |
| Wide regex | Typed scalar, matching, grep, filter, replacement and callback profiles | Installed focus includes numbered and named single matches and both match-all orders with plain, nullable, offset, and nullable-offset outputs. Earlier archive admission and rollback replayed. Fixed-order typed helpers and both status-only calls are installed. Packed-history boxed matching and single-pattern callbacks passed. Boxed grep and filter passed. Ordered boxed callback patterns and tables pass focused checks. |
| Wide datetime | Installed `dt_format_now`, `dt_parse`, and separately published PHP `strtotime` through normal `datetime` selection | Local parsing matches preview timezone and epoch `-1` behavior. `strtotime` adds the verified system math dependency only when needed. Alpha retains the approved catchable `dt_format_now` failures. |
| Wide stdout | Normal `runtime::io` installs owned and borrowed file-stream handles | The installed launcher passed text and word echo ordering across source units, byte and line I/O, shared alias closure, flush failure and all five CSV write arities. Detached archives built with the new stdout contract share the executable’s output policy. Legacy echo archives need republication. Linux Unix endpoint I/O also passed the installed gate. |
| Wide curl | Typed options, transfer, reset, and checked shared diagnostics | Materialized v5 adds both information APIs. The packed-history profile adds the mixed option and rejects older incompatible producers. Default boxed activation and frozen replay remain open. |
| Wide process | Installed RSS observations, shell, managed children, channels and fragments | Binary capture, launch and wait outcomes, descriptor cleanup and snapshot rollback passed focused checks. Replay the published operation matrix on the frozen candidate. |
| Wide JSON | Scalar and boxed codecs, documents, nodes, pull readers and generated data-record decoding | The installed reader handles recursive schemas and qualified inline and shared children with authored cleanup, including inline and class-owned vectors of staged rows. Structural encode uses typed visitors and verified scalar encoders. Remaining boxed and structural rows and default activation stay open. |
| Text optimization | Opt-in canonical text archive with the IR fallback retained | The dev002 run with base `a6cc51e5f` and archive `76141a0e3` recorded 63 passes, one failed standalone gate and 16 dependent skips. The corrected base `2606b2041` with archive commit `7568c8947` finished on dev002 with all 80 gates passing and no skips. The passing suite includes 923 sanitizer runs, the portable text fallback and archive parity, artifact audits and the launcher comparison. |

Use the [staging instructions](../../../runtime_2/README.md) to create a fresh
installation. The cooperative and boxed qualification flags can select either installation
independently or compose both in one disposable SDK.

On joined source commit `38b127fd8`, WSL passed the installed async, fixed and runtime-sized worker, scalar Result, and launcher recovery probes. On `1d05c572d`, the installed fixed and slab-based repeated worker batches and trusted sparse checks passed. On `e438086a8`, WSL passed the nullable borrow controls, installed after-join proof, trusted sparse cursor harness, and relocated Core fields and generic archive checks. On `d1ccf0a26`, the full nullable collection fixture matched all 37 expected traces and linked only libc. On `74ec02279`, WSL passed the installed managed async, sparse source provider, and integer-vector range grant probes. The full Alpha remains a no-go for promotion.

The remaining review gates include the published core and wide support matrix,
the outstanding R01–R05 and RT1 rows, and dev002 qualification of a fully
composed candidate. Dev002 paused the exact `840231daf` replay at the installed fields boundary. Eight focused gates and 34 reviewed gates passed with zero recorded failures. This is a partial run.

## Functionality work from `8f8c630e4`

Three isolated WSL lanes are active. Wide runtime services start with I/O
and process, including the ordering of `echo` and writes to stdout. The
second Wide lane starts with regex and tracks the dependency and API
requirements of the remaining modules. The SDK lane owns normal publication
of boxed `mixed` and `dynamic`, followed by cooperative async activation.
The coordinator tracks integration, existing R04 and sparse checkpoints, and
the preview coverage inventory. A shared ABI, descriptor, or publication
change has one owner at a time.

Author policy and algorithms in Simple C++ when it can express the same
behavior without a downside. Use direct LLVM for physical lowering and
qualified boundaries that need it.

Each slice needs a normal installed entry point, focused success and failure
checks, and an exact source and provider pin in its handoff. Run a focused
composition check when slices share a provider or ABI. The Wide inventory
continues to require all twelve published modules and their preview APIs.

On `63b631912`, the installed boxed archive and privately selected stdout
composition checks passed. The filesystem touch slice passed both names and
preserved content and access time while updating modification time.

On `b28fc4005`, WSL passed the installed scalar regex probe against
provider `f0b64f1a46bc17e37c8a27dfd54aaf1b36f0e108d8107b122c0ac30686320543`.
Debug and release built and ran through the installed launcher. Removing the
module selection or requesting the private engine or an unpublished PHP name
was rejected. Corrupting the engine archive was rejected before replacing the
previous product. Restoring the archive recovered the same link inputs.
The application manifest declared no native sources or fallback inputs.
The detached boxed archive probe on the same staged compiler also passed,
including all 15 counted allocation failures and profile rejection and recovery.

On `20f1bf196`, the installed filesystem archive added `fs_copy` and PHP
`copy`. Publication `d2ccc7cde5573e17ddc3bcb936b439e480d1d3d283b9f54ef989f297de3306c1`
contains archive `fc219f740835fba288c9314279d2a521175493a8472f1cec7240ddcc464f8f6c`.
The focused installed filesystem suite passed, including relocation and archive
recovery. Debug and release passed both aliases without native application
inputs. The copy witness covered binary and empty content, symlink following,
identical files and hard links, nonregular files, and invalid paths. Clang
with libc++ confirmed the preview permission distinction between newly created
files under umask and overwritten files. A separate injected I/O probe passed
interrupted reads and writes, short writes and zero-write failure in both
profiles. The scalar regex probe also passed against the updated target with
publication `e5cea853547769d58331d838a06ef87d5ca0c0c3e50e2864b3dc7cd87f72a7f7`.

On `b0975d79e`, the private file-stream proof passed in relocated debug and
release consumers for publication
`4c690675d5f393a82b596ae529a96d228071ce5d103431f4254e13d0af3f704c`.
The archive bytes match the isolated worker generation. Carrier geometry,
successful unopened versus ordinary false, alias invalidation, and exact
libc open and close counts passed. The ordinary consumer still enters via
scalar proof functions. The [file-stream report](runtime_2_io_file_stream_owner.md)
records the missing detached nominal signature support.

The boxed qualification on `82a04d0e0` passed 23 allocation failures in
`private-boxed-string-keys-v2` and 15 in the existing v1 profile through
relocated archives. The v2 fixture checks borrowed lookup, replacement,
key normalization and value order. The v1 and v2 catalogs reject each
other's incompatible boxed generation and recover after restoration.
Separate ASan, LSan and UBSan runs passed on the isolated worker commit
`689691542`.

The joined `5654492e6` consumer selected regex, datetime and filesystem in
one installation in debug and release. It produced numbered captures,
formatted current local time and copied a binary file. Link manifests
contained only installed archives and no application C++ or fallback.
The separately replayed numbered and local-now checks passed missing or
corrupt archive recovery. The selected regex publication is
`375ab32d7db2806debd07383451ede4f234a8f37bd3ee9ecef760ee15334856e` and the
local-now publication is
`835f648b70c9355e9c40958083436a1281268920ac010dd34796da8a6a76ed3d`.
See the [local formatter report](runtime_2_datetime_format_now.md) for
the exact native error differences and prior-format compatibility.

The joined `a145ea413` consumer combined `fs_file_stamp`, named single
matches and `dt_parse` in debug and release after the provider sources were
removed. It linked four installed archives and no application C++ or fallback.
The selected filesystem generation is
`cea704cccf6f7c86555083593061d34df24258cc8bc28ca68557f56ceb62bbce`, regex
is `fac5c95fc128302f5e83654c4466f4d2980e853b9e0c5410f0803fdb6720e816`,
and datetime is `f8e6afacc87f3a7f426275b5ee83879fce59e86973c686fcf811cde6a1cfc455`.
The isolated filesystem qualifier rejected reordered nominal fields and
completed archive recovery. The [stamp checkpoint](runtime_2_file_stamp_checkpoint.md)
records the earlier scalar witness and the later nominal return gate.

On joined `283f8a268`, the detached boxed v3 qualifier passed 63 archive
allocation faults and four checked string-extraction failures. Typed key
traversal retained the original canonical string owner without allocation.
The isolated `24a715a29` sanitizer run passed and replayed the v1 and v2
profiles.

On `9fb34a9e0`, the installed launcher passed the repeated numbered regex
rows as part of the composed scalar and capture qualifier. Publication
`23e8808e4328f24237dd1a11ea23687ed29d85f6ecb877cf708927a2ea6ac39b`
retains the previous provider selections and checks archive recovery.
The authored loop preserves the prior result on a match-limit failure
after an earlier hit and closes both PCRE2 handles.

The ordinary opt-in async SDK on `fb8733e96` passed 25 unchanged fixture
modes each in debug and release after relocation, retirement of the
scheduler source, and archive recovery. Its scheduler archive is
`011de67a6af3e18664bc3f80a152bfa6764181f953ed1cbb4d17c671660fff42`.
The joined `92268cc18` also installed this scheduler with the boxed v3
profile and delivered and extracted heap-backed text after real
suspension in both build modes. An injected permanent wait failure
still exits before synchronous `finally` in Runtime 2. The preview
consumes the failed chunk and continues, including a possible later
successful chunk. Alpha will instead propagate a checked error through normal caller unwinding so synchronous `finally` runs with the prior destination. The joined behavior and its qualification are recorded below.

On `92268cc18`, relocated ordinary consumers also passed opaque I/O
transport under the existing private target in debug and release. A
closed alias invalidated the original handle and final release closed
an unclosed live stream once. A failed open retained the prior handle.
The installed loader rejected mismatched nominal metadata and recovered
after restoration. See the [stream owner report](runtime_2_io_file_stream_owner.md).

On `d5d4f8754`, the joined launcher compiled and ran a detached client
selecting I/O, regex and datetime in one installation in debug and
release. The application opened and closed a typed stream, read a
repeated named capture and called PHP `strtotime`. Link manifests
contained no native application inputs or fallback. The selected I/O
publication is `2b7a27d95b174e93a45a4ab319580321db671949e6c7425e9974d0e636966545`
and the `strtotime` publication is
`e60ffda224a3b2713b69d1bc864ad76232f3978aeb9f3e4b121a101d44098118`.
The focused `strtotime` qualifier matched the bundled native preview
and verified the scoped `libm` dependency, previous datetime archive
pins and failure recovery. The focused I/O qualifier verified
module and flavor selection, lifetime, exact diagnostics and recovery.

On `77767e2b8`, the installed regex qualifier also passed both
`regex_match_all_pattern_order` arities in debug and release under
publication `e4db5b3ebdfd469c1a17078ee5e141753f0438004c36936588413e708555101f`.
The authored column operation grows the observed extent only when a
capture participates and preserves the prior result on a later failure.

The approved checked wait change on `edfd50520` passed the ordinary relocated
SDK qualification with archive
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806` and
receipt `a9284b02ca1e3c4054e743e7243c456f14a887d5e2280a056e3e753ba270aa13`.
The caller catches an originless checked error, then runs its synchronous
finally with the prior destination. A suspended producer's body does not resume.
The isolated `69e655197` checks include EINVAL on first, late and interrupted
waits, the large timer, nested recovery, unchanged EINTR remainders, and nine
installed ASan, UBSan and LSan runs. Stale fail-stop receipts are rejected.

On `3ea936b0b`, installed I/O passed byte writes, position lookup,
flush failures, EOF and error queries through the package
`fd7d90f5cf29f874e814010f1130843cc00b82ec26cb27ebbe3113a57171a0dd`.
Binary, empty, short and zero-count writes passed. Zero with a nonempty
input and a stream error returned false and preserved the prior count.
An earlier open/close-only publication still worked and denied the new role.

On `7a959d6d0`, the installed regex qualification passed plain numbered
PHP `preg_match` with publication
`94b8921d206cc2373c8713ddbe0edba337a964103bb422d40169923ca692a0e4`.
A joined debug and release project exercised ordinary byte output and both
scoped guard diagnostics. Invalid regex flags and read-only stream errors
preserved the prior capture vector and ran finally. Its link manifests used
installed archives with no application C++ or fallback.

On `26e5b75aa`, the normal I/O qualifier added both seek arities and
rewind. It covered SET, CUR and END across aliases, no host call for an
invalid origin, host failure and an unseekable pipe, and EOF clearing only
after successful seek. Present zero and null used the existing nullable
word layout. The selected I/O publication is
`231547e3674261de34e43e5fad94afd1e3f26bdf86f91bd6e35d0b32be65626b`.
The numbered `preg_match_all` qualifier on `70b56cb3e` passed both order
modes, including declared columns on a miss, failure clearing and the
selected collections pin. The regex publication is
`ec8e6f788d87161d65167f57d7db1c298f09cb17b3ede507291c0bf2f098830e`.

On `e9bbb1002`, the installed curl lifecycle and options qualifier passed
after relocation, including init failure replay, diagnostic sharing,
option rollback and archive recovery. The lifecycle-only package remains
compatible and denies the new option rows. The cumulative curl publication
is `6c60e525e7d21b1f04bb942ee21a02ca64d0d6b7385067eff85224b92fc1348c`
and its archive is `828c5ee97dc0f9ec3f7c42b8d374fd8400aa20439f426edde9be5c2eddcf2597`.
One joined debug and release client exercised seek and rewind, curl option
storage without transfer, numbered match-all and `strtotime` with the
provider sources removed. Only libc and the selected libcurl and libm
companions linked. Its manifests declared no application C++ or fallback.

On `59c4bc9d1`, the installed regex qualifier passed named PHP
`preg_match` with publication
`74050095d3f5d53100b3ad578f55dc4b4022292ef6b91724a5b5e16ba6fd7aab`.
It checked PHP key order, duplicate names, unmatched groups, binary
captures, prior output on invalid flags and recovery after restoring the
archive.

On `93ccd35ac`, the installed I/O qualifier passed `fread`, both `fgets`
arities and their general aliases in debug and release. It verified binary
bytes, partial reads, zero count, EOF and stream error distinctions. An
injected allocation failure preserved the prior string, made no host read
and closed the stream once through finally. The I/O publication is
`161e83340af9a653ef6bdace3968acf141c84ef05b699df917f313a3461c0b8e`
and its archive is
`e682c76e2104533ee2440d6f68275cce6b2a3e903748fdb18a1f88c7df33cb05`.
A joined debug and release client ran `fgets`, `fread` and named
`preg_match` on binary input after the provider sources were detached. Its
link manifests selected the exact I/O archive and both regex archives,
with no application C++ or fallback.

On `5816a8a11` and `88bad6023`, PHP named `preg_match_all` added set-order
rows and pattern-order columns. The detached qualifier exercised duplicate
names, declared unmatched columns, output preservation on invalid flags,
failure clearing and the prior package generations. The combined regex
publication is
`f11b8c94696617eee495123d796d70985e8fef9a78535381129ed812d481b3c8`.

On `4c55edb61`, general `curl_request_exec` delivered a checked result
with all nine readonly response fields. The joined detached qualifier
passed file transfers, allocation rollback and metadata rejection in
debug and release. The isolated provider also matched native preview for
loopback HTTP redirects, a 418 response, and binary transfers. Its
sanitized replay passed. The transfer publication is
`420bb956b1f77378ebd19cd78e20df260762c71329f59fc83769a53c159ca316`
and its archive is
`36ff28ce0f430fcf8375ba271b69efb1f9b85bb2d9403d248bde3277ca51a2a8`.

On `f1d84f14b`, installed PHP `fputcsv` formatted through the shared
Simple C++ CSV unit and reused the ordinary byte writer. The debug and
release qualifier checked all five arities, exact binary output, a
collection snapshot across a later argument mutation, and short, zero
and failed writes. Each invalid control was diagnosed in order after
all arguments were evaluated. No write occurred, the prior count
survived and finally closed the stream once. With provider sources
detached, the CSV client selected only the I/O archive. The publication
is `1c27be020ed1e374747496278613012985f658753940c4f4228ddf67ec0a543e`
and its archive is
`a2e0e416eb4cf47cc08363e9a6f16964638a5fa8207fae554c2b57b5928a4461`. The previous I/O publication
still passed the read witness and denied the new role. Restoring the CSV
publication recovered the CSV build.

On `c142a28f8`, both flavors passed installed regex quote and JIT
capability checks. The isolated native comparison covered all 256 byte
values and the detached concurrency probe observed one JIT check across
eight callers. The joined publication is
`8c9ba71d397cd47ccdab389194f5baeb3564a5b4e258bcf7ebe6ef844ea72a6a`.

On `c76cd9650`, installed PHP `curl_exec`, `curl_reset`, and
`curl_strerror` passed in debug and release. Cases covered binary and
empty bodies, failure preserving the prior destination, reset shared by
aliases, and selector bounds taken from the installed libcurl companion.
The transferred snapshots retained their bytes. The exact publication is
`d5b468928198a0ab3ab9b680d5778f74e19482bd3fd9573b3ff4889640357dc9`
and its archive is
`52a392da624d70aca7ba1d7d9fd94297d5d87330661a7745a3f22211a5fbe60e`.

On `43a9d4052`, normal `runtime::io` added fresh borrowed standard
stream wrappers. Debug and release tests exercised two stdin wrappers
sharing a cursor, independent stdout wrappers, stderr bytes, and
cleanup after a short echo. An interposer observed one explicit flush
per writable wrapper, zero standard-stream closes and no flush on a
dropped wrapper. A real `/dev/full` flush failure left the host error
visible through another wrapper. Text, integer and Boolean echo from
separate source units shared stdout with stream writes. The publication
is `2e6ccf3a06d589c3e2fbbc583c3cb2f5d537a949cc0525b532cdd2c1a3cd3b40`
and its archive is
`408e1b3c3f07d79d5085dc020ac4a0a0689f3de506a0abc771af37dcb450f683`.
The earlier CSV publication still ran its CSV witness and denied the
new standard rows. Restoring the standard publication recovered them.

A separate application wrote `first:` through the new wrapper, called a
detached library that echoed `archive:`, and echoed `last`. The library
was built without the I/O selection and emitted descriptor output. The
observed `archive:first:last` differed from preview order
`first:archive:last`. On `632dca9a1`, the same newly built detached
archive instead uses the executable’s output policy in both Core and
I/O. Debug and release passed with text, signed words and booleans. A
short write ran the archive and caller finally clauses before reporting
the diagnostic. A detached relay also preserved ordering for its
transitive archive. Older echo archives with embedded descriptor writes
need republication. The installed I/O package and the relocated Core
fields gate still passed.

On `decf0a09f`, plain General `regex_split` and PHP `preg_split` passed
with zero-width progress, UTF boundaries, captured delimiters, binary
input and positive limits. Invalid options preserved the prior output.
The joined publication is
`6c92cf88d688a04dee29aebe29638501e79e22551ea1c8a1f43bbf0643ac83bf`.
A joined debug and release client read binary stdin, split its fields
and wrote them through stdout and echo. Link manifests selected three
installed module archives with no application C++ or fallback.

On `6fdf67ca5`, installed PHP `shell_exec` matched the preview for
binary capture, empty output, nonzero exit and inherited stderr. No
pipe opened for an empty or NUL-containing command. Injected open, read,
close and allocation failures preserved the prior destination. An
acquired pipe closed once. The older RSS-only package still selected
both RSS roles and denied the new role. The exact publication is
`c59ae6b99ed22e9688bc128bb25135b2cf38cd8d7179477f071ff150c96fd538`
and its archive is
`923cbf997f64cd39b178daf56ad3743f99e35d7a1c057b8421b0e4ec68b7e2f1`.

On `edbeeb7e2`, the opt-in v4 installation published `json_decode` and
`json_decode_mixed` under the normal `runtime::json` grant. The joined
compiler assigns boxed JSON diagnostic IDs 288 and 289, leaving IDs
275 and 276 with regex split. The detached qualifier checked native
parity for both families, allocation rollback, malformed and stale
metadata, missing boxed support and warm recovery. Scalar-only and v3
remain valid. The joined boxed JSON publication is
`1bc2e623f6e9e134c81f9b8943f3067c98ef34bf1a6dfcaf4bf16fd676a095f5`
with archive
`7576becd16566aeab374a8007a090266c6cc25ff97b8e9bf9d63f58c11fd04c2`.
A v4 client selected boxed JSON and plain regex split together and
reported the split diagnostic through finally in debug and release.
The vector-root form `json_decode_as<vector<Record>>` is
outside the current preview contract. The native preview accepts a
concrete data record root, which remains in the structural queue.

On `dc1a7007c`, installed PHP `preg_split_offsets` delivered a falseable
vector of readonly records with absolute byte offsets. The detached
debug and release gate checked UTF and binary input, unset and empty
captures, ordered delivery, malformed layout and stale archive recovery.
The isolated fault check retired partial heap-backed fields on engine
and allocation failure and preserved the prior destination through
finally. The ordinary publication is
`1317c45fc2390ab2c3595b2a69d4a7ca1037d6fc6a79defda2dd7e7b651b8c89`.
An opt-in v4 client selected boxed JSON and offset split together using
publication
`11379256a3ecb11b7ec683cffbfc072fc2c5ef6af6a893226a6f023332efe365`.
The client verified UTF byte offsets and retained a copy after clearing
the original vector. Both profiles linked the exact module archives
with no application C++ or fallback.

On `0ea63c22f`, the installed filesystem archive published the four
read-only file-pin operations. A detached application qualified live
and empty handles across source units, binary reads over multiple chunks,
rename identity, in-place changes, final symlink and FIFO rejection, and
preservation of the prior pin on failure. Injected EINTR at open and read
was retried. A late read error preserved the prior string, and the final
alias closed the close-on-exec descriptor once. The earlier filesystem
package still delivered its file stamp in both modes. The new
publication is
`b04b569270f86bf0a8aca3f27d23e7e9158ddf7437e689e4708ec869c56abb58`
with archive
`93732d167d4e81ea9424f53ebcdf5d3d104b7a9f98369cbf7c4103107c574e5a`.
The advisory lock family was qualified in the following checkpoint.

On `8892f11d2` and `e03d2514e`, the installed process archive added the
managed child lifecycle. Native-matched debug and release checks covered
literal arguments, binary pipes, timeout versus stop, prior destination
preservation, and descriptor cleanup and reaping on injected startup and
capture failures. Boolean fields remained readable after closing the
last live handle. The Linux clock-read error is checked; the native
comparison covered ordinary clock operation. The exact publication is
`b7d2cee423728993979efcba4dc426e996327bff98476e09a20c29f63a179aba`
with archive
`3e54324ebd6150d296170de6e3d62b475dda04cb3d45117050b3caec265d7dab`. A joined client
read binary input from a pin and supplied those bytes to a managed child.
The retained output matched after closing the child. Both profiles linked
only the selected filesystem and process archives with no application C++
or fallback.

On `5085344c5` and `d5f27445b`, installed regex added packed General
grep and filter, indexed PHP grep, and PHP filter for typed vectors and
integer- or string-keyed hashes. The joined debug and release checks
exercised key and replacement-count ordering, prior output on a late
engine failure and archive recovery. In isolation, a host observer
verified staged output and engine-handle retirement. The joined
publication is
`5aed61726ea7edeedf9074098b3d9ceea59f398f467c3a4674b2b17971cf498d`.

On `661627dc8`, the installed filesystem archive added the advisory lock
family. Debug and release qualified a real blocked waiter, shared readers,
contention, alias invalidation, continuous acquisition through transfer,
and the distinct try and wait symlink behavior. Injected allocation failure
during transfer preserved the old acquisition and destination. Unlock
failure kept the token available for retry. A close error after unlock left
the token released. The inherited-token control rejected explicit release
and transfer and closed the descriptor without unlocking it. The prior
pin archive still read in both profiles. The joined publication is
`2908ced65f02d98cecb00245fc80c1f5461e4d558149e1b8653d2833ee978f59`
with archive
`e6330d55eb4d08b161ed21c520638e333e97eb5b48e35f4c8e40ad599c4aa36f`.

On `9c323f936` and `fbd757a0c`, nominal `json_decode_as<Record>`
for managed text fields and defaults became available through the
normal `runtime::json` grant on the opt-in v4 SDK. The compiler links the
verified structural companion when it emits a nominal decoder. A damaged,
missing or incompatible companion leaves scalar and boxed callers usable.
Warm nominal failures preserved the previous valid bundle and restoring
the companion recovered the build. Debug and release each matched 43
native cases. The gate reported zero live blocks on 39 acquisition
denials, with 31 prior-record observations through finally. The structural
publication is `a27c0b4b2096f6347385828e3fb7af9be98c1f431049dfb2746e462d1751417c`
with archive
`20ac1b430a68fb1d0cbb5dff05871e599ec8d5fa6f2904df2173d22c3d109c8d`.
A joined client with only the ordinary JSON grant acquired a filesystem
lock, pinned and decoded a file, and applied regex grep to the resulting
fields. Both profiles linked the selected archives with detached provider
sources and no application C++ or fallback. Additional nominal field
types and selector publication remain separate work.

On `42c5c9649`, installed regex added nullable scalar `preg_filter`,
General scalar `regex_replace`, and PHP replacement for typed scalar,
vector and keyed subjects. The focused gate checked null versus present
empty, replacement counts, prior output on failure and prior archive
generations. The isolated observer also checked cleanup of staged
results and engine handles. The joined publication is
`93c5cf217d21eba658ee5c676de16b803cbd46f08a6eaa2f1ca394ad3ac6884b`.

On `e7e8cfccd` and `c399008fa`, the installed process channel passed
native-matched binary duplex, literal argument and working-directory
delivery, timeout, alias close, and retirement after failed startup or
I/O. The isolated allocation failure preserved the prior output and
reaped the worker in both runtimes. Preview reported `std::bad_alloc`
and Runtime 2 reported `allocation_failed`. The joined replay also
covered prior managed-child use and warm recovery after the channel
archive was removed or corrupted. The publication is
`fa773eed0d6007d57baff7197629bf021c8b266d8bf907b2dfab9631b6fa1293`
with archive
`176d0c8c7f851d17a4aa99f6716e9433bf6d1e52782d3e120b6a5ccd223311a7`.

On `19eaa8d14`, the opt-in v4 structural companion added the preview's
bool and signed int64 nominal fields under the existing JSON grant.
The joined gate matched 112 primitive cases in debug, release and the
explicit companion control. It verified prior text-only companion
selection, warm repin and rollback on 118 acquisition denials with zero
live blocks. Inline staging and one consumer reparse per primitive
field remain part of the frozen performance comparison.

On `205a8e45c`, normal `runtime::io` added the Linux Unix listener and
connection operations. A detached application passed empty and missing
reads, binary lines, width limits, aliases, and cleanup when another
entry replaced the bound pathname. The scoped host observer forced
interrupted accept, read and send, and a short send. Each acquired
descriptor closed once. Debug and release passed with no application
C++ or fallback. The existing stream, CSV and stdout gates also passed
with the cumulative archive. The earlier stdio package kept its existing
roles and restoring the new package enabled the added Unix roles.
The joined publication is
`41780f95c8b8380f09916536f8647129e54be0b13c1c090280f96e1714033f3d`
with archive
`e7d151683646c780f5765ace78f24cad538bd362018a748a3946d8f36725c7d3`.

On `c11a3d149`, the installed process selection added all four
function-fragment operations. The joined gate ran the native reference and
installed debug and release applications across source units against the
stock PHP worker. It checked the bounded stderr tail, malformed and partial
replies, prior destination rollback and worker reaping. The timeout fixture
observed the 30-second host request and shortened the actual wait. Detached
archive loading and the prior process-channel pin passed. The publication is
`e19a6288cffb8081ece3283da599bf5cc5c4c62db3e22a2d291a49cdb4ad1977`
with archive
`22ab2f4dc28057f56c5042f4a92d1129298e167420145f3c43232922bd8ee0e3`.
See the [fragment evidence](runtime_2_process_fragment.md).

On `4e6f61baa`, the joined regex replay added ordered pattern and replacement
collections for typed PHP `preg_filter` and `preg_replace`. Detached debug
and release passed all sixteen typed entry points, count and destination
rollback, and recovery after restoring a damaged archive. The worker's
native comparison and cleanup observer confirmed the order and one release
per live PCRE2 handle after late failures. A separate installed Unix endpoint
replay passed on the same joined commit, exercising the shared nullable text
export validation. The joined regex publication is
`6877004b2db0444d1b2d93cde236dbe239c47867c43ae27379a59106e8705d72`
with archives
`8c6cbe5392aea5a85e9a2611c87555e7439df6a32e39a6b4669a8667740bb270`
and `5ed0d1c223f4f367a492fa0b4a2afa105ec9752d44f9575504a6c49ecf048f6a`.

On `1e2f01c50`, the resolved joined regex candidate passed the installed
single-pattern numbered callback gate in debug and release. A later engine
error or throwing callback preserved the caller's prior output and the
completed invocation count. Linked instrumentation retired staged output and
live PCRE2 handles, and six earlier publication pins passed their controls.
The publication is
`e0c3d880b684e6ea3431adac3060281aa9330f676a9393cdd6dabc9471adbe2f`.

On `b5a7252db`, the installed nominal JSON replay matched 50 preview cases
for `vector<int>` and `vector<string>` fields in debug, release, and the
explicit companion build. The sanitizer replay counted 169 acquisition
denials with zero live blocks. All 128 failures reaching finally preserved
the prior record and owned vector values. The previous primitive publication
remained usable and repinning recovered the warm vector build. The publication
is `1453609c817ffd1d222c2b657079226a4b417fc876f6b9f771b3ed9b68178a`.
String copies into the final vectors remain part of the frozen comparison.

On `3e6a062b5`, the staged FastCGI module passed detached debug and release
against the real libfcgi adapter and the `cgi-fcgi` client. The application
linked only its selected archive and the qualified system DSO, with the
ordinary system startup. The gate checked binary delivery, busy and retired
aliases, prior snapshot rollback, oversized-body drain, both abandon paths
and listener cleanup. The current validation path throws `Exception` with
the preview messages. Preview typed `ValueError` remains a qualification
gap. See the [FastCGI evidence](runtime_2_fcgi.md).

On `177ba3d61`, the joined mysqli lifecycle and buffered query gate
matched native preview against a private MariaDB socket. Installed debug and
release covered all connection arities, tagged query results, prior result
preservation, alias closure and retirement after allocation failure. On
`c1d9619f5`, the typed transaction gate confirmed rollback and commit through
a second connection. The server observed zero commands across sixteen status
reads. The older lifecycle archive still served its original client and the
new detached archive passed while provider sources were unavailable.

The joined lifecycle publication is
`c6577a61d0c2c6e017ff2cc3bc86a0d3edcc07371738f9cd636c2b6ac0a1075b`
and the transaction publication is
`f46a75a72117609cf19e09ab74f9002effe3ffe320d3a37fa9b0bd3db5539cef`.
The FastCGI and process fragment gates also passed on `c1d9619f5`.
A single debug and release consumer selected all three modules and exercised
an idle FastCGI listener, a rejected database connection and a successful
fragment round trip. The emitted manifest selected all three archives and
only the two required system companions, with no application C++ or fallback.
See the [lifecycle](runtime_2_mysqli_lifecycle.md) and
[transaction](runtime_2_mysqli_transactions.md) evidence.

On `06db296e3`, the installed regex gate passed detached debug and release
for plain named PHP replacement callbacks over scalar, vector and both
keyed subject types. Late engine errors and throwing callbacks retained the
prior result and published the exact invocation count. Previous numbered
packages still served their original clients. The publication is
`33b91c0c05fdb53d5f9211e4e712b78eb1657bfd53ec5780d61520ce9b67dee3`.

On `deb5e70d9`, mysqli added installed prepare, zero-argument execute,
readonly diagnostics and close. Native preview and installed debug and
release agreed on re-execution and invalidation through aliases. All eight
observed statements closed once and before their connections. Injected
registration failure preserved the prior statement through finally and
retired the unpublished token. Detached loading and exact previous
transaction and lifecycle pins passed. The publication is
`614f79747f1c3c6a3386b26cc3aa60a015d3d84aa4eedc0cf6f128acc60e5d02`
with archive
`ddf1c7c94441fa07e8c9f15352e6bfb08e294ee212747babbb0d39b125ff7b4a`.
See the [prepared statement evidence](runtime_2_mysqli_statements.md).

On `fc244fd99`, typed PHP `preg_replace_callback` added nullable numbered
and named capture rows for `PREG_UNMATCHED_AS_NULL`. The joined installed
gate distinguished missing from present-empty captures, passed detached in
debug and release, and recovered the prior archive after selection changes.
The publication is
`53070c3687d1965acfeb37c12eda0640483d38fd4fe2d5104437b6c0d1c56867`.

On `4634ebcc6`, ordinary GTK UI publication passed all twelve operations
through the installed Runtime 2 path. The detached gate includes the
unchanged preview window source, a cross-source UI application, headless
failure, invalid-title rollback, scope and alias lifetime, and metadata
rejection and restoration. FastCGI also passed on this joined commit with
its existing nullable exchange publication. The GTK generation is
`269de4c41a784cc0b4f1e8890fb49f7e6f82a80bd4c05ba963a723a762a5571b`,
with archive
`c6c3f8bb9e90b658432bf1be6a99a14c56ffb77027798ee0b7588b00c15c2b17`.
See the [GTK UI evidence](runtime_2_ui.md).

On `282d20c2d` and `e4863a255`, ordinary prepared `get_result` and
`num_rows` passed with a separate typed inspection archive for binary, NULL,
float and integer cells. Native and installed applications kept distinct
snapshots across re-execution and close. Both allocation failures preserved
the prior result and allowed successful retry. Runtime 2 released the
failed buffer before the caller resumed. Native preview held it until
re-execution. Older lifecycle, transaction and statement archives still
passed their original callers. The publication is
`fb47812b91ed64df9dcf62e6a5d070ad4fc682e7359f104f569998dba732cb69`
with archive
`eb7e38b186bf3c0239e3a1f8f105f043aad0f044fbdcffd66f80773c0c516576`.
See the [prepared result evidence](runtime_2_mysqli_prepared_results.md).

On `9683920d7`, ordinary compact boxed `json_encode` in the opt-in v4
SDK matched 36 native cases per family and mode with `mixed` and `dynamic`.
The joined sanitizer checks counted 407 allocation denials with zero live
blocks. All 215 that reached finally preserved the prior output. JSON
decode replay and restored archive selection also passed. The publication
is `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc`.
Preview can retain object encoding after removal leaves a dense set of
integer keys. The installed v4 source still rejects that removal surface.
The tested encoder covers the reachable v4 states. See the [boxed JSON evidence](../runtime_2_boxed_json_proof.md).

The [selected JSON catalog proof](../runtime_2_json_selector_catalog_proof.md)
retained the preview catalog call and reused the prepared plan for a private
Runtime 2 decoder. Its native host adapter leaves the ordinary installed
LLVM 2 application path open.

On `ae05b1968`, the ordinary PHP numbered callback accepts the existing
prepared `regex_offset_capture` cells with `PREG_OFFSET_CAPTURE`.
The joined source-detached gate passed the four typed subject shapes,
UTF byte offsets, the exact flag admission, prior shape selections and
verified archive restoration. The worker's native and linked retirement
checks also covered a later engine failure and callback exception.
The publication is
`8c495d544ec9843d697f3fdc65160ed9aa007fe5f66005d1863cecda6a1009b5`.

On `62ac77825`, the joined regex replay added named PHP callback rows
for exact `PREG_OFFSET_CAPTURE`. The installed gate passed all four typed
subject forms, prior archive recovery, checked source signature and flag
admission. Worker parity and retirement checks covered name order, duplicate
participation, UTF byte offsets, and prior output preservation on late engine
failure and an exception from the callback. The publication is
`4c87e84b365730b5e95d03bfc4f9324a34b79c0be3e38691d2a9704592acdd0b`.

On `b9c5fab3c` and `9cbf7bf2a`, opt-in prepared typed mysqli cursors passed
native and installed debug and release checks for live streaming, signed
and floating getters, binary and NULL cells, alias invalidation, and final
multi-result drain. The detached consumer and previous archive selections
worked. Forced overflow allocation denial preserved the caller's prior output
and left the cursor drained for retry. Native preview reported
`std::bad_alloc` and Runtime 2 reported `allocation_failed`. The publication
is `b751787a2e7225916f2d06a40f2375cfc188c4101180ea20754f7fab7a0fd165`
with archive
`ecc4c7b7388d2c2278c9bc65a410129b7e55376fc2254bdf7ac2c5ab00aad2da`.
See the [typed cursor evidence](runtime_2_mysqli_typed_cursor.md).

On `7c187ff16`, the joined regex replay added the exact nullable-offset
callback record for numbered and named PHP captures. The archive's Element
uses the existing 24-byte nullable text cell and separate `int64` offset.
The focused installed gate passed both build profiles, prior archive recovery,
wrong field order, marker and collection denials. Worker parity and retirement
checks covered null versus present-empty, UTF byte offsets and late failure.
Publication `fbd5e85b9a769cc874b8a03488609cef969b2e4eb67cf5d9a802fd0985629fbd`.

On `ccfbff879`, the joined mysqli replay passed direct typed streaming in
native and installed debug and release. Each opened and released 31 direct
results with zero buffered-query or prepared-result stores. Forced locale
failure produced the same prior output, diagnostic and retry behavior.
The installed fixture uses typed extraction because the preview fixture's
nominal cast is outside the current installed admission. Previous prepared
cursors and their exact pins also passed. Publication
`5131bb88d2ec3aa2e7cc1081152825a924dd2ee2d576eccf3666df8cc27afa5d`
with archive
`6cd14f327da28a563b594e395a86701def1cb77404574e29408339820b505ea9`.
See the [direct cursor evidence](runtime_2_mysqli_direct_cursor.md).

On `25abf3691`, the regex worker's detached Debug and Release evidence covered
32 typed ordered callback endpoints, all five earlier callback generations,
and output retirement after a late regex or callback failure. The selected
publication is
`26813817fa036ef419c828b1f985300aaa9d5aadc3a88611715fdc7ea66f7cd9`.
Callback tables and boxed rows remain open.

On `04cba6c4d`, the ordinary Webview selection installs all twelve Webview
roles and the GTK API together. Both Webview selection spellings passed
detached Debug and Release qualification with a single desktop archive and
real WebKitGTK. The separate GTK-only replay still links without WebKit.
See the [desktop publication evidence](runtime_2_webview.md).

On `361bf8fb6`, the installed mysqli selection gained PHP retained
integer, float and string slots under the existing statement confinement
rules. The joined private-socket qualifier passed both build profiles,
two allocation rollback witnesses, direct and prepared cursor replay and
the prior direct-cursor pin. [Retained slot evidence](runtime_2_mysqli_retained_slots.md)

On `41eec4bd5`, the installed JSON document companion adds checked
parse and node access to the normal JSON selection. A node retains the
document plus its inline index. The two-unit witness matched the native
preview and passed detached Debug and Release. All 114 allocation denials
released their allocations, including 68 during document replacement that
preserved the prior owner through `finally`.
[Document evidence](../runtime_2_json_document_public.md)

On `cfda04ced`, the installed regex provider gained typed PHP callback
tables in all 32 capture-row and subject combinations. The provider
reuses the existing callable handle and Element layout. The selected
publication is
`93abda58e4ad55d16939d23525983b7d44d4c77803c54d7a9e560c26c535c5d3`.
Both profiles replayed earlier pins and passed the detached table
witness with JSON documents also installed.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `37291a30c`, PHP `mysqli_stmt::execute_id_slice` installs the
qualified integer-vector and scalar-tail path. The detached modes
matched native ordering, binary and NULL binds, retry diagnostics and
cursor use after vector release. The prior retained-parameter pin
replays its original fixture. [ID-slice evidence](runtime_2_mysqli_id_slice.md)

On `7fb57e936`, the installed standalone JSON pull reader exposes its
factory and fourteen checked methods. The exact fixture matched native
preview across PHP, C++, JS and Python source calls. The detached modes
used the reader on its own and then alongside the document companion.
All 140 isolated allocation denials left zero live blocks. Generated
record decoding from an installed cursor and shared document traversal
remain open. [Reader evidence](../runtime_2_json_pull_reader.md)

On `79054ed9c`, inline typed PHP regex closures can retain value
snapshots of integer, Boolean and text captures. The same published
archive serves direct, ordered and table call forms. Worker evidence
covers 24 combinations in both installed profiles and release of
the captured state on callback or later-rule failure.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

Through `89b3783d1`, opt-in boxed v5 preserves the compact 24-byte layout
and adds removal, JSON array compaction, cardinality, and membership
operations including `isset` and `undefined`. Its focused installed
suite matched native preview for the qualified source forms. All 103
injected allocation denials retired every allocation. The earlier v4 and
v5 JSON generations reproduced their exact bytes. Ordinary boxed profile
activation is still open. [Boxed evidence](../runtime_2_boxed_materialized_proof.md)

On `c4d1cba29`, the installed mysqli selection gained shared typed batch
owners and single-row execution. Native preview and installed Debug and
Release agree on column snapshots, NULL and empty values, rollback and
transaction retry. The row fixture sent ten binds and executes without
entering Connector/C array mode. The earlier ID-slice archive runs its
original client. [Batch evidence](runtime_2_mysqli_batch_row.md)

On `bbba3cb15`, the JSON document builder uses the same authored
structural cursor as the pull reader. Both companions can be installed
independently, and the previous pair still runs through the current
launcher. The document replacement fixture now has 128 acquisition
points, up from 114. All retired cleanly under fault injection, and
76 denials preserved the original document through `finally`. The
standalone reader again passed 140 denials. Generated record decoding
from a started cursor still needs implementation.
[Shared traversal evidence](../runtime_2_json_document_public.md)

On `055df0c7a`, generated `Record::decode(reader)` reads flat data structs
with the installed cursor and uses the prepared schema for field storage.
The direct entry matches native failure diagnostics and unwinds outside
`catch (Exception)` while running `finally`. Native and installed traces
matched on prior-destination preservation and replacing the pending
error. The 82 normal-path allocation denials and the propagated and
replaced diagnostic probes left zero live allocations. The old reader
pin replayed its standalone and document API, and the checked text and
direct cursor decoders coexist in opt-in v4.
[Reader evidence](../runtime_2_json_pull_reader.md)

On `a82867484`, typed mysqli batches execute in Connector/C array mode.
The installed modes matched the native transaction, NULL, binary,
empty, retry and detached return traces. Reset and cleanup completed
on all qualified exits, including denial while capturing a bind error.
The previous row-only archive replayed successfully.
[Bulk batch evidence](runtime_2_mysqli_batch_bulk.md)

The opted-in boxed v5 now admits the tested native kind predicates
(`ad70582fb`), C++ and JS positional literals and bracket operations
(`104445ee4`), and the published clear methods (`30fdf4ca1`).
The v4 and v5 JSON package pins reproduced. Ordinary activation still
requires additional boxed language and storage coverage.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

PHP regex typed by-value stored closures and returned owners
(`6c02166e7`) replayed seven earlier provider pins. Nullable numbered
and named `preg_match` rows (`7f1e21eae`) cover trailing absent captures,
present empty captures, modifier diagnostics and prior output
preservation. The 184-export publication is
`da744355e9a621dca1d945d68a5180b3fb1e5593a7fc521dd4ed2257b40019d8`.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `7f5b4738e`, boxed v5 admits instance fields through the existing
24-byte storage. Joined Debug and Release matched native preview for
whole-field access, copy-on-write mixed fields and shared dynamic fields.
All 22 allocation denials retired their owners. PHP boxed keyed literals
(`cb82531f3`) matched eight native traces and preserved the old value
across 19 allocation denials. Earlier v4 and v5 JSON pins and warm rebuilds
passed. Indexed field writes and ordinary profile activation remain open.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

On `09c7613da`, PHP and general curl `setopt` support the published
`CURLOPT_HTTPHEADER` vector. The joined installer and native preview
matched header order, duplicates, replacement and clearing. After a
partial host allocation failure the fixture observed cleanup and reuse
of the previous option on retry. The installed staging-denial witness
also preserved the previous option. An earlier exact scalar archive
still serves its previous client.
[Curl header evidence](runtime_2_curl_header_options.md)

On `f47d4b58c`, checked general curl reset uses the same reset as PHP.
The cross-unit witness covers cleared headers and diagnostics through aliases,
a retained detached response, and failure on a closed owner. A private
probe verifies invalidation of the cached transfer information. Earlier
archives still supply the operations in their original role sets.
[Curl reset evidence](runtime_2_curl_general_reset.md)

On `b10648838`, the installed JSON reader supplies checked text and
started-cursor decoding for nested inline data structs and vectors of those
structs. Managed child fields, failed replacement and continued cursor
traversal match the native two-unit witness. All 310 allocation denials
retired their owners. Common lowering fills the existing layouts. Class owners and recursive schemas remain open.
[Reader evidence](../runtime_2_json_pull_reader.md)

On `868ba86f9`, opt-in v5 records with boxed fields can supply implicit
Element lifetime operations. The unchanged record fixture and a second
cross-unit witness matched both installed preview SDKs. The joined
sanitizer replay denied 44 acquisitions. Failed vector, buffer and hash
replacement retained the prior committed state.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

PHP single `preg_match` adds numbered and named offset capture rows on
`5affec7f6` and nullable-offset rows on `4825ce08d`. Native and detached
installed modes agree on byte offsets, empty matches, trailing unmatched
groups, duplicate-name order and modifier rejection before mutation. The
offset failure sweeps cover 18 numbered and 33 named allocations. Nullable
offsets cover 24 numbered and 44 named allocations per build mode.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `ba886cd31`, explicitly activated curl supplies general and PHP
information APIs on an already-selected materialized v5 SDK. Its
24-export generation preserves typed headers and reset. Stock publishes
21 exports. Earlier exact pins replay in their matching profiles.
[Curl information evidence](runtime_2_curl_v5_information.md)

On `9117d9fc1`, checked text and direct cursor decoding support acyclic
data classes, inherited inputs, and required or nullable shared owners.
Native and installed class witnesses agree on defaults, explicit null,
prior destinations and destructor order. Vectors of required shared
owners also pass installed checks. The sanitizer replay covered 373
acquisition denials across the two owner fixtures. Child types with
authored cleanup and recursive schemas remain open.
[Reader evidence](../runtime_2_json_pull_reader.md)

On `74dbe0129` and `623ee835d`, materialized v5 supports plain boxed
bracket stores through live instance fields and nested local paths. The
joined checks matched native evaluation and rebinding order. The 35
field and 47 local allocation denials retired all staged owners. Late
failures preserved previous aliases and completed RHS effects.
Compound stores and ordinary activation remain open.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

Through `4a949b3f2`, recursive JSON schemas use typed local builders
with separate inline and shared delivery modes. The archive pin is
unchanged. Native and installed traces match on recursive values, depth
limits and prior-destination preservation. `b7ef09c5d` records the native
late-failure traces that still gate authored child cleanup. All 322
recursive acquisition denials left zero live allocations.
[Reader evidence](../runtime_2_json_pull_reader.md)

On `9c7ba5903`, PHP `preg_match_all` supports numbered and named offset
captures in set and pattern order. The focused archive fixture covers
empty-match progress, byte offsets and rollback after the first hit.
Both installed modes preserved the prior output across 193 injected
failures per mode. The nullable match-all profiles remain open.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `2e2f102a3`, an explicitly selected packed-history ABI qualifies
mixed PHP curl options. It retains the table layout and preserves
whether an explicit JSON object was previously materialized. Native
accepts a freshly decoded empty object and rejects an object emptied
after removing its string key, even though both encode as `{}`. Old
v5 archives can erase that distinction. Stock and older v5 keep their
exact publication pins under their matching SDKs, and incompatible
producers are rejected by the revised ABI.
[Curl evidence](runtime_2_curl_mixed_options.md)

On `66df28c1d`, PHP nullable-text and nullable-offset match-all cover
numbered and named set and pattern order. Installed Debug and Release
preserved the previous result through 189 nullable-text and 233
nullable-offset allocation denials per profile. Earlier compatible
archives replay their qualified rows.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `6f5ade941`, v5 adds eager indexed numeric and text compounds and
PHP `??=`. The joined fixture matches fifteen native C++ traces.
All 41 injected allocation failures left zero live blocks. The legacy
installed LLVM preview crashes on the retained leaf-removal witness.
Runtime 2 and native C++ preserve the removal, run cleanup, and report
`boxed_missing_key`. All fifteen traces also match in the revised packed-history
SDK. Append and normal activation remain open.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

On `ba2842767`, the installed JSON reader uses typed cursor steps for
shared child classes with authored cleanup. Late checked text failure
releases completed children in reverse field order. Direct cursor failure
completes child cleanup before the caller observes the prior value.
The joined vector fixture covers rollback after a later malformed element.
[JSON evidence](../runtime_2_json_pull_reader.md)

On `5b37fa0f2`, PHP status-only `preg_match` and 32 typed fixed-order
endpoints passed the joined installed modes. The worker replayed nineteen
earlier compatible publications. The new archive preserves the status
distinction between a miss and an input error, and the typed paths
preserve previous output through failed acquisition.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `3c8c28393`, boxed append covers live local slots and retained
instance fields. The joined C++ preview trace matches across PHP, C++ and
JS. All 34 injected denials leave zero live blocks. One crash in the
legacy LLVM preview reduces to a keyed removal and is recorded separately.
[Boxed evidence](../runtime_2_boxed_materialized_proof.md)

On `08d211419`, boxed mysqli packed row fetch passed the joined detached
check for direct and prepared results. It preserves counted binary values
and scalar kinds, shares the result position, and advances once on row
allocation failure while preserving the previous destination. Error
transport retains each backend's existing allocation diagnostic.
[MySQLi evidence](runtime_2_mysqli_boxed_row.md)

On `89fb5867b`, `stage.sh --boxed-sdk` installs the explicit packed-history
catalog with JSON, filesystem, fields and canonical text. The relocated
launcher and a detached ordinary library passed both profiles. Stock and
earlier v4 and v5 archives keep their exact pins under matching SDKs.
[Installation evidence](../runtime_2_boxed_sdk_installation.md)

On `0e9042417`, the installed structural JSON encoder writes nested
records, inherited fields, vectors, and nullable scalar fields using the
published scalar encoders. It visits shared subobjects on independent
branches and detects a cycle only on the active path. Native and installed
traces match on compact bytes, single evaluation, and checked failure on
cycles and nonfinite numbers. The previous output survives either failure.
The relocation witness covers an application and an exported detached
library, with archive-only JSON linkage. All 70 allocation denials leave
zero live blocks. The stock JSON publication remains
`e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c`.

The normal packed-history SDK qualifies associative mysqli fetch for raw
column names, duplicate replacement in original key order, binary and null
cells, and cursor position shared with packed fetch. Installed and detached
Debug and Release match the native fixture. Three injected denials preserve
the destination and release the partial row. Packed and typed predecessors
replay under their matching profile before restoring the joined pin
`3ffbf802095887610913b78e2a012058ca61819f88dc54f58da8c4926bfe0a38`.
[Associative MySQLi evidence](runtime_2_mysqli_boxed_assoc.md)

On `022d41cd0`, the normal boxed SDK accepts nonempty PHP positional
literals and explicit boxing of vectors with `int64`, `bool`, `float64`,
or owned string elements. The joined Debug and Release runs matched the
native preview. A mixed-flavor program rebuilt after each peer edit, and
denial and recovery passed after each peer removal. The ASan, LSan and
UBSan run covered 34 allocation denials with the prior destination intact.
Nested and record-valued vector casts remain gated.
[Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md)

On `8fdb99d4d`, boxed PHP `preg_match` supports all three arities and
four capture modes through the existing writable `mixed` parameter.
Detached Debug and Release matched the native transcript. The normal
SDK package keeps the exact pin
`9ee540ea36a6cda2337d956248cbb66a2701ee2a7c6a241cc093a8133e6fea9f`.
The focused replay rejects malformed writable-reference metadata while
retaining the previous binary and manifest. Recovery, flags rollback,
typed predecessor, and stock ABI rejection passed. A separate fault replay
covered 41 allocation denial sites in each mode.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `863c62742`, managed process close retains an accepted termination
signal when the subsequent reap fails. The installed detached Debug and
Release traces matched native for the close error, alias stop, final
snapshot and descriptor cleanup. The process publication is
`9bce68fb410bd58fa83795d0397a36274dafb64f20c5da5409f87e52763d8ddd`
with archive
`3cfe8697251bb8fc6e89686f2795f7244b4160fc315606e5881307b5b74d69d5`.

On `fd4a398e8`, the normal boxed SDK adds PHP `cli_args()` and
`cli_argv()` as independent packed lists. The frozen CLI fixture and a
cross-unit mutation fixture matched native in Debug and Release for raw
bytes, empty arguments, and a custom `argv[0]`. All 18 injected denials
preserved the previous result with zero live blocks. Heap-backed bytes
are copied into the canonical argument vector and again into the box.
The same SDK still qualifies the associative mysqli archive at the exact
prior joined pin with the new vector and regex slices present.
[Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md)

On `96fe1eb88`, boxed PHP `preg_match_all` covers the status-only call
and all 12 flag forms with writable boxed capture output. Detached Debug
and Release matched native for capture and duplicate-name order, UTF byte
offsets, binary input, misses, and late engine failure. Both modes passed
69 pattern-order and 70 set-order allocation denials. The joined pin
`30dbdddc3648dab7e4043aa7d59e3be7fd82c319f55bcad22460d63ad0330e53`
replayed the exact single-match predecessor, recovered the candidate
selection, and kept the stock publication reproducible at
`65c9b47354272ac92406ab60b049955829fa4855e6dfd543d4dadffe33db29eb`.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `e55988b7f`, status-only `preg_match_all` is installed in stock.
The ordinary archive routes the two-argument call through the shared
repeated-match traversal. Native and installed Debug and Release matched
on counts, zero hits, empty-match UTF progression, counted binary subject,
malformed inputs and a late engine error. The exact predecessor loaded
and the new stock pin recovered. Boxed capture replay passed again.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `3deeed0b7`, fixed FastCGI provider errors run `finally` and bypass
source catches as in preview. Five native and detached installed cases
agree on diagnostics, replies and listener path cleanup. Normal application
exceptions remain catchable. A combined stock application counts matches,
then observes the FastCGI failure and runs `finally`. Its Debug and Release
manifests link only the chosen regex and FastCGI archives. Syscall-specific
listener diagnostics are still open.
[FastCGI evidence](runtime_2_fcgi.md)

On `14e0fae89`, the packed-history SDK publishes `result_or_false<mixed>`
with the existing tagged exit and 40-byte aggregate. Detached Debug and
Release distinguish a false sentinel, a present empty value, and present
boxed false or null. Copy-on-write extraction, malformed archive recovery,
and v4 and v5 compatibility passed. All 16 allocation denials preserve
prior output with zero live allocations. The detached provider pin is
`a3ae97307875f9285ed1175d6c1f5a3282d5012c35eb8b5c66e7481d37818b13`.
[Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md)

On `f8503e3d9`, FastCGI syscall-specific diagnostics use authored formatting
and the existing noncatchable error transport. Native and detached installed
Debug and Release agree on a preserved occupied path, socket retirement
at failed listen, poll failure and retry, and interrupted poll. Archive
`d17520177c507f754dc20bbba45767d4c2ec31bc15e292bbae4ceb78fc5c252b`
publishes at `05c9ba4c536f298858f0cce7c249fe298e88d066b411e6bb6efac0aa79275702`.
[FastCGI evidence](runtime_2_fcgi.md)

On `b8c13ebc1`, packed-history single-pattern `preg_replace_callback`
accepts a by-value `mixed` capture row for scalar text, vectors, and both
keyed hash subjects, with all four modifier combinations. Native and
installed Debug and Release match, including unannotated inline callback
selection, invocation totals, prior destination on error and resource
retirement. The joined pin is
`70e67026a494b5403f7ebbd6fc2aac7eb4a017e6a027f9df30c3ddb92b8cb1fd`.
The preceding packed and stock generations also passed the focused controls.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

The explicit `stage.sh SDK --boxed-sdk --cooperative-async` installation
publishes both manifests before moving the SDK into place. A relocated
cross-unit application awaits a managed text result and encodes its boxed
list with JSON. A suspending `finally` can preserve the result or replace it
with an exception while the caller retains its prior boxed list. Installed
Debug and Release passed, and restoring a missing scheduler selection
recovered the application. The scheduler pin is
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`.

The installed R04 pool now accepts the published numeric and Boolean scalar
bindings for inline jobs. It transports the existing normalized words and
lowers floating operations through the same numeric services as ordinary
functions. Native and installed Debug and Release agree on narrow signed
and unsigned values, binary64 and Boolean values, and evaluation order in
fixed, repeated and caller-executed jobs. Both wait modes pass. Overlap
rejection occurs after input evaluation and preserves both the prior result
and the granted value. The worker publication stays at
`46f8f524b5bd3c26f601eb4436e52bc22215bdc1156c37c38fdb523bbf9b1937`.
[R04 witness](../../../runtime_2/qualification/workers_threaded/check_scalar_values.py)

On `3c0268c43`, boxed PHP `preg_grep` and scalar and ordered `preg_filter`
return the managed falseable carrier. Native and detached installed Debug
and Release agree on boxed key order, binary text, partial replacement totals,
and the distinction between an empty result and false. All 118 injected
allocation failures preserve the prior destination, release the PCRE2 handles
and leave zero tracked live allocations. The combined 273-export archive
publishes at `21fc8b29224bf8f376c386d5d89d77e75ffe6b4c5df092f410ae14d75a67560f`.
The installed binder accepts named operands in written order. The native
preview frontend rejects named `preg_filter` before overload selection.

On `d8d6420f8`, typed JSON steps guard completed inline child fields until
parent construction takes ownership. The native and installed witnesses
agree on cleanup order, reader diagnostics, omitted defaults and cursor
return. The 68 denials in each build mode preserve the pending-output
contract and leave zero live allocations. The 23-export reader keeps pin
`71fdcec5593a9362e06a4a032cd2a88d02cdaa24de1a7855fe0113e9e4fc787e`.
[JSON reader evidence](../runtime_2_json_pull_reader.md)

On `7af5b67c5`, packed-history boxed callback rules and tables reproduce
both native traversal orders for all four existing subject shapes and capture
modes. A later invalid pattern or throwing callback preserves the prior
output and releases staged resources. Ordered patterns publish the invocation
count through failure. Callback tables publish the count only after all
passes succeed. The combined boxed and async SDK selects
`40a66d42d05832c887696cc35f3c6e5feee5e636b9c67542dd0d5385dc65a234`.
The preceding boxed pin, boxed grep and filter, and stock typed controls passed.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `a0da46280`, the Webview ready event enters the ordinary UI queue before
creation returns and retains the view immediately. Native and the installed
application retain the event after the explicit view handle is dropped,
where the previous archive lost it. Installed Webview-only, combined UI and
Webview, and standalone GTK checks pass in Debug and Release. The Webview
publication is `917c325ae1334477b93e6185d9c97fe70c6efedf434584de52c53403909de5b1`.

On `994f5fd96`, R04 borrows the canonical integer hash's verified key and
value columns for `hash_segment<int,int>` and `read_hash_segment<int,int>`.
Keys remain read-only and writes reach the existing value slots. Native and
installed Debug and Release agree in both wait policies for fixed and repeated
jobs, insertion order after reinsertion, empty ranges, alias overlap and
bounds failure. Rejected batches keep the prior result and hash entries.
Plain record vector grants also pass. String keys and other value layouts
remain open. [Hash witness](../../../runtime_2/qualification/workers_threaded/check_hash_grants.py)

On `f81c2ecf9`, the packed-history SDK qualifies retained `mixed` parameters
for PHP `mysqli_stmt::bind_param`. The statement rereads each slot per
execution. Native and installed Debug and Release match for binary, empty
text, SQL NULL, mismatch and retry. Allocation denials at rebinding and
execution capture preserve the unread result. The earlier typed publication
still runs. The new pin is
`936e7685b6604a0ebeb6c4d42073723c128027d8a8a75aee37393892177655e6`.
[MySQLi evidence](runtime_2_mysqli_boxed_retained.md)

On `0acca31f5`, General `regex_replace_callback_array` uses the ordinary
installed archive for numbered-vector callback tables and an optional
per-rule limit. Native and installed Debug and Release match in PHP, C++
and JavaScript for rule order, invocation counts, literal output and late
regex or callback failure. The General route preserves positional-only
admission and leaves both stock and packed publication pins exact.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `02af453f5`, R04 borrows counted text keys and plain inline record values
from the verified insertion-ordered hash columns. The cross-unit witness
keeps embedded NUL in keys, updates nested fields in place, leaves a copy
unchanged, and rejects alias overlap before jobs run. Native and installed
Debug and Release agree in both wait policies. Integer grants and the
plain record vector checks also passed. The worker publication stays at
`46f8f524b5bd3c26f601eb4436e52bc22215bdc1156c37c38fdb523bbf9b1937`.
[Hash witness](../../../runtime_2/qualification/workers_threaded/check_hash_grants.py)

The combined boxed and async SDK replayed installed shared `Element`
forwarding through checked heap staging for a 4,120-byte managed value.
The detached producer pin is
`c4fd8c58af16dae09057b5c25d3bb5d43ae36e915cc4451bcdac8f6e52710824`
with archive
`5f80879651da52a0946c4142ccf6b4c21ea1583480f23a61a84b58f686212979`.
The consumer retained the copied text after clearing all intermediates.
Its LLVM manifest links the detached archive without application C++ or fallback.

On `94ff1e526`, General `db_execute` accepts a packed `dynamic` argument
list on the opt-in boxed SDK. Native and installed Debug and Release agree
on packed shape validation, counted binary and NULL, empty text, zero
arguments, and statement reuse. A shape rejection preserves unread prior
rows. Later parameter validation failures retire them. Installed capture
allocation denial preserves the unread result and allows retry. Native
allocation sequencing was outside this comparison. The joined pin
`b36d982df7db47445d5ede5e2f2519054c445b94500135b0dfbcea03ab3b6bd9`
replayed the preceding retained-mixed and typed publications before recovery.
[MySQLi evidence](runtime_2_mysqli_boxed_execute.md)

On `9df36601a`, a method can return a regex callback that retains an
explicitly acquired shared receiver by value. Native and installed Debug
and Release agree on repeated calls after the original local leaves scope,
prior output on throw, and exactly-once destruction. The existing callable
environment holds the shared owner. The stock and packed regex archive pins
remain exact. Native and installed both deny borrowed escapes.
[Regex evidence](../runtime_2_checked_scalar_regex.md)

On `107109dd5`, R04 borrows scalar hash value slots at their verified widths.
Native and installed agree on the byte fixture and the previous integer and
record fixtures. Installed Debug and Release exercise Boolean, `uint32`,
binary64 and `int8` values with both wait policies. The available native
preview rejects the Boolean and `uint32` worker fixture during lowering and
rejects the tested binary64 and `int8` hash specializations before worker
entry. Managed value layouts remain open.
[R04 hash qualification](../../../runtime_2/qualification/workers_threaded/check_hash_grants.py)

On `336f2252c`, R04 borrows scalar vector slots using the verified provider's
physical element widths. The native named-worker fixture matched installed
Debug and Release with two grants. Installed cases also cover binary64,
Boolean, signed narrow values, byte reads, repeated jobs, overlap rollback,
and both wait policies. The available native preview rejects the tested
`vector<int16>` specialization. LLVM inspection confirms a direct invocation
for the named serial job and dispatch for the explicit threaded batch.
The stock publication remains `46f8f524b5bd3c26f601eb4436e52bc22215bdc1156c37c38fdb523bbf9b1937`.
The packed and async SDK uses `581c437e9a3a5248256c436a91d8ec6ecc1e0be359945f55555254d16724f4c3`
with its selected collections dependency. Both use archive
`28c13ed80d12e83d578872550d9c428385dddf6ec15a2e8de5ed467189f3451e`.
[Vector grant qualification](../../../runtime_2/qualification/workers_threaded/check_vector_grants.py)

On `613d76a6a`, the installed JSON document replays cover exact checked
casts, generic owner retention, and a writable nullable diagnostic through
another source unit. The reference witness matches native for diagnostic
replacement and clear. The agent's sanitizer run observed zero outstanding
allocations in all 84 denial cases. The installed archive remains pinned at
`56b7e9603ce29a5e94a9059c69cc38f63217dd0cb7bc80f7531046f826b7900b`.
[Document qualification](../../../runtime_2/qualification/json_document/check_public.py)

On `ab486110d`, the packed-history SDK publishes boxed prepared streaming
cursors. The joined replay matches the native witness using an installed
source variant with explicit scalar observations. Seven allocation denials
in each of native, installed Debug and installed Release preserve the prior
row and release all staged allocations before the next query. The qualifier
also verifies the previous typed cursor pin and failed selection recovery.
[MySQLi streaming evidence](runtime_2_mysqli_boxed_stream.md)

On `0dbd8f5c1`, checked regex callbacks retain nullable class and interface
owners, and preserve polymorphic dispatch through retained base and interface
views. A detached ordinary library privately constructs the callback and
publishes its count. The stock and packed SDKs match native in Debug and
Release for normal return, owner release, and preservation of the prior
result after a throw. Both publishers deny exporting the callable itself.
Weak captures and inline General single-pattern captures remain open.
[Callback qualification](../../../runtime_2/qualification/regex/receiver_layouts/check.py)

On `9784ba83f`, ordinary inline fields of the verified JSON node type
start as a null owner and zero index in the existing layout. The unchanged
standard document fixture matches native in detached installed Debug and
Release. The empty initial node raises the same checked error. The focused
worker sanitizer run counted all 134 standard-fixture allocation denials
with zero outstanding allocations. The JSON archive pin remains exact.

On `3827ae6cd`, the packed-history SDK admits checked implicit scalar
extraction from `dynamic` and strict literal-null tests for both boxed
families. The joined 12-case replay matches native in Debug and Release,
including prior destination preservation and once-only null observation.
The unchanged published MySQLi streaming fixture now passes in native,
installed Debug and installed Release against the existing streaming pin.
[Boxed conversion qualification](runtime_2_boxed_implicit_extraction.md)

Through `525b97ea2`, the installed numeric stage uses verified unsigned
word storage for `uint64` buffer and vector elements and for ordered hash
keys and values. The published opaque-word fixture retains two distinct
values above the signed limit across generic delivery, copying, removal,
and reinsertion. Its expected output and 15 published arithmetic cases pass
in Debug and Release with both stock and packed-history SDKs. The same run
checks five narrow widths, text keys, module demand, and rejection of opaque
arithmetic and `Integer` binding. A failed warm edit preserves the executable
and manifest. Restoring the source reproduces the binary and matches a fresh
build; the warmed manifest refreshes its input and inventory digests. The
local native profile denies the full fixture at `vector<uint64>`. The full
published numeric matrix remains open.
[Numeric qualification](../../../runtime_2/qualification/numeric_transport/check.py)

On `2bb61f977`, a relocated SDK qualifies sparse source selection after the
publisher and seed are removed. A valid ordinary detached archive works as a
path dependency and is denied at the sparse runtime alias. Debug and Release
retain the prior executable and LLVM manifest, and source recovery reproduces
both. The missing detached provider binding and required layout facts are
recorded in the [sparse provider notes](../runtime_2_checked_sparse_cursors.md).

On `ed0db2316`, ordinary installed LLVM 2 republication preserves pipe output
order across a detached echo archive and relay. The pre-dispatch generation
still links and can reorder output. Rebuild and distribute external legacy
producers and their pinned relays through the qualified procedure. Incompatible
and damaged inputs preserve the prior warm executable and recover with the
exact prior package. [I/O republication evidence](runtime_2_r05_wide_queue.md#legacy-echo-archive-republication)

The wrapped JSON array with shared records succeeds in installed Debug and
Release. When decoding the third child fails, the first two children retire
in reverse order and the destination retains its prior owner. The local
preview PHS compiler denies the wrapped field. A callback linked to the
preview native decoder supplies the matched lifetime and diagnostic trace.
The focused installed probe reports zero live allocations after all 54
allocation denials. Both launchers require a concrete record at the root of
`json_decode_as<T>`. Inline elements with authored cleanup remain unqualified;
the published path supplies no lifetime oracle for transferring or copying a
completed inline element into its vector.

Through `44d45bd81`, the packed-history SDK matches native for the
unchanged PHP boxed policy and public float extraction. Nine narrow scalar
cases match signed endpoints, wrong-kind errors, range failures and prior
destination preservation. Plain named and computed `dynamic` keys and
literal-key `mixed` interpolation reuse the existing boxed operations.
The member check matched native for a retained holder rebind, mixed key
paths, a throwing RHS, and a missing interpolation key. The warm check
preserved the previous generated build after failed source removal and
matched a fresh recovery in both build modes. Packed SDK archive pins
reproduced. [Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md)

On `2dc9e8f53`, materialized v5 and packed-history SDKs admit standalone
boxed Element storage using the existing 24-byte slot and copy, move and
retire callbacks. Unchanged buffer and collection fixtures match the
published C++ and LLVM preview. Packed history also executes the unchanged
shared generics fixture. The worker's focused allocation probe counted
20 standalone denials and 44 composed denials, all with zero live blocks.
Earlier profiles and boxed HashKey keep their existing admission.

At `525b97ea2`, 264 native-to-installed comparisons cover unchanged
`parallel_segments` and `parallel_numeric` plus the extracted Point relay
with both build modes and wait policies. A separate empty inline record
uses size and alignment `1:1` in native C++ and `0:1` in Runtime 2. The
installed vector rejects that element before worker admission. The current
ordinary inline-record archive profile requires nonempty fields. Keep this
gap open pending a positive stride and archive contract for empty elements.

On `7edc7ad2b`, the [inline worker qualifier](../../../runtime_2/qualification/workers_threaded/check_record_parity.py)
now reproduces all 264 native comparisons from a fresh staged SDK. The
[empty-record evidence](../runtime_2_worker_inline_record_parity.md)
covers target layout queries, ordinary vector admission and detached value
publication. Changing the empty-record stride or publishing an empty
archive value needs its own contract decision.

On `47ebb6b66`, the packed SDK supplies both boxed Element descriptors
through a source-free relay and an exact retained leaf archive. The installed
consumer preserves mixed copy-on-write and dynamic shared mutation across
return. The post-return failure leaves the prior destination and retires
the temporary. All 22 focused allocation denials leave zero live blocks.
A damaged retained archive and explicit generation conflict fail before
replacing the warm build. Restoring the previous selection recovers both
modes. [Detached boxed Element evidence](../runtime_2_boxed_sdk_installation.md#detached-generic-elements)

Through `759d4bb71`, installed scalar family casts and boxed integer
operators match the focused native cases in Debug and Release. Explicit
family casts preserve counted text and signed zero. Empty and nested table
casts leave the destination and aliases available before reporting failure.
Boxed integer expressions validate kinds after both operands execute and
reuse checked int64 operations. Both detached qualification archives deny
an older same-layout SDK that lacks the corresponding diagnostic service.
[Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md)

Through `df29425aa`, the packed-history SDK matches native for the full
published boxed scalar conversions and key/coalescing fixtures. Typed
Boolean extraction distinguishes a stored false value from an absent
nullable argument. Carrier-to-box input preserves absence, signed zero,
empty text and counted binary bytes. The allocation probe covers six
failure positions through the installed compiler with zero live blocks.
[Boxed SDK evidence](../runtime_2_boxed_sdk_installation.md#php-nullable-scalar-input)

On `3a7a78957`, the canonical PHP string catalog supplies the three
`STR_PAD_*` constants through the existing integer resolver. The unchanged
Point harness and direct padding checks match native in installed Debug
and Release. Point runs both active and sleep waits. The padding checks
include binary fill and both checked errors with the prior destination
preserved. The stock canonical text and worker package pins reproduced.

On `c12f96a92`, the Point and PHP padding comparison has a durable
[installed qualifier](../../../runtime_2/qualification/workers_threaded/check_record_parity.py).
It reproduces the unchanged Point harness with both waits and replays the
binary padding case and both prior-destination error traces in Debug and
Release. The stock worker pin remains `46f8f524b5bd3c26f601eb4436e52bc22215bdc1156c37c38fdb523bbf9b1937`.

At that same checkpoint, the relocated Core fields qualifier builds a
nested application that joins and splits text through a detached ordinary
library. Both profiles select the exact fields interface
`a2140b29f586a4b938459adf8eabdd81df972122a47db97ddb92fe01193aaed8`
and archive `41bbde68e7d818ef99f58f7f43e8f9a22c427fb82b95b85e367722413e810664`.
The detached consumer interface is
`cb58ede978f15cd54ac1104135a3ba2a4950efd9142df4b2ba95ebdd32b16ecb`
and own archive `37930a4d7aaa7413f5478de1d75b626bcc7660af4990eae816384851ec756c3a`.
Cold builds succeed with all publisher inputs removed. The linked binary
uses libc and the manifest reports no application C++ or fallback.
[Core fields qualifier](../../../runtime_2/qualification/fields/library.py)

Through `569180ec4`, packed boxed compounds and updates preserve saved-key
order, validate the original leaf before the RHS, and reject removal at
write-back. A retained readonly dynamic field remains writable through
its shared table while readonly field replacement stays denied.
[Computed boxed checks](../runtime_2_boxed_sdk_installation.md#computed-boxed-updates)

On `7256fd653`, same-family boxed scalar equality matches the unchanged
144-case preview matrix. The installed checks also cover signed zero,
NaN, counted text, RHS rebinding and prior destination through failure.
The worker's focused AddressSanitizer and LeakSanitizer checks pass.
[Equality qualifier](../../../runtime_2/qualification/boxed_equality/check.py)

Through `bd69feaff`, the combined packed-history SDK passes the existing
144 equality cases, 288 ordering tag pairs, and six new numeric and
counted-text arithmetic outcomes in both installed modes. Calculations
preserve left-to-right effects, arithmetic promotes to the reached scalar
kind, and failed checks preserve the previous destination. The existing
computed update replay also passes after the shared calculation change.
[Boxed operator evidence](../runtime_2_boxed_sdk_installation.md#boxed-ordering-and-direct-arithmetic)

The same joined revision publishes one default-null named `static dynamic`
slot. Reads and whole-value assignments agree with native across three
source units. The installed ASan, UBSan and LeakSanitizer replay reports
zero live blocks on normal exit and all 28 allocation denials after the
defining unit's retirement. Sixteen reached denials preserve the previously
published value.
[Static slot evidence](../runtime_2_boxed_sdk_installation.md#named-static-dynamic-slots)

On `679d9691a`, the shared path planner accepts computed writes to a named
static `dynamic` slot. The installed Debug and Release replay matches native
for direct assignment, compounds, updates and append. A checked write-back
after RHS rebinding preserves the replacement if its leaf is missing.
[Computed static qualifier](../../../runtime_2/qualification/boxed_json/static_computed_check.py)

On `2024cea52`, PHP boxed concatenation returns an ordinary string. The
joined replay matched twelve PHP cases, two C++ and JS arithmetic controls,
and five rejected peers in both installed modes. The worker's separate
sanitized replay denied all eight allocations per mode with zero live
blocks. Failure of either append preserved the caller's prior destination.
[Concatenation qualifier](../../../runtime_2/qualification/boxed_concat/check.py)

On `b5e366b71`, explicit `mixed` and `dynamic` casts use common lowering to
build fresh tables from prepared record fields and dense collection
projections. PHP, Simple C++ and JavaScript callers matched native on the
focused cast paths in Debug and Release. Cross-unit schema errors preserved
the previous build and restored on a valid edit. Each installed mode passed
29 allocation denials with zero live blocks under sanitizers. Nine mixed
and nine dynamic cast failures per mode reached and preserved the prior
destination. The unchanged record and vector export fixtures now match
native after the separate dispatch and indexed replacement fixes below.
[Record cast qualifier](../../../runtime_2/qualification/boxed_json/record_export_check.py)

On `3483678e9`, fixed by-value `mixed` PHP interface parameters and overrides
use the existing caller-owned dispatch snapshot and return ABI. The full
published record-cast fixture now matches native in installed Debug and
Release. The separate dispatch witness preserves the heap-backed sender on
return and throw, and 15 injected allocation failures per mode left no live
blocks. A rejected signature edit leaves the previous executable available.
[Dispatch qualifier](../../../runtime_2/qualification/boxed_json/dispatch_check.py)

On `2f76897ba`, an indexed vector copy constructs a fresh lexical record
directly in its destination, with caller cleanup armed after success. The
published vector fixture now matches native inside the copy scope. The
worker's packed SDK replay denied all twelve allocation sites in each mode
under sanitizers, with zero live blocks.
[Direct copy qualifier](../../../runtime_2/qualification/record_vector_copy/check.py)

On `2c0e6b281`, assignment into an existing local or writable record
reference copies directly into member-guarded scratch. Bounds or allocation
failure preserves the destination. Success transfers the members without an
authored destructor on scratch. Native and the joined installed modes agree
on the trace, overlapping references and self-assignment. The worker's
sanitized replay denied twelve acquisitions per mode with zero live blocks.
[Record assignment qualifier](../../../runtime_2/qualification/record_vector_copy/assignment_check.py)

On `66d1335fd`, indexed replacement stages the entire input before releasing
the old members. A live inline record keeps its lifetime during assignment.
Owned collection members retire the old elements they contain. The full
vector export fixture now matches native on successful replacement and
producer failure. The separate indexed qualifier passes bounds failure and
15 sanitized allocation denials per mode, with four reached failures
preserving the old row and no live allocations. The installed nullable
managed record control also matches the previous stage. Both stages still
deny the published optional record collection fixture with an authored
destructor at `ir_optional_record_Point`.
[Indexed replacement qualifier](../../../runtime_2/qualification/record_vector_copy/replacement_check.py)

On `801ce32dd`, nullable inline records in vectors guard authored retirement
with the stored presence word. The joined packed SDK matches the pinned
native traces for managed text and scalar-only records, including present
replacement and clear. Seven overwrite and eleven vector-copy allocation
denials per mode leave zero live blocks. The last vector-copy denial
preserves the previous destination. An instrumented native comparison
shows one extra authored destructor in Runtime 2 during rollback of the
unpublished first copy on this pin.
The unchanged optional-record collection fixture still needs the forward
hash value descriptor and independent rollback and retirement ordering.
[Nullable vector checks](../../../runtime_2/nullable_vector_checks.py)

On `faeb0ecc6`, a failed nullable vector range acquisition discards its
completed scratch prefix with member-only cleanup. The replacement and
range-copy replays passed in installed Debug and Release with seven and
eleven allocation denials per mode, respectively. All denials left zero
live blocks. The last range failure preserves the previous destination and
matches native without the extra scratch destructor.

On `a9d19a13c`, the verified forward hash value descriptor supplies a guarded
discard companion for unpublished snapshots. The same row's published
lifetimes retire in insertion order. The existing physical descriptor width
and collection source generation are unchanged. The joined Debug and Release
executables match all 401 bytes of the unchanged native vector and hash
fixture. The worker's 70 sanitizer-backed allocation denials leave zero
live blocks, and insertion and overwrite preserve prior entries and order.
The older SDK denies the new detached archive on its single missing service,
then the current SDK recovers.

On `aa82ce455`, whole-hash replacement applies the same distinction between
unpublished copies and retired entries. The worker's nine late failure
positions preserved prior values and iteration order, avoided authored
retirement of unpublished copies, and permitted retry. Installed Debug and
Release matched the unchanged fixture and passed 108 sanitizer-counted
denials with zero live allocations. The previous detached archive still
links. On `73ed65618`, integer output in an authored destructor follows
the existing cleanup output boundary. Detached Debug and Release builds
preserve published retirement order and leave unpublished copies quiet.
The prior literal-only archive still loads. Buffered short writes terminate
at the destructor boundary. Ordinary output failures still run the caller's
`finally` block.
[Archive destructor qualifier](../../../runtime_2/qualification/io_stdout/destructor_archive.py)
[Optional record collection evidence](../runtime_2_optional_record_collection_lifetime.md)

The worker's focused Wide replay qualified Curl on `bd69feaff` and MySQLi
on `c2959f534` using relocated installed SDKs in Debug and Release. Curl
covered typed options, boxed options, counted file data and header history.
MySQLi covered packed and associative fetch, retained mixed inputs,
packed dynamic execution and streaming, including the General cursor API.
Both checks verified the selected archive and prior generation controls.
The full published matrix still needs replay on the eventual frozen pin.
[Wide coverage inventory](runtime_2_r05_wide_queue.md#remaining-wide-selection)

On `55cabe915`, General single-pattern regex callbacks with numbered rows use
the existing by-value capture path. The preview and installed checks cover
Boolean, integer and heap-backed text capture before a later argument mutates
the original values. A throw during the second match preserves the prior
result. The joined packed SDK replayed both the General and PHP controls in
Debug and Release after removing the publisher inputs. Its selected regex
generation is `40a66d42d05832c887696cc35f3c6e5feee5e636b9c67542dd0d5385dc65a234`.
[General numbered callback witness](../../../runtime_2/qualification/regex/callback_numbered.phs)

On `0e3f38f0e`, synchronous PHP and General regex callbacks admit by-value weak
class and interface snapshots. Qualified environments release weak handles
and explicit locks acquire strong ownership. The worker verified 22
allocation denials with zero live blocks, and native and installed stock
and packed suites agree on live and expired owners and prior output through
a callback throw. After the composed replacement change, a fresh joined
replay selected stock regex generation
`122bf237c3fdd4ffb237e095b28ff268c278a3aba1c27002d3fa53b9ae67d0f4`
and packed generation
`324a4a002c55ebbe780e0a13454cfe891f1f80125ab280cfad5ae63999977cff`.
[Regex receiver qualifier](../../../runtime_2/qualification/regex/receiver_layouts/check.py)

On `e4646124c`, the Webview rollback qualifier joins the detached GTK/WebKit
proof from its worker pin. Ready delivery and close each passed twelve
allocation denials per build mode under a local display. Failed delivery
preserved the previous event and queued view. Every attached view finalized
once, with zero tracked application and archive allocations. The frozen
desktop replay remains a separate gate.
[Webview rollback evidence](runtime_2_webview.md#ready-event-and-close-allocation-rollback)

On `e41fac538`, the joined stock SDK republished the original GTK archive
and ran the final-release witness with its producer source detached.
Installed Debug and Release retire `ui_app`, `ui_window` and `ui_event`
on the owner thread. The matched native-thread observer terminates each
wrong-thread release before toolkit retirement. The ordinary launcher
rejects a worker segment over delivered `ui_event` values.
[GTK affinity qualifier](runtime_2_ui.md#managed-final-release)

On `cd7c36aa7`, the existing streaming JSON typed plan accepts qualified
class-owned vectors of inline records with an authored root destructor.
The joined modes passed growth, partial row failure, trailing input and
cursor unwind with the same detached reader generation
`51a11f6f506c5550599c198b58e96209ef7b26a78f1360a6a929b94db6140210`.
The worker's two sanitizer runs each denied 118 allocations with zero
live blocks, reverse retirement of the completed prefix, and prior
destination preservation. This is Runtime 2 evidence. The preview C++
lowerer rejects the exact vector field. Inline parent structs and recursive
authored-vector schemas remain outside this qualified slice.
[Inline vector reader qualifier](../../../runtime_2/qualification/json_reader/inline_vector_check.py)

On `42c2e1d01` and `cc1be483e`, boxed null supplies an absent PHP nullable
argument, while present text and numbers follow their checked payload
operations. Required by-value `Exception` inputs to synchronous source
functions borrow a caller-owned snapshot. All nine modes of the unchanged
R01 `scalar_carrier_calls` fixture match native in installed Debug and
Release. The focused text case covers counted bytes, later-argument
rebinding, and a rejected kind before the next argument runs. Its sanitized
replay passed five allocation denials per mode, with both reached failures
preserving the prior output.
[Boxed and Exception argument qualifier](../../../runtime_2/qualification/boxed_nullable/argument_check.py)

On `085217e0c`, strict PHP comparisons of boxed Results with null observe the
checked payload. Successful boxed null and false remain distinct. A stored
error raises `carrier_no_value` in either operand order. The joined packed
SDK passed the fifteen boxed Result outcomes, the existing Result dispatch,
nullable float updates, braced interpolation and false-only mixed Result
oracles, and all 37 nullable-place outcomes in Debug and Release. The ten
narrow vector field cases separately matched native in both modes.
[Installed R01 qualifier](../../../runtime_2/qualification/r01_fixtures.py)

Through `91c200a5e`, required derived exception inputs to synchronous source
functions use the existing caller-owned snapshot. Checked data-class
Results use the existing 24-byte shared-owner aggregate. The cross-unit
witness matched native in both installed modes, including forwarding,
typed rethrow identity, later-argument failure, prior destination and
exactly-once retirement. The worker's sanitized replay denied 24
allocations with zero live blocks.

On `c8d56dc17`, derived exception construction accepts fields using the
existing split nullable scalar layout. The worker's cross-source constructor
probe verified absent and present fields, typed rethrow identity and exactly
one managed field retirement in both modes. Its sanitizer replay found zero
live allocations across 24 denials per mode, including partial construction.

On `10c8cca8c`, checked Result diagnostics use the existing typed shape and
stdout policy. A checked static descriptor fact supplies a derived error's
source label. An older descriptor still supports typed rethrow. Observing
one without a label reports `result_error_source_label_missing`. All 12
modes of unchanged `error_result` and `record_result_fields` pass the
existing runtime oracle on the joined installed SDK in Debug and Release.
The four manifests have no native or support sources, adapters, binding
module or helper calls. On `074cdde44`, the same visitor accepts direct
acyclic data structs and classes. The joined Core SDK passes the two-unit
record diagnostic witness without JSON in Debug and Release. The worker's
22 allocation denials left zero live blocks. `3e562f0b8` adds direct
scalar, nullable scalar, null-only and packed boxed roots. Joined Core
and packed installed replays pass in their applicable modes. `5ff833e07`
adds canonical typed vectors and hashes of scalar values, including fields
of acyclic records. `3f55349ad` extends the visitor to acyclic inline data
record elements. `39d4cebab` admits borrowed shared data-class elements
through the same verified projections. `f1568d864` adds recursive direct
application diagnostics. Repeated siblings expand independently and only
active back-edges print the recursion marker. Recursive archive and
checked-Result visitors remain open.
[Class-owned Result witness](../../../runtime_2/qualification/class_owned_result/check.py) ·
[Portable diagnostic output boundary](../runtime_2_diagnostic_output.md)

On `6b2ba93fd`, binary64 power uses the qualified math companion for real and
integer exponents, retaining integral parity beyond 2⁵³. Negative powers of
either signed zero preserve the prior destination through the checked
`division_by_zero` failure. The detached archive passes the installed direct
link and replay in both modes. Integer-only power still links with libc
alone. The target ABI and packed package pins reproduced.
[Numeric power qualifier](../../../runtime_2/qualification/numeric_transport/power_check.py)

On `c8cdd6012`, the application reporter presents the preview
`sequence_index_out_of_range` diagnostic for public string byte bounds
failures while retaining the installed provider's existing tagged status
and pin. The unchanged R01 unwind fixture now agrees in all five modes.
Direct read and rebind-during-write checks agree with native, including
skipped language catches, ordered finally effects and preserved bytes.
[Installed R01 qualifier](../../../runtime_2/qualification/r01_fixtures.py)

On `bb84e36ae`, checked scalar casts from nullable integers and floats use
the same direct conversion as unwrapped values after the presence check.
The joined installed qualifier passes eight cases per mode, including
absence, NaN and infinity, single evaluation and prior destination. On
`29768b6c4`, nullable byte, Boolean and float format conversions use the
same authored text providers as their unwrapped values. Four focused cases
per mode cover signed zero, finite and nonfinite values, and null
preserving the prior string.
[Nullable numeric cast qualifier](../../../runtime_2/qualification/numeric_transport/nullable_cast_check.py) ·
[Nullable format qualifier](../../../runtime_2/qualification/numeric_transport/nullable_format_check.py)

`229b103dc` and `aec090467` publish the PHP form parser and query builder
through verified ordinary archives. The joined stock and packed
installations pass their applicable typed or boxed query witnesses,
and the packed form parser passes the PHP table, warning and rollback
comparisons. On `75d3d83fd`, an application can use both functions through a
relocated ordinary library. Unrelated applications and libraries omit both
query archives.
[RT1 evidence](rt1_results.md#runtime-2-form-query-follow-up)

On `5f973ebe1`, a PHP `Iterator<int>` producer on the packed profile can
capture one required `mixed` or `dynamic` by value and traverse its values.
The frame holds the captured owner through resume and cleanup. The focused
installed cases agree with both native previews for mixed copy isolation,
dynamic alias writes, failure retirement and the caller's prior output.
All seven unchanged boxed delivery outcomes pass in Debug and Release.
The worker's ASan/UBSan counted sweep denied 12 allocations with zero
outstanding blocks. `31916073c` admits explicit integer keys. On
`e11cad50f`, the same typed next-call ABI delivers counted string keys
after both the key and value are ready. The joined worker fixture covers
embedded NUL, decimal integer keys, discarded key destinations, retention
past cursor close, and key conversion before value. Boxed reference
captures still require implementation. On `094705514`, direct literal
output inside a cursor uses the selected stdout diagnostic. Buffered
short-write injection runs both the producer and caller finalizers.
[Boxed cursor qualifier](../../../runtime_2/qualification/boxed_cursor/check.py)

On `8cbc7b3d6`, checked and falseable `byte` and `uint32` Results use the
existing word and presence layouts in the ordinary installed SDK. On
`6c2a380a6` and `7b14cfa35`, the new services keep the prior target
fingerprint. Direct unsigned Result archive exports are denied by both
preview and Runtime 2. A detached ordinary archive can use the two
checked types internally and export an existing integer result. The prior
SDK refuses the new archive for its missing requirement, and the same
prior falseable-integer archive runs on the new SDK. The unchanged
published Numeric fixture still needs the `result_or_bool<string>` layout
decision.
[Unsigned Result archive witness](../../../runtime_2/qualification/numeric_transport/unsigned_archive_check.py)

On `90789e082`, the existing forward hash descriptor visits authored
managed record values in insertion order, with a discard companion for
unpublished copy scratch. Both frozen hash fixtures and the managed
projection match native in installed Debug and Release. The worker's
16 injected replacement and whole-copy failures keep the prior contents
and iteration order, with zero live allocations. Nested owning fields
remain gated.

On `af534bb10`, General `json_encode_publication(mixed)` uses the ordinary
boxed traversal and the verified shortest binary64 text role. The joined
packed and cooperative SDK matches native preview and PHP formatting
in Debug and Release, including a deterministic 128-value finite float
sample and the unchanged publication witness's invalid key, invalid text
and nonfinite failures. Each mode denied 63 allocations with zero live
blocks. The caller saw its prior text in 34 of those failures per mode.
The previous compact archive still runs under the new SDK.
[JSON publication qualifier](../../../runtime_2/qualification/json_publication/check.py)

On `c22b7e716`, inline JSON documents and parse diagnostics use their
existing inert defaults. Each default reader gets fresh state from the
verified factory. Copies retain the reader's shared state. The focused
installed Debug and Release outputs matched native preview, and twelve
allocation denials preserved the prior destination with zero live blocks.
[Inline field qualifier](../../../runtime_2/qualification/json_document/inline_fields/check.py)

On `7ce08b587`, PHP `hex2bin` uses the ordinary fields archive and the existing
falseable text result. Installed Core and packed modes match native for all
256 byte values, mixed case, empty input and invalid text. Existing fields
archives keep their earlier roles. The focused run passes 478 allocation
denials with zero live blocks.
[Hex decoder qualifier](../../../runtime_2/qualification/fields/hex2bin_check.py)

On `db37a3417`, common lowering copies a staged plain record into its
parent field through the existing field actions. The unchanged composite
now matches native's default and failed-document traces, and all three
publication cases match PHP. Both installed builds link the verified JSON,
document, reader and fields generations with no application C++ or fallback.
The legacy class-marker syntax still reports the migration diagnostic.
[Frozen JSON qualifier](../../../runtime_2/qualification/json_document/check_frozen.py)

On `219bbefdd`, a qualified by-value lexical regex renderer supplies its
already evaluated captures to the existing owned archive binding.
Installed Debug and Release preserve counted text, the original snapshots,
and the prior output on callback failure. On `d9b3f7b47`, the direct
mixed-row renderer borrows its original writable integer local. All four
unchanged fixture modes pass in installed Debug and Release, including the
approved `empty_owner` diagnostic. The focused run preserves the prior result
and the write to the captured integer on failure, and passes 29 allocation
denials. Owned callable erasure still rejects the borrowed environment.
[Direct renderer qualifier](../../../runtime_2/qualification/regex/lexical_callback/check_direct.py)

On `db5373012` and `f22a668dd`, whole-range assignment and selected
conditional ranges use the existing two-word storage. Installed Debug and
Release match the patched native compiler under both wait policies.
Five selection cases cover evaluated-arm traces, a cross-unit return,
a throwing match branch preserving the prior range, and a later invalid
grant leaving the earlier writer undispatched.
[Range selection qualifier](../../../runtime_2/qualification/workers_threaded/check_range_selection.py)

On `574ccbecc`, the R04 geometry witness records the remaining empty-record
segment gap. Native preview gives an empty record size and alignment one
and admits vector and hash segment grants. LLVM 2 emits a zero-sized
aggregate and rejects both parameter families. The one-byte record control
passes with the canonical descriptor and typed worker projection.
[Empty record stride evidence](../runtime_2_worker_inline_record_parity.md#empty-record-stride-evidence-on-f22a668dd)

On `cb258d2b5`, writable vector segments accept whole-slot replacement for
plain inline records. The test copies a nested record in one checked load and
store, confirms self-copy, and preserves the prior result and row on bounds
and alias rejection. Both wait policies match the field-copy oracle.
[Record replacement qualifier](../../../runtime_2/qualification/workers_threaded/check_record_replacement.py)

On `b53f3d1c9`, the boxed installation qualifier includes the ambient query
and form archives in its catalog and link checks. Installed source and
detached ordinary library consumers exercise mixed copy-on-write, form
decoding and query encoding after the producer sources are removed.
[Boxed SDK qualifier](../../../runtime_2/qualification/boxed_json/sdk_check.py)

On `eb6eab715`, `stage.sh SDK --boxed-sdk --wide` publishes the twelve
selected modules before installing the SDK directory. The explicit option
uses the existing packed ABI and also accepts `--cooperative-async`. In the
worker's relocated installation the unchanged Wide witness and the boxed
copy-on-write and alias checks pass in Debug and Release. A late host
dependency failure leaves the requested destination absent.
The composed `8f31dea0d` source replay also passes both Wide witnesses and
all five frozen JSON cases in both modes after SDK relocation and producer
source detachment. It uses the new fields generation
`c6f153f945dbd10737754450a00160f852f9cb3345b976ad9eef6436ba335ad9`
and the existing JSON document and reader generations.
[Wide SDK qualifier](../../../runtime_2/qualification/wide_selection/check.py)

On `79b081ad7`, the installed compiler extracts the exact verified
`result<file_stamp>` in an explicit cast. The caller evaluates the path once
and observes its prior stamp in `finally` on a failed lookup. The focused
success and failure traces match both native previews and installed Debug
and Release. The unchanged Core/filesystem composite now reports missing
collection filter and scalar text operations after preparing the stamp cast.
[Stamp cast qualifier](../../../runtime_2/qualification/filesystem_stamp_cast/check.py)

On `8c9675ed7`, an omitted cap on a fixed R04 batch uses the same available
pool capacity lookup as repeated batches. Installed Debug and Release match
native preview in both wait policies at reported CPU counts four, one and
unavailable. The mixed record-vector and text-key record-hash witness
observes the background worker counts and joins. Bounds or exclusive alias
rejection starts zero workers and preserves the previous result and rows.
[Range capacity qualifier](../../../runtime_2/qualification/workers_threaded/check_range_capacity.py)

On `aa1d9e5dc`, PHP `str_decrement` uses an authored optional fields role.
Installed modes match both native previews on counted long diagnostics,
short and mixed-case values, ordered effects and retained output in
`finally`. The packed publication
`4387dc90fe34d9b6e9d206509016836d2af165e4c28f8dc5030482f7ae6afb5c`
passes both decrement and hex decoding after source detachment.
[Decrement qualifier](../../../runtime_2/qualification/fields/decrement_check.py)

On `97e905e6d`, canonical scalar array, sequence, collection and keyed filters
reuse checked traversal and staged results. PHP truth and key retention,
inline and named predicates, observation order and failed assignment match
the native fixture in installed Debug and Release. The worker checked all
56 allocation denials with zero live blocks. The unchanged Core fixture now
reaches `sequence_map`, HTML escaping, UTF-8 validation and the byte predicate
search. Owned predicate values, fixed arrays and boxed filters need separate
coverage.
[Typed filter qualifier](../../../runtime_2/qualification/typed_filters/check.py)

The packed SDK at `97e905e6d` also builds and relocates an ordinary shared
`Element` producer with publication
`b2b628e030f106a7cf312d1107c48df183548d505c046bf2d269963407855ab9`.
The consumer copies a 4,120-byte managed record and a scalar through the
same shared body. The copied record survives clearing the original. Each
installed mode passes 42 instrumented allocation denials, with 31 prior
destinations observed through `finally` and zero live acquisitions. The
link manifests show detached archives and zero application C++ inputs or
fallback bindings.
[Installed heap staging qualifier](../../../runtime_2/qualification/installed_generic_heap/check.py)

On `8dea6a9e1` and `ae5928e47`, General UTF-8 validation, count, lookup and
slice reuse one authored counted scanner. Codepoint operations fall back to
unsigned byte units for the entire malformed input. Native and installed
checks cover all four flavors, extreme bounds, embedded NUL, and argument
ordering. The worker's slice allocation denials preserve the previous
destination and leave zero live allocations. The stock witness selects the
fields archive explicitly. The packed SDK publishes it with its usual roles.
[UTF-8 qualifier](../../../runtime_2/qualification/fields/validate_utf8_check.py)

On `6e0020a39`, all four PHP `htmlspecialchars` arities use authored fields
roles and the same UTF-8 classifier. The worker matched 315 outputs to both
native preview and stock PHP, and matched twelve validation failures to
native. The failure checks retain the prior heap-backed output. In each mode,
nine post-setup allocation denials preserve the destination with zero live
allocations. The unchanged JSON replay still passes after the scanner change.
[HTML qualifier](../../../runtime_2/qualification/fields/htmlspecialchars_check.py)

On `b9ab18332`, `string_byte_find_if` uses the ordinary fields archive and
the existing synchronous callback ABI. Named predicates, capture-free
closures, forwarded predicates and nested calls match native. A predicate
can replace the original string while the search reads the original counted
bytes, and a later effect in the offset argument also preserves the earlier
subject value. Invalid offsets leave the caller's prior output in `finally`.
[Byte predicate qualifier](../../../runtime_2/qualification/fields/byte_predicate/check.py)

On `78eec2038`, canonical scalar sequence, collection, keyed and PHP array
maps reuse checked traversal and staged results. The native and installed
checks match named and lexical predicates, immutable captured owners, binary
text results, ordered arguments, rebound collection holders and rollback.
The worker's 58 injected denials all preserve the prior output with zero
live allocations. The fixed-array and boxed map surfaces remain open.
[Typed map qualifier](../../../runtime_2/qualification/typed_maps/check.py)

On `604a84835`, PHP `str_replace_first` and `stristr` use the verified
counted search and substring operations. The two-unit replay preserves
present empty text separately from false, counted NUL bytes, the first
replacement and signed-offset errors from the existing position functions.
[Counted search qualifier](../../../runtime_2/qualification/fields/case_folded_check.py)

The composed `604a84835` packed SDK runs the UTF-8, HTML, byte search,
first replacement, folded search and typed map checks in Debug and Release.
It also matches all five frozen JSON cases with fields generation
`13ab326e84e5300192664af4ab95cc5f37f96aab07e01a30f3e87bc47d93feed`.
The unchanged Core fixture reaches fixed-row `array_map`, `strrchr`, reordered
named `strstr` and `hash_string` as its first remaining preparation diagnostics.

On `ac3a83e0a`, General `content_sha256` uses an authored implementation of
the existing SHA-256 content identity through the ordinary fields archive.
All 34 counted cases match native preview and the standard digest library,
including empty input, NUL, all byte values, single- and multi-block messages,
and the padding boundaries. The target contract and fields defaults are
unchanged. Runtime and build cost still need the frozen candidate comparison.
The stock SDK also passes both builds with fields explicitly published at
`d8ee801f2fa4870218475702b16442ce8c98cff79302d24b034b3ddc52eed270`.
[Content digest qualifier](../../../runtime_2/qualification/fields/content_digest_check.py)

On `716ff95bd`, Core `hash_string` returns the complete counted FNV-1a word
as 16 lowercase hex digits. The existing numeric `stable_hash_string_u64`
continues to deliver the complete word through the numeric profile. The
native comparisons include leading zero digits, unsigned high bits, NUL,
malformed UTF-8, and inputs beyond inline storage.
[Stable fingerprint qualifier](../../../runtime_2/qualification/fields/stable_hash_check.py)

On `4dde81d9c`, PHP `strrchr`, `strstr`, `strchr` and `strpbrk` preserve
counted input, present empty values and PHP names in reordered calls. The
worker's 159 outputs match native and stock PHP, and the empty byte-set
error retains the prior destination. The same source pin executes the
unchanged Core formatting and text helpers, including the original PHP,
C++ and JS units, with the same 721 output bytes and no diagnostics in
installed Debug, installed Release, native C++ and native LLVM preview.
[Counted tail search qualifier](../../../runtime_2/qualification/fields/tail_search_check.py)

On `4b9dc13ed`, fixed byte-row `array_map` and `array_filter` use the
existing bounded traversal. The selected row is evaluated once and its
holder survives callback reassignment. The native and installed checks
match both bounds failures with zero callback visits and prior result
preserved. The worker's 42 injected denials preserve the prior output with
zero live allocations. The composed packed SDK's selected fields generation
`991bf6b75ea28c6955e552b028993988051cbfe79dc2f0f0f69669519c0a4227`
passes both digest forms and the counted tail search. The unchanged Core
fixture's only reported preparation denial is `collection_filter` on
`mixed` at `collection_helpers.phs:127:38`.
[Fixed-byte regression witness](../../../runtime_2/vector_checks.py)

At `4dde81d9c`, the focused R05 replay uses a relocated packed SDK,
detached generic producer, nested working directory and paths with spaces.
Ordinary version, check, build and run succeed. A missing provider pin and
a corrupt detached archive each reject the tested commands before app
output. Restoring the original bytes recovers both build modes without
cleaning and reuses the previous generated and native products. A separate
cold driver trace records eight application units compiled as LLVM IR and
zero C++ frontend calls or inputs across both builds.
[Core relocation fixture](../../../runtime_2/qualification/fields/library.py)

At `4b9dc13ed`, the focused RT1 replay composes fields, typed query and a
shared generic identity through ordinary source and detached library
consumers. Stock and packed Debug and Release preserve counted text and
match exact transitive archive pins without application C++ or fallback.
Thirty-two missing or stale selected-provider cases and four corrupted
detached archives fail warm builds before replacing the prior runnable
binary. Valid query republication accepts the source client and denies its
detached predecessor until the prior query pin is restored. Both profiles
deny the other profile's detached archive.
[Fields qualifier](../../../runtime_2/qualification/fields/library.py) · [Query qualifier](../../../runtime_2/qualification/query/check.py)

At `95516722b`, the ordinary packed cooperative SDK passes the managed,
frozen unique-result, wait-error and packed JSON composition witnesses in
Debug and Release. Permanent wait failure retires the child before its
parent and reaches the caller's `finally` with the previous destination.
The focused direct and relayed undelivered unique results each release the
staged owner once. The previous owner remains visible in `finally` and is
released at scope exit. The app builds use verified scheduler and fields
archives and no application C++ or fallback.
[Wait-mode qualifier](../../../runtime_2/qualification/authored_scheduler/check_wait_modes.py)

On `4c7296d8a`, fixed-byte membership uses the existing bounded scan and
evaluates the optional flag even for an empty row. Authored checked text
equality validates the reached carrier before evaluating the next operand
and holds the first payload through RHS mutation. A diagnostic copy of the
Core fixture with only its boxed transform block removed now builds and
matches all ten native cases in Debug and Release, with the approved
`empty_owner` diagnostic for the absent-callback case. Full Core fixture
coverage still requires the boxed transform block.
[Membership witness](../../../runtime_2/vector_checks.py) · [Checked text witness](../../../runtime_2/result_checks.py)

On `8cb6efa3a`, the packed SDK admits boxed `mixed` and `dynamic` maps and
filters through the existing cursor and staged destinations. It preserves
original keys, mixed copy-on-write and dynamic shared child identity. The
worker's 20 allocation denials keep the prior result and leave zero counted
live allocations. The unchanged Core/filesystem fixture now builds and
matches all ten native cases in installed Debug and Release, including the
approved `empty_owner` diagnostic. It links the exact fields, filesystem,
form and query generations and only libc dynamically.
[Unchanged Core qualifier](../../../runtime_2/qualification/core_frozen/check.py)

A relocated packed Wide SDK staged from the same commit also passes the
unchanged Core, original and boxed Wide, and frozen JSON fixtures in
Debug and Release. The installed regex qualifier passes all four unchanged
modes, direct rollback, and 29 allocation denials. The curl information
replay passes against native preview in both modes with the installed
25-export package, including ordered typed keys, alias lifetime, reset,
close, and failed-result rollback. Warm builds reject malformed metadata
and a stale archive and recover after restoring the exact inputs.

The unchanged two-unit datetime fixture also passes on that relocated
SDK in both build modes. With `TZ=UTC0`, it matches the native preview
output `86400:x:0:1:86400` and exits successfully. The fixture checks
monotonic clocks and unsigned cross-unit argument transport, checked UTC
and local parse, PHP `date` and `strtotime`, and preservation of the prior
destination after a failed parse. Both installed manifests link the
datetime, clock, date, strtotime and fields archives with no application
C++ or fallback.
[Published datetime fixture](../../../compiler/tests/fixtures/lowered_ir/datetime_module/main.phs)

On `8eec5ff2e`, the verified `process_result` role admits explicit checked
casts to its canonical `process_output` payload. The verified
`fragment_session` field uses its existing empty-owner default. On the
matching worker source `358dc5ed8`, all three unchanged process outcomes
and the unchanged I/O fixture match native preview in installed Debug
and Release. A failed explicit cast preserves the prior heap-backed output
in the caller's `finally`. Focused channel tests cover duplex delivery,
timeout, failed replacement with a live alias and last-owner retirement.
The retirement and timeout observers each record one fork, signal and
reap and closure of all four tracked descriptors. I/O checks preserve
the prior destination on hard read and allocation failure and close the
owner once. A composed replay at `174905ee9` also passes all three process
outcomes and the explicit checked-cast controls in both installed modes.
[Published process qualifier](../../../runtime_2/qualification/process_child/check_frozen.py)

On `174905ee9`, class-owned JSON vectors can stage inline rows that contain
nested authored cleanup. The composed relocated SDK passes row growth,
late failure and pull-reader unwind, and all five unchanged JSON outcomes
in Debug and Release. Both the composed replay and the worker's source
pin `ecd5f85f1` pass 145 allocation denials per mode, preserving the prior
value and releasing each completed row once with zero live allocations.
Native preview rejects the exact nested-vector field, so this witness
establishes Runtime 2 behavior only.
[Nested JSON vector qualifier](../../../runtime_2/qualification/json_reader/nested_vector_check.py)

On `c632aef7f`, `take` consumes the payload of a fresh checked result
when its existing layout supports move and staged replacement. A retained
result still supports repeated copies. The joined SDK passes inline and
class-owned JSON vector growth, late row failure, trailing-byte rejection
and pull-reader cleanup. Each installed mode passes 116 inline-root and 118
class-owned allocation denials, with prior destinations preserved and zero
live allocations. The five unchanged JSON outcomes also pass in both modes.
Native preview rejects the exact inline vector schema. Recursive authored
cleanup remains a separate implementation slice. Alpha keeps the existing
Runtime 2 JSON-private transfer rule. In both acyclic and recursive native
JSON comparisons, stock preview calls the destructor once on the moved-from
decoder-private child. The admitted acyclic Runtime 2 case and the recursive
prototype retire completed children in the same order and omit that extra
call. Failure diagnostics and prior destination match. Ordinary source
constructor temporaries retain their existing cleanup.
[Inline JSON vector qualifier](../../../runtime_2/qualification/json_reader/inline_vector_check.py)

On `9e5c8427b`, recursive JSON accepts inline authored children through the
existing typed immediate reader path. Diagnostic ordering, prior destination
and reverse retirement agree on both installed build modes. The relocated
composed SDK at `04cd18da5` passes 71 acquisition denials per mode, retires
each completed child once, and leaves zero counted live allocations. Stock preview's
extra moved-from destructor call is preserved in the comparison. The worker's
separate controls also confirm actual completed empty-label drops and matching
ordinary constructor temporary cleanup.
[Recursive cleanup evidence](../runtime_2_json_recursive_authored_cleanup.md)

The focused Webview replay on the relocated `8cb6efa3a` packed Wide SDK
passes Webview-only and combined UI/Webview selection in Debug and Release
on a private display. The installed qualifier verifies the Webview and
default fields archives by digest and checks that every application unit
uses LLVM without fallback. Each mode passes twelve ready-event delivery
denials and twelve close denials, preserves the prior or queued event as
expected, retires every view once, and leaves zero tracked allocations.
[Installed Webview qualifier](../../../runtime_2/qualification/webview/check.py)

The focused Linux FastCGI replay on the relocated packed SDK with compiler
source `898d41ff8` passes in Debug and Release with the provider source
detached. The real `cgi-fcgi` client verifies a counted NUL body, ordered
duplicate headers, oversized-body rejection and abandoned exchanges. The
native preview failure oracle and installed modes agree on the nine provider
failure and retry cases. Both installed manifests link FastCGI generation
`f69bc5a981ea02a7c30f1d0ddcec86caae004998f1d9ddd1595855b108eeb4e3` and
the default fields archive without application C++ or fallback. A rehashed
descriptor with reordered request fields is denied. Restoring the selected
descriptor recovers the build. The updated qualifier also passes against the
stock SDK, where FastCGI is the only selected archive.
[Installed FastCGI qualifier](../../../runtime_2/qualification/fcgi/check.py)

The composed relocated packed SDK at compiler source `898d41ff8` also
replays the 4,120-byte managed generic transport from a detached ordinary
library. Its publication is
`2ed1aa4ddae790bb9704ef55bce4334fea234ae0a647bf0bb15bfa36620ea186`.
Debug and Release each pass 42 allocation denials with 31 prior-value
observations and zero live acquisitions. The caller emits the 4,120-byte,
8-byte-aligned physical descriptor and links the detached archive without
application C++ or fallback.
[Installed heap staging qualifier](../../../runtime_2/qualification/installed_generic_heap/check.py)

On `abeceed29`, managed MySQLi callback and virtual dispatch transport reuse
the verified single-owner record layout, owned capture environment and typed
result slot. The joined packed SDK and both native preview backends pass all
seven Unix-socket cases of the unchanged fixture. Its C++-flavor source unit
is lowered to LLVM IR. The manifests link mysqli publication
`0b815439ff14b6915d6b4401d78005d46fa534801f3294fb7a8654855f07c0b7`
without application C++ or fallback. Both modes also reject a malformed
callback signature and recover the previous build. On worker source
`ae1bda26d`, both injected capture acquisitions preserve the prior statement.
The eighth fixture case passes on `abeceed29` in both installed modes and
both native previews using a disposable server in an isolated loopback
namespace. Both zero-argument connections use TCP port 3306. With the server
absent all four programs report the expected connection failure.
[Installed MySQLi qualifier](../../../runtime_2/qualification/mysqli/frozen_check.py)

The separate installed Numeric module fixture matches all 15 outcomes in
both build modes on `8cb6efa3a`. On `7083252b1`, the unchanged numeric
capability, generalized result and tagged output fixtures all pass in
installed Debug and Release. The new `result_or_bool<string>` representation
uses the approved 24-byte, 8-byte-aligned string slot. Byte 23 reserves `0xff`
for `false` and `0xfe` for `true`. A valid string tag denotes the payload,
including an empty string. Both modes match native across source-unit returns,
including empty, counted NUL, maximum inline and heap-backed strings, and
verify the emitted slot with LLVM. Inline cases and Boolean alternatives
allocate nothing. Denying either acquisition during heap creation and take
preserves the prior string with zero counted live allocations. The worker
also verifies rejection of malformed tag values by publication and emission.
The same composed SDK passes all ten unchanged Core outcomes in both modes.
[Compact carrier qualifier](../../../runtime_2/qualification/bool_text/check.py)

On `d8278cbba`, a cooperative producer and relay deliver the compact carrier
through the existing typed frame and caller staging. A real suspended
`finally` covers normal Boolean and heap string outcomes, plus a replacement
throw that preserves the prior destination. Debug and Release match native
preview with no application C++ or fallback. On `04cd18da5`, all four
outcomes pass application sanitization and leak detection in both modes.
The focused wait replay still
makes permanent wait failure catchable, runs caller `finally`, and releases
staged checked text on canceled delivery.
[Compact async qualifier](../../../runtime_2/qualification/bool_text/check_async.py)

On `24d4a601a`, cooperative frames also accept owned string arguments.
Caller lowering snapshots the argument at its written position. Successful
frame allocation transfers the snapshot into typed capture storage. Frame
retirement releases it on normal completion, replacement exception or
host-wait cancellation. The joined Debug and Release replay matches native
for direct and relayed calls with an embedded NUL, a later mutating argument,
and mutation of the captured parameter. Both modes also pass application
sanitization and leak detection on the four ordinary outcomes and two
canceled waits.
[Owned async text qualifier](../../../runtime_2/qualification/authored_scheduler/check_text_inputs.py)

On `04cd18da5`, ordinary atomic SDK installation publishes the validated
sparse cursor source. Applications select it through `runtime::sparse-cursor`.
The relocated packed and stock/cooperative profiles verify private and
borrowed cursors, exact provider selection, denial of missing or changed
provider input before replacing the warm build, and recovery after restoring
the source. General managed and detached sparse layouts remain open.
[Installed sparse qualifier](../../../runtime_2/qualification/sparse/check_installed.py)

On `a3fe76598`, R04 borrows scalar-only payload-enum vectors through their
existing typed record layout and ordinary read leases. The relocated worker
SDK matches native for 12 runs across Debug, Release, active and sleep waits.
The focused witness covers cardinality, overlapping readers, an empty tail,
and a late bounds failure that preserves the prior result vector and leaves
the earlier writer undispatched. It exercises grants and counts. Enum value
inspection in workers, mutable vector grants, hash grants and managed enum
payloads were outside that pin. Alpha uses one-byte, byte-aligned empty records
throughout storage. On `81cd6f4ca`, the same geometry serves standalone and
embedded values, vector and hash elements, and worker projection. Nested
empty fields have offsets 0 and 1. Both installed modes pass checked grants,
overlap, bounds and rollback under both wait policies. Rebuilding a detached
library that observes private layout creates a new pin. Restoring the old
pin restores the old library's scalar results.
[Read-only enum segment qualifier](../../../runtime_2/qualification/workers_threaded/check_read_enum.py)
[Empty-record layout decision](../runtime_2_worker_inline_record_parity.md#alpha-layout-decision)

On `9337f976a`, R04 accepts exclusive scalar-payload-enum vector grants and
read and exclusive grants on canonical integer- and text-key hashes. Both
use the existing 16-byte, 8-byte-aligned enum layout. The joined qualifier
matches native preview in 64 installed runs across Debug, Release, active
and sleep waits. It covers disjoint hash `foreach` copies, repeated grants,
and prior result, payload and writer retention after overlap or late bounds
failure. Worker `match`, managed enum payloads, and vector indexed enum
copies remain denied on both backends in the matched cases.
[Enum segment qualifier](../../../runtime_2/qualification/workers_threaded/check_read_enum.py)

A fresh packed Wide and cooperative SDK staged from `a3fe76598` passes the
original and boxed twelve-module smoke cases in Debug and Release after
relocation and publisher source detachment. Both build modes use LLVM for the
application and select the expected module archives. The sparse receipt and
cooperative scheduler remain present in the same installation. A staging
attempt with an incomplete Webview include path left the destination absent.
[Wide selection qualifier](../../../runtime_2/qualification/wide_selection/check.py)

At `f46764a51`, the focused RT1 Core replay passes through the relocated
launcher from both a source library and its detached archive. The launcher
rejects a damaged client archive and a valid but mismatched fields generation.
Restoring the original pins recovers the application. This also verifies
that the source-only staging path still leaves Wide selection unavailable.
[Core fields and archive qualifier](../../../runtime_2/qualification/fields/library.py)

On `37f263ba4`, packed JavaScript literal-key `mixed` rows and `dynamic`
brace objects use the existing staged keyed initializer. The joined Wide
SDK matches native C++ and native LLVM for evaluation order, numeric-string
and counted NUL keys, copy-on-write, aliases, duplicates, and range errors.
Seven denied allocations per build mode preserve the prior value with zero
outstanding allocations. A malformed computed-key edit preserves the warm
binary and restoring the source recovers both modes. The computed-key
reducer also fails on both native preview backends.
[JavaScript boxed literal qualifier](../../../runtime_2/qualification/boxed_json/js_keyed_check.py)

The focused R01 replay at compiler source `8a28ea654` passes the six
carrier and unwind fixtures and all 37 nullable-place outcomes in Debug
and Release on the composed packed Wide SDK. Each application manifest
uses LLVM without support sources, native bindings or fallback adapters.
[Installed R01 qualifier](../../../runtime_2/qualification/r01_fixtures.py)

At the same source pin, an actual compiler driver trace covers a cold
shared generic source library, its detached client, unchanged rebuild,
affecting edit, and recovery. Clang compiles seven cold units and one
changed unit with `-x ir`. The unchanged build reuses native output, and
restoring the source recovers the original output. No captured command
invokes a C++ driver or accepts a C++ source.

On `1375ed074`, authored hash rows can use the existing forward descriptor
with direct shared owners and a verified compact integer-vector field.
All four unchanged `hash_record_mixed` modes match both native previews in
installed Debug and Release without application C++ or fallback. Four
late allocation denials per mode keep the previous key order and field
values. Retry matches the expected retirement order. The composed check
passes ASan, UBSan and LeakSanitizer with zero counted live allocations.

On `487563544`, the forward descriptor also handles nested authored hash
rows through the same verified member table. Failed physical acquisition
releases completed member storage through the discard path. Published rows
still retire their authored body before the nested body. All four unchanged
`hash_record_embedded` modes match native C++ and native LLVM in installed
Debug and Release. Each installed mode passes all 44 allocation denials
under ASan, UBSan and LeakSanitizer with zero counted live allocations.
The late denials preserve values and key order, and retry preserves the
retirement trace. The inline and recursive JSON controls also still pass.

After the nested hash change, the focused record-vector replacement and
assignment controls match native for existing-slot replacement, checked
bounds, and same-slot references. In each installed mode, 15 replacement
denials and 12 assignment denials leave zero live allocations. The assignment
fixture also recovers from a rejected edit and matches a fresh build.
[Replacement qualifier](../../../runtime_2/qualification/record_vector_copy/replacement_check.py) ·
[Assignment qualifier](../../../runtime_2/qualification/record_vector_copy/assignment_check.py)

On `7e14983e0`, a privately copied inner vector passed to the List element
operation discards its temporary element storage. Published elements and
ordinary source locals still retire. The unchanged `record_vectors` and
`record_vector_drop_order` fixtures and the direct-result, literal, named
value and ordinary-local controls match both native previews in Debug and
Release. The composed SDK passes 28 ASan, UBSan and LeakSanitizer allocation
denials per mode, including all six late denials that preserve the prior
element and match the retry trace with zero tracked live allocations.

At `9337f976a`, 56 additional installed/native comparisons pass on unchanged
parallel segment, numeric, release-worker and shared generic sources under
both wait policies. Managed-element grant denials agree for the tested
shapes. The scalar union change at `5b211f85e` adds ordinary vector and
integer-keyed hash storage, vector read/write grants and hash read grants
for the verified `int`/`bool` overlay. The installed qualifier passed 36
native comparisons with both wait policies. Wider overlays and general
segment providers still need coverage.
[Scalar union collection review](../runtime_2_scalar_union_collection_review.md)

At `1039972a7`, private cooperative producers can take by-value shared
record owners. The caller evaluates and retains each input before later
arguments can rebind the source. Lowering moves that retained pointer into
the producer's typed frame once allocation succeeds. The frame cleanup
retires it after the active suspension guards. The scheduler ABI and
archive remain the same. A relocated SDK with provider source removed
uses receipt `a9284b02ca1e3c4054e743e7243c456f14a887d5e2280a056e3e753ba270aa13`
and archive `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.

The cross-unit direct and relayed cases match native C++ and native LLVM 1
in both installed modes through two real suspensions. A source throw from
`finally` and a host-wait failure at either timer preserve the previous
result and release both owners once. A local allocation probe denied the
direct root, relay root and awaited child frame in each mode. Each denial
exits with the existing `allocation_failed` diagnostic and releases both
owners once. The existing owned-text and wait-policy qualifiers also pass.
The application manifests use LLVM for application code without C++ or
fallback. Exported, borrowed and generic task inputs still need independent
qualification.
[Shared input qualifier](../../../runtime_2/qualification/authored_scheduler/check_shared_inputs.py)


The joined source at `e3695d334` also covers by-value `?string` input to
private cooperative tasks. Lowering uses the existing 24-byte nullable-text
slot. The start path moves the complete snapshot into the frame after
allocation and restores the source's absent sentinel. A fresh SDK with both
cooperative async and workers active matched native C++ and native LLVM 1
in 12 nullable-input modes per installed build, including absent, present
empty and counted NUL bytes. Twelve wait failures per build preserved the
prior destination. The ordinary string and shared-owner input checks also
passed. The composed qualifier verifies both archive identities in the
launcher manifest.
[Nullable input qualifier](../../../runtime_2/qualification/authored_scheduler/check_nullable_inputs.py)

In the same SDK, `5cded98ca` extends scalar-union storage to the registered
numeric and Boolean arms and uses both existing dense hash grant providers.
All 48 installed/native comparisons passed with active and sleep waits.
Integer- and text-keyed hash grants both exposed successful arm changes to
the caller. Overlapping aliases preserved both values and the prior result.
[Expanded union qualifier](../../../runtime_2/qualification/workers_threaded/check_scalar_union.py)


At `eaef51ab9`, private cooperative producers accept by-value `float`.
The existing call and typed frame carry binary64 bits in a word. On a
fresh relocated boxed and cooperative SDK from joined source `faf09b202`,
14 cases per installed build matched native C++ and native LLVM 1. The
cases distinguish negative zero, positive zero and a negative fraction,
check direct and relayed real suspension, and preserve the prior result
on a later argument failure or a throwing finalizer. Twelve permanent
wait failures per installed mode also preserve the prior result. The
nullable text regression passes in both modes. The scheduler archive
remains `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
The boxed profile selects it with receipt
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`.
The qualifier verifies the default Fields archive when the catalog selects it.
[Float input qualifier](../../../runtime_2/qualification/authored_scheduler/check_float_inputs.py)

At `faf09b202`, installed `json_decode_as<Row>` and `Row::decode(reader)`
accept a scalar inline data root with an authored destructor. Preparation
routes the schema to the existing step reader and the existing result
layout. The fresh relocated Wide SDK matched native success, checked
failure, pull-reader unwind and authored destructor order in Debug and
Release. The unchanged JSON module fixture matched all five outcomes in
each mode. The fresh packed cooperative SDK also passed 37 allocation
denials per mode with AddressSanitizer and UndefinedBehaviorSanitizer and
zero tracked live blocks. Leak detection was disabled for that run.
The reader publication is
`268ea88fdc77dc619212103ae11cdde5f72037d1db375751850998fd73efd9e7`.
[Inline root qualifier](../../../runtime_2/qualification/json_reader/inline_root_check.py)

The fresh relocated twelve-module Wide SDK at that pin passed the original
and boxed smoke fixtures in both installed modes after publisher source
detachment. WSL used the extracted WebKit libraries and helpers in a
private mount namespace and a private Xvfb display. The installed
application manifests verified LLVM inputs without C++ or fallback.
[Wide smoke qualifier](../../../runtime_2/qualification/wide_selection/check.py)


At `caea093b9`, private cooperative producers accept by-value `?int` and
`?bool`. Common lowering checks each carrier against the ordinary call
layout and reserves the same typed two-word aggregate in the frame. LLVM 2
stores and reloads that aggregate. The scheduler ABI and archive are the
same as for float inputs.

A fresh relocated boxed and cooperative SDK with provider source removed
matched both native backends in 14 cases for each carrier in Debug and
Release. The cases distinguish absence from present zero or false, test
real direct and relayed suspension, and preserve the prior result after
an argument failure or a throwing finalizer. Twelve permanent wait
failures passed for each carrier per installed mode. The float and
nullable text regressions pass on the same SDK. A disposable cross-unit
fixture passed four more modes per build with nullable int, nullable
Boolean, float, string and nullable string together in one frame, including
throwing finalizer paths. The qualifiers check the typed LLVM capture and
reload, actual SDK archive identities, and the absence of application C++
or fallback inputs.
[Nullable int qualifier](../../../runtime_2/qualification/authored_scheduler/check_nullable_int_inputs.py) ·
[Nullable Boolean qualifier](../../../runtime_2/qualification/authored_scheduler/check_nullable_bool_inputs.py)


At `ea8692831`, nullable float input uses its ordinary two-word aggregate
and the same typed capture path as nullable int and Boolean. Joined source
`3f2b85491` matches both native previews in 18 cases per installed build,
including absence, negative zero, positive zero, a nonzero fraction,
direct and relayed real suspension, and prelaunch and finalizer failures.
Both earlier nullable carrier qualifiers pass on the same relocated SDK.
[Nullable float qualifier](../../../runtime_2/qualification/authored_scheduler/check_nullable_float_inputs.py)


The installed generic provider and relay in the published `generics.sh`
fixture also pass unchanged in Debug and Release on the relocated packed
SDK with compiler source identical to `88047bcfd`. The ordinary installed
launcher passes both the source chain and the detached chain. That covers
readonly and by-value generic inputs, three-binder forwarding through two
libraries, the Integer export at the byte boundary, and owned strings,
records, builders, vectors, maps and nullable values in the same client.
The base publication is
`dd7779121f5d581746b1983a7fde957fc6a7e626d4e29a5815c9157eae087256`.
The relay publication is
`abb915edfc536506c84165abaa1ffeae3256d5592a28a9d889a7294b90b5ce6d`.
A failed Integer capability bind and a valid but incompatible base
publication each preserve the warm executable. Restoring the original
inputs recovers it. Both detached application link receipts select the
expected archives and use LLVM without application C++ or fallback.
[Installed generic export qualifier](../../../runtime_2/qualification/installed_generic_exports.py)

A six-case slice of the preview Element compile matrix identified a private
`?Exception` parameter and detached generic gap. `55246183b` admits its
by-value snapshot and reuses the 8-byte strong owner descriptor when the
caller binds its Element capability. Four cross-unit cases match both native
previews and installed Debug and Release. They verify present and absent
delivery, a finalizer replacing a pending error value, and a later argument
failure preserving the previous output. ASan and UBSan passed 11 allocation
denials per installed mode with zero tracked live blocks. Leak detection
was disabled. The full Element and dev002 replays remain pending.
[Installed generic export qualifier](../../../runtime_2/qualification/installed_generic_exports.py)

`ebebeea80` admits int-backed nominal enum values as cooperative task
inputs. The existing `i64` call and capture preserve signed and
larger-than-32-bit values. The relocated boxed SDK matches native C++ and
native LLVM 1 across 14 cases in each build, including direct and relayed
real suspension and preservation of the prior destination on failure.
Nullable float still passes in both modes. The scheduler archive remains
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
[Enum input qualifier](../../../runtime_2/qualification/authored_scheduler/check_enum_inputs.py)



On `9db692652`, private cooperative producers accept an existing controlled
`unique<T>` move through the guarded caller slot. Frame creation transfers
that pointer only after allocation succeeds and clears the caller slot.
Destroying the frame clears and releases its input after the active
suspension guards. The existing direct payload optimization stays active
for closed synchronous owners. The cooperative lowering requires the
controlled slot for both root and relayed task calls.

A fresh relocated boxed and cooperative SDK with provider source removed
matched native C++ and native LLVM 1 across seven modes per installed build.
The checks cover direct and relayed suspension, sibling argument failure,
a throwing finalizer and first or late permanent wait failure. Three
separately targeted frame allocation denials per build release the moved
owner exactly once and leave zero tracked live blocks. A closed owner
control still emits direct payload retirement. Task IR has one input
reset and release for each producer and no task-side retain for this input.
The concurrent shared-owner and enum qualifiers still pass. The scheduler
archive remains `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
[Unique input qualifier](../../../runtime_2/qualification/authored_scheduler/check_unique_inputs.py)


The relocated packed Wide SDK with source at `a3ccce931` and recorded
checkpoint `55ebbb744` passes all ten unchanged Core outcomes, the numeric
transport fixture and its five narrow width controls, and six R01 carrier
and unwind fixtures with all 37 nullable-place outcomes in Debug and Release.
The focused drivers require LLVM inputs without application C++ or fallback.
[Core qualifier](../../../runtime_2/qualification/core_frozen/check.py) ·
[Numeric qualifier](../../../runtime_2/qualification/numeric_transport/check.py) ·
[R01 qualifier](../../../runtime_2/qualification/r01_fixtures.py)

The next Element sample found a detached generic copy of `?hash<string,string>`
reaching the legacy record descriptor gate. `7f62c8697` admits the existing
64-byte reserved nullable hash as a presence-aware shared Element descriptor.
The detached caller passes that descriptor to the existing generic body. Both
installed modes distinguish absence from a present empty hash and preserve
populated copies through source mutation. The same descriptor serves vector
growth, copy and replacement. Both native previews match the by-value generic
and vector cases. The native readonly generic witness rejected that nullable
operand, so the readonly call is an installed control. ASan and UBSan passed
69 allocation denials per installed mode with zero counted live allocations
and 28 complete prior-destination traces. Leak detection was disabled.
[Installed generic export qualifier](../../../runtime_2/qualification/installed_generic_exports.py)


`1b0cbba81` enables ordinary checked sparse `foreach` over the installed
source provider. At joined `59e92c8fe`, the fresh relocated boxed SDK selects
sparse publication `c4a7b86df57326c13761f15fcc096fb577f42d2fb01d16d116d13ec234ac0b7e`.
Both installed build modes match six cross-unit native cases for by-value
snapshot, aliased removal and slot reuse, growth, reset, loop control and
checked delivery. LLVM uses the prepared frame-independent loop, current
extent and progress checks, and checked key/value projection. ASan and UBSan
passed seven snapshot and five aliased-mutation allocation denials per mode
with zero counted live allocations. Leak detection was disabled. A damaged
provider preserves both warm products. At `6bd8fc9a8`, a const reference
can use the same verified source provider through synthesized `foreach`
reads. Written calls still pass through ordinary method admission. The
joined `0d8353475` SDK matched nine cross-unit traces against both preview
backends, including slot reuse, relocation and reset through a writable
alias. Both installed modes retain the required bounds checks and repeat
all twelve allocation denials with zero counted live allocations. The
provider tamper and edit/recovery cases still pass. Detached sparse
publication remains open.
[Synchronous sparse qualifier](../../../runtime_2/qualification/sparse/check_synchronous.py)

At `59e92c8fe`, private cooperative producers can take by-value weak
observers through the caller's existing guarded staging slot. Frame creation
moves the existing weak count after allocation and frame cleanup clears the
slot before releasing it. Both installed modes match native C++ and LLVM 1
in ten direct and relayed cases, including expiry before resume, sibling
reassignment or throw and replacement through `finally`. Eight permanent
wait failures and three targeted frame allocation denials per build leave
zero tracked live allocations. The scheduler archive and ordinary argument
ABI remain unchanged.
[Weak input qualifier](../../../runtime_2/qualification/authored_scheduler/check_weak_inputs.py) ·
[Remaining cooperative inputs](../runtime_2_cooperative_input_audit.md)


At joined `0d8353475`, installed private cooperative producers accept by-value
`vector<int>` through the verified nominal type and ordinary snapshot ABI.
The caller holds the snapshot until frame allocation succeeds. The frame
then owns the buffer and uses its normal cleanup. In Debug and Release, the
cross-unit direct and relayed witnesses match both native previews and
retain the correct vector and prior result through later operand effects,
real waits, resize and a throwing finalizer. Each installed mode passes
eight wait failures and eight allocation denials with zero tracked live
allocations. The same scheduler archive serves both modes and the
applications compile without C++ or fallback. Other vector types and
standalone vector locals remain outside this admission.
[Cooperative vector input qualifier](../../../runtime_2/qualification/authored_scheduler/check_vector_inputs.py)

The same SDK passed the installed source and detached generic provider and
relay replay in both modes, including checked Integer admission, recovery
after a conflicting publication, and nullable Exception and text-hash
copies. Provider and relay publications are
`dd7779121f5d581746b1983a7fde957fc6a7e626d4e29a5815c9157eae087256` and
`abb915edfc536506c84165abaa1ffeae3256d5592a28a9d889a7294b90b5ce6d`.
[Installed generic export qualifier](../../../runtime_2/qualification/installed_generic_exports.py)

## Alpha selector compatibility decision

Alpha supports selector catalog consumers written in Simple C++ and built
with LLVM 2. The preview's generated C++ consumer header and native C++
caller API are an intentional Alpha compatibility change. The proposed
native bridge is superseded. The preview catalog and native witnesses
remain the reference for selected values, field order, and failures.

The first witness at `3f2b85491` ports the existing Customer selected JSON
consumer. Its qualification generator takes the unchanged selector and emits
an ordinary `project_customer(const string&): result<mixed>` library. The
normalized plan matched preview byte for byte with digest
`c790628523d1184f7e5f8819f793b3ab0b02ad8082421ba62f1302f890111961`.
The relocated packed and cooperative SDK reproduced the detached publication
`ee25e2da279e8b6f8ad21f9cb33851b6da96ae6c71cbc79375fb614cdee1666e`
and Customer archive
`7b94069096b0f6649c3b9f6141fde98d6777b9a35701c4e4caf9668d4b68bd63`.
The consumer builds after removal of model and provider sources with LLVM
inputs and libc linkage. Both installed modes matched 27 preview outcomes,
including 21 checked messages, byte offsets and paths and preservation of
the prior destination. Runtime 2 retains the pull reader's source file and
line for those errors. Preview returns an empty file and line zero. Damaged
archive rejection and restoration passed at the same pin.
[Customer qualifier and artifact inventory](../../../runtime_2/qualification/selector_customer/README.md)

| Simple C++ selector capability | Alpha evidence and remaining work |
| --- | --- |
| Catalog publication | The ordinary library manifest hook generates the unchanged Customer selector and publishes a detached archive. The selected generator, SDK and source inputs are pinned. The installed witness checks warm reuse, edit, rejection and recovery. Typed nominal archive metadata remains open. |
| Selected decode | Customer strings, integers, Boolean, objects and ordered arrays are covered. The shallow invoice witness adds omitted versus null scalar and singular owner fields. Other schema shapes and typed projection access remain open. |
| Selected encode | Detached Customer encode matched three preview cases, including empty sequences, nested records, record order and embedded NUL. The typed encoder works inside the library. Nominal archive signatures and remaining shapes still need coverage. |
| Typed traversal | Match selector order and occurrence identity for repeated owners. Qualify the Simple C++ callback and lifetime contract. |
| Row binding | Match parent and element indices, retained scalar values and rollback of rows, cells and sequences on failure. |

Ordinary
`json_decode_as` still takes a concrete data record. Both targets reject a
vector as the root type and accept supported vector fields within records.
[Preview selector catalog](../../selector_writers.md) ·
[Preview selected-decode failure evidence](../runtime_2_json_selected_decode_native_failures.md)


The selected-encode qualification at `561260ef3` uses ordinary pre-generation
and publication. Its joined relocation run matches native bytes in both
modes at publication `a92e325a8e00315a6468c6f7c87cac6c31b2a33eded133787018038dc7b2777e`,
primary archive `894591210f1610db8bd7de87ed4a6d4a950cd06891cdf2ff5e5077677fde90a4`.
At `e1edf39be`, the ordinary library manifest hook accepts generated Simple
C++ under the existing executable allowlist and declared-input model. The
receipt binds the generator executable, compiler and selected SDK inputs,
and generated source bytes. The joined relocated replay matches 27 decode
and three encode cases per build mode by using only the ordinary catalog
archive with producer sources removed. Generator and SDK changes invalidate
reuse. An SDK change during generation or invalid selector edit preserves
the warm generation and archive. Restoring the selector reproduces
publication `cd9cf85a5ccad9e171f552210228c55896ad8a6143a067d3805afc1fc66ee6c8`
and archive `d8411fc3021d8e60f8892db9b7485cc36386100ac528b698c184616147b591f4`.
[Selected codec qualification](../../../runtime_2/qualification/selector_customer/README.md) ·
[Nominal projection metadata proposal](../runtime_2_selector_nominal_publication.md)


The shallow invoice qualifier at `2b2b5a7de` builds an ordinary detached
Simple C++ archive from the unchanged `InvoiceData::{*}` selection. Joined
Debug and Release match ten selected outputs and twelve checked failures
against native preview. The witness distinguishes omitted keys, explicit
null, integer zero, empty and counted NUL text, and a present owner yielding
an empty projected object. Both modes use publication
`27359ffb35d93707578512d759d3f57a9619b2e740abe43125a3edc423e382bf`, main archive
`76f49409b4643fa2698527a371cdeca53543c9558d6d7657f92dcbb0615a38a5`.
The ordinary publisher still rejects the tested typed `result<CustomerSelection0>`
export. The qualification generator and stock ordinary publication continue
serving the boxed projection witness.
[Nullable invoice qualifier](../../../runtime_2/qualification/selector_customer/invoice_check.py)

## Filesystem and MySQLi consolidation

The approved batch reuses the existing C ABI projections and canonical
owned storage without changing published signatures or physical ABI.
Filesystem scan copies each bounded `readdir` name before the next read
and sorts by unsigned bytes using authored readonly comparisons and moves.
Qualification compares native behavior, directory close and rollback,
allocation count and peak bytes. MySQLi qualification covers field reads
with NULL, empty and counted NUL data, immediate typed and boxed parameter
bind lifetime and presence, and retained `bind_param` slot reassignment,
repeated capture, failure and release. The focused WSL batch is composed
and verified at `a3ccce931`.

The MySQLi side of the batch is composed at `c666455ef`.

| MySQLi build | Publication | Archive |
| --- | --- | --- |
| `561260ef3` baseline | `3ccb9736cca0d184e8072aada2a4766cb6ffd9dc11d56d1e4abc1530f0c36650` | `62c75f2624127c117a5b18449df8c75961b4146b209d56c93a91438d8dd0e3cd` |
| `c666455ef` | `3c5c61781635720b0aa9db48940aafb917b74ca52175df6ebe283d77eaf9a288` | `27d488928d7bad53cbc815de07339073752cf804668627af27a6a154422e3b59` |

All 80 defined C symbol names and kinds match, as does the published
interface apart from the archive inventory. Immediate typed binds use
evaluated scalar or counted text inputs. Immediate boxed binds capture one
evaluated packed table for synchronous execution. Retained descriptors hold
caller slot addresses and reproject current scalar bits and text or boxed
payload on each execution capture. The ASan and UBSan host observer passed
three NULL, empty and embedded-NUL read projections, five successful binding
cases and five invalid code or kind rejections on each provider.

The isolated private-socket MariaDB and Connector/C checks passed eight
ordinary fixtures and five injected failures in each installed build mode,
including attempted invalid capture, prior unread row preservation, retry,
and exact descriptor and capture release. The joined relocated SDK matches
the published seven-branch MySQLi fixture in both modes. The composition
fixture passes on the baseline and the joined candidate with both new
provider archives. It checks unsigned filename order, retained counted byte
delivery after slot reassignment, and present-empty versus SQL NULL on a
private Unix socket.
[Filesystem and MySQLi composition qualifier](../../../runtime_2/qualification/filesystem_mysqli/check.py)


The owned filename scan closes the directory before authored heapsort.
It borrows canonical text for each unsigned byte comparison and moves owned
slots. All 39 public filesystem export rows match. The Wide publication
adds the existing `checked-shifts` service for the authored heap index
calculation. The joined Wide package is
`270c5f9a8bf6261f579f29a3158f6592afe24e3c940d95f1f5486dcd38d4ceaa` with archive
`b59afbd6ac9522856d0515229d038aeccc93b773ea611e99b5fda7b269038c05`.
The paired source-only qualification repeated the 17 native comparison cases
and four synthetic record cases per role. All 20 counted allocation denials
close the directory once, preserve the previous result, and leave zero
tracked live bytes. ASan and UBSan ran with leak detection disabled.

| Filenames | Allocations while open | Allocations after close | Peak requested bytes |
| --- | ---: | ---: | ---: |
| 3 | 3 → 4 | 12 → 0 | 379 → 176 |
| 96 | 7 → 71 | 94 → 0 | 23,169 → 11,304 |

Both result routes reproduced the same measurements. They count requests
within the export and its callees, excluding libc directory storage,
consumer output, allocator metadata and probe bookkeeping.
[Filesystem scan evidence and exact standalone pins](runtime_2_filesystem_scan_candidate.md)

The fresh relocated twelve-module SDK at `a3ccce931` passed the original
and boxed Wide launcher smoke cases in Debug and Release. The filesystem
and MySQLi publisher sources were detached before the application builds.
This is the focused WSL batch evidence.


### One-statement MySQLi mode-switch acceptance

The frozen SDK at compiler `a3ccce93112a285d56780871abc3769d8c61717f` and
documentation checkpoint `55ebbb744` rejects `db_execute` both before and
after retained binding in the same statement scope. The compiler reports `Bound owner must stay
confined without aliases of unproven lifetime` before linking the application.
The requested one-statement immediate, retained, immediate sequence therefore
has a frozen acceptance failure in Debug and Release. The immediate-only
and retained-only controls each pass on the same frozen SDK in both modes
using a private MariaDB socket. The underlying Connector/C archive remains
`27d488928d7bad53cbc815de07339073752cf804668627af27a6a154422e3b59` at publication
`3c5c61781635720b0aa9db48940aafb917b74ca52175df6ebe283d77eaf9a288`. The frozen
catalog digest is `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The selected Linux Connector/C is `libmariadb.so.3` version 3.3.17 with digest
`e49b3fd1d0a50ecf857ec2929e96cbcab0a7e50688ff1e4bddf45575efe0929a`.

The joined compiler at `c807a7bfab87e0353b66b4cfb4305156aeec55af` admits the
exact verified synchronous MySQLi export and nominal statement argument as a
confined observation. The qualifier verifies rejection of an arbitrary call,
a source function with the same spelling, and the unsupported named form.
The SDK replay overlays the joined compiler files onto a separate copy of the
frozen SDK and reuses the same catalog, publication, archive and loaded
Connector/C. It uses MariaDB 10.11.14 on a private Unix socket.

Both installed modes pass the one-statement sequence for invalid-code rebind
and for a forced allocation denial. The retained retry reads the reassigned
slots through the original descriptor. The final immediate execute uses its
own capture and different type-code order. Results distinguish SQL NULL,
present-empty and counted embedded NUL data. The counted observer reports
one native statement, four live binds, four executions and four retrieved
results, exactly four capture retirements, one descriptor retirement and one
statement close in each run. The injected-denial run reaches the checked
retry and propagates `allocation_failed`. This result qualifies the joined
compiler correction and preserves the original frozen compile-time failure.
[Installed MySQLi witness and replay driver](../../../runtime_2/qualification/mysqli/frozen_capture_switch_check.py)


## Fresh selected Core and Wide SDKs

The WSL checkpoint `05affcf99ec9cec11fceef61f56a560e8a259f82` builds fresh
Core and Wide SDKs with `stage.sh SDK --boxed-sdk --cooperative-async` and
`stage.sh SDK --boxed-sdk --wide --cooperative-async`. Both are relocated
before application builds and use their ordinary `scpp` launcher and project
manifests. The replay removes the scheduler, JSON, filesystem, and fields
publisher sources from both installations, and the UI and Webview publisher
sources from Wide.

| Selected artifact | Pin |
| --- | --- |
| Core catalog | `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3` |
| Wide catalog | `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b` |
| Scheduler publication | `3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2` |
| Scheduler archive | `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806` |

Core matches all ten outcomes of the unchanged fixture in Debug and Release.
The numeric transport witness passes both modes, including five narrow widths
and opaque `uint64` storage. The checked Integer and Element source and
detached archive replay passes in both modes with conflicting-generation
recovery. The packed `mixed` and `dynamic` async input tests also pass with
70 counted allocation denials per mode and zero live blocks.

Both installations run the combined boxed JSON and cooperative async witness
in Debug and Release. A suspending finalizer either delivers heap-backed text
or replaces the return with an exception and preserves the caller's prior
value. Missing scheduler selection rejects both builds and leaves both warm
executables and LLVM manifests byte-identical. Restoring the existing
selection recovers both modes. The Wide witness also links its installed
JSON document and pull reader companion archives and matches all five frozen
JSON outcomes in Debug and Release. The driver accepts the staged SDK as a
disposable input for this rollback check.
[Installed SDK qualifier](../../../runtime_2/qualification/authored_scheduler/check_sdk.py)

Wide publication initially stopped at missing GTK development headers and,
after supplying staged headers, at missing WebKit runtime discovery. The
ordinary installer left the requested destination absent on both attempts.
It then published all twelve selected Wide modules using the prior WSL
qualification headers and staged shared libraries. The unchanged and boxed
Wide smoke applications both pass in Debug and Release in that hosted setup.
The ordinary launcher uses LLVM inputs and the installed module archives.
The local Xvfb socket requires host permission. Under the command sandbox,
an independent GTK probe fails to connect and the Wide application stops at
UI initialization. The ordinary host still needs its own desktop
prerequisites for a clean-host qualification.
[Wide selection qualifier](../../../runtime_2/qualification/wide_selection/check.py)

### Wide host dependency preflight

At `31de0ace5` on WSL Ubuntu 24.04, the ordinary staging command ran with a
fresh destination, `PATH=/usr/bin:/bin`, and no dependency overrides:

```bash
env -i PATH=/usr/bin:/bin LANG=C bash runtime_2/stage.sh \
  "$NEW_WIDE_SDK" --boxed-sdk --wide --cooperative-async
```

The installer reached UI publication and returned `Missing ui development
headers` because `pkg-config` could not find `gtk+-3.0`. It left the selected
SDK destination absent. This is a dependency discovery and failure cleanup
check on the current WSL host. Fresh deployment and desktop execution
remain to be verified on a host with those dependencies installed.

| Provider | Required discovery | WSL preflight |
| --- | --- | --- |
| Curl, MySQLi, Regex | Curl and MariaDB headers and shared libraries, plus `pcre2.h` and `libpcre2-8.a` | Found through the standard compiler paths. |
| UI | `gtk+-3.0` development metadata and GTK, GLib and GObject shared libraries | Runtime libraries found. Ubuntu `libgtk-3-dev` is absent. |
| Webview | `webkit2gtk-4.1`, `json-glib-1.0`, and `gio-unix-2.0` development metadata plus WebKit, JavaScriptCore, JSON-GLib and GIO shared libraries | GIO runtime found. WebKit, JavaScriptCore and JSON-GLib runtime libraries and all three metadata entries were absent. Package candidates include `libwebkit2gtk-4.1-dev`, `libjson-glib-dev`, and `libglib2.0-dev`. |
| FastCGI | `fcgiapp.h` and `libfcgi.so.0` | Runtime library found. Ubuntu `libfcgi-dev` is absent. |

A working display is needed for hosted GTK/Webview execution. The hosted
service witnesses have separate prerequisites. This preflight ran no
display or service witnesses.
[WSL staging log](/tmp/scpp-r2-wide-host-preflight.yTwu3R1v/stage.log) ·
[Discovery log](/tmp/scpp-r2-wide-host-preflight.yTwu3R1v/discovery.log)

### Isolated WSL Wide installation and smoke

At `d0dfa77ff`, an APT download-only run selected 176 Ubuntu 24.04 packages
and extracted them into a private WSL directory. A rootless mount namespace
exposed the package files at the standard `/usr` paths. The ordinary stage
command above ran without SDK, library search, or pkg-config path overrides.
It published all twelve Wide modules at catalog
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
Desktop development metadata remained missing from the outer WSL host.

The focused qualifier ran the original and boxed applications through
ordinary installed `scpp` in Debug and Release. All four passed with an
authenticated Xvfb display in a private temporary filesystem. The
qualifier checks GTK initialization, Webview readiness, ordered regex
callbacks, boxed JSON and query behavior, and the LLVM manifests. Both
programs used LLVM application inputs and linked their selected provider
archives. The run did not exercise external services or the full Wide
release matrix.
[Package inventory](/tmp/scpp-r2-wide-isolated.MnRXltAl/packages.tsv) ·
[Installer log](/tmp/scpp-r2-wide-isolated.MnRXltAl/stage.log) ·
[Smoke log](/tmp/scpp-r2-wide-isolated.MnRXltAl/smoke.log)


The relocated Core SDK also passes the unchanged eight-mode managed async
fixture and the six-mode heap-backed `result<string>` fixture in both build
modes. Direct `async_wait` and relayed `await` deliver 72 counted bytes,
including 24 NULs. Host probes confirm the real waits, including the wait in
`finally`. Returned failure, a throwing `finally`, and an injected wait
failure preserve the prior destination. LLVM verification passes and the
applications link only libc as a dynamic dependency.
[Installed cooperative qualifiers](../../../runtime_2/qualification/authored_scheduler/check_installed.py)

The focused R04 replay activates the worker archive on a copy of the exact
Core SDK. In both active and sleep modes, denying the second thread startup
preserves the prior result and staged grants. Retry reuses the already started
thread, and shutdown joins each started thread once. The after-join observer
forces completion order 2, 1, 0 and propagates failure 0 by submission order.
It releases failures 1 and 2 before selection and failure 0 after reporting.
A denied 24-byte result allocation preserves `[99]` and the committed
writes. ASan and UBSan pass with leak detection disabled in WSL. Worker
publication `726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03`
uses archive `0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f`.
The qualifier verifies the full link closure, including the selected default
fields archive, before building the observation executable.
[Startup qualifier](../../../runtime_2/qualification/workers_threaded/check_batch.py) ·
[After-join qualifier](../../../runtime_2/qualification/workers_threaded/check_join_delivery.py)

### R01 carriers and R04 waits on `c8b76ce74`

A fresh Core stage verified all 340 compiler and generator inputs. In
Debug and Release, the ordinary launcher passed six carrier and unwind
fixtures, all 37 nullable-place outcomes, and the protected record-return
cases. The installed delivery checks also passed eight managed scenarios,
six heap-backed result cases, eight nullable-text cases, and three
synchronous `finally` controls in each mode. The LLVM verifier accepted
the emitted task units. The link examiner accounted for both the verified
cooperative archive and the default fields archive selected by this
packed profile. The scheduler publication remained
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`.

Interrupted waits matched the preview behavior. Permanent host wait
failures followed the previously approved checked Runtime 2 path. The
witness observed the caller's `finally`, including a nested wait failure,
and preserved the original heap-backed text destination when canceling a
saved value or an ordinary failed result. The preview maximum-timeout
control stopped at the probe's invocation limit. Runtime 2 reported the
checked failure at the first permanent host error.
[Carrier replay](/tmp/scpp-r2-alpha-r01-replay.E2IlsX1Z/r01.log) ·
[Delivery replay](/tmp/scpp-r2-alpha-r01-replay.E2IlsX1Z/cooperative-delivery-final.log) ·
[Host wait replay](/tmp/scpp-r2-alpha-r01-replay.E2IlsX1Z/wait.log)

The focused [worker replay](runtime_2_r04_retained_replay.md) on the same
compiler and Core catalog matched the approved startup retry, after-join
failure ordering, and read-only text rollback in active and sleep modes.
The scoped host observer also passed with LeakSanitizer enabled.


The relocated R05 workflow initially stopped on both `05affcf99` SDKs
when it removed the canonical text receipt. The launcher rejected execution
but reported an unavailable query format service. Library preflight now
checks the sealed text provider when a required text formatter is missing.
The provider's own diagnostic reports a missing receipt before validation
reports an individual missing formatter. The full relocated workflow driver
then passed on both SDKs with the corrected compiler. It exercises ordinary
project, source-file and stdin entry points, the four file flavors, source
and detached libraries, the filesystem queue example, missing host tools,
receipt and registry recovery, and `clean` preserving unrelated user files.
[Relocated launcher workflow](../../../compiler/tests/compiler_capabilities/release/workflow.py)


## Focused R01 and R03 replay on the corrected SDKs

The corrected compiler at `3038b78c232d94bce22050ea78b14adf0e47b0c2`
passes 32 carrier and unwind outcomes and 37 nullable-place outcomes per
mode on the relocated Core SDK. All four queue-report CLI cases also pass in
Debug and Release. The detached generic provider and relay controls reject
damage to either archive or the detached interface, preserve the warm
executable and LLVM manifest, and recover after restoring the same bytes.
[R01 qualifier](../../../runtime_2/qualification/r01_fixtures.py) ·
[Installed generic qualifier](../../../runtime_2/qualification/installed_generic_exports.py)

The published R03 sharing and split-file owner fixtures run on both corrected
SDKs in Debug and Release. Each fixture emits eleven application shared
generic definitions and zero concrete generic definitions. Runtime provider
bodies and available-externally copies are counted separately from the
definitions. Both owner builds report the checked bounds failure. An affecting
edit changes the observed row, then removing the definition unit rejects the
build and preserves the previous executable and manifest. Restoring the unit
recovers the same output and application LLVM IR as a fresh build. The
qualifier verifies that the launched applications have LLVM inputs, no
bindings or C++ fallback, and only libc as a dynamic dependency.
[Grouped R03 qualifier](../../../compiler/tests/compiler_capabilities/release/sharing.py)

The managed 4,120-byte descriptor replay on corrected Core takes the checked
heap path through a detached generic library at publication
`2ed1aa4ddae790bb9704ef55bce4334fea234ae0a647bf0bb15bfa36620ea186`.
ASan and UBSan pass 42 allocation denials per mode, with 31 prior-value
observations and zero counted live allocations. Leak detection is disabled
in this WSL run.
[Installed heap staging qualifier](../../../runtime_2/qualification/installed_generic_heap/check.py)


## Focused RT1 fields, form, and query archive replay

The corrected Wide SDK at compiler `3038b78c232d94bce22050ea78b14adf0e47b0c2`
passed a two-unit authored library from source and again from its detached
archive after the library and provider sources were removed. Both build
modes match the PHP reference for `explode` and `implode`, form parsing,
query encoding of counted NUL bytes, and a CSV row with an empty field.
The ordinary application manifests contain four LLVM IR units, no native or
support sources, bindings or fallback adapters. The executable depends only
on libc. Damaging the detached archive rejects the warm build and preserves
its executable. Restoring the exact bytes reproduces the executable digest
in both modes.

| Provider | Publication | Archive |
| --- | --- | --- |
| Fields | `991bf6b75ea28c6955e552b028993988051cbfe79dc2f0f0f69669519c0a4227` | `57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e` |
| Form | `fc61973c55644192f570b6a06b83a712921551b7b87f03c1cad36180b85ac8f2` | `02f400a42ef3c054a93be5ac5f3745319666a9eafafa54c433ef4d16df769105` |
| Query | `2d17e334082dd9e00d036804435113b457dfde8c1bfed9858dadc7549f040f31` | `6eefc5a6db089fcae25e9e5ffdf88828eee4fc367e67f4c8dd4e25e98fb34f7e` |

Form also passes 21 PHP reference comparisons and three prior-destination
cases in both modes. Its allocation observer passes 67 denials per mode with
zero counted live blocks and 63 prior-destination observations. The packed
query fixtures match the native standard and advanced outputs and verify that
unused query archives are omitted. These are installed RT1 witnesses. The
full per-profile native inventory, migrated-core reverse-import audit, and
affected release gate replay still need exact-candidate evidence.
[Form qualifier](../../../runtime_2/qualification/form_query/check.py) ·
[Query qualifier](../../../runtime_2/qualification/query/check.py)

At `1e6095413`, the focused [RT1 fields archive inventory](rt1_runtime_2_inventory.md)
matched its PHP comparison in Debug and Release. The installed fields
program extracted four of seven verified archive members, while a literal
control selecting the same archive extracted none. Both compiled four
application LLVM units. The generated Runtime 2 text unit linked against
libc independently, with no reverse imports from fields in either mode.
The report includes the static Core and Wide archive inventories. The
remaining migrated core and representative native-service link maps
require separate evidence.

At `c8b76ce74`, the same [RT1 report](rt1_runtime_2_inventory.md) adds
actual form and query member selection and reverse-import evidence. The
direct and detached LLVM clients each selected two form and five query
archive members. A literal control selected neither provider archive.
All six executables linked only libc. The generated Runtime 2 collection
and text objects had no reverse imports from either authored provider.


## Focused R02 installed executor replay

On the corrected Core SDK at compiler `3038b78c232d94bce22050ea78b14adf0e47b0c2`,
process-tree traces cover cold build, no-op, provider edit, rejection, restore,
and fresh equivalent in Debug and Release. The cold application compiles
five LLVM IR units and links once. An unchanged build issues only a Clang
link-plan query. Editing one source recompiles only that unit and relinks.
Rejected source invokes no native tools and preserves the previous
executable, manifest, timestamps, and selected build generation. Restoring
the original source reuses its objects and relinks. The recovered LLVM IR
and executable match the fresh build byte for byte in each mode.

Every observed compiler job either accepts IR or links objects. There are
no application C++ translation units, headers, frontend commands, object
files, adapters, or fallback. Both executables link only libc. The focused
probe demonstrates the actual compiler invocations for an ordinary installed
Core application. The broader retained frontend and independent-provider
release inventories remain open.

### Installed retained frontend and mixed-source replay

On the `1e6095413` Wide stage, an ordinary JS/PHS application used the
installed JSON archive to encode counted text. Cold and fresh builds each
compiled 11 LLVM units. A same-size JS edit at unchanged mtime recompiled
only `label.js`. A rejected edit invoked no compiler or linker and
preserved the previous output and generation. Rewind matched a fresh build
in both Debug and Release. The actual child invocations used IR and
linking, with no application C++ frontend or fallback.

The private retained PHP probe failed on that stage because the frontend
collected only application source ASTs and omitted installed collection
units. Joined `78589cceb` uses the ordinary frontend unit inventory in
both collection paths. A private copy of the exact 340-input Wide SDK
passed in Debug and Release. A cold build prepared 29 bodies. A no-op
reused all 29 and emitted no units. A same-size JS edit at an unchanged
recent timestamp prepared one body and reused 28. A rejected edit
preserved the previous LLVM manifest and executable, and rewind matched
fresh LLVM and native outputs byte for byte. The retained frontend still
uses its own timestamp confirmation policy. The ordinary launcher uses
its independent on-disk bundle policy and has no resident service enabled
by this change.
[Retained qualifier](../../../runtime_2/qualification/retained_wide.php) ·
[Joined WSL evidence](/tmp/scpp-r2-retained-joined.ATRlfzSL)

## Remaining Alpha gates

- The [R05 package replay](runtime_2_r05_distribution.md) found and repaired
  a generic record export regression introduced with readonly projection
  publication. Joined `4ca52ac68` passes the unchanged relocated workflow
  and the installed selector qualifier. Five missing or corrupt package
  cases preserve the warm executable and manifest in both modes. The
  repeatable local Wide tar covers ordinary unpacked execution. Release
  distribution tooling and clean-host deployment still need qualification.
  The installed PHP analysis service passed the three-daemon replay at
  `7a10ab60b`. Two relocated Runtime 2 SDKs and Preview ran independently
  through stale-input recovery, stop and restart.
  [R05 frontend service qualification](runtime_2_r05_retained_frontend.md#installed-service-qualification)
- Complete the agreed Simple C++ selector catalog path, including ordinary
  publication, typed projection access, encode, traversal, and row binding.
  Alpha approved enabling the existing manifest generator on library roots
  with pinned generation inputs and failed-edit recovery. The existing
  selected decode and encode witnesses qualify subsets. The approved first
  typed archive returns `result<CustomerProjection>` with explicit exported
  names and `inline-readonly-projection-v1` record descriptors in the
  existing package schema. Joined `3b1b997a0` passed the detached installed
  Debug and Release replay at publication
  `fc38b9d21d22c7939ea3c27ffd0a484d2a01e19411c695fa1b977a3d167587cb`.
  Unrelated edits kept the public names and publication. A changed selector
  shape produced a new pin. Four re-pinned metadata mismatches preserved
  both warm products and the original selection recovered them. Each mode
  passed 288 allocation denials with the previous destination intact and
  zero tracked allocations. The authored Customer occurrence traversal
  and row binder at `975442488` matched seven native transcripts in both
  modes with the provider sources absent. Each mode passed 64 counted
  allocation denials and preserved the three prior buffers. This witness
  copies the prior batch and leaves source IDs absent. The broader selector
  surface and remaining codec shapes are open. At `b02649861`, the authored
  producer-local reader passed installed Debug and Release. Two occurrences
  of the same owner returned `0`, a distinct equal-valued owner returned
  `29`, and an unregistered owner returned absence. Each mode preserved
  rows, cells, and sequences on a reader throw and 77 allocation denials,
  with successful retry and zero tracked live allocations. The detached
  JSON control still returned absent source IDs. Archive callbacks are
  deferred. [Selector identity evidence](../runtime_2_selector_occurrence_rows.md)
  The detached shallow Invoice projection at `d44bd8938` uses
  `inline-readonly-projection-v2` for typed nullable fields and the empty
  `DeliveryNote` child. Debug and Release each matched 12 native selected
  encodes and 12 checked failures. The authored traversal and row binder
  matched expectations derived from the native decoded output. Each mode
  passed 100 counted allocation denials. Four mismatched metadata re-pins
  preserved both warm products. The exact Customer v1 archive still loads.
  [Invoice presence contract and evidence](../runtime_2_selector_nominal_publication.md#approved-typed-invoice-presence-contract)
  The detached deep Invoice at `d663bf180` retains the v2 guarded record
  layout for a populated nullable `DeliveryNote` and the compact vector
  layout for ordered `Items`. Debug and Release each passed nine selected
  outputs and traversal/row comparisons, 13 checked failures, and 242
  allocation denials with zero tracked live blocks. Explicitly empty Items
  produce a zero-length sequence entry. Omitted Items produce no entry.
  A prior v2 reader rejects the new nonempty guarded record before linking.
  Exact shallow Invoice and Customer publications remain usable.
  The ordinary Wide SDK now installs the reserved `scpp.selector` library
  generator. It uses declared model, selector and name-map inputs to publish
  typed decode and checked text encode exports. The detached examples use
  the exported readonly fields for traversal and row binding. At `f4560c32a`,
  installed Debug and Release replayed Customer and shallow/deep Invoice.
  The focused checks include warm reuse, changing a selected shape, input
  rejection, and restoring the original publication. The staged executable
  and authored skip helper are covered by exact candidate attestation.
  [SDK workflow](../../../runtime_2/README.md#installed-typed-selector-libraries)
  Joined `93472fec4` propagates existing v2 metadata through a verified
  compact vector of selected nullable integer rows. The detached qualifier
  checks the exact 56-byte element stride, heap-text retirement and prior
  output preservation under allocation denial, old-reader rejection, and
  warm recovery from mismatched metadata. [Nullable vector-row qualifier](../../../runtime_2/qualification/selector_customer/README.md)
- Close required capability and provider gaps against the preview matrix.
  The capability audit is complete and implementation is underway in the
  sister checkout. At `368792a74` the
  detached `SparseProbe<int,int>` archive passed the joined installed
  Debug and Release replay after removal of provider sources and publisher.
  Nine synchronous and four generator traces per mode covered private
  snapshots and borrowed alias mutation. Re-pinned incompatible receipts
  preserved both warm executables and LLVM manifests. Restoring generation
  `6b9ff41f528d50faa4027d9d9c0224b1f2965ae613eb45504e257dde3f2c1035`
  recovered the original executables and emitted artifact identities.
  The archive qualifier used the staged Core catalog without the optional
  default worker probe archive. ASan and UBSan passed 12 counted allocation
  denials per mode, with LeakSanitizer disabled.
  At `849f8c487`, the original managed text-pair direct methods and the
  nested text/integer field pass through the installed source provider in
  Debug and Release. Integer-pair traversal and the approved detached
  receipt retain their own qualification. The published E05 replay at
  `114778aca` passed 42 observations each on installed Core and Wide,
  including HashKey and access grants.
  [Published E05 evidence](runtime_2_support_evidence.md#published-e05-key-and-access-replay)
  The read-only `vector<string>` worker slice at `1317ca6fc` passed the
  installed focused checker in Debug and Release with active and sleep
  waits. It exercised overlapping borrows, independent worker-local copies,
  partial startup retry, worker-copy and after-join allocation rollback,
  and warm recovery matching a fresh build. The worker archive was unchanged.
  The prepared overlay now accepts direct integer-word record arms in
  restricted unions. The joined Core worker-provider stage at `765116f2a`
  matched 60 native observations, including the 24-byte union's disjoint
  updates and rollback on inactive arms and overlapping grants under both
  wait policies. Managed arms remain separate work.
  [Multiword worker overlay proof](../runtime_2_worker_multiword_overlay.md)
  The Alpha installer offers `--threaded-workers` for Core and Wide. LLVM 2
  adds and verifies the worker archive when a lowered unit requires it.
  The worker-free application and its ordinary source library dependency
  continue to run even when the selected worker archive is damaged.
  [Worker SDK behavior](runtime_2_worker_sdk_activation.md)
  The joined Core worker stage at `25b45ad34` also matched 84 native enum
  grant cases. The new record-field slice uses the existing scalar payload
  enum proof for a nested field. The positive cases preserve tag and payload
  through committed writes. Overlap, bounds, and worker failures preserve
  the prior result, while eligible disjoint writes remain visible after join.
  [Enum grant qualifier](../../../runtime_2/qualification/workers_threaded/check_read_enum.py)
- Attach exact installed evidence to all required rows in the
  [support evidence index](runtime_2_support_evidence.md). The installed
  runner routes all 19 rows and retains missing evidence explicitly. Focused
  replay found compile failures in the original E01 and E06 witnesses at
  `a6d05c4b0`. Joined P01 and G03/G04 adapters now run focused subsets.
  The focused replay at `b79e7a0e0` matches the verified preview for
  `flow_guard` in both installed Wide modes. `selector_model` still
  requires memberwise transfer. For `regex_tables`, the Regex-enabled
  Preview rebuilt from `e826418d3` supplies four verified traces. Both
  installed Wide builds at `5ac366ccd` reject its owned callback.
  At `b79e7a0e0` E01 passed 18 of 26 and E06 passed 8 of 10
  observations. [Core and focused Wide evidence](runtime_2_support_evidence.md#focused-freeze-gate-refresh-at-b79e7a0e0)
  · [Paired Regex report](/tmp/scpp-r2-key-argument-joined.cAnjLnAC/p01-regex-paired/report.json)
  The original G03
  `methods/same/plus/int8` case now passes both modes on that pin. The full
  G03/G04 evidence remains open. The installed Core replay at `246204393`
  called all five shared physical exports from the pinned detached archive.
  Four of five original clients matched preview in both modes. The remaining
  client fails in caller-side composed storage for `keep<?Wide>`. The
  4,120-byte managed return succeeds in both modes. E01 and the remaining
  E06 descriptor case stay with the capability work. Hosted Wide smoke passes.
  [Core shared export evidence](runtime_2_support_evidence.md#core-shared-exports-and-the-nullable-physical-projection-on-246204393)
  The extracted Wide SDK at `64ac58ede` passed all 43 installed workflow
  calls and four hosted GTK/WebKit checks in an isolated runtime dependency
  view. The consumer ran with versioned runtime libraries and a working
  X11 display. A fresh destination OS replay and the release attachment
  remain open.
  [Wide deployment evidence](runtime_2_r05_distribution.md#extracted-wide-sdk-on-a-runtime-dependency-view)
  The focused installed replay passes H05–H07. At `2da7fdaed`, all four
  unchanged H03 fixtures match their source oracles in both modes, including
  mixed-flavor generator cleanup, checked unique, and hash delivery. The
  per-row replay keeps hosted wait and worker lifecycle evidence separate.
  H04 reaches all 18 required placement diagnostics and passes both valid
  nullable sentinel return controls in both installed modes.
  [H04 evidence](runtime_2_support_evidence.md#h04-source-only-false-sentinel-publication-on-9d5eb7312) ·
  [H03 frame and delivery gaps](runtime_2_h03_suspension_gaps.md)
- The joined Core replay at `7b84bf03a`, including `a862588b2`, ran the
  exact nullable vector and hash ternary controls in Debug and Release.
  The traces verify lazy evaluation and retention of the prior vector when
  a selected arm throws. Ten unsupported erased dispatch signatures per
  mode reported their preparation diagnostic before producing an executable.
  Direct collection borrows, scalar interface dispatch, and a static
  interface call matched the positive control in both modes.
  [Core replay work](/tmp/scpp-r2-alpha-7b84.ps2cggxj)
- The Core and Wide replay at `2da7fdaed` includes `9bbab4703`. Both modes
  passed the nullable text-vector range, growth and descriptor-consumer
  cases plus three neighboring admission denials. That ordinary launcher
  replay did not inject the separate range allocation failure. The
  method-backed float iterator preserved signed zero and the prior result
  on failure. The Wide curl loopback fixture observed omitted bodies,
  explicit empty bodies, counted binary data and reset on the wire. Its
  archive check now compares against the ambient links of a literal client
  built with the same SDK.
- The `root_nullable_value_parameter` witness from
  [the result checks](../../../runtime_2/result_checks.py) passed through a
  freshly installed boxed and cooperative Core SDK at `a104ba23a` in both
  modes. Across separate source units, a null parameter returns null and
  the returned owned exception retains its heap-backed message after the
  caller clears its original binding. Each build emitted five LLVM units
  and linked only libc dynamically.
  The focused Core replay after the generator change at `221b7843d` also
  passed six carrier and unwind fixtures and all 37 nullable-place outcomes
  per mode. Detached generic exports retained the eight-byte nullable
  Exception owner descriptor and the existing reserved nullable text-hash
  layout, including checked Integer admission and warm recovery.
- The [disposable R01/R02 switch rehearsal](runtime_2_r01_r02_switch_rehearsal.md)
  matched preview and Runtime 2 on unchanged cross-unit inputs in each
  build mode. The incomplete candidate rejected without producing an
  application. Separate checkpoint lanes preserved warm outputs byte for
  byte and at their original timestamps. The same-directory control needed
  a rebuild to recover identical preview output. This is local rollback
  evidence for one witness, with the production switch still held.
- Freeze a single candidate for the full release replay, including retained
  frontend artifacts, the RT1 native inventory, reliability and sanitizer
  runs, performance dispositions, and switch and rollback rehearsal. The
  production switch and release remain separate approvals.


## Freeze decision at `48ccf3c48`

Hold the Alpha freeze on `48ccf3c489b279e5936241cfec5e9b180c25b47c`.
Fresh Core and Wide installs verified 342 compiler inputs and the
regenerated platform metadata. H02 passed all 34 original observations,
including the successful original ownership program and all seven failure
inputs in both build modes. The remaining confirmed source failures are in
the capability workstream.
[Fresh installed evidence](runtime_2_support_evidence.md#h02-on-freshly-staged-capability-metadata)

The sister capability audit closed 37 items and retained the agreed B05
deferral. Its final batch through `df06b1248` is an ancestor of
`48ccf3c48`, and the audited P01 covered nested nullable records and the
single-text active-tag shape with one empty case. The P01 in the table
below is the Alpha support-matrix row for module integration and uses the
original Regex and selector fixtures. The inherited dev002 CTest and
historical ledger results apply to the audit scope at `df06b1248`.
[Capability batch](https://github.com/alexstanciu-1/simplecpp/commit/df06b1248)

The detached `SparseProbe<int,int>` archive repeated nine synchronous
and four cursor traces in each Core build mode. Mismatched metadata,
a damaged archive, and rejected source edits preserved both warm
products. Restoring generation
`aa2b4c15c02faa313de026bae22ebf1e261323afe9d7a66d0fbf91f8adcf1f8f`
recovered the original executable bytes and recorded manifest identities.
The stage attestation matched before and after the replay.
[Detached sparse replay](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/sparse-detached-review)

| Support row | Freeze requirement |
| --- | --- |
| E01 | The installed replay passes 18 of 26 observations. The document collection assignment, callable Element declaration, active-case mixed enum range, and `Detail` exception buffer element fail in both modes. Re-run all original Element cases against the joined fixes. [Callable reduction](runtime_2_support_evidence.md#e01-owned-callable-storage-and-admission-on-4208b0217) · [Derived exception reduction](runtime_2_support_evidence.md#e01-derived-exception-buffer-admission-on-48ccf3c48) · [Managed enum reduction](runtime_2_support_evidence.md#e01-active-case-managed-enum-ranges-on-3fda0f577) · [Document reduction](runtime_2_support_evidence.md#e01-document-buffer-insertion-on-0706ee3f0) |
| E06 | The installed replay passes 8 of 10 observations. `keep<?Wide>` fails through both detached and source-local shared generics while a concrete `?Wide` call passes. All four passing original clients passed ASan and LeakSanitizer in both modes. Verify the remaining original caller after the composed presence-aware lifetime fix. [Reduction](runtime_2_support_evidence.md#e06-nullable-shared-call-on-de880156d) · [Sanitizer evidence](runtime_2_e06_sanitizer_audit.md) |
| P01 | The original Regex case still rejects its escaping shared struct capture. The original selector case rejects initialization of a derived class with shared fields and no explicit constructor. Re-run those sources with pinned Preview references. The full qualification uses a single verified reference for 145 offline cases, with independent hosted observations for Curl, MySQLi, FastCGI, GTK and WebKit. [Regex reduction](runtime_2_support_evidence.md#first-owned-callback-failure-in-the-original-p01-regex-fixture) · [Selector reduction](runtime_2_p01_selector_transfer.md) · [Native reference procedure](runtime_2_support_evidence.md#complete-p01-native-capture-readiness) |

### Focused installed evidence at `7e9e72293`

The P01 runner compared 62 installed traces across `parallel_numeric`,
`record_result_fields`, `flow_guard.phs`, and `sequence_assignment/batch.phs`
with the verified three-module Preview capture. Both build modes matched
all expected traces. The report attests the same 342 compiler inputs and
unchanged Core and Wide stage receipts after replay. P01 remains partial
pending the full offline inventory and hosted runs.
[P01 focused report](/tmp/scpp-r2-alpha-prereplay.AWAHHuAT/p01/report.json)

The installed FastCGI qualifier passed Debug and Release with the provider
source detached and `cgi-fcgi` connected over disposable Unix sockets. It
verified binary body and header handling, oversized and abandoned requests,
listener cleanup, and the nine failure and retry cases. Both manifests
selected the published FastCGI and Fields archives with empty native-source,
support-source, and adapter inventories. The qualifier rejected mismatched
metadata and rebuilt with the original selection. The intentionally bad
publication remains in the disposable SDK copy.
[FastCGI replay](/tmp/scpp-r2-alpha-prereplay.AWAHHuAT/fcgi)

### E01 update at `3d5632130`

The original document fixture now passes installed Core Debug and Release.
The focused support replay improved to 20 of 26 E01 observations. The
remaining E01 source failures are callable storage and captures, managed
enum range lifetimes, and derived exception buffer storage. E06 and the
original Regex and selector cases in P01 remain open.
[Document fix and rollback evidence](runtime_2_support_evidence.md#e01-document-builder-field-copy-on-3d5632130)

### E01 update at `4c8dfa291`

The original derived-exception fixture now passes installed Core Debug
and Release. E01 has 22 of 26 observed outcomes. Callable storage and
captures and managed enum range lifetimes remain open. This Alpha review
also owns the remaining E06 and the two original Alpha P01 fixtures. The
sister workstream completed the separate capability audit.
[Derived-exception fix and rollback evidence](runtime_2_support_evidence.md#e01-derived-exception-buffer-storage-on-4c8dfa291)

### E06 and the two original P01 failures at `c09bad7d7`

Fresh ordinary Core and Wide SDKs verified all 342 compiler inputs at
`1ef3d95d71de5be6bf304a5592ecdf0675ada4f7f8d69614a603c3038098ec9a`.
Their stage receipts match after all three focused replays.

- E06 observes all ten original Core cases across Debug and Release.
  The `keep<?Wide>` caller uses the existing guarded managed record
  descriptor and the published detached archive. On the isolated fix pin,
  both detached and source-local clients passed. Sixteen injected
  allocation failures preserved the destination, allowed retry and left
  zero tracked blocks. The original managed caller passed ASan and
  LeakSanitizer in both modes. [Combined E06 report](/tmp/scpp-r2-alpha-e06-p01.ohNCkpWe/replay-e06/report.json)
  · [Isolated allocation replay](/tmp/scpp-r2-e06-wide-fix.1wx2md1N/check-fault.log)
  · [Isolated sanitizer report](/tmp/scpp-r2-e06-wide-fix.1wx2md1N/physical-reviewed/report.json)
- `regex_tables` matches all eight native Preview traces on installed
  Wide. The escaping lambda retains `shared<RuleToken>` for the struct
  payload through the existing snapshot. The isolated allocation denial
  preserved the old callable and both owners retired exactly once.
  Borrowed and unique captures remained rejected.
  [Combined Regex report](/tmp/scpp-r2-alpha-e06-p01.ohNCkpWe/replay-regex/report.json)
  · [Isolated Regex replay](/tmp/scpp-r2-p01-owned-struct.YSnD4WPF/p01/report.json)
- `selector_model` matches the native Preview trace in both installed
  Wide modes. Constructorless derived owners with shared members use
  memberwise initialization. Isolated cross-unit constructor failure and
  allocation denial preserve the prior owner and leave no live staged
  allocations. [Combined selector report](/tmp/scpp-r2-alpha-e06-p01.ohNCkpWe/replay-selector/report.json)
  · [Isolated lifetime replay](/tmp/scpp-r2-p01-selector-transfer-fix.2gUjdC8g/counts.log)

Full P01 still requires the 145-case offline reference and hosted
fixtures on the final candidate. The remaining known source failures on
the combined pin are the E01 callable and managed enum fixtures.

## Freeze candidate at `ab36ab077`

Pin product revision `ab36ab0772202b5f032e731fefdfdd03f0994542`
for the full qualification. The fresh Core and Wide stages attest all
342 compiler files at `5b57d6f65dea80520a5e07c55a045fa0cf31c3365f12f74da1d5d412888e6f33`
and retain their receipts after replay.

| Focused gate | Result on the pinned product |
| --- | --- |
| E01 | All 26 original observations pass. Nullary integer callables reuse the shared callable slot. Managed enum buffers select the lifetime for the active payload. Both endpoints in a shared inline range use the prepared buffer policy. [Combined Element report](/tmp/scpp-r2-alpha-e01-callable-joined.RJ5n466Z/final-element/report.json) |
| E06 | All ten original observations pass, including the detached nullable managed caller. [Combined Element report](/tmp/scpp-r2-alpha-e01-callable-joined.RJ5n466Z/final-element/report.json) |
| P01 | The original Regex and selector cases match all ten paired native traces in installed Wide Debug and Release. [Regex report](/tmp/scpp-r2-alpha-e01-callable-joined.RJ5n466Z/final-regex/report.json) · [Selector report](/tmp/scpp-r2-alpha-e01-callable-joined.RJ5n466Z/final-selector/report.json) |
| R05 preflight | Two reproducible packs, strict checksum rejection, five Wide notice and receipt files, and 50 ordinary CLI calls across relocated Core and Wide passed. Rejected edits preserved the previous product. Recovery matched the prior executable and emitted LLVM. [Receiver report](/tmp/scpp-r2-r05-ab36-freeze.dp2sZu4B/preflight/receiver.json) |

The matched callable controls preserved the previous binding during
allocation failure and rejected borrowed captures during a warm edit.
Managed enum fault injection released every tracked allocation after
23 failures per mode in the unchanged fixture, including instrumented
samples. Matched direct and shared copies and overlap preserved binary
text, accepted retry and retained the active owners through the final
release across 52 targeted denials. The compact single-text qualifier
also retains its existing layouts, rollback, and inline budget boundary.
[Callable evidence](/tmp/scpp-r2-e01-callable-fix.eVVZjm6c/check-focused.log)
· [Managed enum instrumented evidence](/tmp/scpp-r2-e01-enum-fix.cRm8UcKp/original-sanitized.json)
· [Shared inline range evidence](/tmp/scpp-r2-enum-review.3oLXMhjW/combined-observations.json)
· [Tagged enum qualifier](/tmp/scpp-r2-alpha-e01-callable-joined.RJ5n466Z/tagged-qualifier-final.log)

The local Core package SHA-256 is
`f6b518817fc6e79e91c64e2c0b7b2478fcfe59a1e8341360f846a9e02eac88dd`.
The Wide package SHA-256 is
`5819f25197bee42dc500c90fd537efb8dfd4f34495bc667f909dcce7cc87bc2f`.
The archive set remains a local qualification handoff.
[Archives and checksum file](/tmp/scpp-r2-r05-ab36-freeze.dp2sZu4B/preflight/handoff)

The focused reports leave the complete provider-specific E01 edit/fault
matrix, exact E06 instrumentation, 145-case P01 replay with hosted
services, and the remaining R01–R05/RT1 gates for full qualification.
The receiving OS, exact extracted Wide hosted tests, and matched
performance and rollback evidence are release gates on this pin.

### Qualification in progress at `ab36ab077`

The optimizer runs product `ab36ab077` with qualifier `6ae76d44a` in
`/home/alex-ai/tmp/scpp-r2-ab36-dev002.MQwoWAZg`. The first dev002 default
configure failed the host link probe because `/usr/bin/ld` could not
find `-lc++`. The optimizer provided matching LLVM 18.1.3 libc++,
libc++abi and libunwind development inputs in scratch and verified a
native compile, link and execution there. The retry passed the same
preset's configure and build. Controller `812762` started
`ctest --preset default -j24`. The run directory retains the first
failure and its dependency receipts.

| Exact archived or installed check | Qualification evidence |
| --- | --- |
| R01/R02 private switch | Extracted Core and Wide each passed 56 ordinary calls against the sealed Preview SDK. Each then rejected six warm calls with its private registry withheld. Rejection preserved the warm artifacts and both supplied SDK trees. Preview and Runtime 2 recovered their original executable, manifest, LLVM and object files. [Core switch](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/rehearse-core/preservation.json) · [Wide switch](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/rehearse-wide/preservation.json) · [Core warm rejection](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/rehearse-core/warm-rejection.json) · [Wide warm rejection](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/rehearse-wide/warm-rejection.json) |
| E06 instrumented | All ten executions on the exact stages matched the original oracles under ASan and default LeakSanitizer. Before and after inventories of 2,480 files and links matched across both SDKs. [Per-case reports](/tmp/scpp-r2-e06-freeze-sanitizer.56UcobCn/qualification-summary.json) |
| H03 lifecycle | Eight original observations and both installed lifecycle qualifiers passed. They covered real and interrupted waits, checked error unwind, staged-value retirement, prior destinations, active and sleep worker waits, startup retry, worker reuse and exactly-once join. [H03 report](/tmp/scpp-r2-ab36-h03.xZHZMW4J/h03/report.json) |
| Hosted Wide | The original FastCGI and MySQLi service fixtures passed Debug and Release on the extracted Wide SDK over disposable local sockets. Original and boxed desktop smoke both passed in both modes under authenticated Xvfb on the runtime-only WSL view. The archived clients used LLVM 2 and selected libraries with zero application C++ or fallback. [FastCGI link evidence](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/archived-fcgi.json) · [MySQLi link evidence](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/archived-mysqli.json) · [Desktop link evidence](/tmp/scpp-r2-ab36-archived-desktop.Dopiz8O8/artifacts.json) |
| Active source ZIP preflight | The release workflow's local `git archive` recipe produced SHA-256 `61aa4788e982b5a7b87a8c2126460bd91c537714613e204bfca46f226e849f27`, passed ZIP validation, contained `CMakePresets.json` and omitted `v0.1/`. [Source ZIP entry list](/tmp/scpp-r2-alpha-freeze-switch.1gpq6s1A/source-zip-entries.txt) |

The byte-identical original P01 Curl fixture at
`compiler/tests/fixtures/lowered_ir/curl_module/main.phs` stops before
code generation at `5:21 Expected )` when parsing
`((curl_response)$packed)->body` on the extracted Wide SDK. Its source
SHA-256 is `a248566d6a38df853f8401e8ff5f829caaff98a1bd4548ebaaaa0843326405fe`.
The optimizer continues independent qualification on the pinned build.
The corrected candidate is recorded below.

## Curl-corrected candidate at `0ae4d6a1a`

The original hosted Curl fixture now passes installed Wide Debug and
Release from the fresh stage and the extracted replacement archive.
Preview and LLVM 2 agree on the counted binary body, handled failures,
and the checked cast's `carrier_no_value` outcome. The compiler uses
verified Curl metadata to recognize the exact `result<curl_response>`
payload and materializes its checked extraction as the receiver of the
field access. The regression control preserves the prior response after
a failed extraction and observes one evaluation of the producer.
[Installed and Preview controls](/tmp/scpp-r2-p01-curl-cast.hQxFpgLl/installed-report.json)
· [Exact archived Curl link evidence](/tmp/scpp-r2-alpha-curl-freeze.36z9O7aB/archived-curl.json)

The combined WSL replay observed all 26 E01 and ten E06 checks. The
original Regex and selector cases matched their pinned Preview traces.
The original Curl, MySQLi and FastCGI service fixtures passed both modes
through the corrected hosted runner, which executes the product path
reported by the installed launcher. Both fresh stages attest 342 files
at `bac175868f4ef033d9a73dc04e1c889dfabf3c8e8779bf3431d99d9a977a7b2e`.
The native package, catalog, fundamentals and generated target receipts
match the previous pin, and both SDKs remained unchanged after replay.
[Combined Element replay](/tmp/scpp-r2-alpha-curl-freeze.36z9O7aB/element/report.json)
· [Hosted and Regex replay](/tmp/scpp-r2-alpha-curl-freeze.36z9O7aB/hosted/report.json)
· [Selector replay](/tmp/scpp-r2-alpha-curl-freeze.36z9O7aB/selector/report.json)
· [Receipt comparison](/tmp/scpp-r2-alpha-curl-freeze.36z9O7aB/archive-comparison.json)

The reproducible replacement archives passed strict checksum,
notice and external-directory launcher checks. Core SHA-256 is
`69a2f36bd0221424665c2dd4ee28f1ef84475c0d8bed9cb1dac036e9850eda91` and
Wide SHA-256 is
`7ab848f017e4582e7d6f4d386653c18d32484f5bf9622c74bd930af59be81ee7`.
[Replacement archive handoff](/tmp/scpp-r2-r05-curl-repin.eFDpko7E/preflight/handoff)
· [Receiver preflight](/tmp/scpp-r2-r05-curl-repin.eFDpko7E/preflight/receiver.json)

Use full product pin `0ae4d6a1a6b1513151df88eebd5c4db68008eb87` for the
next qualification. The 992 default CTests and the independent installed
checks at `ab36ab077` remain evidence for that earlier pin. The certified
145-case Preview comparison is an independent reference. The release
still requires full exact-pin qualification and the production review.

### Exact corrected-pin checks and dev002 handoff

Dev002 controller `936311` began exclusive qualification in
`/home/alex-ai/tmp/scpp-r2-0ae4-dev002.mDPyyHfE`. It verified product
`0ae4d6a1a` and runner `5b19d48b5` in separate checkouts, both archive
checksums and installed attestations, the independent 145-case Preview
reference, and the clean default configure and build. CTest passed all
992 cases in 97.37 seconds. Dev002 also passed both package distribution
checks, retained Wide Debug and Release, RT1 static inventory and both
R01/R02 switch rehearsals. The installed support matrix continues. The
separate frontend and performance controllers wait behind that run. The
previous `ab36ab077` controller remains paused at its recorded checkpoint. Its
G03 replay observed 118 cases with zero misfits before the pause.

| Exact corrected-pin WSL check | Evidence |
| --- | --- |
| Archived switch and warm rollback | Extracted Core and Wide each passed 56 ordinary calls against the sealed Preview and six warm incomplete-candidate denials with all 56 recorded warm artifacts preserved. Both lanes recovered, with Preview selected last. [Core rollback](/tmp/scpp-r2-curl-repin-switch.evEwapem/rehearse-core/warm-rejection.json) · [Wide rollback](/tmp/scpp-r2-curl-repin-switch.evEwapem/rehearse-wide/warm-rejection.json) |
| Extracted retained frontend | Preview and two Runtime 2 SDK paths ran isolated daemons. Alias reuse, archive and target-facts rejection, independent generations, shutdown and restart all passed. [Frontend receipt](/tmp/scpp-r2-curl-repin-switch.evEwapem/frontend.log) |
| E01 warm edits | 110 focused build observations, 28 warm/fresh LLVM matches, and four denials preserving warm products. This covered fixed layouts, retirement, identity and a cross-unit budget edit in both modes. The two unique collection controls per mode rejected with `must satisfy implicit Element`. Seven further storage-boundary checks passed per mode. [Warm Element replay](/tmp/scpp-r2-curl-element-edits.yUicRj1g/verified/report.json) · [Storage boundaries](/tmp/scpp-r2-curl-element-edits.yUicRj1g/physical-report.json) · [Coverage mapping](/tmp/scpp-r2-curl-element-edits.yUicRj1g/MAPPING.md) |
| E06 instrumented | All ten raw original executions matched under ASan and default LeakSanitizer. Before and after hashes of 2,480 SDK regular files and symlink targets matched. [Per-client evidence](/tmp/scpp-r2-e06-curl-freeze.4ETnAMDp/qualification-summary.json) |
| H03 lifecycle | The original sources and selected lifecycle qualifiers passed. Cooperative checked and interrupted waits, prior destination, active and sleep worker retry, reuse and exactly-once join remained verified. [H03 report](/tmp/scpp-r2-curl-freeze-h03.2XYWK6wU/h03/report.json) |
| Archived desktop | Original and boxed Debug and Release reached `webview_ready` on authenticated Xvfb with runtime-only Wide prerequisites. All four emitted 39 LLVM units each with verified archives, direct GTK/WebKit/JSC/JSON-GLib imports, and zero application C++ or fallback. Archive extraction and SDK inputs matched before and after. [Desktop artifacts](/tmp/scpp-r2-curl-archived-desktop.T1BPwpH3/artifacts.json) |
| Curl loopback and detached archive | Both modes passed all nine HTTP requests per mode including counted binary PATCH and POST, redirect, status, empty body and reset. The transfer qualifier verified detached selection, allocation rollback, cleanup and invalid metadata. [Curl link and smoke receipts](/tmp/scpp-r2-curl-repin-switch.evEwapem/curl-transfer-summary.json) |
| RT1 archive and companion inventory | Core verified eight archives and its math companion. Wide verified 23 archives and resolved all 12 companion roles in the runtime-only view. Plain WSL lacks WebKitGTK, JavaScriptCoreGTK and JSON-GLib. The client receipts above provide selected link and import evidence. [Plain inventory](/tmp/scpp-r2-curl-repin-switch.evEwapem/rt1-plain.json) · [Runtime-only inventory](/tmp/scpp-r2-curl-repin-switch.evEwapem/rt1-runtime.json) |
| E01 shared body inventory | The original budget, document, exception, callable and enum applications emitted 1, 5, 3, 1 and 1 application-owned shared definitions respectively in each mode. The exception application calls its single shared `first` body three times with the selected shared physical descriptor. [Application definitions and manifest hashes](/tmp/scpp-r2-curl-repin-switch.evEwapem/e01-shared-definitions.json) |
| Archived FastCGI faults | The exact installed qualifier passed Debug and Release with authoring sources detached, including request and listener cleanup, expected injected host failures and metadata rejection. [FastCGI fault log](/tmp/scpp-r2-curl-repin-switch.evEwapem/fcgi-fault.log) |
| Active source ZIP | The workflow recipe reproduced identical local ZIP bytes twice on product `0ae4d6a1a`. ZIP validation passed, the product revision is in the archive comment, and the 7,621 entries include `CMakePresets.json` and omit `v0.1/`. SHA-256 `a09793f1fb22aa1172fbd99bb8056d0fbd934cb157f5ea093ae3372f78eb648f`. [ZIP entry list](/tmp/scpp-r2-curl-repin-switch.evEwapem/source-zip-entries.txt) |

### Installed generic and native link evidence at `0ae4d6a1a`

The single-row G05 report passed all six observations with no gaps. The
ordinary detached client linked the verified physical archive
`99e8b2ccbb779e0cf7e980e422fd9ed813f5fe923b1f69a75aad06962e916845`
and Fields. The archive owns all five shared definitions once. The
client called `copy_ref`, `deep_copy`, `keep` and `select_middle` once
each, and `plus_ten` twice. Debug and Release matched the original
counted-text oracle, emitted no caller generic specializations, and
linked only libc directly. Both stage attestations stayed unchanged.
[G05 report](/tmp/scpp-r2-g05-frozen-0ae.vrS3ksrI/g05/report.json)

Twelve ordinary archived Wide link maps cover Curl, MySQLi and FastCGI
using clients and granted nonusing controls in both modes. The six
using ELFs are byte-identical to the already-run hosted clients. Curl
selected seven provider members and nine companion imports, MySQLi
selected twelve and 44, and FastCGI selected four and ten. In each
control, the linker extracted zero provider members and retained libc
as its only direct dependency. Application LLVM objects triggered
provider extraction. The selected providers referenced eight, four and
twelve symbols, respectively, in the generated SDK text unit. Generated
SDK objects made no references back into the service archives, and the
direct system libraries had no undefined Simple C++ symbol prefixes.
[Hosted link attribution](/tmp/scpp-r2-rt1-hosted-attribution.7uNemcM7/attribution.json)
· [Attribution scope](/tmp/scpp-r2-rt1-hosted-attribution.7uNemcM7/MAPPING.md)

Dev002 has passed G01 (14 observations) and G02 (30 observations).
All 26 installed E01 observations passed emitted-unit verification,
ASan and UBSan with default LeakSanitizer, and the original output
oracles. The focused run exercised 76 allocation denials. All ten
E06 instrumented executions passed independently. The unfiltered G03
replay was active with 118 mode observations and no mismatches at this
checkpoint. Performance waits for an explicit full-report review and a
quiet host.

### Open G03 scratch reservation on `0ae4d6a1a`

A focused late G03 sample on exact `0ae4d6a1a` passed seven of eight
selected cases in each build mode. The original
`table_words/memberEntries_snapshot/LargeTag,string` fixture failed before
linking with `runtime_2 shared scratch exceeds frame budget: Duo::probe`.
The focused G04 slice passed four original denials and their four
positive neighbors in each mode. [Late projection report](/tmp/scpp-r2-0ae-late-projections.AeTXQVcM/replay/report.json)

The follow-up selected eight `memberEntries_snapshot` cases crossing
`int8`, `bool`, `SignedTag` and `LargeTag` with integer or string keys.
All eight and `memberEntries_revisit/LargeTag,string` fail with the same
diagnostic in both build modes. `memberEntries_walk/LargeTag,string`
matches in both modes. [Snapshot neighborhood report](/tmp/scpp-r2-0ae-snapshot-neighbors.GaHqp5ID/replay/report.json)

The source's mutable by-value result and the acquired iteration value
are simultaneously live. Preparation reserves one descriptor-sized
snapshot for the binder. Lowering forwards both values with that same
binder descriptor. LLVM 2 charges the prepared 1,952-byte limit twice
and rejects its 3,904-byte reservation under the 2,048-byte shared
frame limit. The actual `LargeTag` stride is four bytes. The repair
must account for both live slots while preserving the approved bounded
stack and checked heap staging behavior. [Exact diagnostic trace](/tmp/scpp-r2-scratch-budget.9Gr3veF7/debug.stderr)

At 17:32:09 UTC the live dev002 serial run reported 670 matching G03
executions of 10,116, with no mismatches in that prefix. The late WSL
failures belong to the same product pin. Performance and promotion
remain held while the failures are fixed and the candidate is qualified
again.

The isolated owned-iteration repair at product `efdc0cef0` qualified
12 original cases in both modes with no mismatches. It covers free
and member snapshots, revisits, and the walk control. The fresh Core
and Wide stages also passed the ordinary behavior oracle for all ten
original E06 executions. Instrumented copies of all ten passed ASan
with default LeakSanitizer, leaving the SDK stages and detached
package unchanged. This intermediate candidate isolates the
owned-iteration repair.
[Focused G03 replay](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/replay-snapshot/report.json)
· [E06 ownership replay](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/replay-ownership/report.json)
· [E06 instrumented large-value case](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/lsan-physical_large/report.json)

The detached 4,120-byte managed generic also passed on the same
intermediate stage. Each build mode exercised 42 injected allocation
denials, observed the prior destination in 31, and left zero live
allocations. This separately covers checked heap staging for
whole-value operations.
[Detached heap staging and denial results](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/generic-heap.log)

A second late sample selected ten managed and projected input cases.
Six passed in Debug and Release. The four original
`inputs/input_mixed_copy` and `inputs/input_mixed_view` cases with
`live,Box` and `empty,?Box` fail in both modes. These bodies do not
iterate. Two projected equality operands, a branch local and two
returned-record fields occupy five owned places. Preparation budgets
three slots and applies a descriptor-sized reservation only to the
branch local. The projected equality operands and constructor fields
also need their actual binder reservations. The owned-iteration repair
does not change these four outcomes.
[Exact late sample](/tmp/scpp-r2-0ae-late-managed.qMvJc4Sw/replay/report.json)
· [Prepared and lowered boxed-input plans](/tmp/scpp-r2-g03-box-scratch.Fzv5xpfm)

### Open G03 nullable floating-point equality on `0ae4d6a1a`

An independent late sample matched 17 of 18 original cases in each
mode. The original `optional/nanEquals/?float64` case fails before
linking in Debug and Release with
`Unsupported key operation equal_ir_nullable_float64`. Both calls in
the original exercise generic `Element,Equatable` equality on nullable
NaN. Qualification must preserve the nullable scalar layout and the
existing distinction between Equatable admission and hash-key admission.
[Exact late sample](/tmp/scpp-r2-g03-late-sample.UfF2gKjZ/replay/report.json)

The isolated equality fix `2be4a3bdc` passes 15 original cases and
three original grouped programs in both modes. The cross-unit control
checks absent and present operands, signed zero, warm edits, and
preservation of the prior executable after both floating-point
`HashKey` denials.
[Original equality replay](/tmp/scpp-r2-projected-scalar-equality.xwya9LN6/optional/report.json)
· [Cross-unit equality controls](/tmp/scpp-r2-projected-scalar-equality.xwya9LN6/controls/report.json)

Intermediate product `bdf645a68` combines the equality fix, the
owned-iteration fix and the boxed scratch accounting. Focused replay
on compiler-attested SDK copies matched 30 original G03 executions.
The two empty nullable boxed cases now pass in both modes. The two
live required-owner cases advance to
`runtime_2 unsupported physical projection element_required` in both
modes. G04 matched 12 expected rejections and eight positive-neighbor
executions. Both SDK copies retained their input attestations.
[Combined focused replay](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/bdf-focus/report.json)

The frozen native required-owner reducer exits with
`ownership_empty_access` when the field is empty. Source
`catch (Exception)` is bypassed and the caller's `finally` observes
the prior destination. LLVM 2 needs the same checked delivery through
its existing unwind machinery. This role is private to the linked
program. Detached archive descriptors keep their existing format.
[Native reducer source](/tmp/scpp-r2-g03-table-late.GVoxBjLy/required-nil/main.phs)

### Bounded parallel G03 and G04 replay

The optional `--composition-jobs N` flag assigns each original project
and its two build modes to one worker. Reports retain original case
order, separate command receipts, and the full source inventory when
run without a case filter. The default is serial. A parallel run uses
a fresh output directory.

On the exact `0ae4d6a1a` SDK, three jobs reduced a focused WSL replay
from 41.3 to 17.5 seconds. The 18 G03 and eight G04 observations matched
across output, diagnostics, LLVM and ELF digests, and normalized
receipts. The same projection hash was produced in both modes.
[Serial and parallel parity](/tmp/scpp-r2-composition-parallel.QvlC2jzC/final/parity.json)
· [Reproduction and checkpoint scope](/tmp/scpp-r2-composition-parallel.QvlC2jzC/REPLAY.md)

### Combined G03 repair candidate at `b2a0195bf`

Fresh Core and Wide stages verify against the exact product
`b2a0195bfd3d9c21c606e806fcb7d41edf4a5215`. The filtered replay used
the parallel runner at `dc282f76d`. G03 matched 90 observations across
40 original individuals and five original groups, each in Debug and
Release. G04 matched 12 expected rejections and 12 positive
observations. The filtered results leave both full matrix rows open.
[Combined G03/G04 report](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-focus/report.json)

Live direct and forwarded required-owner reads commit the delivered
owner. Empty required reads return status 1 with
`ownership_empty_access`, bypass the source catch, run `finally`
and leave the prior owner live. Forwarded ordinary delivery also
preserves heap text across source rebinding. The private callback uses
the existing tagged status and ordinary lifetime descriptor. Detached
formats and generic hash-key admission retain their existing contract.
[Forwarding and installed artifact checks](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-forward/candidate.json)

The 48-byte managed field witness exercises the shared return path
with counted heap text in both modes. A synthetic checked B delivery
failure preserves the old result after A is staged, runs `finally`
and releases all 12 counted allocations. E06 matched all ten ordinary
ownership observations. G05 passed all six detached publication and
consumer observations with unchanged stages.
[Managed return output](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-managed-result.log)
· [E06 and G05 report](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-ownership/report.json)

### Installed and distribution checks at `b2a0195bf`

| Gate | Exact-pin evidence |
| --- | --- |
| R01/R02 | The disposable Core and Wide launches each passed 56 promotion and rollback commands across Debug and Release, including a shared-output control. Six additional warm denials per profile kept the existing artifacts intact while the private registry was withheld. Restoring it recovered both selections and their prior artifacts. [Core rollback](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-switch-core/warm-rejection.json) · [Wide rollback](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-switch-wide/warm-rejection.json) |
| R04 | All eight installed H03 observations and both optional lifecycle paths passed. Worker startup retry, worker reuse, active and sleep waits, and exactly-once joins matched the earlier native evidence. The cooperative cleanup and wait outputs matched too. The ten E06 instrumented executions also passed with default LeakSanitizer and unchanged stages and detached package. [H03 report](/tmp/scpp-r2-b2a-h03.qdZy8FOL/h03/report.json) · [E06 large-value evidence](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/combined-lsan-physical_large/report.json) |
| R05 | Both checksummed Core and Wide archives reproduced byte-for-byte, and a damaged copy was rejected. Fresh WSL extractions in paths with spaces passed public version, check, build and run. The two retained frontends reused incremental inputs and stopping Core left Wide running. These focused results also verified the packaged notices and immutable inputs. [Archive checksums](/tmp/scpp-r2-r05-b2a.zsg2jPpo/handoff/simplecpp-runtime2-sdk-linux-x86_64-b2a0195bf.SHA256SUMS) · [Extracted receipt](/tmp/scpp-r2-r05-b2a.zsg2jPpo/receiver.json) · [Retained frontend](/tmp/scpp-r2-r05-b2a.zsg2jPpo/frontend.json) |
| RT1 | Both SDKs attest all 342 compiler input files. Exactly three compiler files changed from `0ae4d6a1a`. The catalog, verified archive bytes, generated inputs and all resolved system companion files matched the preceding pin in the same isolated dependency view. The installed required-owner client and the unused JSON grant control both linked only LLVM application units and extracted no provider members. [Inventory comparison](/tmp/scpp-r2-rt1-combined.3vHxh2xB/comparison.json) · [LLVM link witnesses](/tmp/scpp-r2-rt1-combined.3vHxh2xB/paired/link-report.json) |

### Open G03 shared callback invocation

The stopped dev002 `0ae4d6a1a` run retained 1,466 complete G03 mode
observations. The sole failing case was `basic/callback/three` in
both modes. The failed compilation identified LLVM 2's missing
`lowered_callback_invoke` emission. Exact Wide `b2a0195bf` also
fails this original individual case and its original grouped program
in Debug and Release. Typed synchronous callback input, result and
failure transport belong to the existing shared generic contract.
[Exact callback report](/tmp/scpp-r2-b2a0-dev002.sBQuLLYC/callback-control/report.json)

Dev002 started an exclusive `b2a0195bf` run with the three-job
runner and an unfiltered installed replay queued after the clean
default build. The transferred Core and Wide archives passed their
checksums. The fresh output and runner receipts remain tied to this
product. Timing and promotion remain held pending full support
qualification and callback coverage.

### Focused shared callback repair at `52e484c3c`

Fresh Core and Wide stages of
`52e484c3c98ce57f139109c9625352f4eafb8825` matched all 24 focused
G03 observations. The original `basic/callback/three` and its
grouped program each retained one emitted shared body and zero
concrete plans. Earlier snapshot, boxed required-owner and floating
equality witnesses also matched in Debug and Release.
[Fresh-stage replay](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/callback-g03/report.json)

The private callback frame carries the concrete code pointer and its
adapter. The adapter checks the tagged result before writing the flag
or word at its prepared width. A successful false result commits. A
thrown callback runs the caller's `finally` with its prior true
result intact. The by-value owner case retires its argument once.
LLVM verification passed the original individual and grouped
programs. The adapter supports the six already-prepared conventions.
The exact narrow-integer and floating callback probes retain their
prior typed-signature denials.
[Callback controls](/tmp/scpp-r2-shared-callback.yCuxQ9WF/controls/report.json)
· [Original LLVM verification](/tmp/scpp-r2-shared-callback.yCuxQ9WF/original-ir.log)

All 26 original E01 behavior observations matched. Their LLVM units
and executables were byte-identical to the corresponding
`b2a0195bf` builds, including the typed callback client. G05 passed
all six detached export observations with unchanged stages.
[E01 and G05 report](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/callback-e01-g05/report.json)

The provisional Core and Wide packages reproduced byte-for-byte and
passed strict checksum and receiver launcher checks. This pin is
available for review. The active dev002 full run remains on
`b2a0195bf` while the adjacent writable callback and capture-free
callback checks are resolved.
[Provisional handoff](/tmp/scpp-r2-r05-provisional-callback.vdEuTbgx/handoff)
· [Receiver checks](/tmp/scpp-r2-r05-provisional-callback.vdEuTbgx/receiver.json)
· [Original callback on both extracted profiles](/tmp/scpp-r2-r05-provisional-callback.vdEuTbgx/callback-receiver.json)

A separate 17-case late sample on `b2a0195bf` matched all 34 original
executions. It sampled nested traversal, managed replacement, cleanup,
typed destinations, mixed table and buffer forwarding, and later
argument positions. Its coverage remains focused.
[Late-sample report](/tmp/scpp-r2-b2a-late-controls.DLXUTLqo/replay/report.json)

### Adjacent named writable callback coverage

The writable `edit_with` reduction from Preview's
`unified_callbacks` compilation exposed a separate typed-call
admission gap outside the frozen 19-row replay. Product `f11d85f31`
combines shared callback delivery with the existing named typed
convention for an exact writable scalar place. Both Core and Wide
verified all 342 compiler inputs and passed the installed qualifier in
Debug and Release. Cross-unit integer, byte, and floating-point
writes reached the original place. A target that wrote and then
threw left that mutation visible, preserved the caller's prior result
through `finally`, and released all three counted allocations.
Warm failed edits preserved the executable and manifest. Recovery
matched fresh LLVM.
[Core qualifier](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/writable-core.log)
· [Wide qualifier](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/writable-wide.log)

The unchanged complete `unified_callbacks` fixture still reaches a
closure admission check with the writable and shared repairs combined.
The failing input is the shared int-to-int call using a capture-free
inline lambda. Its named-target counterpart matches the full Preview
trace. The remaining repair belongs to source-local shared callback
lowering.
[Composite baseline](/tmp/scpp-r2-callback-composite-probe.path)
· [Closure admission audit](/tmp/scpp-r2-lexical-callback-audit.4M49uc2l)

### Combined callback candidate at `9044e2864`

Product `9044e2864f773de94bf00c09680d69dc44071eff` uses the prepared
callback binding to admit its direct capture-free entry for all six
shared adapters. It preserves the preexisting admission rules for
ordinary inline and capturing callbacks. The original complete
`unified_callbacks` program matched the frozen Preview output with
the writable and capture-free repairs combined. Both Debug and
Release passed the six adapter conventions, the by-value owner
lifetime controls, and the unchanged denied cases. The controls
verified 64 LLVM modules. The original G03 individual and grouped
program continue to emit exactly one shared body in each mode.
[Adapter controls and reproduction](/tmp/scpp-r2-shared-lambda-kinds.ygKchR9f/receipt.md)
· [Original G03 report](/tmp/scpp-r2-shared-lambda-kinds.ygKchR9f/g03/report.json)

The pinned P01 Regex and Selector originals also matched their
native references on this compiler. These are focused module
checks. The unfiltered P01 replay still belongs to the final run.
[Regex report](/tmp/scpp-r2-shared-lambda-kinds.ygKchR9f/regex/report.json)
· [Selector report](/tmp/scpp-r2-shared-lambda-kinds.ygKchR9f/selector/report.json)

For this exact dev002 qualification, keep `ctest --preset default
-j24` and pass `--composition-jobs 24` to the unfiltered installed
support replay. Each worker owns a complete original program and
runs Debug and Release in that order. The runner retains all 10,116
G03 observations and all 116 G04 observations, including the 32
original denials and their 26 distinct positive controls in both
modes. Use a fresh replay directory for the new product. Keep the
prior candidate's completed receipts under its original revision.

The exact Core and Wide archives reproduced byte-for-byte, verified
their portable checksums and passed launcher checks from fresh
extractions. Both profiles replayed the original G03 callback in
both modes. The release archives omit the producer-side
`legacy_generics.sh` test copy. The dedicated G05 driver now reads the
byte-identical tracked fixture from the qualifier checkout. All six
G05 observations passed on the unchanged extracted SDKs using product
`9044e2864` and qualifier checkout `9f36841e4`. The unfiltered dev002
run retains its starting qualifier revision and any original harness
diagnostic.
[Package handoff](/tmp/scpp-r2-r05-final-adapter.yGPkOW1d/handoff)
· [G05 supplement](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/final-adapter-g05-supplement/report.json)

Both extracted profiles passed private promotion and rollback in
Debug and Release. All six extra warm registry denials per profile
preserved the prior executables and manifests. The rollback recovered
the prior Preview artifacts, and the supplied SDKs remained unchanged.
[Promotion and rollback receipts](/tmp/scpp-r2-switch-9044.6HBfm3X9/verified-receipts.json)

### Live 24-job replay and exact-pin checks

The dev002 run for product `9044e2864` and qualification checkout
`605584704` passed all 992 default CTests in 92.46 seconds.
The live replay command shows `--composition-jobs 24` with no case
or mode filters. The first ten samples observed all 24 worker
threads, and at least one sample had 24 active direct PHP children.
The G03 record count rose from 48 to 340 in 30.43 seconds, with all
340 matched. That interval measured about 576 mode observations per
minute. It does not estimate the later grouped programs or hosted
suites. The host samples recorded no CPU throttling, OOM or memory
and I/O pressure in the interval.
[Live command and sampling receipt](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/composition-start.json)

| Gate | Additional evidence on the official extracted `9044e2864` SDKs |
| --- | --- |
| R04 | All ten ordinary E06 executions and all ten ASan/LeakSanitizer executions matched their oracles. H03 passed the eight fixture-mode observations and both independent lifecycle qualifiers. Exact native output matched the earlier `b2a0195bf` records. SDK inputs and detached packages were preserved. [Ordinary E06](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/final-adapter-e06/report.json) · [Instrumented oversized value](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/final-adapter-e06-lsan-physical_large/report.json) · [H03 report](/tmp/scpp-r2-9044-h03.4LxlgWJZ/h03/report.json) |
| R05 | The active source ZIP reproduced twice, recorded the exact product revision in its comment and excluded `v0.1/`. The unchanged Wide FastCGI fixture passed over a disposable Unix socket in both modes, including counted NUL bytes, ordered duplicate headers, failures and socket cleanup. [Source ZIP receipt](/tmp/scpp-r2-source-9044.MNHA77vn/receipt.json) · [FastCGI receipt](/tmp/scpp-r2-9044-hosted.VWu3vOcY/report.json) |
| RT1 | Both archive package inventories and all 13 resolved system companion roles matched the `b2a0195bf` bytes in the same WSL dependency view. Both SDKs attest 342 compiler input files. The unchanged shared callback clients used LLVM application inputs exclusively on both profiles. The Wide Regex callback selected 12 Regex and 19 static PCRE2 members. The unused grant selected none, and both links directly depended only on libc. [Exact inventory](/tmp/scpp-r2-rt1-9044.2ixP9cNP/static-9044.json) · [Native-link receipts](/tmp/scpp-r2-rt1-9044.2ixP9cNP/verified-link-receipts.json) |

The independent callback audit also reproduced preexisting denials
for concrete readonly-vector callback signatures. Their integer named
control passes, the inline control requires a named target, and the
Boolean controls still report the extended-signature boundary. The
prepared shared adapter fix covers all six admitted forms. The
concrete inline and Boolean variants are distinct parity items
outside the frozen `unified_callbacks` and G03 cases.
[Concrete vector controls](/tmp/scpp-r2-shared-lambda-kinds.ygKchR9f/receipt.md)

### Exact 9044 release-gate reconciliation

At the sealed checkpoint of the full 24-worker replay, all 2,484 G03
mode observations matched. Debug and Release each recorded 1,242
cases, 1,384 shared plans and zero concrete plans. The formerly
failing original `basic/callback/three` matches in this run. The
grouped callback and later inventory were still pending at this
checkpoint.
[Sealed checkpoint](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/g03-checkpoint-1242)

The two older MySQLi packs in the R01 checklist now work on this exact
extracted Wide SDK for the published forms. Both Debug and Release
exercise confined named typed or mixed retained slots, including
allocation rollback and use of their current values at execute.
The synchronous ID-slice route accepts the named integer vector and
typed or literal-null tail, including empty ranges, bounds retry and
cursor use after clearing the vector. Twenty rejection observations
cover invalid arguments, escaped storage and private bridge access.
The verified tar, installed SDK and selected MySQLi archive were
preserved.
[Exact MySQLi receipt](/tmp/scpp-r2-9044-packs.H2smhDcl/report.json)

Both extracted SDKs also passed the retained frontend with a source
library on the same project. Each reused all three sources on its
second check. Stopping Core left Wide running at its existing
generation, and both installations retained their original hashes.
[Retained frontend isolation](/tmp/scpp-fe9044.EVrlNvdU/verified-receipt.json)

E01's original fixed, identity and retirement edit sequences ran in
both modes on the official Core SDK. All 18 expected denials held in
84 builds. The 24 warm/fresh pairs matched executable bytes, emitted
LLVM and active object content. The private-destructor denials
preserved the previous manifest and executable while restoration
reproduced the initial executable bytes. The rejection of
`unique<Token>` in vector and hash reports
`must satisfy implicit Element` in Runtime 2.
[Original E01 edit-state replay](/tmp/scpp-r2-9044-e01-edits.i9bXKERS/verified/report.json)

The original cross-unit budget edit denied the enlarged child in
both build modes, kept the prior executable and its manifest, and
recovered to identical LLVM and executable bytes in the warm and
fresh builds. After restoration, the prior manifest's input key and
its derived inventory seal change. All other manifest fields match.
The compact nullable-string buffer still reports `carrier_no_value`
on the original checked absent read.
[Budget edit and checked read](/tmp/scpp-r2-9044-e01-budget-reconciled.ckpSVCQt/report.json)

The extracted-archive E05 replay found one qualifier input missing
from the release payload: the detached probe opens a producer-side
sparse publisher. All 41 other observations, including the shipped
sparse source provider, passed. Qualifier `61279f788` uses the pinned
checkout publisher and the SDK's independently verified source only
inside its private preparation copy. Its supplemental replay passed
all 42 E05 observations on the same extracted SDKs. The detached
archive matched nine synchronous and four generator traces in each
mode. Twelve injected allocation denials per mode left no live
allocations. Damaged archive, mismatched receipt and source
rejections preserved both warm products. The original full dev002
runner and diagnostic remain tied to their starting checkout.
[Original E05 package report](/tmp/scpp-r2-9044-e05.Sxe2pCYq/replay/report.json)
· [Corrected E05 supplement](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/final-adapter-e05-supplement/report.json)

### G03 receiver-comparison scratch blocker at `9044e2864`

The active 24-worker dev002 replay sealed a checkpoint with 7,274
G03 observations. It matched 7,250 and rejected 24 valid builds with
`runtime_2 shared scratch exceeds frame budget: Duo::probe`.
The original affected cases are `presence_left`,
`presence_right` and `presence_self`, across live and empty values
with `Box` and `?Box`, in both build modes. The run continues to
check the later cases and original grouped programs.
[Sealed diagnostic receipt](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/g03-first-misfits/diagnostics.json)

The copied exact SDK trace shows that preparation budgets one
descriptor-sized place for the local A snapshot. Lowering also
materializes two owned B operands for the branch condition and an
owned A operand for the later comparison. The first B operand and
the later A operand share a backing across their nonoverlapping
lifetimes. The backing is charged 2,048 bytes due to the lone
planned dynamic reservation. The second B operand then adds 24
bytes and the emitter rejects at 2,072 before placing the separate
local A snapshot. The follow-up must account for the comparison's
simultaneously live operands and retain the established frame and
whole-value checked heap policy.
[Exact copied-stage trace](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/presence-trace.pYQ1dYxE/stderr)

The independently replayed E04 and H02 rows passed on the same
official Core and Wide extracts. E04 recorded 34 observations,
including 22 expected compile denials. It confirmed the 2,048-byte
owner for 255 Exception records, rejection and retention at 256,
and the 1,032-byte compact nullable-text owner with 128 slots. H02
matched 136 runtime observations across 34 builds, including the
approved `empty_owner` diagnostic. Its application link receipts
use LLVM inputs only and libc as the sole direct dynamic dependency.
Both passes preserved the supplied SDK inputs.
[E04 row](/tmp/scpp-r2-9044-e04.eL9boRVc/e04/report.json)
· [E04 artifact and boundary evidence](/tmp/scpp-r2-9044-e04.eL9boRVc/artifact-check.json)
· [H02 row](/tmp/scpp-r2-h02-9044.nlmC1RSa/replay/report.json)

### Terminal G03 and G04 results at `9044e2864`

The 24-worker dev002 run completed all 10,116 G03 observations.
In each mode, 4,474 of 4,486 individuals and 569 of 572 grouped
programs matched. The remaining three groups contain the same 12
failing receiver-comparison cases. The failures share the scratch
budget diagnostic. The matched subset emitted 5,728 planned shared
bodies in each mode with zero concrete plans. Its shared projection
digest covers the 4,474 matching source cases per mode.
[G03 terminal receipts](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/g03-complete)

G04 passed all 116 observations, including 64 expected rejections
and 52 positive neighbor executions across Debug and Release. The
original G05 receipt retained the missing test-only fixture failure.
The supplemental exact packaged replay already passed all six
observations.
[G04 and original G05 receipts](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/g04-g05-complete)
· [Packaged G05 supplement](/tmp/scpp-r2-alpha-scratch-join.576j3Rcu/final-adapter-g05-supplement/report.json)

A focused receiver-return control also established the previous wide
value boundary. On the exact installed Wide SDK, an independent
992-byte Element field alongside an integer comparison field uses
the shared body and returns the expected value in both modes. A
1,008-byte field uses an existing concrete LLVM 2 route and returns
the same value. Use these controls to distinguish shared capacity
from ordinary source compatibility while correcting receiver scratch.
[Exact wide-value control](/tmp/scpp-r2-receiver-wide-boundary.5Xp6FSAt/report.json)

### Evidence required after choosing the freeze candidate

Once those source cases pass, choose one exact candidate and retain the
following release evidence against its published Core and Wide stages.

| Release gate | Evidence to attach to the chosen candidate |
| --- | --- |
| R01 and R02 | Ordinary installed provider and LLVM 2 selection, source and detached library parity, retained and fresh equivalence, and artifact and compiler-job evidence of no application C++ or fallback. Rehearse selection and rollback using disposable installations and retain executable and manifest identities. [Switch rehearsal](runtime_2_r01_r02_switch_rehearsal.md) |
| R03 | All required support-matrix rows with their original fixtures. Include the G03/G04 full composition projections and denial inventory and the G05 independent detached publication witness. [Support replay](runtime_2_support_evidence.md#replaying-individual-rows) |
| R04 | Exact-pin reliability and sanitizer evidence, allocation rollback and retained recovery. Attach the H03 worker and cooperative lifecycle qualifiers to the same installed Wide pin, covering active and sleep waits, denied startup and exactly-once retirement. [H03 inputs](runtime_2_h03_suspension_gaps.md#optional-exact-pin-lifecycle-evidence) |
| R05 | Checksummed reproducible Core and Wide payloads, ordinary launcher and retained frontend on the extracted SDKs, verified notices, and a fresh receiving host with the required Wide companions and hosted fixtures. [Receiving-host preflight](runtime_2_r05_distribution.md#freeze-preflight-at-299851bb4) · [Current MySQLi service replay](runtime_2_mysqli_lifecycle.md) |
| RT1 | Reconciled native-service and archive inventory for both profiles, with actual LLVM-only client link maps, ordinary detached ownership, and reverse-import evidence under the selected providers. [Native inventory](rt1_runtime_2_inventory.md) |

### Terminal dev002 replay for `9044e2864`

The installed replay used product `9044e2864f773de94bf00c09680d69dc44071eff`
and the certified reference and runner checkout
`6055847048d2e90609b5f90331080515f090346b`. Stage inputs remained
unchanged. The default CTest suite passed 992 of 992. In the 19-row
installed report, 13 rows passed, E01 and E06 were partial, and G03,
G05, E05 and P01 failed. Exact supplemental evidence covers the E01
and E06 checks and the G05 and E05 fixture omissions. G03 and P01 need
a clean replay on the next product revision.

The 145 certified P01 originals produced 290 Debug and Release
observations. Of these, 228 matched Preview (78.62%). Thirty originals
failed to build in both modes. `sequence_stored_record` built in both
modes and differed in its destructor trace. The separate
52 supplemental mode observations yielded 12 successful observations,
36 failures and four unavailable inputs. The six separately hosted
observations and the desktop witness passed. Keep the supplemental and
hosted counts separate from the certified differential.
[Sealed terminal report](/tmp/scpp-r2-9044-dev002.1ye1g6Rp/evidence/full-support-terminal/installed-evidence/full-support/report.json)
SHA-256 `2d7d6ec548baaa81006e74f68940fb818a4f07d36522eff7a69ed4f629550363`.

The focused `sequence_stored_record` replay ran the normal path, failed
index write and explicit throw in both modes with the exact installed
Wide SDK. Exit codes and stderr agreed in all six runs. Both variants
observe two differing destructor values before the explicit reserve
marker. The normal path also observes differing values during indexed
replacement and returned vector construction. The certified generated
Preview program moves from the private by-value argument on a terminal
insertion or replacement. The caller still retires that live moved-from
argument. LLVM 2 formerly ignored the prepared transfer projection and
acquired another copy, leaving the argument's original owners live at
retirement. Growth and internal discard keep their own buffer lifetime
rules.
[Stored record traces](/tmp/scpp-r2-p01-stored-record.wLkkRR3Y/report.json)

Isolated product `19a160fa8` consumes the prepared private transfer
projection with a checked private entry. The entry leaves scalar fields
live in the moved-from argument and resets the transferred owners.
Earlier LLVM 2 callers passed a positive-stride descriptor, which still
uses the checked copy path. All six original traces match Preview in
Debug and Release. Replacing five caller operands in each mode with
their earlier descriptors reproduced the previous traces safely. ASan,
UBSan and LeakSanitizer passed 39 allocation denials in each mode with
zero live blocks. The adjacent replacement fixture passed 11 more
denials per mode, including failures preserving the original row.
[Paired stored-record replay](/tmp/scpp-r2-p01-private-delivery.IGZ3EsyI/compatible/report.json)
· [Earlier caller control](/tmp/scpp-r2-p01-private-delivery.IGZ3EsyI/legacy-report.json)
· [Allocation report](/tmp/scpp-r2-p01-private-delivery.IGZ3EsyI/allocation-report.json)

On isolated product `0c132853507fe89b2cbc4c4d506e34f2e91dee77`, the
receiver scratch repair passed 58 focused observations, including the
12 original source cases and three groups that failed on dev002. On
isolated product `dbb07ec0b6fd5f95c3d83fa9772bfb1576b39478`, the named
readonly-vector callback repair matched the original
`authored_generic_records` Preview trace in both modes, including the
focused false and throwing callbacks and rollback after a rejected
incremental edit. The two fixes are combined in `ba78472da`. Their
isolated receipts do not change the terminal counts.
[Receiver scratch replay](/tmp/scpp-r2-g03-presence.4XeABHDv/selection-final/report.json)
· [Named vector callback replay](/tmp/scpp-r2-p01-readonly-vector.LvSFjx0d/candidate/report.json)

The combined WSL replay for `ba78472da` matched 25 generated cases and
four groups in each mode, plus the original `authored_generic_records`
in both modes. The installed stage inputs remained unchanged.
[Combined focused replay](/tmp/scpp-r2-p01-combined.1Khqwa6F/report/report.json)

The supplemental module runner now gives the original General API grant
to the same fixtures as the Preview driver. Focused replay of 17
previously failing labels on exact `9044e2864` matched 22 mode
observations and four more explicit successful zero-output runs. The
other ten mode observations expose five build gaps in virtual file
stream results, owned Process callbacks, and Regex, FastCGI and Webview
default construction. The remaining supplemental label is outside this
focused replay.
[Supplemental runner parity replay](/tmp/scpp-r2-p01-supplemental.2m2AnOjb/runner-replay/report.json)

The standalone method-reference fix `ddd8bb4615` passed the unchanged
`method_reference_return` fixture in both modes. Installed focused
controls verified pointer preservation across receiver cleanup, callee
and argument failures, and warm recovery. A pre-existing unique
reference control passed as well. This fix is combined in `28bd51867`.
The paired original and cleanup, thrown-call, and warm recovery
controls also passed on that combined revision in both modes.
[Combined method reference replay](/tmp/scpp-r2-p01-combined-ref.DxJNFdIT/report/report.json)

The `weak_hash` fixture fails before LLVM emission. It combines ordinary
stored weak observations and a live-only weak cache. The exact
installed SDK admits reduced stored weak vector and text-hash cases.
It rejects the reduced live text cache and crashes while resolving the
original live cache with a shared interface key. Retain the distinct
published cache contract and qualify the complete original after repair.
[Weak collection probes](/tmp/scpp-r2-p01-weak-hash.DutaNPkP/minimal-report.json)
· [Expired stored observer and live cache controls](/tmp/scpp-r2-p01-weak-hash.DutaNPkP/source-policy-report.json)

For the remaining originals, group the first diagnostics by the owning
operation. Typed map and filter have three record-domain failures.
Eight originals first reject the generator service, including retained
cursor parameters and cross-unit cleanup. Three originals first fail
async frame or delivery admission. The callable and variadic failures
include managed arguments, writable collection borrows and captured
closures. Hash fields, sorted keys, virtual returns and weak caches have
separate preparation or transport failures. Some cases may expose a
second failure after the first is repaired. Keep the original witnesses
intact throughout.

The local integration pin `b45d0bef4998c6500293ff680d237f3be0505e4d`
adds the exact authored Boolean hash borrow through virtual dispatch,
the published Numeric `uint64` instance-field transport, and inert
defaults for verified FastCGI handles and requests. The focused combined
replay matched `hash_prices`, `method_reference_return` and
`selector_widths` in Debug and Release. The installed FastCGI qualifier
passed the unchanged module fixture and rejected the ungranted process
handle while preserving the previous executable and manifest. Recovery
matched a fresh build. Both stages carry the attested compiler inputs
and the regenerated Numeric type. This is an extracted-stage focused
replay. A fresh distribution and the complete dev002 replay are pending.
[Combined stage attestation](/tmp/scpp-r2-p01-combined-wide.j6gaofug/attestation.json)
· [Hash and method reference](/tmp/scpp-r2-p01-combined-wide.j6gaofug/p01-hash/report.json)
· [Selector widths](/tmp/scpp-r2-p01-combined-wide.j6gaofug/p01-width/report.json)
· [FastCGI](/tmp/scpp-r2-p01-combined-wide.j6gaofug/fcgi/report.json)

The next local integration pin `14c9e0062` also adds the verified Regex
capture defaults, inert UI and WebView fields, virtual file stream
results, named and direct lexical record transforms, and static
collection fields. The three unchanged record transform originals
match 16 Preview traces across both modes. A filter that rebinds the
receiver's owner keeps traversing the original vector. A later throw
preserves the prior result and retires the old owner before caller
cleanup. The Regex, WebView and I/O fixes pass their respective
unchanged installed supplemental witnesses in both modes.
[Record transforms](/tmp/scpp-r2-p01-record-transforms.rQYw1KMo/capture-final/report.json)
· [Held owner](/tmp/scpp-r2-p01-record-transforms.rQYw1KMo/held-report.json)
· [Regex](/tmp/scpp-r2-regex-inline-default.ufFVr3J2/report.json)
· [WebView and UI](/tmp/scpp-r2-webview-inline-default.yFxgqBtq/report.json)
· [I/O virtual carrier](/tmp/scpp-r2-io-virtual-stream.CdOxxj4b/report.json)

Static vector and hash field startup, cleanup after partial allocation,
and cross-unit mutation pass focused Core and Wide Debug and Release.
`hash_nested_fields` now reaches its separate virtual collection return
obligation. Keep it open until the complete original matches Preview.
[Static collection paired replay](/tmp/scpp-r2-p01-static-tables.a3eMmlyn/exact-paired/report.json)

On combined `14c9e0062d117d6a96aaf4eb7afc76dc4f274cd9`, the
stored-record and three record-transform originals matched all 22
certified traces across Debug and Release. The 25 selected G03 original
cases and four groups match in each mode. Stage inputs were invariant.
Together with the previous focused closeouts, eight of the 31 failing
P01 originals on `9044e2864` have paired passing evidence. The full
corpus has yet to run on a new exact candidate.
[Combined stored record and G03](/tmp/scpp-r2-p01-combined-collections.naW2xYOT/stored/report.json)
· [Combined transforms](/tmp/scpp-r2-p01-combined-collections.naW2xYOT/transforms/report.json)

Combined `1d99cfcd2835ffe3b93f7be671f759a4c01d9c6b` adds checked
virtual and interface returns for canonical shared-element collections
and snapshots the verified authored text hash for lexical transforms.
The unchanged `vector_returns` and `hash_callback_capture` match the
certified Preview traces in both modes. The hash qualifier also covers
pre-mutation order, missing-key and allocation failure, and warm recovery.
This raises the focused count to ten of the 31 original P01 failures.
`hash_nested_fields` advances beyond virtual return admission to a
missing weak-cache specialization and four unsupported table cleanup
operations.
[Combined vector return](/tmp/scpp-r2-p01-combined-dispatch.rOUUf9SV/vector/report.json)
· [Combined hash callback](/tmp/scpp-r2-p01-combined-dispatch.rOUUf9SV/hash/report.json)

The same integration includes the Process `process_output` owned
callback. Its existing managed snapshots and checked return retain
captured stdout and stderr, including counted NUL bytes, on successful
calls and preserve the prior destination on a throw. The unchanged
supplemental fixture passed installed Debug and Release with the
original Process archive. The combined pin also passed both Process
and virtual I/O probes in both modes.
[Process callback report](/tmp/scpp-r2-process-owned-callback.Zsyuyt7k/report.json)
· [Process callback lifetime](/tmp/scpp-r2-process-owned-callback.Zsyuyt7k/lifetime.json)
· [Combined module smoke](/tmp/scpp-r2-p01-combined-dispatch.rOUUf9SV/modules.log)

The exact baseline cursor controls for `suspension/generator.phs`
isolate a shared capture and an authored lexical guard. Each builds
and retires correctly by itself. Their combination in the original
still rejects before publishing a program. Keep the existing typed
producer frame and qualify cleanup on unopened retirement, early
abandonment and exhaustion for the combined producer.
[Generator reductions](/tmp/scpp-r2-p01-generator-reduce.yW2aN9Np/report.json)

Combined `71e38c6cd8380a0923bbf63e1cf34334f41c58ac` passes the single
shared-capture generator, its checked named-argument calls, and its
integer and counted-text key variants using the existing typed frame
and cleanup edges. A split-unit caller and producer matched the
certified cleanup traces, preserved the retained executable and
manifest after a rejected edit, and recovered to fresh-identical LLVM
units. `suspension/composite_cleanup` also passes on the joined code.
[Combined original replay](/tmp/scpp-r2-p01-combined-suspension-final.vj2R1RVu/paired/report.json)
· [Cross-unit warm recovery](/tmp/scpp-r2-p01-combined-suspension-final.vj2R1RVu/cursor-warm.json)
· [Composite cleanup replay](/tmp/scpp-r2-p01-combined-suspension-final.vj2R1RVu/composite/report.json)

The same combined pin verifies readonly inline record invocation,
named and inferred local integer variadic packs, and the original
`await_vector`, `suspension/await.phs`, and `suspension/handler.phs`.
The async frame retains the vector owner and original loop bound.
Checked await-argument delivery holds the selected receiver or frame
reference until the child finishes. The ten selected originals matched
70 traces across Debug and Release, with 82 generated LLVM units
accepted by `opt-18` and unchanged extracted SDK inputs. The separate
composite replay added eight matched traces.
[Cooperative vector allocation controls](/tmp/scpp-r2-await-vector.enWHZsWz/report.json)
· [Await argument cleanup controls](/tmp/scpp-r2-await-arguments.3gt4us7X/report.json)
· [Readonly record checks](/tmp/scpp-r2-p01-readonly-inline.1ZJOtAYr/verify.log)

Combined `742edc46f1e6c499e4ecdb17a3655729b3e24499` also matches
`scope_inventory_order` in both modes. The capture-free shared
comparator uses ordinary checked owner arguments. The cross-unit
control confirms reverse, once-only release when the comparator throws
and preservation of the prior result. All 620 PHP compiler writing
checks passed on the combined product.
[Combined scope-order replay](/tmp/scpp-r2-p01-combined-scope.oSX87nYf/paired/report.json)
· [Scope-order retained build](/tmp/scpp-r2-p01-scope-order.bicoqS34/warm.log)

Combined `146cccd296598ebe652f9941cc4408a8ea847de3` closes
`sorted_key_vectors`, `lowering_audit`, `suspension/cursor_parameters`,
and `suspension/generator_nested_foreach.phs` in Debug and Release.
The nested producer assigns each traversal its own prepared pin, cursor
position, extent and cleanup edge. All seven original traces match
Preview across nested break, continue, return, throw and abandonment.
Adding a traversal changes the frame visible to the caller. A rejected
producer edit preserves the warm program and manifest, and restoration
matches a fresh build. The packed word capture retains written named
argument order. The cursor parameter retains move-only ownership when a
later argument throws.
[Combined sort](/tmp/scpp-r2-p01-combined-nested-cursors.ZAqOhyWc/sort/report.json)
· [Combined cursor parameters and audit](/tmp/scpp-r2-p01-combined-nested-cursors.ZAqOhyWc/cursor/report.json)
· [Combined nested traversal](/tmp/scpp-r2-p01-combined-nested-cursors.ZAqOhyWc/nested/report.json)
· [Nested frame edit](/tmp/scpp-r2-p01-nested-pins.TKMMvMrc/nested-frame-control.json)

Combined `73a22ed18aa1209c890a1915d1af878b56a29a71` closes
`borrowed_collection_callbacks`, `callables`, and
`openm3_callable_lifetimes`. The focused run matched 16 traces across
five originals and verified 58 generated LLVM units with unchanged
stage inputs. Borrowed collection callbacks retain the original
caller slots and preserve completed writes when a callback throws.
Completion observers retain their Boolean snapshot and a nullary
callback returns the original shared object. The completion fixture
passed 52 sanitizer-backed allocation denials with zero live blocks.
The callable receipt preserves the frozen Preview stderr and applies the
approved Runtime 2 `empty_owner` spelling to its one exact absence
trace per mode.
[Combined callable replay](/tmp/scpp-r2-p01-combined-callables.jjQrLUOt/paired/report.json)
· [Completion rollback and recovery](/tmp/scpp-r2-p01-completion-callbacks.Bb52f4Ch/lifetime-and-recovery.json)

Focused installed replays now cover fixes for all 31 original P01 fixture
failures from `9044e2864`. The full dev002 count remains 228 of 290
checks for the old product until the next complete replay.

Combined `14f65fda21c6c06096e49ffdb07c7bf71710ecb9` includes five
managed hash `clean()` admissions and the independent capture-free
integer arrow at `hash_nested_fields/main.phs:150`. The installed
fixture matches all four original outcomes with only the weak-cache
paths omitted. Runtime 2 publishes the empty owner before retirement
and preserves writes by a reentrant destructor, as specified by the
[buffer storage contract](../../buffer_storage.md).
The focused Preview probe sees the empty binding and fails on the
reentrant write. Keep that difference visible in promotion review.
[Managed hash reset controls](/tmp/scpp-r2-managed-table-clean.ajaLakNk/report.json)
· [Temporary owner arrow controls](/tmp/scpp-r2-capture-free-owner-arrow.welPoAKY/report.json)

The P01 runner now invokes the original specialized CSV, file-backed
Curl and headless UI oracles on launcher-built programs. Fixtures write
into their own execution directories. The runner records their exact
process traces and recognizes the explicit zero-output success checks
for the datetime clock and process fragments. Fragments invoke the
installed worker. All 12 focused module observations passed in the
isolated Wide dependency environment with unchanged SDK inputs. An
incorrect CSV program failed its oracle and retained the raw trace.
[Original module-oracle replay](/tmp/scpp-r2-p01-module-oracles.DBKzlpKF/verified-traces/report.json)

E06 requires the ordinary LLVM projection inventory and the established
caller and provider lifecycle qualifier in both modes. Use
`--e06-sanitizer-work` with a fresh sibling directory of the support
replay. Missing, stale or incomplete evidence cannot satisfy the row.
Combined `28cdabebd7fc0af209419f628aec1e61c40a439c` passed the selected
E06 qualification with unchanged Core and Wide stage inputs.
The exact E01 warm-edit and allocation evidence still needs an
equivalent final-pin replay path. The full qualification and performance
gates remain pending.
[Combined E06](/tmp/scpp-r2-p01-combined-module-gates.cculO2DQ/e06/report.json)
· [E06 receipt and controls](/tmp/scpp-r2-promotion-evidence.wB55SuYU/verified/report.json)

The isolated live weak-cache prototype keeps the four existing compact
owners and adds one private 8-byte ordinal per surviving row plus one
counter. A cursor keeps its initial ordinal cutoff, observes current
values for surviving positions and excludes entries added during
traversal. The original `weak_hash` and ordinary hash neighbor fixtures
pass on that prototype. A reentrant key destructor exposed a separate
counting difference. Preview unlinks an index before destruction and
leaves the live bit visible until destruction returns, so a recursive
prune can count the row already being removed. The approved Runtime 2 policy unlinks the row completely before
retirement and counts each actual removal once.
[Isolated weak hash replay](/tmp/scpp-r2-p01-live-weak-cache.BFoenUwn/complete-paired/report.json)
· [Recursive native prune](/tmp/scpp-r2-p01-live-weak-cache.BFoenUwn/reenter-two/preview.txt)

A disposable version unlinks before retiring the strong key and passes
the new recursive controls plus the unchanged `weak_hash`. In the
one-row control the nested prune removes zero while the outer call
removes one. With two expired rows, each prune removes one and each key
destructor runs once. The combined isolated
`hash_nested_fields` advances to storage for `weak_key_map` after the
strong and weak value reset calls and the live weak-value cache. Keep
the weak-key map's separate contract for weak key snapshots, owner
identity, and strong values.
[Combined isolated hash replay](/tmp/scpp-r2-p01-live-weak-cache.BFoenUwn/combined-paired/report.json)

On joined product `5177c87b2fc617eed8bc5265b54e47f38fc35294`,
the original `weak_hash` matches pinned Preview in Debug and Release.
Fresh installed Core separately passed the recursive erase counts,
alias mutation, numeric keys, growth and copy, allocation denial and
retry, and ordinal exhaustion in both modes. The P01 replay used a
private copy of the previous Wide installation refreshed with the
joined compiler and authored collections. Its recorded SDK inputs
stayed unchanged during replay. Full clean-host Wide publication remains
a final gate. The fresh WSL attempt reached the host GTK development
metadata dependency.
[Joined weak hash replay](/tmp/scpp-r2-joined-weak-cache.mV411DkS/paired/report.json)
· [Joined nested hash replay](/tmp/scpp-r2-joined-weak-cache.mV411DkS/paired-nested/report.json)

Fresh Core and Wide built from joined `1a8c26d3b`. The installed
`weak_hash` and `hash_nested_fields` fixtures matched the pinned Preview
references in Debug and Release with unchanged SDK inputs. The authored
weak-key provider keeps the source field at eight bytes and uses one
inactive 16-byte header in each allocated private backing. The isolated
provider controls passed 56 injected allocation failures with zero
live allocations, and missing-provider denials preserved the warm
binary and manifest in both modes. Applications without weak-key calls
omit the provider in the emitted LLVM inventory.

The joined implementation matches Preview when a destructor triggers
compaction during a prune. The reproducer removes one expired row on
each of two calls, because compaction moves another expired row behind
the current scan position. The disposition for restarting the scan
after compaction is pending review.
[Joined paired replay](/tmp/scpp-r2-fresh-weak-pair.Mfgkwt9U/paired/report.json)
· [Weak-key controls](/tmp/scpp-r2-p01-weak-keys.wqBCTvSE/controls-receipt.json)
· [Warm recovery](/tmp/scpp-r2-p01-weak-keys.wqBCTvSE/warm-receipt.json)

The standalone E01 companion qualifier binds to a SHA-sealed ordinary
support replay. On the prior exact `0ae4d6a1a` Core stage, its focused
Debug and Release run passed 52 managed allocation denials and 12 vector
copy denials per mode with ASan, UBSan and LeakSanitizer. Both late copy
denials preserved the prior destination. Warm fixed-layout and
cross-unit retirement edits passed with unchanged original artifacts and
SDK inputs. Run the complete installed companion inventory on the
frozen candidate and reconcile the separately retained provider checks
before closing E01.
[E01 focused receipt](/tmp/scpp-r2-e01-runner-audit.6dZwvIq4/qual-final-reviewed/report.json)

H03 now checks exact executable, fixture and provider identities in
its worker and cooperative lifecycle receipts. On exact Core and Wide
`28cdabebd`, eight original builds, both worker modes with active and
sleep waits, startup denial and retry, and timed cooperative delivery
all passed. Removing the worker archive preserved the warm executable
and manifest in each mode. The R04 after-join sanitizer witness now
accepts an exact detached Core SDK. It passed Debug and Release with
both waits on `5177c87b2`, with verified archive reproduction,
submission-order failure delivery, exactly-once error release and
post-join result allocation rollback. The managed-text grant witness
passed both wait policies and build modes with leak detection on the
same detached Core, including worker copy and delivery allocation
denials and warm recovery. Replay both witnesses on the final product.
[Exact H03 report](/tmp/scpp-r2-h03-promotion.Lls99cXe/verified/report.json)
· [Exact R04 procedure](runtime_2_r04_retained_replay.md#exact-installed-worker-replay)

### Joined R05 package and rollback rehearsal

On `6015e0866b8331e6234bd6cabcf66d77033f9b78`, the Core and Wide
packages reproduced byte-for-byte. The archived compiler and authored
collections matched the candidate, including the numeric manifest, and
the relocated SDKs passed 43 R05 workflow calls per profile. Wide
retained all five verified notice files. Replacing the authored hash
source with an older revision caused the packager to reject the SDK
before creating a package.

The switch qualifier now includes six warm incomplete-registry denials
and seals its receipts. The extracted Core and Wide packages each
passed 68 launcher calls, including the warm denials. Each denial kept
all 56 recorded warm artifacts intact. Both rehearsals restored the
Preview selection and preserved the supplied SDKs. RT1 independently
verified eight Core archives and 23 Wide archives. The isolated
runtime-only dependency view resolved the selected Core math companion
and all twelve Wide companion roles. Plain WSL lacked three desktop
companions.

Core used a fresh stage. Wide used the existing private installation
with the joined compiler and authored collection sources for this rollback
run. A subsequent fresh Wide installation at `697e58e3e` reproduced all
23 selected package receipts and all five notices. The installed original
and boxed smoke passed both build modes with the runtime-only dependencies
and private Xvfb. The final candidate needs its own clean-host installation
and exact replay.
[Core archive](/tmp/scpp-r2-joined-switch.SvDg8sWr/verified-package-core/distribution.json)
· [Wide archive](/tmp/scpp-r2-joined-switch.SvDg8sWr/verified-package-wide/distribution.json)
· [Core rollback](/tmp/scpp-r2-joined-switch.SvDg8sWr/extracted-core/report.json)
· [Wide rollback](/tmp/scpp-r2-joined-switch.SvDg8sWr/extracted-wide/report.json)
· [RT1 inventory](/tmp/scpp-r2-joined-switch.SvDg8sWr/rt1-runtime.json)
· [Fresh Wide attestation](/tmp/scpp-r2-fresh-wide.eUgqxoes/stage-attestation.json)

### Current dev002 qualification at `b6ebe7b62`

The fresh dev002 run uses product `b6ebe7b62` and starting qualifier
`64cd3a040`. Both installed SDKs attest 343 compiler inputs. The default
suite passed 992 of 992 in 96.92 seconds. Strict RT1, both relocated
distributions, both switch rehearsals, and both installed R04 witnesses
passed. The full support replay continues with 24 G03/G04 workers.
[Receiver and command receipts](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/start/stage-attestation.json)

The original retained Wide gate reported a no-op reuse failure. Its
cold report prepared 68 items and reused five dependency preparations.
The no-op reused all 73, emitted zero units and preserved every AST
and artifact. The corrected test passed the edit, rejection and
restoration sequence in both build modes against the exact same
extracted Wide SDK.
[Debug retained check](/tmp/scpp-r2-retained-wide-misfit.8lp4e66a/verified-debug.json)
· [Release retained check](/tmp/scpp-r2-retained-wide-misfit.8lp4e66a/verified-release.json)

G01 and G02 initially counted twelve private RuntimeHash bodies
alongside the six owned application definitions. The revised tests
identify the owning LLVM units and passed all 14 G01 and 30 G02
observations on the unchanged archive pair. A focused relink omitting
the unused RuntimeHash object preserved the original output and
reduced the Debug ELF from 187,128 to 161,008 bytes and Release from
121,752 to 112,616 bytes. These size observations are separate from
the matched performance gate. The original controller receipts keep
their starting test revision and outcomes.
[Original attribution](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/initial-failures/arity-attribution.json)
· [Focused qualifier replay](/tmp/scpp-r2-alpha-g01-g02-joined.icVFiGcj/replay/report.json)
· [Focused link comparison](/tmp/scpp-r2-g01-provider-audit.1hDh527R/prune-control.json)

G03 matched all 10,116 executions. Each mode emitted 5,740 application
shared bodies, with zero concrete fallback plans. Both modes produced
the raw projection SHA-256 `d1d0524c0fea942dce7dbe83fda3d4cbc742e96aff26cda8b58d808b406ea951`,
so G03 remains partial against the frozen Preview inventory. G04 passed
64 expected rejections and 52 positive controls. G05 passed all six
installed export checks. The archived and current projection rows must
be reconciled before closing the aggregate gate.
[Complete case ledger and report](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/composition-complete/SHA256SUMS)

The recovered Preview replay used source `bfde0c70e` and the LLVM
standard SDK. Its 4,486 per-case rows reproduced the frozen fingerprint
`5712c6dfca8adbef149989299f509d897049b11a3e73011d3648e1e2cf64a5b7`.
The case-by-case comparison found the same changes in both build modes.
Every case retained its shared and concrete plan counts and fallback status.

- In 1,068 cases RuntimeHash forwards the canonical one-byte Boolean
  descriptor to its private `$ordered` operand. The other 80 original
  Boolean projections remain in their original roles.
- In 36 two-binder and 35 three-binder cases, Runtime 2's private
  record-style convention passes descriptors in declaration order.
  Preview passes only the arithmetic type's descriptor in slot zero.
  Runtime 2 uses slot one or two for that same type, and checked
  arithmetic reads the original type's bounds from that slot.
  The published Integer export convention keeps its existing layout.

The G03 qualifier retains the Preview fingerprint and recognizes the
separately reviewed Runtime 2 fingerprint for this exact inventory.
Any other fingerprint still leaves the gate open. Both modes also
require their full execution and sharing checks. The sealed
`b6ebe7b62` report retains its original qualifier and outcome.
[Recovered Preview census](/tmp/scpp-r03c-historical-dev002.5zEXcTYJ/evidence/census/report.json)
· [Per-case comparison](/tmp/scpp-r2-alpha-report-review.H7UH2GQo/full-g03-delta.json)
· [Generated RuntimeHash LLVM evidence](/tmp/scpp-r2-g03-projection-audit.HxAwK7wO/dbool-evidence.json)
· [Independent Integer LLVM evidence](/tmp/scpp-r2-g03-projection-audit.HxAwK7wO/integer-llvm-evidence.json)
· [Independent full ABI classification](/tmp/scpp-r2-g03-projection-audit.HxAwK7wO/frozen-terminal-delta.json)

P01 passed all 353 observations on the `b6ebe7b62` archives. All 290
Debug and Release observations for the 145 original fixtures matched the
verified Preview corpus, up from 228 on `9044e2864`. Its 63 other
observations passed, including the hosted Curl, MariaDB and FastCGI
cases in both modes and the Wide desktop witness. The terminal report
records 16 passed rows, two failed rows and one partial row. E01 passed
all 26 original instrumented mode observations with 1,800 allocation
denials and 20 targeted copy denials. E06 passed all five instrumented
witnesses in both modes. Installed frontend isolation passed. The
original controller status remains 1 with the two
initial G01/G02 oracle failures, the retained Wide accounting failures,
and G03's open projection reconciliation. The original terminal report
SHA-256 is `ef0aef9a6d79bd964860fbf78d5b947336f2e0565cdaf8e40fbf721ba0bbe873`.
[P01 aggregate and hosted statuses](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/p01-aggregate.txt)
· [Original sealed report](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/terminal/installed-evidence/full-support/report.json)
· [E01 qualification](/tmp/scpp-r2-b6ebe-dev002.f0evBl3N/evidence/terminal/installed-evidence/e01-lifecycle/report.json)

### Pruned weak-key review archives

Product `acdc6fcee4dbb24af59fe94534dbe3c8f6b9fb2d` prepares the weak-key
provider only when a live prepared body needs it. In both resident
build modes, changing a vector-only caller to use weak keys and back
produced zero, nine, zero, and nine owned RuntimeHash bodies across the
four stages. The compiler retained a partial ordinary hash caller's
five bodies independently. Rejected edits preserved the previous
publication, and restored LLVM matched a fresh build.

The fresh Core and Wide archives reproduced, passed the relocated R05
workflow, and passed focused G01, G02, G05 and both Preview-paired
weak-map originals. Retained Wide Debug and Release also passed.
This pruning change preserves the current Preview reentrant prune
behavior. Full qualification still requires an exact replay of the
new archives after the outstanding projection review.
[Archive checksums](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/archives/handoff/SHA256SUMS)
· [Focused replay](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/focused/report.json)
· [Resident Core Debug](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/resident-debug.json)
· [Resident Core Release](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/resident-release.json)
· [Retained Wide Debug](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/retained-wide-debug.json)
· [Retained Wide Release](/tmp/scpp-r2-alpha-pruned-review.rNJTAWbK/retained-wide-release.json)

The terminal replay for `9044e2864` remains historical evidence.
The passing functional pin below supplies the inputs to the matched
dev002 benchmark. Production defaults, production integration, and
release publication require the user's approval.

Run the benchmark preflight from the same qualification checkout used
for the installed replay. Supply the reviewed full candidate commit
and SHA-256 of the sealed full support report.

```bash
python3 -B runtime_2/qualification/benchmark_preflight.py "$RUN" \
  --revision "$PRODUCT" --support-sha256 "$SUPPORT_SHA256" \
  > "$RUN/performance-preflight.json"
```

Retain the output with the matched measurements. Use its revision and
Core SDK path to label and select the frozen benchmark arm. The gate
verifies terminal success, the full 24-job support and hosted replay,
the retained frontend gate, and the unchanged extracted stages. The
earlier benchmark queue used a fixed product label and checked for the
existence of status files. Neither establishes the next candidate pin.

### Frozen Alpha functional qualification

The candidate product is `acdc6fcee4dbb24af59fe94534dbe3c8f6b9fb2d`,
with qualification checkout `31f32c7d1b10c0bb7c1c3b4820e60ba210a1e52d`.
The archived SDKs each attest 343 compiler inputs with identity
`01b45d65ab739165014e7a50237024a35a5f40a2599825b8d2287ec842ee7978`.
The frozen Core archive SHA-256 is
`80e0455f6c542bddaf0f19cf545ebeb434b6c767e45c681634b541ddbf587bb1`
and the Wide archive SHA-256 is
`b4dd43c7ca78bdf7e967e12fbc9783dc7b2e29c1c073d2d0229ab92f7b9cdc00`.
The receiver validates independent Preview inputs for P01, H03 and the
switch rehearsal.
[Stage and Preview receipts](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/start)

The clean dev002 build passed all 992 default CTests in 94.95 seconds
with `-j24`. Strict RT1 companion resolution, both relocated
distributions, both isolated switch rehearsals, the four retained
Wide and Core weak-identity checks, tagged enum and both installed
R04 worker witnesses passed before the full matrix. Each relocated SDK
completed 43 developer workflow calls. The switch receipts preserve
the Debug and Release artifact identities, record rejection with the
candidate registry withheld, restore the original Preview executable
and manifest in the shared project directory, and retain the independent
Runtime 2 generation. The Runtime 2 client artifacts show verified LLVM
units and detached archive linkage with only libc as a direct dependency.
[Default and installed receipts](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/installed-receivers)
· [Independent switch verification](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-switch-review.json)

The archive checksums from repacking on dev002 differ from the frozen downloads
because safe tar extraction applies the receiving umask to directories.
With dev002's `0002` umask, the repack changed 91 Core and 119 Wide
directory entries from `0755` to `0775`. The uncompressed tar comparison
found only directory modes and their header checksums. File contents,
file modes, links, member order and the other tar metadata matched.
The WSL extraction control reproduced both frozen archives exactly at
`0022`, and both dev002 archives exactly at `0002`. The frozen download
hashes above identify the Alpha artifacts used by qualification.
[Tar comparison](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/archive-comparison/tar-byte-diff.json)
· [Independent umask control](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/repack-umask.sggmusvu/report.json)

The terminal functional replay reports **19 of 19 support rows passed**
and an unchanged staged SDK pair. The sealed support report SHA-256 is
`c487917cf75cc4bcb5682e87e3d23b650475bff9009e7fb6d421b0fc1a2b3049`.
G01 and G02 passed all 44 application ownership and sharing checks. G03
matched all 10,116 executions, with 5,740 planned and emitted shared
bodies per mode and zero concrete fallback. The per-case inventory
independently reproduced the reviewed Runtime 2 projection pin in both
modes. G04 passed 64 expected rejections and 52 positive controls. G05
passed all six detached export observations.

P01 passed all 353 observations, including 290 comparisons with the
145 independently captured Preview fixtures in Debug and Release.
E01 passed 26 original mode observations, 1,800 counted allocation
denials and 20 targeted copy denials. E06 passed five instrumented
client fixtures in both modes. H03 passed the original cases and
cooperative wait and worker lifecycle qualifications. Frontend
isolation passed after the installed replay.
[Sealed functional report](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/terminal/installed-evidence/full-support/report.json)
· [Independent functional audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-functional-audit.json)
· [Independent G03/G04 audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-composition-audit.json)

## Performance dispositions for the freeze

### Matched performance on the frozen candidate

The dev002 run used Core product `acdc6fcee`, the sealed functional
report, and R2-15 reference `0e5033cc9`. Clang 18.1.3 ran with `-O1`
on CPU 8 of the Ryzen 9 5950X. The idle guard checked CPU 8 and
its sibling CPU 24 before each measurement group. Each workload used
five rotated cold and warm pairs and 12 paired execution samples.
The build and execution columns below show the arm medians. The
percentages use the median of the matched candidate-to-reference ratios.

| Workload | Cold build, ms (R2-15 → Alpha) | Warm build, ms | Executable, bytes | Execution, ms |
| --- | ---: | ---: | ---: | ---: |
| Integer vector | 451.77 → 549.81 (+22.4%) | 245.64 → 273.59 (+12.9%) | 17,000 → 25,440 (+49.6%) | 4.526 → 9.782 (+117.7%) |
| Heap-text vector | 556.73 → 1,351.76 (+141.4%) | 248.03 → 277.39 (+11.2%) | 27,296 → 116,216 (+325.8%) | 12.421 → 12.715 (+2.6%) |
| Long-text map | 620.04 → 1,429.11 (+133.6%) | 246.54 → 273.30 (+13.1%) | 31,672 → 120,928 (+281.8%) | 9.151 → 9.452 (+3.2%) |

Integer vector and heap-text vector allocation counts were unchanged at
one and 450,002, respectively. The long-text map rose from 300,008 to
300,009, with zero blocks left live in either arm. A separate WSL
allocation trace placed the extra 27-byte heap-string copy in map setup.
Each measured lookup still used three allocations in both arms. The
earlier opt-in text archive reduced prior text build and executable
costs. The frozen default Core arm embeds the text runtime.

The 36-pair nullable sweep measured 5.651 ns per element on the original
plain checkpoint, 11.082 on frozen plain, and 11.228 on frozen nullable.
That is a paired 95.85% increase for ordinary vectors and a further
1.38% for nullable vectors. Each arm made one allocation. Isolated
reserved and explicit-flag presence checks measured 1.443 and 1.441 ns.
The nullable arm uses the 16-byte layout. The receipts retain the
prior elided and checked controls.
[Sealed benchmark evidence](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/matched-performance)
· [Map setup allocation trace](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/map-setup-callers.tcq61tiw/report.json)

In the native Alpha loop, each element append calls the shared provider.
R2-15 and the original ordinary vector checkpoint inline it. Clang
reports that the estimated cost went from 210 to 320 against a threshold
of 225. The larger provider body retains integer width conversion and
buffer transfer branches. Applying an inline hint to the copied Alpha
application callsite lets Clang fold those branches for its constant
descriptor and removes the native call. The control still produces
`499999500000`.
[Exact code and compiler remarks](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/evidence/vector-code-audit)

The dev002 callsite control reused the original provider objects and
verified a byte-identical frozen relink before changing the isolated
application callsite. It ran 12 randomized matched samples per arm with
equal outputs and libc-only linkage. The control recovered 46.84% of
the frozen elapsed time for append syntax and 47.12% for the explicit
append method. Its paired times remained 3.47% and 2.02% above the
respective historical arms. Frozen syntax took 11.164 ms and the
inlined control took 5.886 ms. Frozen method took 11.096 ms and the
inlined control took 5.852 ms.
[Sealed isolated timing](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/vector-callsite-control/evidence/out/summary.json)

The frozen compiler considers compact append visible in the caller, with
cost 24 and no shared callee edges. The forced-inline policy requires
an owner chain and a lower cost, so it leaves the call to LLVM's
ordinary inliner. A narrower control marked the optimizer-only
definition with LLVM `inlinehint`. This moved its threshold from 225
to 325, just above the estimated cost of 320. A callsite-only
`inlinehint` left the threshold unchanged. The definition hint preserved
the local integer and heap-text workloads. The compiler candidate for
this hint needs installed and matched qualification before it can
replace the frozen product.
[Visibility and definition-hint controls](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/plain-vector-code.fcn7s5rd/inline-policy-controls.gjlbwnmo/report.json)

### Optimized Alpha candidate

Product `555d1f4a6c5a213015e428ca84e16c527238997e` adds a bounded
LLVM `inlinehint` to an already-visible shared compact append copy.
Eligibility comes from the lowered append operation, the prepared
insert-only leaf and the existing visibility cost. The shared provider
retains its definition, physical descriptors and delivery protocol.
An independent installed integer witness changed by exactly one hint
in the application unit. Its vector and hash owner units were
byte-identical. An independent reserve, resize and indexed-update
witness emitted identical units in both build modes. Managed heap-text
append retained output, allocation counts and all ten denial outcomes
in Debug and Release.
[Independent optimizer-copy audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/prototype-exact-ir-delta.json)
· [Non-append control](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/vector-nonappend-controls.9cccjz6_/report.json)
· [Installed optimizer tests](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/vector-inlinehint-prototype/focused/report.json)

In the focused dev002 comparison, the exact compiler change recovered
46.70% of ordinary vector elapsed time and 49.44% of nullable vector
elapsed time relative to the prior Alpha candidate. The remaining
paired difference was +3.13% against historical ordinary vector and
+0.19% against prior optimized nullable vector. Integer-vector execution
fell from 9.855 to 4.721 ms, with a remaining paired +3.90% against
R2-15. Compiler remarks put the hinted cost at 320 against a threshold
of 325. No optimized native candidate round retained the append call
inside its hot loop. The comparison replaced the one compiler file in
a copy of the prior SDK, with status and dynamic linkage checks.
[Sealed candidate comparison](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/vector-inlinehint-prototype/evidence/dev002-candidate/summary.json)
· [Independent timing calculation](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-555d-timing-audit.json)

Fresh WSL packages for the optimized product passed receiver checks and
both relocated R05 workflows. The compiler source delta is confined to
the LLVM 2 renderer. Fields and worker-probe republished in both
profiles. Curl, JSON reader, process and regex also republished in
Wide. Those interfaces changed only their archive identities.
The original PCRE2 engine archive remains pinned.
[Fresh stage attestation](/tmp/scpp-r2-alpha-inline-review.5TKsqNZ3/receiver/stage-attestation.json)
· [Archive interface comparison](/tmp/scpp-r2-alpha-inline-review.5TKsqNZ3/archive-interface-delta.json)

### Optimized candidate functional result

Product `555d1f4a6c5a213015e428ca84e16c527238997e` passed the full
dev002 qualification with qualifier
`10732fcd9fbb2b1d13fcfbdbb9e4f5e591cfb46d`. The qualifier combines
the reviewed test checkout and the optimized product so the receiver can
verify its ancestry. The independent receiver and installed attestations
agree. The Core archive SHA-256 is
`fef8d320b21a4c0bf3b4f07f3a7ef510eb6f629be747d2bf774d1e70365a1bf1`
and the Wide archive SHA-256 is
`75bdb26b4e0fe5ef9c613be225b268cedad66e61700956bfd8501d512def8256`.
Both dev002 repacks reproduced the WSL downloads byte for byte.

All 992 default CTests and all 19 support rows passed. The sealed
support report SHA-256 is
`2297981e28d1fe382a92993b78559db22945151250387393e8273efbc8c07655`.
G03 matched 10,116 observations and independently reproduced the reviewed
ABI fingerprint in both modes. Its application plan inventory contains
5,740 shared and zero concrete plans per mode. G04 passed 116 checks and
G05 passed all six installed export checks. P01 passed 353 observations,
including 290 independent Preview comparisons. E01 passed 1,800 counted
and 20 targeted allocation denials. E06 passed five instrumented clients
in each build mode.

Strict RT1, both relocated distributions and switch rehearsals, both
retained Wide and weak-identity modes, R04 workers and frontend isolation
passed. The R04 receipts confirm both wait policies, retry after a denied
second startup, submission-order failure, single retirement, and prior
destination preservation when result allocation fails after join.
[Sealed functional report](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/vector-inlinehint-prototype/qualification-final/evidence/terminal/installed-evidence/full-support/report.json)
· [Independent functional audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-555d-functional-audit.json)
· [Independent ABI audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-555d-composition-audit.json)
· [Independent rollback audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-555d-switch-audit.json)
· [Independent R04 lifecycle audit](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/exact-555d-r04-terminal-audit.json)

### Earlier optimization controls

The user accepted material regressions that survive optimization, with
the measured costs retained for review. The earlier opt-in Runtime 2
comparisons establish the workloads and reference. The pinned control
above records the selected Alpha package.

The matched dev002 run for `eb1d3e46a` against R2-15 `0e5033cc9` used
Clang 18.1.3, `-O1`, five rotated cold and warm pairs and 12 paired
execution samples per workload. For the heap-text vector, median cold
build and executable size rose from 544.76 ms and 27,296 bytes to
1,226.92 ms and 106,608 bytes. The long-text map rose from 596.36 ms
and 31,672 bytes to 1,269.33 ms and 111,200 bytes. A separately
published opt-in text archive measured 499.98 ms and 21,048 bytes
for the vector, and 552.05 ms and 30,064 bytes for the map. All arms
had the same allocation counts and zero live blocks. The archive is
a measured separate configuration. Qualify the actual selected Alpha
configuration at the freeze.
[Matched dev002 report](/tmp/scpp-r2-eb1d-archive-preflight.CPg7OaLk/matched-dev002.md)

The 16-byte nullable-vector guard pilot `d9ee62887` remained within
0.04% of candidate plain-vector throughput and 0.34% of checkpoint
`e16b56047` by paired medians on the quiet dev002 samples. Removing the
proved append guard reduced the pilot's nullable workload by 6.58%
against checked `19b2c7948`. The two isolated presence predicates took
about 1.43 ns each. Null and fresh-empty vectors allocated nothing.
Each throughput arm made one allocation. The independent timings are
a baseline for the frozen candidate's ordinary and nullable-vector
control.
[Matched guard-elision evidence](https://github.com/alexstanciu-1/simplecpp/blob/44e3184df0c8d50dcb3645712576f273d74dc6b9/specs/planning/runtime_optimizations/r2_nullable_append_guard_results.md)

## Alpha go/no-go

**Go for the Alpha candidate at `555d1f4a6c5a213015e428ca84e16c527238997e`.**
The dedicated qualifier is `10732fcd9fbb2b1d13fcfbdbb9e4f5e591cfb46d`.
The [functional record](#optimized-candidate-functional-result) identifies
the two frozen archives and the exact installed results. Production
defaults, production integration, and release publication remain on hold
for separate approval.

| Gate | Exact-candidate disposition |
| --- | --- |
| R01–R02 | Core and Wide ordinary installed launchers selected Runtime 2 and LLVM 2. Source and detached applications passed. Verified LLVM manifests and native link receipts showed zero application C++ or fallback. Both disposable switch rehearsals restored the Preview executable and manifest. |
| R03 | All 19 support rows passed. G03 reproduced the reviewed descriptor fingerprint in both modes with 5,740 shared and zero concrete fallback plans per mode. G04 passed 116 denial and control observations and G05 passed all six detached export observations. |
| R04 | All 992 default CTests passed. E01 and E06 passed with instrumentation. Active and sleep worker modes passed startup retry, ordered failure after join, allocation rollback and exactly-once cleanup. Retained edit and recovery passed. |
| R05 | Both profiles passed relocated developer workflows and reproduced the frozen archives byte for byte. Hosted Curl, MariaDB and FastCGI, the desktop witness and retained frontend isolation passed. |
| RT1 | Both installed inventories resolved all required native companions. Archive ownership and client links establish the retained library and OS boundaries. |

There are no failing cases in the qualified support matrix. G06
remains deferred and P02 experimental under the existing matrix.
The approved [selector compatibility change](#alpha-selector-compatibility-decision)
uses the Simple C++ catalog workflow for Alpha consumers.

### Final matched performance

The exact packaged Core benchmark used the qualified archive and
independently pinned R2-15 reference `0e5033cc9`. Both CPU 8/24 idle
checks passed. The pre-run and post-run receipts are byte-identical.
They verify the candidate, qualifier, support report and both installed
trees. The table shows arm medians and the paired percentage change.

| Workload | Cold build, ms (R2-15 → Alpha) | Warm build, ms | Executable, bytes | Execution, ms |
| --- | ---: | ---: | ---: | ---: |
| Integer vector | 457.09 → 543.79 (+19.82%) | 244.31 → 272.29 (+12.40%) | 17,000 → 25,264 (+48.61%) | 4.463 → 4.611 (+3.01%) |
| Heap-text vector | 547.06 → 1,345.46 (+146.41%) | 245.47 → 272.49 (+11.23%) | 27,296 → 116,072 (+325.23%) | 12.132 → 12.130 (+0.29%) |
| Long-text map | 587.34 → 1,398.85 (+135.82%) | 244.82 → 276.75 (+12.68%) | 31,672 → 120,928 (+281.81%) | 9.128 → 9.418 (+3.41%) |

The compact append optimization recovered the material vector
throughput regression. The final package measured 5.767 ns per
element for plain vectors (+2.90% against the historical plain arm)
and 5.627 ns for nullable vectors (+0.42% against the prior elided
arm and −6.25% against the checked arm). Both loops inline append.
Each arm made one allocation. The isolated presence checks measured
1.428 ns with an explicit flag and 1.430 ns with the reserved value.

All six workload allocation probes left zero live blocks. Integer and
heap-text vectors retained their respective counts of 1 and 450,002.
Long-text map allocations rose from 300,008 to 300,009. The focused
allocation trace on the prior Alpha pin located the extra 27-byte
heap-string request in setup. The selected profile retains embedded
canonical text. The earlier opt-in archive demonstrated a separate way
to reduce the cold-build and size cost. The remaining measured
regressions are recorded under the user's Alpha acceptance for
material costs that survive optimization.

The final matched summary SHA-256 is
`24c6b8befcd6fd2f8032a1c1e96a53436764dc820556ed8662aebe383fbbf890`.
The benchmark evidence manifest SHA-256 is
`e0d4589d1a01190448e68098f521f06f863d8c035d4514526eb5dd05f2ddcf97`.
The functional evidence manifest SHA-256 is
`495cef1cdae72d3354927874831bbd464a4533c6d0e0433058c5bb34cca45f48`.
[Sealed benchmark evidence](/tmp/scpp-r2-acdc-dev002.4YKPI0Jd/vector-inlinehint-prototype/qualification-final/evidence/packaged-performance)
· [Independent workload calculation](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/final-555d-text-performance.json)
· [Independent vector calculation](/tmp/scpp-r2-alpha-go-review.3xkR7dR2/final-555d-vector-performance.json)

## Qualified Alpha text-build integration

Alpha review now includes product `85008a53369faa414c11cdf265dc483fca2abcb9`,
qualified on dev002 with test revision `43156f3f7ff82c12b436149a98b9609b1d95e2a1`.
The joined tree matches the tested qualification tree outside planning files.
Ordinary Release builds in the installed Core and Wide SDKs use the
precompiled canonical text archive. Debug uses the sealed provider IR, which
is also retained in Release bundles for instrumented rebuilds.

The 24-job default suite passed all 992 tests. All 19 installed support
rows passed, including 10,116 matched G03 observations, 116 G04 checks,
145 paired Preview cases, E01 lifecycle checks and all five E06 sanitizer
companions. Both installed switch and rollback rehearsals and the separate
owned-text startup allocation-failure witness passed. Core was packaged on
dev002. The isolated WSL Wide package was verified and replayed on dev002.

The matched benchmark compared ordinary Release against qualified Alpha
`555d1f4a6` on CPU 8, with nine cold-build pairs and 33 execution pairs per
workload. The table shows arm medians and paired percentage changes.

| Workload | Cold build, ms (prior → joined product) | Paired cold change | Paired execution change |
| --- | ---: | ---: | ---: |
| Integer vector | 1,363.39 → 563.79 | −58.73% | −0.61% |
| Nullable integer vector | 1,366.84 → 573.89 | −58.00% | −0.05% |
| Heap-text vector | 1,361.63 → 570.16 | −58.11% | +0.22% |
| Long-text map | 1,432.24 → 642.27 | −54.98% | +0.28% |

Every paired allocation count matched and every probe ended with zero
outstanding blocks. The earlier unassigned warm-build overhead remains
open. The user approved joining this qualified product to the Alpha review
branch.

[dev002 verification, package digests and raw benchmark pairs](runtime_2_text_build_dev002.json)
