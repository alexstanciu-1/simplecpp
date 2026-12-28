# Runtime 2 synchronous unique results

Doc Status: planning

## Evidence

On `b78621350`, this two-source application isolates the H03 Ticket result from both suspension and a standalone unique function signature.

`producer.phs`

```php
struct Ticket {
    public int $n = 8;
    public function __destruct() { echo "D", $this->n; }
}
function attempt(bool $fail):result<unique<Ticket>> {
    if ($fail) { return new Exception("no"); }
    $value unique<Ticket> = new Ticket();
    $value->n = 4;
    return move($value);
}
```

`main.phs`

```php
$r = attempt(false);
if (take($a) = $r) echo $a->n;
```

The staged Runtime 2 build reports `Unavailable runtime specialization: result<unique<Ticket>>` at the producer signature. Removing suspension from both frozen H03 functions `issue` and `attempt` reaches the same denial. The two-source local-only control prints `4D4` and emits the existing direct payload disposal. The ordinary unique return and consuming parameter controls reach `storage:unique`.

The C++ reference backend compiled and ran the Ticket reducer with exit 0 and stdout `4D4`. Its synchronous unique-only excerpt from [generalized_results.phs](../../../compiler/tests/compiler_capabilities/generalized_results.phs) produced `FDFDFDDU9XD` with exit 0. The excerpt exercises named forwarding, proven failed `take`, empty success, a saved return through `finally`, and discarded ownership during unwind.

## Synchronous qualification

The Runtime 2 candidate publishes the `authored-unique-results` capability for
PHS `result<unique<Struct>>` and `result_or_bool<unique<Struct>>`.
A result can be a local value or the return of a source-defined, synchronous,
non-generic free function within the same build. The candidate uses the
general coallocated owner in carrier payloads and in every connected move
slot. The existing private exact proof still selects direct payload storage
for closed local groups.

The two-source reducer on `93ec2cdde` reports both specializations unavailable
before the capability is published. With the candidate enabled, the application
links from LLVM with zero C++ objects. The native preview and LLVM agree on exit
0, empty stderr and these output traces.

| Reduced control | Stdout |
| --- | --- |
| Local exact owner and ordinary general owner return | `4D4` |
| False and true sentinels, construction, destination replacement and finally cancellation | `F7F7FD79FD9X9D9` |
| Checked errors on the same ownership edges | `FB7FT7FD79FD9X9D9` |
| Named forwarding, canceled named return and successful empty take | `ND9XN9D9` |

The producer and consumer agree on the `{ i64, ptr, ptr }` checked layout and
the `{ i64, ptr, i64 }` sentinel layout. Each has 24-byte size and 8-byte
alignment on the staged x86-64 target. Both use the existing `i64` tagged
delivery with the caller's output pointer. The owner pointer leads to the
ordinary completion descriptor. The local exact control calls direct payload
disposal.

The staged [result checks](../../../runtime_2/result_checks.py) cover both
sentinel truth values, successful and failed take, access to the original error after a failed take, canceled return, and checked extraction before the next echo
operand. The extraction failure skips the remaining operand and the source
Exception handler, runs finally, and exits 1 with stdout `Z` and stderr
`carrier_no_value`. Rebuilding after a consumed-result diagnostic restores the
same executable and produces the same diagnostic as a fresh build of the
invalid source.

The counted constructor control uses six allocations across the consumer and
producer. It reaches zero live blocks on normal completion and on each
injected failure. Injection 6 runs the completed candidate child's destructor,
preserves old destination 9 through finally, then destroys the old owner and
its children. The trace is `c3F9D9c10c9` with `allocation_failed`. The
candidate owner destructor is armed at successful constructor completion.

## Source-only convention

Reuse the aggregate result's existing three slots and tagged indirect call, with an `i64` call status and caller-owned output. The x86-64 layout is 24 bytes at alignment 8. The fields are an outer success word, a general unique owner slot, and an independent exact-root Exception owner slot. The outer word distinguishes successful empty ownership from ordinary failure.

| Outcome | Outer success | Success owner | Error owner |
| --- | --- | --- | --- |
| Present success | 1 | Live | Empty |
| Empty success | 1 | Empty | Empty |
| Ordinary failure | 0 | Empty | Live |
| Propagated failure | Output stays inactive | Empty | Empty |

The current [private exact proof](../../../compiler/05_backend/lowering/exact_ownership.php) certifies connected local slots within one function. It stops at result projections and cross-unit transport. A result that crosses this boundary uses the existing coallocated owner control and its lifetime callback, with one strong ownership obligation throughout the connected result, destination, and move slots. Local-only direct payload groups share a compiler-owned proof and a matching disposal identity at each endpoint.

Qualification should trace the following edges under [move-only result rules](../../carrier_slice.md#authored-result-payloads-and-transfer) and [ownership rules](../../ownership_slice.md#exact-unique-storage).

- Acquire and initialize fresh backing before publication. A failed allocation or initializer rolls back only completed fields and frees the backing. After completion, the last owner runs the authored destructor and frees the backing once.
- Pass each returned or forwarded active alternative into fresh staging. Clear the consumed slot. On success, `take` transfers ownership without a retain. Taking successful empty clears and retires an existing destination and reports success. A failed take preserves the destination and leaves the original error available for inspection.
- Keep a saved return owned across every finalizer. A finalizer failure discards the saved success owner or exact-root error. Callee failure keeps caller staging inactive and leaves any existing destination unchanged.
- Clear each retiring slot before final destruction. Check empty access before later argument effects. Probe constructor failure, replacement with an ordinary failure, replacement with empty success, repeated moves, discarded results, and exactly-once cleanup across units.

The first slice can stay within authored synchronous source units in a single build. The current [ordinary library ABI catalog](../../../compiler/types/library.php) has no row for this result or its nominal payload. A source-detached package would need separate publication and verification of the payload identity, storage and disposal convention. Ordinary owning parameters, standalone unique returns, fields, generic dispatch, and broader object APIs have independent admission.

H03 still requires actual suspension. The task frame must preserve the same active alternative and its owner across a suspending finalizer and transfer it only after normal completion through either `await` or `async_wait`. Frame destruction must retire an undelivered result exactly once. The frozen `attempt` also depends on the standalone `issue():unique<Ticket>` task path, which requires separate qualification. The synchronous result proof establishes layout and ownership rules for later use.
