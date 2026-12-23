# Historical buffer reference

These 20 fixtures are byte-for-byte selections from `8b8affd7b4d5f667647e207cd6e9e99bb8a27f17:specs/planning/benchmarks/`. The subpaths are preserved. Compare any file with `git show 8b8affd7b:specs/planning/benchmarks/<subpath>`. The original build scripts, contract in `specs/buffer_storage.md`, compiler changes and raw measurements remain in that commit.

- `shared_vector_int/authored` contains the growth and checked-access algorithm and workloads. Its concrete buffer depended on the old vector. The typed and handwritten controls show the comparison layouts.
- `authored_integer_hash` contains checked slots, 16-lane probing, hashing, deletion, matched lookup and traversal fixtures, and the insertion-ordered Abseil comparison. The vacant entry and bitmap are historical choices. Do not infer a requirement that every element be default constructible.

These fragments include inputs for generated harnesses and require the old experimental intrinsics. They are outside the build. Use them as controls when porting to the current [runtime composition roadmap](../../specs/planning/unified_generics/runtime_roadmap.md).
