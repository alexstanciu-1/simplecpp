# G4.4 split and CSV output construction

Doc Status: planning

Baseline `d75ede11b`. [Reproduction and harness](../../../experiments/runtime_feasibility/README.md#g44-field-construction).
Dev002 core 6, Clang 18, libc++, -O2, no LTO. Each comparison uses one
warmup and 12 rotating timed rounds with checksum agreement. Times below
are median microseconds per complete operation. Counters run separately.

## G4.4.1–2 checkpoint

The original handwritten and production references use production strings.
Two additional handwritten builds use the C++ and LLVM SDK string providers
with libc++ vector. For each, compare direct emplacement against pushing a
temporary. Neither substitutes for the authored vector.

| Reservation with original delivery | Split C++ | Split LLVM | CSV C++ | CSV LLVM |
|---|---:|---:|---:|---:|
| Geometric | 9.53 | 8.83 | 29.72 | 31.45 |
| Initial eight | 7.85 | 7.78 | 32.67 | 33.10 |
| Length buckets 1, 16, 128 | 8.36 | 7.76 | 29.96 | 31.20 |
| Exact count | 8.11 | 7.97 | 22.62 | 25.28 |

The 4096-byte split produces 129 strings, of which 128 own heap bytes.
The 2303-byte CSV produces 640 inline strings including 128 disjoint fields.
Exact reservation removes 247 and 1013 relocations respectively. It also
makes a second pass over delimiter-free data, taking 3.14/3.21 µs instead
of 2.07/2.07 µs on a single 4095-byte field.

Staging instead of emplacement added 4.71/5.49 µs for the matched CSV
references at the checkpoint. This justified stage 3. A separate SDK
probe with predecoded fields and reserved storage confirmed the effect.
Across five runs of 1001 passes, median direct versus staged construction
took 1.50 versus 2.19 µs for split and 4.02 versus 8.81 µs for CSV with
the C++ SDK. LLVM SDK figures were 1.51 versus 2.19 and 3.96 versus 8.84.
Clearing the live prefix took about 0.8–0.9 µs in all four cases.

## G4.4.3–4 paired measurements

| Implementation | Split C++ | Split LLVM | CSV C++ | CSV LLVM |
|---|---:|---:|---:|---:|
| Production native | 7.11 | — | 23.49 | — |
| Handwritten native | 6.59 | — | 19.52 | — |
| Handwritten with corresponding SDK | 6.61 | 6.57 | 20.63 | 20.53 |
| Same SDK with staged push | 7.22 | 7.30 | 25.60 | 26.16 |
| G4.3 | 9.54 | 8.87 | 29.64 | 31.45 |
| Direct when spare, unchanged growth | 8.32 | 7.97 | 25.40 | 24.70 |
| Direct and exact reserve | 6.98 | 7.67 | 17.62 | 17.44 |
| Direct and sampled reserve | 7.94 | 7.75 | 16.95 | 16.90 |
| Sampled reserve plus contiguous quoted run | 7.91 | 7.78 | 16.51 | 16.19 |

The sampled variant abandons counting after 64 bytes without a separator
outside quotes. The quoted variant consumes an initial quoted run without
scratch storage when it ends the field. Otherwise it resumes at the quote,
preserving doubled quotes and disjoint fragments. A 2050-byte single quoted
field with internal commas took 0.61/0.68 µs versus 2.38/2.39 previously.

| Metric | Split before → after | CSV before → after |
|---|---:|---:|
| Allocation requests | 136 → 129 | 10 → 1 |
| Requested bytes | 16144 → 7192 | 48864 → 15360 |
| SDK moves | 376 → 0 | 1653 → 128 |
| SDK copies | 0 → 0 | 0 → 0 |
| SDK replacements | 0 → 0 | 128 → 128 |

The direct path alone removes moves on visits with spare capacity. Without
reservation 255 split and 1149 CSV moves remain, including growth. With
reservation the 128 fragmented CSV fields still transfer scratch owners.
Counters describe SDK crossings and requests to the instrumented operator new.

## Safety and scope

The optional projection is part of the installed SDK identity. Preparation
requires an ordinary local, identity delivery, an owned text result, a
published synchronous reader and inert operands. Compact non-shared lowering
checks capacity before selecting an inactive slot. C++ placement construction
and LLVM's ordinary result pointer target identical storage. Normal return
publishes the new count. Failure unwinds the original live prefix. A full
owner follows the original call including producer evaluation before growth.
No buffer address escapes to source. No collection algorithm is recognized
by its body and no new descriptor, method implementation or ABI hook is added.

The direct branch increases code size. With unchanged growth, optimized split
object symbols grew from 383 to 483 bytes in C++ and 359 to 503 in LLVM.
CSV grew from 843 to 959 and 884 to 1026 bytes. Inspecting emitted LLVM
confirmed that publication follows the successful invoke edge. The cold
branch still calls the shared provider. The SDK keeps 22 shared methods
and three private helpers. Depths 1/4/8 retain zero typed hooks and the four
existing concrete client forwarding bodies remain.

All four provider/client combinations passed the standard collection suite,
including ASan and UBSan checks. Both SDKs passed 24 modified-package checks
each. The additional incremental checks switched new → old → new profiles
in the same build directories and compared clean and edited clients. Checked
indexed inputs and an effectful argument clearing the owner preserve ordinary
delivery and single evaluation. The field harness checks actual bytes, empty
tails, embedded NUL, high bytes, long fields, fragmented quotes and injected
failure on the second slice with a live heap-backed first field. Emitted IR
is explicitly marked for ASan. UBSan covers compiled C++ support.

The benchmark covers comma split and a single-record CSV subset. Production
bindings, delimiter options, limits, quoting dialects and public APIs remain
unchanged. No whole-project CTest result is implied.

## Split policy decision

Keep the bounded sample for mixed inputs. Exact reservation remains useful
for known dense rows. Sampling still costs 2–12 ns on short delimiter-free
inputs. On a single 4095-byte field it took 2.10/2.14 µs against the baseline
2.08/2.07 µs. A follow-up tried counting the suffix only after the first
separator. It measured 8.03/7.79 µs on dense 4 KiB input and 2.88/2.42 µs
on a single 4095-byte field versus 2.06/2.04 µs for the paired baseline.
It is retained as a sensitivity test. The scope of the read-only byte view
ends before reserve in every policy.

The remaining large gap is finding separators on sparse input. The handwritten
reference uses string_view::find and took 0.096 µs on that single field.
The comma-count control took about 1.13 µs for 4096 bytes across handwritten
and authored implementations. Counting and finding have different exit
conditions. Measure a checked byte search separately before adopting a new
runtime primitive.
