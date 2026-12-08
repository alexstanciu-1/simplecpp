# Application-defined vector elements

Doc Status: supporting

The first application specialization slice admits `vector<Record>` local values and by-value function/method signatures in
all three flavors. Empty construction, append, checked indexed reads/replacement,
count/empty and ordinary vector copying reuse the existing collection protocols.
The element retains its normal storage semantics: structs are copied inline; bare
classes use required shared owners, and `vector<?Player>` can store an empty owner. Copying a vector copies its storage, while copied
class owners and shared fields preserve their existing object identity.

```php
struct Point { public int $x = 7; }
$points vector<Point> = [];
$p Point;
$points[] = $p;
$copy = $points;
$q = $copy[0];
$q->x = 9;
$copy[0] = $q; // $points still contains x = 7.
```

The generated application vector inherits checked slot access from the shared typed
base. Its traversal functions read the slot on an lvalue and copy it before advancing.
Application vectors and hashes use the same typed iteration output to construct,
replace and destroy the copied value during ordinary and suspended traversal.

For a project vector of class handles, the concrete vector header directly includes
the complete handle and the common storage implementation. This permits copying,
traversal and destruction without including the class payload layout. Hashes of
class handles with runtime scalar keys use the same publication rule.

A `?vector<Node>` can return absence or a present vector, including an empty one.
Returning an existing vector preserves a snapshot of its slots. Replacing a source
slot leaves the returned handle pointing to the same node.

## Ownership and preparation

Type arguments resolve through the ordinary application lookup and stable symbol
watches. Each canonical element value type lazily owns its vector specialization. Required and optional
class handles keep distinct element contracts. This follows the existing declaration-generation lifetime rather than
adding a session-global registry that could retain obsolete ASTs. The specialization
retains its non-owning element link and deterministic native name; it copies no field,
method, constructor or AST data. Unchanged source and prepared facts remain reusable.

The vector compiler handler is generated from the same template and validated member
bindings as runtime vectors, with the canonical element supplied to its constructor.
Preparation still visits each operand once and calls the element's existing conversion
handler. Collection lowering now passes the existing private conversion-adapter context
through append/store handlers, including class upcasts; it introduces no conversion matrix.

## Concrete generation and publication

`cpp_concrete_type` implements the common `Scpp\Api\ConcreteType` interface over a
settled compiler type. It exists only during private lowering. The generator's
storage-to-recipe selection supplies the same `collections/vector` recipe used by
runtime types. Recipe parameters specify the private access name, helper namespace
and inline definition prefix; runtime output remains unchanged.

Concrete definitions are guarded application-owned headers, included after complete
element declarations through the existing source adapter mechanism. This first slice
uses inline definitions rather than introducing another native publication queue.
The shared `Cpp_Concrete_Collections` publisher consumes generated
`application_collection_type` contracts for vector and hash. Recipe-owned application
assembly and helper declarations keep family details outside the publisher.
Cross-source demand deduplicates by stable identity and the App namespace. Existing
source-adapter retention, depfiles and manifest cleanup handle reuse and removal.
Separately compiled specialization bodies are a future build optimization.

The generated implementation reuses the runtime's untyped buffer helper source and
concrete lifetime recipe. Application code does not include a private runtime header.
Capacity is raw storage: growth never invokes an element's user constructor. Copying
uses ordinary copies, and all native recipe assertions remain in place. Each nominal application vector uses a thin wrapper over the shared C++
application vector template. The compiler selects the slot type from prepared facts.

## Boundaries and proofs

Nested collections, explicit shared/weak element spellings and enums remain separate slices.
Writable parameters use the [common reference binder](collection_references.md); property,
element and temporary reference arguments remain rejected. Existing runtime specializations retain their capabilities.

`application_vectors_native.py` verifies Clang and GCC in all flavors, including
required constructors, heap-backed string copies, class/shared-field identity, growth,
class upcasts, typed copies, no-op reuse, element-layout edits, deletion, failed edits,
recovery against fresh compilations, source-demand deduplication/retirement and App
namespace changes. Its `--memcheck` option adds ASan/UBSan and leak checks. Instrumented
O2/g0, Ninja8/mold timings separate PHP work, native wall, frontend, LLVM and link work.

## By-value signatures

Functions and methods reuse ordinary argument binding, exact-type conversions and return
preparation. Passing a vector copies its storage; inline elements copy independently,
while class elements and shared fields keep their object identity. Native returns retain
the existing value/move behavior. No new AST nodes or retained preparation facts are needed.

Signature dependency discovery yields the concrete vector and its nominal element. Public
callable headers forward-declare the vector; record member signatures do likewise, so a
method on Point may accept vector<Point> without a recursive header definition. Each
caller/callee source requests the same recipe through existing adapter publication, after
complete element layouts/owner definitions and before executable bodies. Native payload
member signatures qualify the concrete type with the configured application namespace.

`application_vector_signatures_native.py` tests function forwarding, struct and class
methods, independent copies, shared identity, cross-file signature/element edits, deletion,
retry and recovery against fresh builds in all three flavors with Clang and GCC. It also
checks no-op reuse and configured/disabled application namespaces, and records stage timings.

## Application-defined traversal

Value/keyed foreach uses the common traversal protocol, including inside yield producers.
Required element constructors are supported: the concrete recipe provides an initially
empty output slot and copy-constructs the selected element only after a successful advance.
See [foreach output storage](foreach.md#construction-aware-output-storage).
