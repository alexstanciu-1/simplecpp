# R2-2 synchronous failure transport experiment

Doc Status: planning

[Probe generator](../../../../experiments/runtime_2_returns/probe.py) · [Medians and quartiles](measurements.csv) · [Optimized IR and disassembly](inspection.md) · [Failure propagation audit](../../v0.2_release/runtime_2_failure_audit.md)

## Scope

Standalone LLVM models on dev002, Ryzen 9 5950X, Linux x86-64, CPU 7, Ubuntu Clang and opt 18.1.3. No production changes. Each variant uses the ordinary LLVM calling convention. Pair returns {i64,i64} for direct results or i64 status alongside an explicit indirect destination. Bit 63 signals propagation. Register uses LLVM swifterror mapped to R12, without swiftcc or the Swift runtime. Pointer passes one trailing address. Both separate channels use a null or nonzero pointer-sized token (never dereferenced), initialized once and cleared on handled failure. A normal carrier return in these two arms remains a two-word pair.

All arms share the same operation, input sequence and observable checksum. A low input bit selects a synthetic failure. Successful result and nullable-result cases model ordinary alternatives with integer tags, without real exception allocation. Managed delivery writes a 24-byte destination and balances a volatile synthetic reference count. Cleanup acquires before calling and releases on either exit. The generic probe consumes two mask descriptors, three operand addresses and a destination. The eight-call chain adds a different constant after each successful return. These checks cover transport and bookkeeping. They cannot establish real destruction order, concurrency safety, typed exception ownership or full compiler performance.

Each split layer is compiled independently without LTO. Visible puts the bodies and caller together and lets the optimizer inline. Shared objects use hidden internal calls, Clang -O2 -fPIC, no PCH, debug flags or runtime archive. opt -verify-each -passes=default<O2> supplies inspection IR independently of Clang's object pipeline. Assembly is from actual objects. Python loads each library via ctypes and times a single native loop of 1,048,576 operations per sample. Each loop repeats a seeded 4,096-element array 256 times. Timings include input, checksum and harness loop work. The failure pattern can become predictable. CPU frequency, code placement and other machine activity are uncontrolled.

Each run checks 216 combinations against a Python oracle, including all-failure inputs. Two warmup rounds and 15 measured rounds shuffle workloads and arm order. Errors per 4,096 inputs are 0, 4 and 512. The baseline uses separate aggregate returns. The revised generator changes only direct pair packing to merge individual SSA components before one final insertvalue sequence. Two revised runs use different timing orders on the same binaries. Total 7,290 timing samples across three runs. Values below are medians of the 30 revised samples per cell.

## Split callers, ns per iteration

Each group lists pair / R12 / pointer. Lower is better.

| Workload | No propagated failures | 0.098% | 12.5% |
|---|---|---|---|
| Scalar | 1.32 / 1.32 / 1.32 | 1.32 / 1.33 / 1.33 | 1.32 / 1.53 / 1.51 |
| Result | 1.33 / 1.10 / 1.32 | 1.32 / 1.10 / 1.32 | 1.47 / 1.28 / 1.57 |
| Nullable result | 1.32 / 1.32 / 1.32 | 1.33 / 1.32 / 1.33 | 1.43 / 1.51 / 1.58 |
| Six words | 1.35 / 1.54 / 1.40 | 1.35 / 1.55 / 1.42 | 1.51 / 1.61 / 1.56 |
| Eight words | 2.03 / 1.89 / 2.14 | 2.04 / 1.90 / 2.13 | 1.99 / 1.91 / 2.16 |
| Managed | 1.32 / 1.32 / 1.32 | 1.33 / 1.33 / 1.33 | 1.56 / 1.52 / 1.61 |
| Generic | 1.40 / 1.44 / 1.54 | 1.41 / 1.45 / 1.55 | 1.53 / 1.54 / 1.78 |
| Cleanup | 1.32 / 1.32 / 1.10 | 1.33 / 1.33 / 1.11 | 1.41 / 1.53 / 1.36 |
| Eight calls | 7.49 / 7.49 / 8.14 | 7.49 / 7.49 / 8.15 | 7.45 / 7.69 / 8.34 |

## Interpretation

- Pair keeps arguments free. Scalar payload and state use RAX/RDX. The indirect status uses RAX. The generic caller reserved 24 bytes after register saves for the pair and 40 each for R12 and pointer. The R12 caller spilled a descriptor and the pointer caller put its seventh argument on the stack. These are frame observations, not universal ABI costs.
- The register arm checks R12 directly and has a particularly small forwarding sequence. It performed best on the split result and eight-word probes. The pointer won the synthetic cleanup loop. No arm dominates.
- After inlining, the original pair chain retained seven repeated selections in the machine code. Merging payload and state separately reduced the no-error chain from 2.08 to 0.47 ns. R12 and pointer measured 0.46 and 0.48. The optimized loop used vector arithmetic. All three scalar loops measured 0.36. The visible generic loops have identical instructions at different addresses yet measured 0.88 / 0.77 / 0.68. Do not attribute these differences to failure transport.
- Shared object .text bytes, including common toolchain code, were 1,886 / 1,924 / 2,245 split and 2,178 / 2,146 / 2,290 visible. Small differences depend on placement and alignment.
- Prefer the compact pair with one final pack for direct words and status for indirect delivery. Reserve independent transport for larger results through destination passing. Before finalizing how indirect failures carry a future thrown object, specify ownership and representation. This probe exercised static failure codes only.

## Reproduction on dev002

Run from a fresh disposable directory under /home/alex-ai/tmp with the two scripts copied there. Set TMPDIR to that directory. Use an available CPU in place of 7 as needed.

```bash
export TMPDIR="$PWD"
taskset -c 7 python3 probe.py
mkdir merged
(
    cd merged
    SEED=73 taskset -c 7 python3 ../probe.py --merge
    size -A *.so
    mv samples.csv first.csv
    SEED=99 taskset -c 7 python3 ../probe.py --reuse --merge
)
python3 summarize.py samples.csv merged/first.csv merged/samples.csv > measurements.csv
```
