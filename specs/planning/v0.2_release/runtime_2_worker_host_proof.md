# Runtime 2 worker host primitive proof

Doc Status: planning

This private bridge is based on coordinator `16daeaea8`. It qualifies the Linux x86-64 pthread ABI used by the prior R04 C archive. Scheduling, batch admission, error order, lease ownership, active wait and thread shutdown remain authored responsibilities. The bridge has no application source grant or installed provider.

## Boundary

| Call | LLVM signature and contract |
| --- | --- |
| `r2.worker.start` | `i32 (ptr thread_out, ptr callback, ptr context)`. The callback has the C prototype `ptr(ptr)`. Pass default attributes. Publish the thread word only after status zero. The caller keeps context address and lifetime valid through join. |
| `r2.worker.join` | `i32 (i64 thread)`. Use a null native return-value destination. The authored owner retires the handle after a successful join. |
| `r2.worker.mutex.init`, `destroy`, `lock`, `unlock` | Each returns raw `i32` and takes `ptr mutex`. Initialization uses default attributes. The caller activates storage only after success, keeps it at a stable address, and destroys it after quiescence. |
| `r2.worker.condition.init`, `destroy` | Each returns raw `i32` and takes `ptr condition`. Activation and object lifetime follow the same rule as the mutex. |
| `r2.worker.park` | `i32 (ptr condition, ptr locked_mutex)`. The caller holds the associated mutex and rechecks its authored predicate in a loop after a successful wait. |
| `r2.worker.wake_one`, `wake_all` | Each returns raw `i32` and takes `ptr condition`. Wake is separate from changing the predicate. |
| `r2.worker.online_count` | `i64 ()`. Return raw `sysconf(_SC_NPROCESSORS_ONLN)` including `-1`. Its fallback and participant limit belong to the authored caller. |

The storage recipes are an `i64` thread word, `[5 x i64]` mutex, and `[6 x i64]` condition object. C headers and generated LLVM agree on 8/8, 40/8 and 48/8 bytes/alignment. LLVM uses aligned 64-bit arrays so embedding synchronization storage in a larger record preserves alignment. Live native mutex and condition objects require stable addresses and must never be copied. Thread output is staged on the bridge stack because the native output is unspecified on failure. The bridge passes POSIX return codes through unchanged. An authored callback can write an owned tagged outcome into its own live context and returns through the ordinary C ABI.

The qualified clock service already owns `CLOCK_MONOTONIC`, `struct timespec`, `clock_gettime`, `clock_nanosleep` and its interruption policy. The ABI probe reconfirms the headers and layout. The worker bridge does not add another clock implementation.

## Focused WSL evidence

On glibc 2.39 and Clang 18.1.3, the hidden Linux bridge object imports only 11 pthread functions and `sysconf`. The real probe executable depends only on `libc.so.6`. The linked ABI requests GLIBC_2.34 for create and join, GLIBC_2.3.2 for condition operations, and GLIBC_2.2.5 for mutex operations and `sysconf`, matching the prior C archive's symbol floor. No claim is made for other libc layouts or symbol versions.

Nine bounded batches start and join three threads each, using two conditions and one mutex. The probe tests callback context identity, distinct thread execution, wait and both wake forms, a wake with the predicate false, deterministic teardown, and retry after injected start, join, mutex-init, condition-init and wait statuses. Deliberate writes to the native thread output on injected start failure cannot affect the caller's prior handle. Ordinary runs and AddressSanitizer also inject the `sysconf` failure. ThreadSanitizer keeps the `sysconf` binding direct since its own startup uses it. No C scheduling algorithm belongs to the bridge. The C program is a standalone ABI witness.

Run from the checkout root:

```sh
python3 -B runtime_2/qualification/worker_host/check.py
ASAN_OPTIONS=detect_leaks=1 python3 -B runtime_2/qualification/worker_host/check.py --sanitize address
TSAN_OPTIONS=halt_on_error=1 python3 -B runtime_2/qualification/worker_host/check.py --sanitize thread
```

The remaining qualification is the authored worker and callback path, including its real task-context lifecycle, rollback after partial worker acquisition and installed library closure.

## Bounded authored worker integration

The staged qualifier in `runtime_2/qualification/workers_threaded` compiles the authored loop, the earlier `PoolSlots` and an independent two-frame consumer through LLVM 2. A separate qualification link checks the compiled signatures and frame field geometry, binds its private host stubs to the POSIX bridge, and supplies the C-ABI trampoline over a borrowed authored frame. The trampoline has an explicit fatal boundary if the control loop unexpectedly returns a failure. The scheduler policy and control state are in Simple C++. The probe delivers a word and exercises lifecycle without choosing the real job-result storage or status policy.

An active worker waits on the command word with an acquire load and architecture pause. The sleep worker tests the same predicate while holding its mutex and parks through its associated condition. The caller publishes commands and the worker publishes completion with a release store. Allocation of both lease and pool bookkeeping precedes any thread start. A successful individual start adds an idle slot. The selection becomes a lease only after every requested start succeeds. Shutdown waits for running jobs, signals stop, joins each retained thread, disposes initialized host objects, and clears the slot records.

Eight ordinary modes and the same AddressSanitizer and ThreadSanitizer modes cover four dispatch rounds across two workers, reuse of the first worker, second-start failure followed by retry or shutdown, and shutdown with uncollected work. Sleep demonstrably parks and active mode records zero condition waits. Two additional allocation injections fail before the first start. The exact authored loop's C control closure has only libc. The link-time qualification bindings are private to the harness. Staged runtime publication and concurrent caller admission remain separate.

```sh
python3 -B runtime_2/qualification/workers_threaded/check.py /absolute/stage
python3 -B runtime_2/qualification/workers_threaded/check.py /absolute/stage --sanitize address
TSAN_OPTIONS=halt_on_error=1 python3 -B runtime_2/qualification/workers_threaded/check.py /absolute/stage --sanitize thread
```

## Stable storage under growth

The scalable source keeps each `WorkerFrame` inline in a separately allocated `WorkerNode`. The mutable vector contains strong handles and may grow while earlier workers are idle. A worker callback has only a borrow of the frame. The coordinator retains the node through join and drops its reference after native synchronization objects have been destroyed.

Preparation reserves both the descriptor and owner backing and acquires all new nodes before host start. After an interrupted start, earlier successful workers remain idle in their stable nodes and the unpublished selection is discarded. The five-worker witness grows from two previously started workers, verifies distinct live context addresses and reuses the first original thread. Thirteen allocation faults cover initial preparation and growth. Initial faults start no thread and the growth faults retire both earlier workers without starting any new thread.

## Private archive publication

The staged `publish_worker_probe.php` publishes `runtime-worker-probe` to an explicit archive directory. Only the publisher's fixed installation-owned source manifest can request the private binding. The library build checks the closed source inventory, then verifies the compiled layout and signatures of the worker and host-stub units before emitting the private host definitions. The bound host unit becomes part of the ordinary archive before its interface and object digests are computed. The launcher catalogue contains no automatic dependency on this package. The standalone injected-failure probe still uses linker wrapping to observe its separately emitted worker.

The archive exposes only the scalar `runtime_workers\\worker_word_probe(int,bool):int` witness. The normal launcher runs this export after relocation and source removal. The witness runs 5 sleep workers, 7 active workers and 1 sleep worker, with the original thread reused across growth. The linked application uses libc only and its compiler manifest has one pinned archive dependency. No private host entry can be resolved through the installed source interface. Compiling a same-name source package through the ordinary launcher retains the inert host stubs. Removing the genuine archive fails the build and retains the previous binary; restoration recovers.

```sh
php8.5 /absolute/stage/publish_worker_probe.php /absolute/worker-probe-archive
python3 -B runtime_2/qualification/workers_threaded/check_installed.py /absolute/stage
```

## Installed two-job segment batch

The separate staged `publish_worker_probe.php --activate` path installs and
pins the worker archive. The loader enables the private batch service only
after checking the installed archive's capability, collection generation and
ordinary word-probe signature. The dispatch entry and job trampoline stay
outside the source-visible archive exports.

The first slice admits two fixed canonical integer-vector jobs from `mt_join`
or `parallel (workers: 2)`. Existing single-job and explicit one-worker
routes are retained. The renderer evaluates and admits the grants before
submission. A compiler-generated stack activation holds the complete table
and typed argument contexts. Each thunk writes the existing `{ i64, i64 }`
value and tagged state pair to its own context. The authored pool reserves a
background lane, publishes a table borrow through release, runs the caller
job, acquires completion and joins before returning. The renderer then applies
the existing submission-order failure selection, losing-state release and
checked destination publication. Producer and consumer units link the
selected archive and libc.

Run `python3 runtime_2/qualification/workers_threaded/check_batch.py "$stage"`
after creating and publishing the standalone compiler catalog. Its isolated
copy runs both wait modes and entry points, joined sibling writes, prior
destination preservation, rejected bounds and overlap, wait-mode denial,
archive removal and warm recovery. Pool reuse between separate batches,
runtime-sized `each` entries and wider worker admission remain separate.

The follow-up uses the prepared positive worker limit for a two-job block.
The limit expression evaluates once before the entries. A dynamic cap of one
runs the thunks directly on the caller, with no scheduler reservation or wait
configuration lookup. Caps of two or more use the same staged contexts and
the authored archive. The focused check covers caps 1, 2, 8, 0 and -1, with
source evaluation counts and the unchanged destination on a rejected cap.
Runtime-sized entry expansion is a separate lowering path.

## Installed runtime-sized canonical vector batches

The installed profile consumes the common `lowered_batch_create`,
`lowered_batch_entry`, `lowered_parallel_join` and `lowered_batch_finish`
operations. Each written entry and actual capture gets a checked, private
snapshot allocation. Each job allocation remains at one address and holds
its thunk, zero-initialized two-word result, vector owner addresses,
coordinates, and captured words. The scope cleanup releases the lists and
the optional contiguous task table on all exits.

Admission resolves owner addresses against live storage only after every
snapshot. It walks grants in submission order, rejects bounds before
endpoints, and compares each nonempty grant against the already resolved
prefix. Once admitted, the authored `chunk_count` and `partition` functions
determine balanced contiguous ranges. LLVM serializes the ranges into the
existing dispatch-table shape and uses the installed pool. The count used
to allocate that table comes from the same plan. A zero-job, one-job,
single-chunk, or one-participant batch bypasses worker reservation and wait
mode selection. On completed batches the error pass clears every tag,
preserves the first in submission order, and drops later owners before the
result vector can allocate or publish.

Run `python3 runtime_2/qualification/workers_threaded/check_each.py "$stage"`
with a fresh staged compiler catalog. Qualification covers a runtime bound,
runtime per-entry cap, a fixed sibling, serial and both threaded waits,
zero jobs, late ownership replacement and ordered snapshots. It also checks
late conflict, bounds, snapshot throw, and joined failure with the prior
destination preserved. Eleven existing native scenario traces plus an
all-zero fixture matched unchanged. The same eleven scenarios matched with
a four-participant cap and real installed workers. The host trace observed
two starts and matching joins when the three authored chunks dispatched,
and no starts on cap-one/one-job or admission rejection cases.

The slice retains the existing canonical integer-vector and explicit
offset/length preparation contract. Two-argument `segment_range` grants,
other element families, and process-wide pool lifetime are independent.

The allocation follow-up gives each nonempty written entry one typed slab.
The first actual snapshot uses the already validated entry count and checks
the physical stride product before allocation. Appending later snapshots
uses slots in the same slab, so existing descriptor pointers remain stable
without per-iteration acquisition. The entry owns the slab even if only
partially initialized. No job state can be live before the whole batch is
admitted, and the post-join result pass still consumes every tagged state
before any result allocation. The oversized bound control
`9223372036854775807` reports `allocation_failed` after the first capture,
preserves the prior destination, and never reaches wait mode selection.

## Installed after-join error and allocation proof

The joined compiler at `1d05c572d` builds an ordinary three-job fixed
`parallel (workers: 3)` across two source units. Each failing worker
mutates a disjoint segment and then fails an index check. The ordinary
fixture reaches the noncatchable owned built-in diagnostic with the
updated input and prior result `2:3:4|1:99`. Replacing the index check
with an authored worker throw is rejected by MT safety.

The private qualifier copies and verifies the emitted application IR
and the selected provider archive's member inventory. It adds
observations to the application thunks, the existing LLVM bridge's
command release store and the caller's existing delivery/grow edges.
The counted test observes background completion publication in order
2 then 1, then releases the submitting job to finish last. The
ordinary compiler selection takes the original tagged owner from job
0. Losing owners 1 and 2 are each freed before selection. The selected
owner is freed once after reporting `Segment index`.

The successful jobs commit `-9:-19:-29`. Normal delivery publishes
three results. The observer separately fails the existing 24-byte
result-vector allocation after all three completion observations,
preserving the prior one-element destination `[99]` and all three
committed writes. The ordinary package contains no observer, and
the launched binary's only dynamic library is libc.

Run `python3 runtime_2/qualification/workers_threaded/check_join_delivery.py "$stage"`
after creating and publishing the standalone compiler catalog.
The ordinary and private copied-IR cases pass both wait modes.
`--sanitize` reruns the private cases with ASan and UBSan.
Set `ASAN_OPTIONS=halt_on_error=1:detect_leaks=1` outside ptrace to
also qualify leak detection.

## Canonical vector grants with a range value

The installed worker selection now exposes the existing `segment_range`
value and `balanced_range(length, parts, part)`. The emitter reuses the
ordinary two-word `ir_segment_range` and the authored partition helper in
the pinned worker archive. It checks the source domains before calling
the helper. The resulting offset and length use the same staged grant
path as separately written coordinates, with the live backing resolved
only at admission. Range values contain no backing storage or owner.

Run `python3 runtime_2/qualification/workers_threaded/check_range.py "$stage"`
with a standalone compiler catalog. Qualification covers a range returned
from another source unit, a copied range used by a named job, and repeated
range expressions in authored jobs. Each named operand is evaluated once
in written order. Under both installed wait policies the successful
case matches native preview with two starts and matching joins. Late
invalid coordinates or valid coordinates beyond the live vector leave
both the input and the prior result intact, with no worker start.
An all-zero entry, backing growth from a later grant expression, readonly
range fields, trailing empty partitions and the signed maximum bounds
also pass. The scope remains canonical integer-vector grants.
