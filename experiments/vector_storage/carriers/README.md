# By-value carriers for borrowed vector elements

Native experiment on dev002, Ubuntu Clang 18.1.3, x86-64 System V ABI,
system libstdc++, -O2, no LTO, timings pinned to logical CPU 6.

An address-based append passes the checked slot to vector_storage::append_copy.
A typed snapshot copies the source into a typed value before obtaining a fresh
destination slot and moves it into the slot inline. The carrier version snapshots
the representation and calls one separately compiled function per width and
alignment. Its byte-copy fast path requires a trivially copyable implicit-lifetime
record. The compiler remains responsible for source type identity. A 5-byte
carrier arrives in RSI on this machine; Clang emits a four-byte store and a
one-byte store in the callee.

For raw pointers the payload is a pointer. The separate shared and weak trials
use live std::shared_ptr<void> and std::weak_ptr<void> objects, with normal copy,
move and destruction. The unique trial uses std::unique_ptr<int> and an explicit
move of an existing slot. It checks the source index before growth and resolves
it again afterwards; the erased helper calls the layout's move operation. A
typed inline move uses the same ordering. Unique elements cannot be duplicated.
The generated Simple C++ application control/view handles have their own
lifetime operations; these timings apply to the standard-library handles tested.

## Reproduce

From this directory:

```sh
clang++ -O2 -std=c++20 bench.cpp carriers.cpp ../vector_storage.cpp -o /tmp/carrier-bench
taskset -c 6 /tmp/carrier-bench
clang++ -O1 -g -std=c++20 -fsanitize=address,undefined bench.cpp carriers.cpp ../vector_storage.cpp -o /tmp/carrier-check
/tmp/carrier-check quick
taskset -c 6 python3 -B scale.py
```

[Single-type results](widths.dev002.csv) are median ns/append over nine shuffled
rounds after a warmup. Each sample averages 32 runs of 2,044 appends. Each run
starts with four distinct seeds, duplicates an existing slot (or transfers its
owner) and validates every final slot outside the timed interval. The reserved
case reserves 2,048 slots before timing; the growing case starts with capacity
four. Sanitizers also exercise weak expiry, distinct owner/view addresses, last
strong-owner destruction, invalid move index, move-only copy rejection and
ownership transfer across growth.

The second harness generates 320 distinct model types using ten physical layouts,
including an 8-byte record with alignment 1 and another with alignment 8. In
each timed pass it calls all 320 model functions, grows each vector to 512 items,
checks all bytes of the final item, and destroys the vector. The reported rate
includes setup, validation and teardown. It uses nine shuffled rounds after warmup.
The linker garbage-collects unused functions; nm verifies all ten byte-carrier
helpers are shared. Compilation times below cover one application translation
per variant; helper and runtime compilation are excluded.

| 320-model implementation | ns/append | Linked .text bytes | App compilation, seconds |
|---|---:|---:|---:|
| Address | 5.251 | 86,495 | 2.32 |
| Typed inline | 3.180 | 107,375 | 2.67 |
| By-value carrier | 2.699 | 88,607 | 2.49 |

The isolated hot-loop and 320-model fixtures have different access patterns and
timing boundaries. The aggregate result alone does not establish an instruction
cache bottleneck. All changes here are experimental.

A second clean 320-model run measured 5.295, 3.209 and 2.721 ns/append
respectively, with identical linked .text sizes and helper counts.

## Matched std::vector control

The [four-way matrix](widths-std.dev002.csv) adds std::vector<T> with
push_back(v.at(index)) (explicit move for unique_ptr). All four variants ran
in shuffled order on dev002 with the same indices, seeds, reserve policy,
timing boundaries and verification. The shuffling, checks and compiler flags
for the 320-model harness are also shared. The std application links directly
to the system C++ library.

| 320-model implementation | ns/append, first / repeat | Linked .text bytes | App compile seconds, first / repeat |
|---|---:|---:|---:|
| std::vector<T> | 1.986 / 2.024 | 167,772 | 9.02 / 8.86 |
| vector_storage, generic address | 5.252 / 5.216 | 86,495 | 2.32 / 2.30 |
| vector_storage, inline typed | 3.154 / 3.153 | 107,375 | 2.62 / 2.60 |
| vector_storage, shared by-value carrier | 2.688 / 2.680 | 88,607 | 2.45 / 2.43 |

## Allocation and append-loop controls

Run `taskset -c 6 python3 -B scale.py --diagnose`. Link-time wrappers count
scalar ordinary and explicitly aligned new in separate, untimed executions.
Each implementation made 102,400 buffer allocations requesting 62,853,120
bytes across 32 passes over 320 models. These are requested bytes, excluding
allocator metadata and rounding. Each vector reaches 512 elements in ten
allocations. Timed binaries use the original allocation functions.

| Growing borrowed append, dev002 | Median ns/append |
|---|---:|
| std::vector | 2.031 |
| Shared by-value carrier | 2.717 |
| std::vector through a per-type non-inlined push helper | 2.990 |
| Shared carrier, ordinary new/delete up to default alignment | 2.597 |
| Shared carrier, precomputed overflow limits for widths 1–16 | 2.717 |
| Shared per-layout loop with inline store and original size publication | 3.217 |

In model7 (8-byte elements) both binaries check source bounds. The carrier
payload is loaded directly into RSI. The regular std loop retains the write
pointer and end-of-storage in registers on the common path. The shared helper
loads size and capacity, writes to base plus scaled size, increments size in
memory and returns to a caller that reloads state. Changing the std call
boundary also changes register allocation and code layout; the timing difference
is not an isolated CALL instruction latency. The growth routine's division
computes the overflow limit. The limit-table control preserves that check.

## Inline spare-capacity append, shared growth

Run `taskset -c 6 python3 -B scale.py --inline-spare`. Each model snapshots
the indexed element into its layout carrier, tries an inline store and size
increment, and calls the existing by-value helper only on a full buffer.
The allocator, growth policy, compiler flags and fixture match the other
variants. Nine shuffled timed rounds after warmup per clean build on dev002.

| 320-model implementation | ns/append, first / repeat | Linked .text bytes | App compile seconds, first / repeat |
|---|---:|---:|---:|
| std::vector | 2.035 / 2.039 | 167,772 | 9.11 / 9.45 |
| Shared carrier on every append | 2.715 / 2.713 | 88,607 | 2.44 / 2.45 |
| Inline typed snapshot and shared grow_one | 3.183 / 3.195 | 107,375 | 2.62 / 2.62 |
| Inline spare-capacity path and shared carrier on growth | 2.234 / 2.229 | 99,871 | 2.61 / 2.63 |

In the eight-byte model, the caller loads the source into RSI before the
capacity comparison. With room it stores RSI directly and increments size
in memory. Only the full branch calls the carrier helper. The binary retains
ten layout helpers for 320 models. A separate local ASan/UBSan check verified
all destination bytes across ten layouts using four seed values and both
growing and spare-capacity appends.

## Residual gap after inlining

Run `taskset -c 6 python3 -B scale.py --residual`. The timing boundaries and
validation match the inline-spare experiment. Ordinary allocation changes
allocation and matching deletion only for normally aligned elements. The
private-loop cursor keeps base, next write, end and live count locally,
publishes the live count before each growth and on exit, and reloads the
pointers after growth. Source bounds are still checked. This transformation
requires that intermediate sizes cannot be observed. The reserved control
includes the initial reserve and teardown in its timing.

| 320-model control | Median ns/append, first / repeat |
|---|---:|
| std growing | 1.976 / 1.978 |
| Inline spare, growing | 2.187 / 2.187 |
| Inline spare, ordinary allocator | 2.153 / 2.165 |
| Loop-local cursor | 2.081 / 2.089 |
| Loop-local cursor, ordinary allocator | 2.033 / 2.034 |
| std reserved | 1.537 / 1.547 |
| Inline spare, reserved | 1.543 / 1.544 |
| Cursor, reserved | 1.463 / 1.459 |

For the 8-byte control, disassembly confirms that the candidate advances the
destination pointer in a register on the spare path. It updates the stored
count at growth and exit. The growing cursor plus ordinary allocator linked
146,474 bytes of .text versus 99,871 for inline spare and 167,772 for std.
These interventions interact. The remaining growing gap of approximately
0.057 ns/append has not been attributed to an individual operation.

## Selected design and remaining-gap controls

The selected prototype uses a loop-local cursor and ordinary allocation for
default-aligned elements. For 320 distinct model types the application C++
translation took 3.19–3.21 seconds in the residual experiment versus
8.94–8.96 seconds for std. This measures a single translation unit at -O2,
excluding shared runtime compilation, linking and the Simple C++ frontend.

Run `taskset -c 6 python3 -B scale.py --winner` for the follow-up. Every
variant uses the same checksum and timing boundaries. The seed control changes
the first insertion from append_copy to the carrier helper. The known-size
control leaves that insertion intact and initializes the cursor count to one,
which follows from successfully inserting one element into an empty vector.
The resume control uses the old count plus one after the slow append returns
and reacquires the base directly. The inline-growth control expands the carrier
helper at the growth site; the runtime still allocates the buffer.

| Full comparison, two clean builds | ns/append first / repeat | App compile seconds first / repeat | Linked .text bytes |
|---|---:|---:|---:|
| std::vector | 2.034 / 2.051 | 9.16 / 9.20 | 167,772 |
| Selected design | 2.100 / 2.117 | 3.24 / 3.23 | 146,474 |
| Change first insertion only | 2.102 / 2.098 | 3.33 / 3.32 | 146,501 |
| Known initial size | 2.071 / 2.086 | 2.96 / 2.98 | 119,850 |
| Reuse size on growth return | 2.082 / 2.098 | 3.19 / 3.23 | 140,330 |
| Known initial size + reuse on return | 2.076 / 2.075 | 2.91 / 2.91 | 116,266 |
| Inline carrier at growth site | 2.256 / 2.246 | 3.44 / 3.45 | 158,586 |

The 8-byte known-size disassembly eliminates the per-iteration source bounds
branch while retaining the capacity check and slow append. These interventions
also change native code layout. Differences between their medians cannot be
added to assign costs to individual instructions. The selected design is a
generated native benchmark; production compiler loop lowering does not yet
emit the cursor.
