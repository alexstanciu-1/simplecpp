# Sparse storage experiment

Doc Status: experimental

Only the isolated runtime publisher may admit this storage. The existing SDK, public buffer semantics and ordered maps are unchanged. The owner is exclusive during mutation. It stores data and controls pointers, a live count and a physical limit. Layout evidence is borrowed from the call. A control below 128 is the only evidence of a live slot. Empty (128), deleted (254), sentinel (255) and clones own no additional values. Only storage operations write controls. The 16-byte group is a snapshot, never a proof for a later access. Every later slot access checks the current original control.

Construct into vacant storage, acquire before publication, and preserve the original control if acquisition fails. Stage replacements before releasing old resources. Erase withdraws occupancy before retiring the entry. Clear retains storage and resets tombstones. Reset detaches and releases all storage. A failed owner copy discards completed internal copies in reverse physical order. Authored retirement applies only to published logical values. Real ownership releases remain mandatory. No pointer into storage escapes into source code.

Growth plans destinations without consuming source values. Validate complete unique coverage before the nonthrowing move phase. Retire moved-from shells through descriptor discard. Hash policy, probe sequence and growth thresholds belong to the algorithm. Counts and byte offsets are validated before narrowing or forming addresses.
