# Runtime 2 boxed table materialization

Doc Status: planning

The opt-in `private-boxed-materialized-proof-v1` profile tests whether ordinary boxed tables can keep packed history on the table owner. The box and table payloads remain 24 bytes each, with 8-byte alignment. The shared control retains its existing descriptor pointer at offset 16. The materialized descriptor has the same finish callback as the packed descriptor and carries one canonical membership key in the existing membership slot. Readers can identify that key across application and archive units.

A dense append leaves an ordinary table packed. A sparse or text-key append marks the committed owner. A successful ordinary integer removal marks the committed owner, including removal of its final row. An absent key leaves the owner and shape intact. A mixed write that detaches copies the marker, and a failed detach leaves the pre-existing owner and rows intact. Dynamic aliases see the same marker and changes in place. Clearing resets the owner to packed, including through dynamic aliases. Rebinding gives the local its new owner and leaves other aliases on the previous owner. The private boxed inspector presents the ordinary materialized table to the existing writer as object-shaped and retains the explicit list and object behavior.

The native `keyed-history-alias` oracle produces `[90]|{"0":90}` for mixed and `{"0":90}|{"0":90}` for dynamic. Native clear produces `[]`. The installed proof matches those cases and adds absent removal, in-place clear as seen by both aliases, rebinding, and a provider-produced owner received across the archive boundary. The ABI-level regression also observes a retained nested owner moved during row removal and released once.

## Generation verification

The three-unit ABI proof linked the current emitted implementation, a descriptor-aware reader, and the unchanged prior-v4 mutators. The older mixed detach lost the marker and the older in-place clear retained a stale marker. The package boundary therefore treats these semantics as a distinct canonical value ABI. Existing strict package compatibility applies to all ordinary packages selected by this profile, including scalar-only and companion archives. They must be republished for a new installation. The existing v4 profile and default profile remain separately selectable.

| Publication | Exact generation |
| --- | --- |
| Proof boxed JSON | `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` |
| Proof private removal and owner provider | `b3f97152ebc998a5dd3dd9b73bf51599d2921c0d7771f6a654be2fec09216f1f` |
| Prior v4 mixed/dynamic mutation provider | `72b655beb7c197c1589db224d4f4d41be1f5126cbab719032d065495eb9bbb54` |
| Scalar JSON under the default staged profile | `e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c` |

The proof canonical value ABI is `runtime_2-8f94d91841846e0ced8f5b9d975a754535918ea89d2042def370cc23d1144b36`. The prior v4 ABI remains `runtime_2-3a20754b44193f41ad577e50fe01c571d2b66ff839bf6e76030852d372bb310f`. The default scalar value ABI remains `runtime_2-fe9a29abd77abbef21cc7bf1ecfe4a5dc2a3eb309ec29660aa93aa950a68a83e`.

## WSL proof

Local working evidence is retained in `/tmp/scpp-r2-boxed-owner-proof.1Y7H86NV`. The relocated launcher ran debug and release applications linked against the relocated JSON and private proof archives. `qualify.py` checks both archive inputs and excludes source fallback in the link manifest. `boundaries.py` checks both incompatible archive directions, repeated compatible runs on warm caches, default scalar JSON, and the public removal denial.

The focused emitted-IR replay (`audit.py`, output in `audit.log`) ran with ASan, LSan, and UBSan. All seven allocation denials finished with zero live blocks. Injections 4 and 5 denied the new mixed owner and row buffer and preserved both previous tables through the application finally. The three-unit ABI probe recorded 25 acquisitions, 25 releases, and zero live blocks, including the managed row and clear/rebind controls.

The initial private hook exercised ordinary nonnegative integer keys.

## Ordinary source removal under the opt-in profile

The follow-up publishes `remove(key)` from the generated member bindings for PHP, C++, and JS source when the installation selects `private-boxed-materialized-proof-v1`. Its exact int64 and readonly string inputs reuse the existing packed range and text normalization. The emitter mutates the selected writable slot and preserves entry order. The mixed receiver detaches only on a hit. It acquires both replacement blocks before retaining rows or changing the slot. Dynamic aliases observe removal in place. A null receiver or an absent key returns false. Ordinary keyed and packed tables and explicit JSON objects share the row removal operation. Explicit JSON arrays still reject text arguments. An integer miss returns false and an integer hit reports the gated reindexing requirement.

The separate `runtime_2/qualification/boxed_json/removal_check.py` witness stages both profiles. It compares one unchanged four-unit PHP, C++, and JS source fixture against the native reference and the installed Debug and Release applications. It also checks separately an expression receiver, the opt-in source admission without a JSON module grant, invalid inputs, the detached ordinary mutator and archive rejection under prior v4. The relocated LLVM 2 application uses a detached JSON archive and never links reference application objects.

ASan, LSan, and UBSan covered all 40 counted allocation denials. Requests 13 and 14 preserve the prior heap-backed key and value in both mixed handles through the caller's finally. A missing text key on a shared mixed owner adds zero allocations. The earlier opt-in profile still publishes its exact JSON archive pin `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc`. The materialized profile still publishes `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` and uses the same canonical value ABI as the initial proof. The detached ordinary mutator pin is `bd2fafdecc5c00bde556205c683357bb14160931f5def01cae4dcdcff17086d0`. The archive consumer binds a caller-owned string local through the existing readonly-reference rule.

Explicit JSON array reindexing, boxed storage in presently unsupported instance or global slots, and promotion to the Alpha profile remain open.
