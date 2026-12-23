# G4C.0 vector layout experiment

This is a standalone experiment. The production compiler, native runtime and generated headers retain the published layout. See the [experiment contract and audit](../../specs/planning/compiler_capabilities/generic_vector_lifetime.md).

## Reproduce

From the repository root on dev002 with Clang 18, libc++, LLD, llvm-dis-18, GNU time and the existing build/clang/libscpp_runtime.a. Supply the usual libc++ and libc++abi paths. The benchmark defaults to CPU 6.

```bash
bash experiments/vector_lifetime/check.sh
out=$(mktemp -d)
python3 -B experiments/vector_lifetime/run.py "$out"
python3 -B experiments/vector_lifetime/inspect.py "$out"
```

The check uses optimized C++ and handwritten LLVM with an ordinary libc++ run, then ASan and UBSan with leak detection. The dev002 libc++ and libc++abi combination reports an allocation mismatch in destruction of standard exception text. The libc++ sanitizer run excludes those standard exceptions. An independent Clang/libstdc++ sanitizer control includes those cases and omits the libc++ native archive. Neither turns off mismatch detection. LLVM access instrumentation uses sanitize_address on the handwritten memory operations. UBSan covers compiled C++ code. The linked production archive is an existing build.

## Variants

- stored24 reads the element binding from an object with a pointer and two 32-bit counts after the binding.
- explicit24 retains the same header and takes the binding from the call. Its stored pointer is redundant. This isolates the effect of binding origin.
- explicit16 uses that same call with the compact data pointer and two 32-bit counts.

[Shared code](storage.cpp) uses the runtime allocation, growth and capacity limit helpers and the compiler's private relocatable projection. It models growth, rollback, nested descriptors, replacement and ownership with common C++ implementations. [C++](ops.cpp) and [LLVM](ops.ll.in) implement append, checked slot selection and reverse destruction. The lifetime checks also compare [C++ exceptions](unwind.cpp) with a handwritten [LLVM landing pad](unwind.ll). All variants use a C++ caller. This does not measure SCPP frontend or production backend behavior.

The stored control has the same descriptor-taking call signature as the explicit controls. Its code reads the stored pointer. The three variants share the same trusted closed-type precondition. Native assignment's mismatched-layout check is outside the experiment. A compact destination needs proof of the binding before entry. The 16-byte measurement applies to dense headers. A scoped guard or suspended owner can still need a separate descriptor reference.

## Measurements

Three randomized serial compile-and-link rounds per build after warm-up. Eleven interleaved timing rounds of twelve checksum-checked workloads per build. Separate compilation and ThinLTO use the same -O2 inputs. The already-built production archive is linked as-is. The LLVM arm includes preprocessing the IR template. Read compilation times within each backend. Optimized IR counts include the three experimental units only, before linking for split and after ThinLTO optimization for thin. Text and stripped sizes include linked runtime code. Peak RSS is the median of three additional process runs, including shared libraries and allocator effects.

| Column | Unit and work |
|---|---|
| append, grow | ns per integer, 4,096 appends with one initial reserve or geometric growth, including cleanup |
| scan | ns per checked integer read over 4,096 entries |
| direct, forward, staged | ns per eight-integer copy with cleanup into empty storage, through a noinline forwarder or through staged replacement |
| nested_scan, nested_copy | ns per row, 65,536 inner vectors, every eighth row has eight integers, the rest are empty |
| text_copy | ns per copy of eight 80-byte std::string values, including cleanup |
| escaped | ns per allocation, nested copy of four text rows, final strong release and last weak disposal |
| native_borrow, native_convert | ns to read the last value of an existing typed native vector or to copy 4,096 integers into one first |

The native comparison measures a possible conversion cost. Neither experimental header is passed as a native wrapper. A direct typed borrow needs an already compatible object. The handwritten benchmark uses generic byte operations with callbacks for managed types. It does not evaluate all production bulk hooks, imported modules, worker transfer, or production ABI migration.
