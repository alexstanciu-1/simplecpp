# C++ vector and shared-owner lowering prototypes

The fixture uses the repository's vector storage implementation, element descriptor and application control block. It generates C++ directly so vector publication and ownership can vary independently. One provider owns a 16-field Product and its allocation lifecycle. A vector provider, eight consumer translation units and main complete the 11 application objects. The runtime storage object is prebuilt.

## Shapes

| Vector | Size access | Typed append and checked read |
|---|---|---|
| inline | Inline forwarding method | Inline members |
| composition | Inline forwarding method | Out-of-line members |
| private-base | Inherited with a using-declaration | Out-of-line members |
| public-base | Inherited | Out-of-line members |
| direct | Direct storage member access | Out-of-line free functions |
| direct-inline | Direct storage member access | Inline free functions |

| Owner | Representation and publication |
|---|---|
| exposed | Typed control and view handle with inline lifetime operations. Consumers include the payload definition. |
| opaque | Same handle, forward-declared payload and inline lifetime operations. |
| external | Forward-declared payload. Typed copy and destruction are out of line. |
| common | Typed handle deriving from a common strong handle with control and erased view pointers. Vector slots contain typed handles. |
| common-slot | Same common handle. The vector physically stores common slots and returns a typed handle by value. |

The two common-handle variants exercise by-value reads of one concrete type. Typed writable slot references, base/interface views, multi-type descriptor sharing and weak locking require separate qualification before adopting an erased slot. The fixture uses the same slot descriptor publication strategy in every arm. Visibility changes due to first cross-unit use and the PHP emitter itself are outside these measurements.

## Measurements

On dev002 use a configured Clang/libc++ SDK and a new work directory. From this directory run:

```sh
python3 bench.py /tmp/vector-owner-shapes
python3 runtime.py /tmp/vector-owner-shapes --cpu 6
python3 probes.py /tmp/vector-owner-shapes --cpu 6
```

Cold time covers Ninja compilation and linking at -O2 and -j8 with empty application output directories and warm OS caches. Each of three shuffled rounds adds a field before Product.price and rebuilds in place. The executable verifies the payload size changes from 128 to 136 bytes and all readers still return the expected price. The driver checks Ninja recompiled the expected number of objects and linked once.

Each timed execution constructs 100,000 products, grows a vector, appends an element read from that same vector across growth, copies the vector, mutates the original, checks sizes and reference counts and calls eight cross-unit readers. The executable checks the price checksum and that all payloads were destroyed. Execution samples use the edited binaries and interleave shapes on CPU 6 across 15 repetitions after warmup. The isolated owner probe performs three million copies and releases with a separate translation unit observing the strong count. The size probe compares machine-code bytes from the text section of a function taking the vector by reference.

[Per-configuration cold, edit and execution samples in milliseconds and rebuilt object names](dev002.json) · [Owner probe nanoseconds per three million iterations and size-function code digests](dev002-probes.json)

## dev002 results

AMD Ryzen 9 5950X, Ubuntu Clang 18.1.3, libc++, Ninja 1.11.1. The table gives medians. Compile and edit times include link. The execution column measures the mixed vector/owner workload only.

| Vector | Owner | Cold ms | Payload edit ms | Objects recompiled | Execution ms |
|---|---|---:|---:|---:|---:|
| composition | common | 1076.0 | 78.2 | 1 | 11.78 |
| direct | common | 1098.1 | 93.7 | 1 | 11.73 |
| direct-inline | common | 1087.8 | 78.6 | 1 | 10.88 |
| inline | common | 1082.2 | 77.1 | 1 | 10.90 |
| private-base | common | 1101.5 | 81.0 | 1 | 11.80 |
| public-base | common | 1086.9 | 82.2 | 1 | 12.04 |
| composition | common-slot | 1091.0 | 85.4 | 1 | 12.23 |
| direct | common-slot | 1074.7 | 88.1 | 1 | 12.24 |
| direct-inline | common-slot | 1085.7 | 81.2 | 1 | 10.94 |
| inline | common-slot | 1088.2 | 81.4 | 1 | 10.94 |
| private-base | common-slot | 1075.0 | 75.3 | 1 | 12.21 |
| public-base | common-slot | 1075.6 | 78.8 | 1 | 12.13 |
| composition | exposed | 1078.4 | 1075.4 | 11 | 11.71 |
| direct | exposed | 1096.2 | 1083.8 | 11 | 11.94 |
| direct-inline | exposed | 1080.0 | 1094.9 | 11 | 10.86 |
| inline | exposed | 1108.3 | 1090.0 | 11 | 10.87 |
| private-base | exposed | 1083.2 | 1070.4 | 11 | 11.85 |
| public-base | exposed | 1074.2 | 1080.6 | 11 | 11.80 |
| composition | external | 1087.9 | 83.7 | 1 | 15.45 |
| direct | external | 1067.5 | 81.2 | 1 | 15.62 |
| direct-inline | external | 1093.4 | 75.4 | 1 | 13.94 |
| inline | external | 1077.5 | 78.9 | 1 | 13.82 |
| private-base | external | 1080.1 | 82.9 | 1 | 15.58 |
| public-base | external | 1081.4 | 85.7 | 1 | 15.63 |
| composition | opaque | 1059.1 | 78.3 | 1 | 11.88 |
| direct | opaque | 1078.8 | 90.2 | 1 | 11.77 |
| direct-inline | opaque | 1091.0 | 77.7 | 1 | 10.87 |
| inline | opaque | 1077.2 | 74.8 | 1 | 10.92 |
| private-base | opaque | 1083.4 | 87.1 | 1 | 11.81 |
| public-base | opaque | 1069.7 | 64.9 | 1 | 11.77 |

All six size-only probes produced identical machine code. A typed inline owner with a forward-declared payload kept edits to owner.o and retained execution performance. Direct inline vector helpers and inline member helpers had overlapping runtime distributions. Moving the typed operations out of line increased execution time on this workload. The common physical slot offered no measured mixed-workload advantage over typed slots with inline operations. The isolated owner probe took 1.43–1.53 ns per iteration with inline lifetime operations and 3.45 ns with external copy/destruction. Each iteration includes the call observing the count.

Five additional ASan/UBSan builds passed on the edited payload, covering inline/exposed, private-base/opaque, composition/external, direct/common and direct-inline/common-slot. These are prototype results for one record. The full OpenM3 build, its PHP emitter and its generated include graph need separate measurement.

## Clang-instantiated templates and archived vector

On the same dev002 setup, the extended experiment compares three more vector implementations across all five owner shapes. The new `scpp::vector<T>` prototype instantiates thin inline operations and the element descriptor over current vector_storage. The libc++ arm uses std::vector directly. The historical arm includes the frozen v0.1 `scpp/vector_t.hpp` unchanged. The archive was SHA-256 verified using v0.1/README.md. Its actual type is `scpp::vector_t<T>`, containing std::vector and a shared iteration-state member. All three expose checked reads returning the same owning value to the fixture. The common-slot arm uses the common strong slot type inside the vector and restores the typed owner on read.

Three shuffled cold builds and three edits per configuration. The six hand-emitted shapes and both new templates ran in the same compile matrix. The historical matrix interleaved with a repeat direct-inline control (opaque owner cold median 1.114 s, versus 1.095 s in the larger matrix). All 45 edited binaries ran together on CPU 6 in 15 shuffled rounds after warmup. OS caches and the prebuilt runtime were warm. The timed builds measure native Ninja through link. The execution fixture checks growth, independent vector copies, owner counts, destruction and eight cross-unit readers. No iteration cursor is opened in this workload.

| Vector | Cold ms, opaque owner | Edit ms, opaque owner | Execution ms, opaque owner |
|---|---:|---:|---:|
| public-base | 1091.27 | 77.78 | 11.64 |
| direct-inline | 1094.97 | 80.51 | 10.80 |
| private-base | 1104.12 | 84.06 | 11.57 |
| direct | 1090.72 | 82.68 | 11.77 |
| scpp-template | 1125.39 | 79.17 | 10.77 |
| libcpp | 1667.31 | 78.94 | 11.74 |
| inline | 1101.51 | 78.32 | 10.75 |
| composition | 1092.81 | 88.07 | 11.71 |
| legacy | 2484.50 | 76.89 | 12.64 |

For the opaque typed owner the count, checked read, append, vector copy/destruction and owner copy/destruction probes produced identical disassembly including relocation targets across direct-inline, inline-member and scpp-template. The other four custom shapes kept typed read/append calls across the translation-unit boundary. The two std::vector-backed implementations used a pointer difference divided by the 16-byte slot width to compute size. The historical append also called iteration_detail::preserve and its bounds failure used its own diagnostic. A separate operator-new probe counted four normal allocations per sequence for current storage versus six for both std::vector-based arms. This includes creating the Product, appending five owners, copying the vector and appending a sixth owner to the original.

Reproduce the two matrices using `bench.py WORK --compare-templates` and `bench.py LEGACY_WORK --legacy-control PATH_TO_V01_RUNTIME_INCLUDE`. In a fresh comparison directory symlink WORK/0-* and LEGACY_WORK/0-legacy-* by basename and run `runtime.py COMPARISON --cpu 6`. Run `lowering.py WORK LEGACY_WORK PATH_TO_V01_RUNTIME_INCLUDE OUTPUT` to capture LLVM IR and relocatable disassembly for the operation probes, provider, reader and workload, plus the shared vector runtime. [All 45 timing series, object identities, IR instruction counts and call targets](dev002-templates.json)
