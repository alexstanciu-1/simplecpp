# Runtime public header boundary

Doc Status: supporting

Public headers expose the smallest usable contract. Keep formatting, IO, storage,
error construction and other implementation dependencies in compiled runtime
sources. Generated application units include the relevant public header and call
its API; they must not carry duplicate nontrivial runtime implementations.

- Include only what declarations or deliberately public definitions require.
- Prefer forward declarations where they honestly suffice. A public header must
  also compile by itself; callers must not depend on include order.
- Templates, constexpr and deliberately inline operations may require definitions.
  Document that choice; it does not justify unrelated transitive includes.
- Review the transitive include closure, not only the header's immediate includes.
- Test behavior and isolated header use. For build-time changes compare fresh builds
  of the same source and separate instrumentation from ordinary timing samples.
- Generated headers are authored through the API generator/templates. Do not patch
  generated publications as the source of truth.

## Generated runtime bindings

The [canonical library interface](authored_libraries.md#canonical-library-interface)
owns the semantic and physical mapping. Generate internal C declarations and
the C++ runtime facade from that mapping. Keep handwritten native implementation
behind validated declarations. A binding may adapt names, references, result
storage and RAII to the host language while preserving the published operation.
Ordinary Simple C++ consumers read the interface directly and need no C++ parser.

Qualify the internal C declarations with a C compiler and the facade with a C++
compiler on the target. Check each header in isolation. Link representative C++
and LLVM consumers to the same provider generation and compare success, failure,
ownership transfer and cleanup. Verify symbol ownership and reject mismatched
packages before use. Publishing internal declarations does not grant a public
foreign interface.

## Current output boundary

The generator always publishes the core output declaration group, independent of
optional modules. Runtime metadata selects its provider submodule; the default is
`scpp/output.hpp`, including only `<stddef.h>` and `<stdint.h>`:

```cpp
void scpp::echo_bytes(const char* data, ::size_t length);
void scpp::echo_int(::int64_t value);
```

When strings are published, the output header also forward-declares `scpp::string`
and declares `void scpp::echo_string(const scpp::string&)`. Its compiled
implementation borrows the string and writes its exact byte span through `echo_bytes`.

The C scalar headers avoid pulling libc++ template helpers into the public include
closure. The byte buffer is borrowed during the call; a zero length permits an empty buffer.
Integers use locale-independent decimal formatting. Calls add no separator or newline.
`runtime/src/output/output.cpp`, compiled into `scpp_runtime`, owns formatting,
stdout writes and exception construction. `<charconv>`, `<cstdio>`, `<system_error>`
and `<stdexcept>` remain private implementation dependencies. Native parameter types
form the backend boundary; this does not add native types to source language syntax.

This preserves the earlier bounded echo helper behavior, including buffered stdout:
a short write throws, but a failure deferred until a later flush is not diagnosed by
this API. There is no new automatic flush policy. The remaining source-language
work is tracked in [echo debt](planning/echo_debt.md); the authoritative output
semantics remain [output_v0_2](output_v0_2.md).

## Structural output

The runtime publication can select `"structural_encoder": true` to expose
`scpp/encoder.hpp`. The default runtime selects it. A JSON encode publication
also requests this dependency. Its scalar writes follow the runtime's published
value types, boxed families and nullable carriers. Numeric and boolean values
pass by value; strings, boxes and nullable values are borrowed for each call.
A JSON writer accepts the subset selected by its JSON operations. The native
boxed export probe links only the application runtime.

## Structural input

The default runtime selects `"structural_decoder": true` to publish
`scpp/decoder.hpp`. A JSON decode publication also requests the interface.
With boxed scalar dispatch, each published boxed family offers a synchronous
`with_decoder(output, consume)` native call. The cursor reads object fields
in entry order and requires list keys to be consecutive integers starting at
zero. An empty container can serve either role. Scalar reads require the
exact boxed kind. The cursor retains its active containers and borrows the
current field name until the next traversal operation. It accepts up to 128
open containers. A shape or scalar mismatch throws `std::invalid_argument`
with its field and element path.

## Metadata-owned declaration providers

`runtime.json` owns `submodules` (module, header, direct `requires` providers and
`requires_exports` semantic type dependencies). Declaration groups own placement:
`scalar_providers.core` and `.numeric` select the scalar groups; string, output and
checked conversions each select their provider. Compiler bindings reference type
exports or declaration groups rather than duplicating those paths.

The default scalar partitions are `scpp/core/scalars.hpp` and
`scpp/numeric/scalars.hpp`. Core membership comes from `core_integers`, value records
and the floating record. Optional integer widths remain in the existing `numeric`
module and are emitted only when selected. Both headers contain declarations only,
with no implementation or STL includes. Aliases follow their selected target's
provider. An unselected scalar group emits no header.

`scpp/conversions.hpp` remains separate. Its dependencies come from the source/result
identities of actual published helper signatures. Selected string parsers retain a
concrete string forward declaration, avoiding a scalar/string include cycle. String
formatting dependencies likewise follow selected casts, not all enabled capabilities.
Publication preparation combines these requirements with catalog edges, validates
cycles and published dependency availability, and records the effective nodes,
closures and selected providers in `prepared.json`. The assembler consumes that
resolved graph without adding dependencies. Scalar-only preparation finalizes its
own demand; runtime preparation finalizes after all families are prepared.
Compiler header queries remain generated code: application compilation does not
read runtime metadata or traverse this publication graph.

`scpp/numeric.hpp` remains a native convenience aggregate of selected scalar
providers; `short_names.hpp` retains its explicit imports. Neither is a compiler
blanket include. The old `integers.hpp` and `values.hpp` are retired without forwarding
shims. Publication `headers.types`/`headers.values` are rejected as obsolete; scalar
paths have one metadata owner. CMake obtains managed header outputs through the same
provider resolution, and tracks metadata/publication changes for reconfiguration.

String and output groups may share a provider; scalar groups remain independent.
String publication requests no longer need a header field. A supplied legacy field
must agree with its provider. The handwritten output implementation includes the
stable generated private `output_provider.hpp` bridge. The compiler retains per-file
include collection through generated header queries.

The provider graph covers core, numeric, and the optional filesystem declarations.
Other runtime families retain their existing renderers, with includes adapted to
the relocated scalars.
See the [partition plan](planning/runtime_submodule_partitioning.md) for verification
and deferred work.

## Entry target boundary

The fixed core header `scpp/entry.hpp` exposes `SCPP_REQUIRE_ENTRY_TARGET(digits)`
and `scpp::entry_exit_checked(int64_t)`. Generated entry code includes that public
header and invokes the macro with the prepared target's value-bit count. The macro
owns the static assertion and diagnostic; the small constexpr bit-count helper
checks the consuming compiler's `INT_MAX`, without assuming no padding bits.
Its definition is intentionally public because the check must happen at compile time.

Only `<limits.h>` and `<stdint.h>` enter this header's include closure; no STL
limits or exception headers enter generated application code. The checked conversion
is compiled into `scpp_runtime` and throws for values outside the actual native int
range. Proven conversions remain simple casts chosen during preparation.

All includes emitted by the compiler must name existing `scpp/` public headers.
The native output integration test checks that rule for every emitted source unit
across all three flavors; private runtime paths and direct standard-library includes
are rejected. Native test harnesses may still include standard headers for testing.

## Native integer arithmetic boundary

`scpp/arithmetic.hpp` is a generated core compiler-facing ABI exposing
`int64_divide(int64_t, int64_t)` and `int64_remainder(int64_t, int64_t)`. It includes
only `<stdint.h>`. Compiled `runtime/src/numeric/arithmetic.cpp` delegates to the
existing private scalar semantics for zero-divisor checks and native arithmetic.
It does not add signed-overflow checks. Compiler lowering emits ordered snapshots
before invoking these functions; plain addition/subtraction/multiplication need no
runtime include. The isolated-header proof is `tests/arithmetic_runtime.py`.

## Representation-independent type exports

`type_exports` lists existing canonical identities, public `name` spellings and an
owning `declaration_group`. The planner checks unique declaration ownership and
resolves `scpp::` names and providers once. Names must already be declared for that
identity, including existing aliases such as byte; exports do not invent declarations
or admit new source types. Scalar and movable string exports use this same model.

The include planner knows nothing about classes versus native aliases, constructors,
extraction members or conversion admission. Existing lowering strategies retain
those responsibilities. Native scalar aliases are already integrated; partitioning
changes placement and dependencies, not their implementation or source semantics.

## Publication-resolved vector exports

The vectors declaration group joins the provider assembler. `vector.provider` owns
placement; validated publication specializations supply its concrete type identities
and exports. Count, boolean and element identities supply actual public dependencies.
No second metadata specialization list is required. Type-export lookup on the
prepared runtime plan now yields each concrete vector's C++ symbol and provider.
Compiler generation consumes these exports for [vector type resolution](../compiler/docs/vector_types.md).
The first [vector value operations](../compiler/docs/vector_operations.md) use these concrete bindings. See [the vector contract](vector_slice.md).

## String prefix predicate

The PHP free function `str_starts_with`, JS member `startsWith` and C++ member
`starts_with` share the same byte-prefix contract. The catalog entry's
`direct_provider` selects the native declaration for lowered calls. Its default
header, `scpp/str/starts_with.hpp`, declares the predicate with two const string
references and depends only on the scalar provider for its boolean result.
A caller constructing a string literal also requests `scpp/string/type.hpp`.
Existing native consumers can include the aggregate `scpp/string.hpp` or a flavor
header explicitly. The checked-byte scanner requests its view definition separately.

The predicate body and private byte access stay in the compiled runtime. To permit
cross-unit inlining with Clang, compile the caller and runtime archive with
`-O2 -flto=thin` and link them with ThinLTO. LLD on ELF supports incremental
backend reuse with `-Wl,--thinlto-cache-dir=<directory>`.

## First-match byte search

The native `scpp/str/find.hpp` provider publishes two overloads. The two-argument
form starts at byte zero. With an explicit offset, the generated JS and C++ calls
supply their metadata-selected policy as a trailing constant after the source
operands. PHP uses `scpp/php/strpos.hpp`, which performs the signed-offset search
and converts the exact −1 miss to the false state. A successful offset of zero
is a present integer. Its concrete result type has a separate declaration
provider, also included by the aggregate carriers header. Its existing storage
and lifecycle apply to both forms. [LLVM and performance evidence](../tests/strpos_benchmark/README.md)

## String storage ABI

The native string object occupies 24 bytes. Its public header exposes
`scpp::string::inline_capacity` (22 payload bytes) and `value.is_inline()`.
Construction selects storage by byte length. The inline form keeps an explicit
length and a trailing NUL, including for binary strings with embedded NULs.
Append promotes to private heap storage when the result exceeds 22 bytes.
Clear and moved-from values use the empty inline form. Both forms pass borrowed
bytes to the runtime through a private view. The layout change requires a
coordinated rebuild of native consumers and runtime archives.

The `inline_terminated_bytes_v2` provider stores one authored StringStorage
owner at offset zero, aligned to eight bytes. The buffer owns its tag and
allocation. Public code queries the active form through the provider.
Neither identical size nor identical inline capacity grants compatibility
with earlier profiles. Native modules and generated clients must agree on
the selected profile. A fresh copy selects storage from live extent and
publishes only after successful construction. A move transfers capacity.

## Joined segment lowering

Ordinary generated units, including vector consumers, have no MT header dependency.
With MT enabled, vector and hash declarations forward-declare the launch job for private
storage access. A worker or helper that takes a segment uses `scpp/mt_segment.hpp`
for checked vector indexing, live hash traversal and counting. The same header declares the two-integer
`segment_range` and the `balanced_range` helper. Its only includes are `stddef.h` and `stdint.h`.
A unit lowering `mt_join` uses `scpp/mt_segments.hpp`, which includes the segment
header and declares the job descriptor, borrow operations and joined call.
Batches with a per-entry cap also supply the iteration count and worker limit for each written entry.
Admission validates the whole batch before dispatch. For each hash backing it
sorts the granted logical endpoints and walks the live bitmap once up to the
last endpoint. Workers receive physical bounds and borrow keys and values
directly from storage. Pool state, synchronization and failure handling live
in the runtime source.

## Generated application vectors and hashes

The collection recipes import installed `scpp/` contracts. Generated application
support headers contain the typed operations needed to construct, read, move and
destroy application values. A dedicated placement argument allows construction
in a supplied slot without publishing the standard allocation header. The
compiled runtime owns allocation, hash bucket management, rehashing and exception
construction. Native callers observe the same exception types and messages.

The default `collection_public_boundary` test renders both application support
headers and compiles them in isolation with Clang. It also checks the vector
descriptor, cursor and typed hash storage. The dependency list from `-M` may
contain installed collection contracts and the toolchain's include closure for
the existing scalar ABI (`<stddef.h>` and `<stdint.h>`). The test disables
standard C++ include directories and uses no PCH.

This check covers the collection path. Separate public contracts still expose
library types, including structural encoding (`std::string_view`), decoding
(`std::span`), the position index's direct-address table (`std::vector`),
coroutines, and explicit native catches of `scpp::ValueError`. Moving those
boundaries requires replacing or preserving the corresponding caller-facing
operations. Application code that merely uses a collection no longer has to
include the native exception class.
