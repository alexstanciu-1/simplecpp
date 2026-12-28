# Direct task result delivery

Doc Status: planning

This proof builds on [the direct managed task frame](runtime_2_direct_managed_task_frame.md)
at `e878b2aa877a65c35b657aa529352469ac02b0c8`. It admits the canonical
`result<int>` to the private cooperative frame profile, using the existing
ordinary compact result storage and ownership operations.

The caller contributes a fresh inactive result slot. The frame carries that
address while the producer holds its active alternative across the timer in
`finally`. Normal completion moves the two-word result to caller staging.
Its second word still distinguishes success from a retained ordinary error.
The scheduler gets successful task completion for either normal alternative.
A producer throw instead transfers its owned escaping error through the task
failure word and leaves caller staging inactive. Ordinary call lowering
commits caller destination state only after that task completion check.

The [two-unit witness](../../runtime_2/qualification/authored_scheduler/word_result)
compares blocking `async_wait` and a parent that consumes the same producer
with `await`. Native preview and direct LLVM 2 agree on all six outcomes.

| Outcome | Blocking and awaiting trace |
| --- | --- |
| Returned failed result | `FRV[returned]\|41` |
| Escaping exception | `FRC[escaping]\|41` |
| Successful result | `FRV7T\|7` |

All six native modes finish with status zero and empty stderr.
The LLVM 2 qualification checks no task failure reads for a returned failed
result, one for a blocking escaping error, and two for an escaping error
transferred through the child and parent. A failed take preserves the caller's
prior integer 41. The two successful modes publish 7 only on a successful
take.

At `-O1` and `-O2`, all 21 heap acquisition denials per optimization leave
balanced heap and frame counts. A synthetic permanent host wait failure before
delivery retires the normal failed alternative or pending escaping exception in
root and child/parent cases, with zero terminal reads. The existing private
retirement harness terminates after this check. Installed activation and general
host failure propagation remain outside this proof. No public catalog default
was changed.
