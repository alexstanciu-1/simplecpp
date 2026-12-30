# RT3.4 — Readonly collection arguments, hash joins and typed queries

Doc Status: planning

Baseline `55e12911b`. [Inventory](rt3_4_collection_audit.md) and
[library contract](../../authored_libraries.md). The contract landed first
in `3a1231d27`. Implementation through `0da873ec4`.

## Stages and checkpoints

1. Borrow published collection applications with direct scalar arguments
   through the existing library signatures and pinned standard provider.
   Resolve overload identity and supplied arity before provider substitution.
   Checkpoint 1 passed source and installed calls with both publishers and
   both consumers, including a hash and vector in one signature. The original
   55 source shapes remained distinguishable. No new builtin permissions.
2. Both ordered hash joins use one private authored loop with a HashKey
   constraint. Checkpoint 2 passed fields and queries across all four pairings
   and 53 altered-package checks per publisher before removing the native
   hash join from new builds. The existing vector join remains separate.
3. Eight typed query loops share key encoding and the existing URL encoder.
   Three vectors cover bool, int and string. Four hashes combine int and
   string values with int and string keys. The fifth is hash<byte,int>.
   Each loop has three additional entry points for omitted arguments.
4. Checked package admission, emitted symbols, cross-backend behavior,
   incremental edits and recovery. No new emitter, generator or application
   lowering path. The current collections-v3 profile retains old SDK readers.

## Counts and costs

| Wide SDK measure | Before | After |
|---|---:|---:|
| Authored role associations | 98 | 132 |
| Mapped supplied arities | 158 | 192 |
| Distinct target exports | 121 | 155 |
| LLVM fields archive bytes | 152,228 | 193,930 |
| LLVM fields defined code symbol bytes (t/T) | 30,076 | 39,096 |

Core omits fputcsv and has 131 associations, 187 arities and 150 targets.
The LLVM comparison uses the ordinary-v2 checkpoint and collections-v3
on the same wide build. Archive growth includes metadata and object overhead.
These are archive measurements. No execution speed claim or final executable
size inference follows from them.

Both backends emitted 32 query exports, two hash join exports, two concrete
private join helpers and one remaining native scpp_query. No scpp_join_hash
definition remains in new providers. One shared source loop still produces
two implementations. Of 38 formerly native typed join and query shapes,
34 moved to authored code. The original vector join was already authored.

## Verification on dev002

- Full default suites passed core 990/990 in 101.94 s and wide 1,060/1,060
  in 133.71 s. After tightening withdrawn-overload validation, reran the
  affected subset (40/40 in each profile) and 56 re-pinned package mutation
  cases per backend. The full suites were not both rerun after this last guard.
- C++ and LLVM publishers crossed with both consumers passed fields
  (113 cases per pairing), queries, ASan/UBSan with the host libc++abi
  workaround, library clients and partial profiles. Coverage includes old
  packages, later argument mutation, temporaries, erase/reinsert order,
  binary strings, query defaults, diagnostics and incremental invalidation.
- Both publishers recovered after a rejected export edit. Both consumers
  used each relocated SDK after removal of the provider work area.
- Traced three independent LLVM cases covering typed calls, native float
  coexistence and snapshots. No application C++ generation was observed
  in those cases. Boxed queries still use their explicit companion.
- Three isolated workers covered transport, query source and independent
  tests. Central integration owned provider selection, joins and verification.
  Work overlapped, and independent tests caught provider selection risks.
  There was no serial control run to quantify development speedup.

## Remaining boundaries

Keep the four float vector arities native for 14 significant digits,
normalized exponents, infinities and NaN diagnostics. Keep the four mixed
recursive queries and all number_format shapes native pending separate
review. Older profiles still need the old join and query dispatch.
Writable collection inputs, nested ordinary export arguments and additional
collection results remain outside this qualification.
