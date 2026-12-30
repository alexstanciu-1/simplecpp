# Installed LLVM module qualification

Doc Status: planning

On dev002, the module change at `87f7d17a2` passed the [offline gate](../../../compiler/tests/compiler_capabilities/standard_collections/independent_modules.py) with both C++ and LLVM SDK publishers. The [integrated replay](llvm_l5_results.md) repeated both publishers after the service identity migration and alias repair. Use the root category11 configure preset with `-B build/clang`, build the compiler publication and runtime with the default build preset, then publish collections under `WORK/sdk-llvm` and `WORK/sdk-cpp`. Run `python3 -B compiler/tests/compiler_capabilities/standard_collections/independent_modules.py WORK`. A final `llvm` or `cpp` argument selects one publisher. The host needed staged FastCGI and JSON-GLib development files for the full selection.

The table counts declaration keys, including aliases and selected overloads. Fixed calls use precompiled wrappers. Projected calls and fields use compact bridges. Callbacks and structural codecs need application IR alongside provider code. Types and constants grant access without prescribing a call. Each trial writes a per-key `routes.json`. These counts describe the selected profiles. The probes exercise representative applications and do not claim execution of every key.

| Module | Fixed | Projected | Application IR | Types and constants | Unsupported | Offline observations |
|---|---:|---:|---:|---:|---:|---|
| numeric | 1 | 0 | 0 | 6 | 0 | Narrow signed and unsigned words, full-width hash output |
| datetime | 14 | 0 | 0 | 0 | 0 | Numeric dependency, dates, parsing failures and monotonic clocks |
| filesystem | 36 | 2 | 0 | 3 | 0 | PHP aliases, file access and directory listing carriers |
| io | 35 | 1 | 0 | 9 | 0 | Stream aliases, forwarded handle results and CSV |
| json | 51 | 0 | 2 | 4 | 0 | Scalar encoding and tagged output |
| regex | 27 | 123 | 4 | 9 | 0 | References, overloads, callback order, capture cells and nested results |
| process | 18 | 4 | 0 | 5 | 0 | Local children, channels, captured output and fragment fields |
| curl | 23 | 3 | 0 | 42 | 0 | Local file transfer, projected headers and closed handles |
| mysqli | 89 | 8 | 0 | 7 | 2 | Local batch operations and invalid connection arguments |
| ui | 12 | 0 | 0 | 3 | 0 | Forced headless failure |
| webview | 12 | 0 | 0 | 1 | 0 | UI dependency and inert handles |
| fcgi | 7 | 2 | 0 | 3 | 0 | Link operations, close inert handles and copy empty header lists |

The isolated consumer excludes the C++ emitter. The gate checks link inputs and defined symbols from module-specific archive members, combines regex, filesystem and process, and rejects an unselected module and a missing PCRE2 dependency. A ten-module LLVM trial also rejected unavailable FastCGI and Webview requests. No database server, network transfer, graphical session or live FastCGI listener was tested.

## Remaining mysqli calls

The list below records the earlier independent LLVM gate. At Alpha
candidate `9044e2864`, exact extracted Wide checks cover both calls
through LLVM 2 in Debug and Release, with the published confinement
and argument rules.
[Current installed evidence](runtime_2_alpha_joined_review.md#exact-9044-release-gate-reconciliation)

- [execute_id_slice](../../../tools/api_generator/templates/mysqli/execute_id_slice.cpp.tpl) builds a synchronous tail of tagged scalar values. The [compact provider](../../../runtime_next/string/mysqli.inc) already accepts the projected integer list through `execute_id_slice_binds`. Even the empty tail currently requests an application adapter.
- [bind_param](../../../tools/api_generator/templates/mysqli/bind_param.cpp.tpl) creates typed slot references. [bind_slots](../../../runtime/src/mysqli/mysqli.cpp) retains the addresses for subsequent executions. Preserve the existing fresh owner and lifetime checks.

The independent gate requires explicit rejection of both calls. The provider algorithms can be reused. Their C++ helper records lack qualified LLVM layout facts. A fixed bridge could construct those records from verified tags, word values and live addresses, keeping temporary snapshots out of retained slots. No new pack ABI is qualified here.
