# Runtime 2 recursive JSON authored-child cleanup

Doc Status: planning

The installed typed JSON reader constructs recursive shared records in the same immediate reader path as acyclic records with authored inline cleanup. The reader stages a completed child while it reads the enclosing object. If a later read fails, cleanup retires completed children and leaves the caller's prior destination intact. A successful construction transfers the child’s lifetime into the selected member. Recursive schema admission requires verified reader steps, including when a schema reaches an authored destructor.

The [qualification witness](../../runtime_2/qualification/json_reader/recursive_decode/authored_cleanup.phs) uses a nullable recursive owner, heap-backed inline child labels, and an authored destructor that prints an empty label as `drop:|`. It tests successful decode, a later malformed parent field after the nested owner exists, and the same failure through a started pull reader. The installed traces retire each completed label once in reverse order. The latter two paths preserve the prior owner.

Stock native preview prints one additional `drop:|` after the nested owner factory succeeds. Its decoder invokes the factory on the completed private input’s fields while leaving that input’s authored cleanup guard active. The same difference occurs with an acyclic schema whose nested owner has the identical inline child. A private generated-code comparison that clears the input guard only after factory success matched all installed traces. The [focused qualifier](../../runtime_2/qualification/json_reader/recursive_cleanup_check.py) can compare the original stock trace with `--native`.

Ordinary source constructor arguments have their own lifetimes. Native preview and installed Runtime 2 both report the cleanup of a moved-from authored source temporary, and both retire a live staged argument if a later argument throws. Recursive JSON follows the existing installed decoder’s private input transfer rule. The preview difference is recorded for Alpha review.
