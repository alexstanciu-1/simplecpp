# Sparse storage experiment

Doc Status: experimental

Only the isolated runtime publisher may admit this storage. The existing SDK, public buffer semantics and ordered maps are unchanged. The owner is exclusive during mutation. It stores data and controls pointers, a live count and a physical limit. Layout evidence is borrowed from the call. A control below 128 is the only evidence of a live slot. Empty (128), deleted (254), sentinel (255) and clones own no additional values. Only storage operations write controls. The 16-byte group is a snapshot, never a proof for a later access. Every later slot access checks the current original control.

Construct into vacant storage, acquire before publication, and preserve the original control if acquisition fails. Stage replacements before releasing old resources. Erase withdraws occupancy before retiring the entry. Clear retains storage and resets tombstones. Reset detaches and releases all storage. A failed owner copy discards completed internal copies in reverse physical order. Authored retirement applies only to published logical values. Real ownership releases remain mandatory. No pointer into storage escapes into source code.

Growth plans destinations without consuming source values. Validate complete unique coverage before the nonthrowing move phase. Retire moved-from shells through descriptor discard. Hash policy, probe sequence and growth thresholds belong to the algorithm. Counts and byte offsets are validated before narrowing or forming addresses.

## Visible observations in the private study

The publisher can opt into checked direct reads with `SPARSE_VISIBLE=1`. The LP64 header offsets are 0 for data, 8 for controls, 16 for live and 20 for limit. Allocation validates the product of limit and stride. Check the original index against limit as unsigned before reading the current control. Require a live control before forming the entry address. The private pair layout places its first field at offset zero. Equality and hashing use the prepared provider for that field.

Trusted HashKey providers must be synchronous, nonthrowing, read-only and nonescaping. They must not reenter and mutate storage. A checked initialized read from a directly projected buffer on the receiver can be borrowed until immediate key equality with an already bound by-value parameter. This relies on trusted provider obligations. It grants no borrowing permission to arbitrary user callbacks or general value reads.

## Composed sparse storage

The private library interface publishes plain product members in declaration order, including repeated binders. A field projection identifies a member at preparation time and consumes its physical offset from the matching record descriptor. A fresh insertion supplies every member once in declaration order. No pointers or mutable controls are exposed to source code.

Storage owns the live entries, controls and allocation. Compiler-produced owner bindings select the descriptor outside each header. Copy stages the complete new owner, including tombstones, before assignment. Failed copies discard unpublished fields. Move detaches the source. Clear retains capacity, reset releases it and owner exit resets exactly once. Projected reads return owned copies. A traversal cursor is a position, never a lifetime proof. Recheck liveness for every subsequent read.

A relocation plan assigns one source per occupied destination using source index plus one, with zero for vacancy. Storage preserves the original 7-bit tag. Validate complete unique coverage before consuming any source. Allocation or validation failure leaves the old owner intact. Sparse traversal is physical and unordered. This study does not change installed collection permissions.

## Independent consumption and observation

Private sparse interfaces must describe declaration-order fields with validated bindings. The compiler constructs, copies, moves and drops the owner through ordinary record lifetime paths. A consumer must not depend on the benchmark owner template or generated C++ glue for LLVM. The provider supplies the physical lifetime operations. No externally accessible raw slots or controls are added.

Read-only observations may borrow only during a proved stable visit. Escaping values, calls with unknown effects and observable acquisition or release retain owned delivery. Replacing a live member must preserve aliasing, checked access and acquisition failure behavior. Provider selection may affect profitability only.
