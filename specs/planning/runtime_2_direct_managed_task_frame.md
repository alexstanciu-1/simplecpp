# Direct LLVM 2 managed task frame

Doc Status: planning

The base is coordinator `28320960cfcdfa6154d80c35d6f30a5697ea0cf2` with the
cooperative word and authored scheduler proofs composed as `9c31acce7`. The
same [authored scheduler](runtime_2_authored_word_scheduler.md) drives the
generated producer frames.

The common lowering publishes each producer's frame places, resume states and
ordered lexical retirement ranges. The [task plan](../../compiler/05_backend/lowering/task_frame.php)
follows the cursor model of a typed layout, a resume index and a separate
cleanup activity index. A frame stores its producer's two entry addresses,
the scheduler's private terminal fields, captured parameters and the
lowered places. The physical adapter passes an opaque frame token and loads
the producer's resume or destroy entry from the common prefix. LLVM 2 emits
allocation, initialization, direct resume dispatch, and typed lexical cleanup.
A source value or owner can outlive a resume invocation in a named frame
place. The profile admits standalone await delivery, leaving arbitrary
expression live-range splitting outside this evidence.

For the qualifying unique owner, the caller provides fresh result storage.
The producer constructs and owns the candidate in the frame and selects it
before its `finally` block. The ordinary pending return slot holds it through
the timer. A normal finalizer commits that slot to the caller's fresh storage.
A replacing exception retires the candidate before the caller observes the
exception, and the original destination remains valid. The managed child and
its awaiting parent each use a direct producer frame. A separate path keeps
a pending original root exception and an independently live unique local
across the timer. A normal finalizer retransfers the original exception, and a
throwing finalizer retires it before transferring the replacement.

The six source outcomes matched the native preview at status zero and empty
diagnostics. The counted LLVM 2 qualification ran all six modes at `-O1` and
`-O2`. It denied 33 allocation requests per optimization, including frame
allocation, staged owner allocation, and construction of the original and
replacement exceptions. All successful and failed acquisitions ended with
balanced heap and frame counts. Every application LLVM unit passed LLVM
verification and no artifact used coroutine intrinsics or attributes. The
test executables link libc only. The ordinary installed launcher continues to
deny the experimental scheduler grant.

## Permanent host wait failure

The authored scheduler returns the pending leaf token after injected EINVAL.
In this experiment the adapter restores the previous TLS activation and
walks the private parent links from the pending leaf to the waiting root.
Each producer's destroy entry uses the activity index from its last
suspension. The standalone timer printed `N2FD2`, and the child/parent chain
printed `N1N2FD2D1`. Every acquired frame and heap allocation was retired,
including the leaf's saved exception, and there were zero result reads.
The test harness terminates after this observed physical retirement. General
exception delivery from host wait failure, the still-running caller's own
unwind, and a nested synchronous failure that crosses an outer activation
remain qualification gates.

See the [scheduler qualifier](../../runtime_2/qualification/authored_scheduler/check.py)
for the source fixtures, actual toolchain checks and fault oracles. It uses
LLVM 18 verification. The managed and retirement cases do not require a
native scheduler or a Clang-synthesized coroutine frame.
