# Full language surface audit · action backlog

Doc Status: planning

The Simple C++ comparison surface is PHS, its PHP flavor. JavaScript comparison examples focus on ES2015 and newer features. Prototype-oriented JavaScript designs are outside scope.

**Deliverable of this checkpoint:** a work list for six independent inventories and a common set of investigations. All actions below are open. The pilot supplies starting evidence for selected cases. Coverage is complete only after the inventories reconcile with the primary references.

The [remaining-work proposal](remaining-backlog.md) sizes the outstanding work from the current evidence. The actions below retain the original audit scope.

## Establish six independent inventories

For each action, pin the language edition/version, reference revision or retrieval date, compiler or interpreter version, and relevant modes. Walk the reference contents down to individual author-visible constructs and guarantees. Use one ledger entry per distinct feature, with fields for language, section link, feature, action ID, evidence, and disposition. Split headings that contain multiple features. Map synonymous constructs to a common case and retain all source entries. A feature found first in a comparator gets the same review as one found first in PHS.

| ID | Inventory action | Starting sources and cross-checks |
|---|---|---|
| I1 | Enumerate PHS contracts, then reconcile with parser entry points, preparation diagnostics and fixtures. Mark specified, admitted, and executable separately. Confirm PHP-flavor availability wherever a contract covers multiple frontends. | [Specification map](../../spec_map.md), [frontend contract](../../compiler_frontends.md), [authoring guide](../../authoring_guide.md), [compiler docs](../../../compiler/docs), [compiler tests](../../../compiler/tests). Include every active language contract even if the map has no direct link. |
| I2 | Index ECMAScript syntax, scripts/modules, observable abstract operations, built-in protocols and applicable normative annexes. Tag strict-mode differences, legacy and host-dependent behavior. Include coercion, property descriptors, proxies, iteration, promises, regular-expression grammar and shared memory. | [ECMAScript specification](https://tc39.es/ecma262/). Pin a published edition for comparisons and label subsequent draft additions independently. |
| I3 | Index Python grammar, data and execution models, import rules, statements, expressions, coroutines and annotations. Cross-reference the typing specification, including structural types and narrowing. Distinguish runtime checks from checker conventions. | [Python language reference](https://docs.python.org/3/reference/), [typing specification](https://typing.python.org/en/latest/spec/index.html). |
| I4 | Walk every PHP Language Reference chapter and its subheadings, including types and juggling, references, classes, traits, enums, generators, fibers, attributes, errors, namespaces, special variables and contextual behavior. Identify version-specific features such as property hooks. | [PHP Language Reference](https://www.php.net/manual/en/langref.php). Start at PHP 8.5 for comparability with the compiler host and record later stable additions separately. |
| I5 | Index Rust syntax, items, types, patterns, name resolution, traits, lifetimes, macros, attributes, memory model, const evaluation, unsafe operations, ABI, and edition-dependent behavior. Distinguish stable and gated features. | [Rust Reference](https://doc.rust-lang.org/reference/), [Edition Guide](https://doc.rust-lang.org/edition-guide/). |
| I6 | Walk both the Swift language guide and grammar reference. Include value/reference semantics, protocols, extensions, initialization, ARC, ownership, isolation, generics, opaque and boxed types, property wrappers, builders and macros. Reconcile implemented features missing from the book against the selected toolchain. | [The Swift Programming Language](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/), [Swift Evolution proposals and implementation status](https://www.swift.org/swift-evolution/). |

## Investigate capabilities

Each action owns an observable question. Run it against all six inventories, then choose the clearest scripting and systems examples for the published row. Names in the examples below are prompts to investigate. They imply no verdict about PHS. Add an action if an inventory feature has no owner.

| ID | Action | Example or completion evidence |
|---|---|---|
| A01 | Establish author entry points, scripts, top-level code, entry functions, arguments, stdin and exit status. | Run a PHS program supplied on stdin in one command, plus a malformed program. Record command provenance, output, diagnostic location and exit codes. See runner case below. |
| A02 | Inventory lexical rules and syntax boundaries. | Compare identifiers, keywords, Unicode, whitespace, comments, statement termination, escaping, raw/multiline literals, interpolation and embedded expressions. Show one ambiguity resolved by each grammar. |
| A03 | Trace names, declarations, binding, scopes and initialization. | Shadow a binding, capture it, read it before initialization and change a default. Cover visibility, hoisting, static storage, constants, local inference and explicit annotations. |
| A04 | Inventory scalar, composite, dynamic and special values. | Track width, signedness, overflow, floating values, booleans, text/bytes, symbols, tuples, unit, bottom, null and undefined across an assignment and a call. |
| A05 | Audit operators, casts, conversion and evaluation. | Trace side effects through a short circuit, chain, compound assignment, comparison and overload. Include precedence, equality, identity, truthiness, implicit conversion, checked failure and short-circuit assignment. |
| A06 | Model records, classes, fields and object creation. | Build a domain object with required and optional data. Compare constructors, member initialization, accessors, setter visibility, immutability, initialization safety, indexing and dynamic properties. |
| A07 | Model abstraction, dispatch and reuse. | Replace a concrete implementation behind a public contract. Cover interfaces/protocols, inheritance, traits/mixins, delegation, method resolution, overriding, static dispatch, extension methods and conformance conflicts. |
| A08 | Trace general-purpose types and generic constraints. | Express a reusable operation that preserves its input type. Cover generics, variance, bounds, associated types, inference, aliases, structural/nominal typing, unions/intersections, opaque/existential types and type narrowing. |
| A09 | Model absence, alternatives and partial data. | Trace one real producer through one real consumer. Exercise omitted, null, zero and failure. Compare nullable types, sentinel values, discriminants, payloads, optional chaining and coalescing. Keep C4 open until a project supplies the contract. |
| A10 | Audit conditions, loops, pattern matching and control transfer. | Extend a closed expression family. Inspect current dispatch and missing-case diagnostics separately. Include binding patterns, guards, destructuring, fallthrough, labels, early exit and loop completion. |
| A11 | Compare collection construction, access, mutation and traversal. | Preserve key identity, order, failure policy, alias visibility and mutation during traversal. Include slicing, ranges, unpack/spread, comprehensions, iteration protocols and writable iteration. |
| A12 | Inspect function boundaries and overload selection. | Change a parameter or result. Cover positional/named/default/variadic arguments, callable types, overload resolution, receiver modes, reference returns, multiple results and evaluation order. |
| A13 | Follow closures, callbacks and deferred execution. | Store a callback past its defining scope. Trace capture by value/reference, receiver binding, escaping rules, callable identity and capture lifetime. |
| A14 | Trace copying, borrowing, ownership and cleanup. | Return a view, attempt mutation through a reader, and leave via an early return. Cover moves, shared/weak references, destructors, finalizers, context managers, defer, disposal and deterministic cleanup guarantees. |
| A15 | Trace error and recovery paths. | Carry a domain error through two calls. Include exceptions, result types, propagation, catch selection, cleanup, assertions, traps and recovery after partial initialization. |
| A16 | Audit suspension, generators, concurrency and isolation. | Stop iteration early or cancel suspended work. Trace yields, delegation, async iteration, tasks, actors, sendability, sharing, synchronization and observable scheduling guarantees. |
| A17 | Trace modules, imports, visibility and program composition. | Split declarations across files and rename an export. Cover namespaces, reexports, access boundaries, cycles, conditional compilation, package-level language rules and initialization order. |
| A18 | Audit compile-time and dynamic metaprogramming. | Express a declaration-derived operation. Cover reflection, attributes/decorators, macros, property wrappers, compile-time evaluation, generated declarations, runtime evaluation and PHS expression providers. |
| A19 | Inventory low-level, interoperation and representation contracts. | Move a value across a native boundary. Inspect layout, packing, alignment, pointers, unsafe operations, ABI, lifetime preconditions and implementation-defined behavior. |
| A20 | Reconcile language-defined protocols and specialized syntax. | Follow an actual operation through protocol hooks. Account for Python descriptors and context managers, JS proxy traps and tagged templates, PHP magic methods, Rust operator traits and Swift literals/key paths. Attribute sugar and enforcement separately. |
| A21 | Read two complete workflows and their edits. | For the compiler and OpenM3 separately, trace construction, transformation, failure and consumption across files. Change one requirement and record the affected call sites and diagnostics. Link findings back to the atomic cases. |

### Runner case for A01

An installed command named `scpp` on this host identifies itself as Prism++ in its help. Establish the launcher for this checkout before using any runner as PHS evidence. The following is the desired author experience with illustrative spelling:

```sh
scpp - <<'PHS'
echo 6 * 7;
PHS
```

Accept a documented equivalent one-command invocation. Check for stdout `42` and success, then supply invalid PHS and check for a source diagnostic and failure. Once verified, use it for suitable examples. If the current compiler lacks the entry point, record the tooling gap with reproduction evidence. Implementing a runner would be a separate change.

## Close the inventory and publish

- **R1 · Reconcile in both directions.** Every reference entry maps to a scored task, an unscored magenta design, a documented equivalent, an unresolved question, or a specific scope disposition. Classify host APIs, unrelated library catalogs and internal specification machinery explicitly. Include author-visible behavior reached through a language protocol. Publish counts and unmatched entries by language; revisit every unmatched entry before claiming coverage.
- **R2 · Validate comparisons.** Use the same input states, required effects, failure policy and ownership assumptions. Record any meaningful mismatch. Check PHS against the owning contract and focused positive/negative evidence. Label comparator examples as executed or reference-based. Separate language guarantees from compiler defects and runner limitations.
- **R3 · Publish category tables.** Begin each scored row with its color, include PHS and the clearest comparator from each group, and justify the score. Publish language-specific design ideas separately in magenta without scores. Cross-reference the six inventories so a language remains discoverable when another supplies the displayed example.
- **R4 · Review conclusions.** Provide a verdict for each project, recurring friction by consequence and frequency, and remaining unknowns. Keep helper/API opportunities for the later pass.

Suggested execution order: inventory all six references first, establish A01, then group A02–A20 by shared examples. Run A21 after representative constructs have evidence. Use R1 throughout and R2–R4 to close. Coverage determines case count.
