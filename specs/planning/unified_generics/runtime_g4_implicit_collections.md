# G4 implicit collection coverage

Doc Status: planning

## Selection

At `dd66af996` the [fixture emission audit](runtime_g4_fixture_emission.md) left 73 positive lowered IR entry projects without explicit PHS collection syntax or using Python. A disposable scan of prepared expression types found variadic integer pack use in `flow_guard` and `flow_pack`. Of the 73 projects, 71 emitted through production C++ and LLVM. The scan only visited prepared expressions linked to their syntax parent. Absence of such an expression cannot rule out collection fields inside a library.

The other two entries use optional modules. Production encountered a parse error in `curl_module` and an unavailable `fcgi_listen` in `fcgi_module`. The installed SDK lacked these modules. These are inconclusive for collection delivery. No service workloads ran.

## Execution

Run `python3 -B compiler/tests/compiler_capabilities/standard_collections/implicit_collections.py WORK --jobs 3` on demand using the SDKs published for `fields.py`. Each program has an independent exit code, stdout and stderr expectation. Only the eleven named service-free workloads execute. The checkout compiler builds production programs. Isolated compiler copies consume both published SDKs in both emitters and the test checks their link inputs.

The gate includes the two pack fixtures, JS and C++ temporary split results, Python inferred vectors, PHP split, filter, map, unpack, writable CSV traversal and destructuring, typed file calls, closure dependencies, signature interning, header expansion and the compiler mirror's file publication and relinking proof.

On dev002 the baseline passed 8/11 production C++, 11/11 production LLVM and 44/44 installed pairings. C++, JS and PHP nested writes failed to compile in production C++. After `$rows = vector_filled(3,explode(",","a,b,c"));`, the write `$rows[1][1] = "x";` attempted to pass a native row vector to a sequence-only slot helper.

Two related probes outside the execution gate still differ at baseline. Direct traversal of `vector_filled(3,explode(",","a,b"))` and `array_map(fn($items):int => count($items), $rows)` fail production lowering and pass installed SDK emission. These observations concern emission only.

## Verification

The production C++ emitter now uses the native wrapper's existing checked slot accessor for a native slot selection. The generated PHP-flavor example binds a reference to the checked row. The original source vector and sibling rows keep their values. The SDK and LLVM paths are unchanged. Replaying all cases on dev002 passed 11/11 for each emitter in production and for each of the four installed provider and emitter pairs, 66/66 overall. The existing `census.py --match '^str\.split$'` case also passed in all six configurations.
