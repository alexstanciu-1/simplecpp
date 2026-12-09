# Scanner token-vector copies on dev002

Doc Status: planning

Measured against checkpoint `2a2097340` with `--optimize-function=scan` on both paths.
Only the generated scanner in a temporary directory was modified. In the first
variant the token vector moves from `items` into `out.tokens`. In the second,
`out.tokens` moves into caller-provided result storage on successful return.
The early error exit is unchanged. These experiments deliberately remove potential
allocation-failure sites. They establish the cost for this scanner, not a general
language rule permitting copy elision.

The benchmark uses the original 8,704-byte input, 2,048 tokens, Clang 18.1.3,
libc++, `-O2`, and the same runtime archive (verified by SHA-256). On dev002,
36 rounds of 128 scans were pinned to logical CPU 7. Executable ordering rotates
within each block and capacity-hint ordering alternates. The earlier unpinned
checkpoint and this run have different absolute times. All deltas below use
current C++ measured in the same run.

| Median µs per scan | Grow from empty | Presized |
|---|---:|---:|
| Current C++ | 10.06 | 8.89 |
| IR C++, both copies present | 89.03 | 62.32 |
| Move items into out.tokens only | 58.03 | 27.29 |
| Move out.tokens into caller result only | 57.74 | 38.37 |
| Both moves | 27.95 | 26.51 |
| Both moves and reuse checked byte view | 10.07 | 8.86 |

Measured together, the copies account for 61.09 µs (77.3% of the gap) growing and
35.81 µs (67.0%) presized, using differences of medians. When each is the first
one removed, publication saves 31.01 / 35.03 µs and return saves 31.30 / 23.95 µs.
When each is the second removed, publication saves 29.79 / 11.87 µs and return
saves 30.08 / 0.78 µs. Averaging the two removal orders apportions the joint cost
as 30.40 / 23.45 µs to publication and 30.69 / 12.36 µs to return. That is an
allocation of the interaction, not an intrinsic cost per copy.

A separately linked observer validated every token's offset, length and kind
under both hints. Wrapping the runtime vector copy constructors recorded two,
one and zero nonempty copies as expected, each of 2,048 24-byte tokens. Current
C++ recorded zero. Timed binaries had no counters. All variants also checked
the original invalid-input result.

A separate eight-round allocator control explains part of the overlap.
With both copies present, the default allocator incurred about 19 minor faults
per growing scan and 10 per presized scan. Raising glibc's trim threshold to
1 GiB reduced both to about 0.05 and reduced time from 89.35 to 51.88 µs and
63.04 to 39.70 µs respectively. With both moves, the same control changed times
by less than 0.2 µs. With presizing, either single move already removed the excess
minor faults. The cost recovered by the two individual experiments overlaps.

After both moves the remaining gap was 17.89 / 17.62 µs. Current C++ obtains a
checked byte view once from the source string. The IR output uses `byte_at` on the
string throughout the loop. Using the same stable checked view for length and
all eleven read sites recovered 17.88 / 17.64 µs. Both modes finished within
0.03 µs of the contemporaneous current C++ median on this input.

[Driver](copy_attribution.py) · [Timing rounds and counters](copy_attribution.dev002.json) · [Allocator control](copy_allocator.dev002.json)

## Implemented lowering

Four successive snapshots of the normal IR → C++ driver's emitted scanner were
compiled on dev002 alongside current C++. Each used the same scan-only selection,
native library, Clang 18, libc++ and -O2. Each median covers 30 rotated samples
of 128 scans pinned to CPU 7. A separate instrumented executable checked all
three fields of every token and counted nonempty vector copies.

| Compiler-emitted scanner | Grow, µs | Presized, µs | Nonempty copies |
|---|---:|---:|---:|
| Current C++ | 10.429 | 8.995 | 0 |
| IR → C++ at checkpoint | 94.420 | 65.851 | 2 |
| Move local vector to field | 59.278 | 27.483 | 1 |
| Also move field to returned record | 28.529 | 27.162 | 0 |
| Also reuse the stable checked view | 10.445 | 8.942 | 0 |

The second move saved 30.75 µs with growth and 0.32 µs with presizing in
this ordering. The observer counted 2,048 fewer element copies in both cases.
Reusing the view then saved 18.08 and 18.22 µs respectively.

The publication consumes preparation's existing private last-use proof. On a
direct final return immediately following that proven local publication, lowering
can also transfer the selected member after copying the other fields. Authored
record and subobject destructors retain the previous return path. The stable
string borrow starts at the proven length acquisition. IR → C++ emits one view
and eleven checked reads. The LLVM emitter uses its checked string runtime ABI.

The scanner regression compares live-source mutation, field replacement, bounds
failure and early scanner failure on current C++, IR → C++, and LLVM. The native
IR → C++ destination test also injects allocation failures throughout the scan
and verifies the token field becomes populated only on success.

[Raw samples and observed copy counts](last_use.dev002.json)
