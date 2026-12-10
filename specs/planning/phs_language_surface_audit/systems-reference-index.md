# Rust and Swift reference reconciliation

Doc Status: planning

These assignments locate feature-level work in the backlog. Record edition or language mode for each result. A language guide that tracks a newer release can inform the inventory while individual examples still require a matching toolchain.

## Rust

| Reference area | Audit actions |
|---|---|
| Notation, lexical structure and source files | A01–A02. Comments, Unicode names, raw identifiers, tokens, editions, shebangs and source encoding. |
| Crates, source files, modules, items and visibility | A03, A06–A08, A12, A17, A19. Item scope, namespace lookup, imports, reexports, associated items, trait implementation coherence, static storage and foreign declarations. |
| Statements and expressions | A03, A05, A09–A16. Place versus value expressions, blocks and control flow, call and method lookup, operator traits, closures, capture, temporary scopes, async and await. |
| Patterns | A09–A10. Refutability, binding modes, destructuring, or-patterns, ranges, guards and exhaustiveness. |
| Types, trait bounds and parameters | A04, A07–A09, A12, A14, A19. Layout, inference, lifetimes, const generics, variance, coercion, DSTs, associated types, trait objects, opaque types and higher-ranked bounds. |
| Attributes, macros and conditional compilation | A17–A18, A20. Declarative matching, hygiene, procedural expansion, derive, cfg and build-sensitive behavior. |
| Memory allocation, destruction, unsafety and linkage | A14, A15, A19. Drop scopes, partial initialization, unwind, validity, aliasing, unsafe blocks and traits, ABI and representation attributes. |
| Constant evaluation and associated language primitives | A05, A18, A20. Const contexts and evaluation errors, language-defined operator/disposal/suspension protocols. General library APIs belong to the helpers pass. |
| Edition differences and unstable features | Cross-check the selected edition against the guide and record unstable features separately with their gates. |

[Rust Reference](https://doc.rust-lang.org/reference/), [Edition Guide](https://doc.rust-lang.org/edition-guide/), [Unstable Book](https://doc.rust-lang.org/unstable-book/).

## Swift

| Reference chapter or guide area | Audit actions |
|---|---|
| Lexical structure | A02, A04–A05. Token boundaries, operator fixity and whitespace, raw identifiers, interpolation, extended delimiters and literal inference. |
| Types and generic parameters | A04, A07–A09, A12, A14, A16. Tuples, optionals, associated types, conditional conformance, generics and packs, opaque and boxed types, lifetime and isolation constraints. |
| Expressions | A05, A09, A11–A13, A15–A16, A20. Optional chaining, type casts, closure capture, operators, subscripts, key paths, try and await. |
| Statements and patterns | A03, A09–A10, A14–A17. Bindings, guard, labeled transfer, pattern matching, switch exhaustiveness, defer, error handling and conditional compilation. |
| Declarations | A01, A03, A06–A08, A12, A14, A17–A19. Top-level code, access control, overloads, modules, extensions, properties, initializers, deinitializers, protocols, entries, operators and precedence groups. |
| Attributes | A06, A16–A20. Availability, isolation, calling conventions, wrappers, result builders and macros. |
| ARC and memory safety guide | A14, A19. Strong/weak/unowned references, cycles, capture lists, exclusivity and consuming/borrowing modes. |
| Concurrency and error handling guide | A15–A16. Typed throws, rethrows, async sequences, structured tasks, cancellation, actors and sendability. |
| Grammar summary and Swift Evolution | Cross-check syntax against the grammar. Match accepted proposals to implemented release and mode before assigning current behavior. |

[Swift language reference](https://docs.swift.org/swift-book/ReferenceManual/), [Swift book](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/), [Swift Evolution](https://www.swift.org/swift-evolution/).

Magenta candidates include Rust macro hygiene and Rust lifetime bounds, and Swift result builders and actor isolation. The enum payload example in the pilot applies to both languages.

## Ownership feature ledger

| Language and feature | PHS disposition |
|---|---|
| Rust Copy versus move from a place | A14. R1 and E3 demonstrate value copies. U1 demonstrates a distinct noncopyable owner with an explicit transfer and a runtime-empty source. |
| Rust lifetimes and mutable reference exclusivity | A14. O1–3 establish a same-origin PHS subcase and negative cases. Full exclusivity and named lifetime bounds require independent comparisons. |
| Rust drop scopes and partial-move cleanup | A14–A15. X1–2 cover PHS finally, which is an explicit control-flow region. Y1–2 verify nested destructor scopes and prohibited direct invocation. Y3 verifies field destruction and preservation of the assignment target after partial initialization. [Rust field moves, repair and parent drop](#rust-partially-initialized-owners-and-field-destruction). |
| Swift value versus reference assignment | A06/A14. PHS R1 verifies independent scalar fields in a struct. U2 verifies shared handle ownership and weak expiry. |
| Swift weak and unowned references, strong capture cycles | A13–A14. U2 verifies weak expiry. The ARC capture ledger verifies an explicitly broken closure cycle and an expired unowned capture. |
| Swift exclusivity, inout and ownership modifiers | A12/A14. C5 and O1–3 cover read-only and same-origin references. WB1–3 verify field writeback. Swift 6.2.3 diagnosed overlap of a local at compilation and overlap through distinct handles to one field at runtime. U7 compares the inline record boundary with Swift’s executed `~Copyable` declaration. Swift 6.2.3 also checked borrowing twice, mixed borrow and consume, partial field transfer and use after consumption. [Ownership controls](cases.md#swift-noncopyable-parameter-and-member-controls). |

[Rust expression moves and copies](https://doc.rust-lang.org/reference/expressions.html#moved-and-copied-types), [Rust destruction](https://doc.rust-lang.org/reference/destructors.html), [Swift ARC](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/automaticreferencecounting/), [Swift memory safety](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/memorysafety/).

## Swift effects and isolation ledger

| Swift feature | PHS disposition |
|---|---|
| Typed throws and ordinary throws | A12/A15. N2 verifies a typed result value carrying a shared exception with explicit forwarding. A Swift typed throw constrains the thrown type in the signature. EX4 verifies the cross-module provider edit in PHS, Python and Swift 6.2.3. Swift 5 and 6 language modes both rejected the incompatible throw at its source. |
| async functions and suspension | A16. S1 verifies direct await; S2–3 cover stored tasks and cancellation boundaries. A Swift async function call and an unstructured task handle have different behavior. |
| Structured child tasks and groups | A16. CT1 compares a bounded finite PHS job set. Dynamic child creation, scoped cancellation and group error behavior need separate cases. |
| Actor isolation and reentrancy | A07/A16. Compare statically isolated mutable state and state changes across await. PHS CT1–2 grant writes to selected disjoint segments and verify overlap rejection before dispatch. |
| Sendable values and closures | A13/A14/A16. Compare transfer across concurrency domains independently of local closure lifetimes. F1–2 and CT1 are evidence for bounded PHS capture policies. |
| Main actor, global actors and isolation annotations | A16/A18. Keep execution-domain contracts separate from request scheduling and thread selection. |

[Typed throws](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0413-typed-throws.md), [Actors](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0306-actors.md), [Structured concurrency](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0304-structured-concurrency.md), [Sendable](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0302-concurrent-value-and-concurrent-closures.md).

## Swift type and protocol ledger

| Swift feature | Audit disposition |
|---|---|
| `any P` existential | A07/A08. SW1 verifies PHS can exchange different implementing class instances behind an interface return. Swift existential representation and eligible value types have a broader scope. |
| `some P` opaque result | A08. The implementation chooses a particular hidden concrete type. A PHS interface return guarantees what callers may do and can carry distinct implementations. Keep fixed hidden identity distinct from dynamic substitution. |
| Associated types and protocol constraints | A07/A08. Compare dependent payload types such as an iterator's element type. PHS T2 demonstrates the missing author-defined free function parameter in the tested grammar. |
| Conditional conformance | A07/A08. Compare adding an operation only when the element type satisfies a requirement. PHS runtime metadata constrains supported concrete operations. That publication policy is separate from an authored conditional conformance. |
| Protocol extensions and default methods | A07/A12. Compare member lookup under declared generic and existential types. PHS J1 uses a trait contribution with explicit override intent. |
| Tuple labels, enum payloads and pattern binding | A04/A09/A10. Compare field labels in anonymous values and typed case payloads. PHS R1 uses a named record. The enum payload design has a dedicated magenta entry. |
| Property wrappers and projection | A06/A18/A20. A wrapper can define storage-facing operations and expose a projected value. PHS P1–2 test setter access over declared fields. Computed or projected access requires a distinct example. |
| Result builders | A10/A18/A20. The compiler rewrites a result-building body using builder operations. PHS can opt a project into a separate braced expression grammar and typed factory. The scopes and input syntax differ. |
| Compiler macros and key paths | A08/A18/A20. Track syntactic expansion and typed member paths separately. PHS selectors provide a generation-time field path in MP1. MP5 verifies a typed runtime reader callback and the selector admission boundary. |

[Explicit existential types](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0335-existential-any.md), [Opaque result types](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0244-opaque-result-types.md), [Result builders](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0289-result-builders.md), [Property wrappers](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0258-property-wrappers.md).

## Rust pattern, trait and const ledger

| Rust feature | Audit disposition |
|---|---|
| Irrefutable and refutable patterns | A03/A10. Compare bindings versus guarded selection, including if-let. PHS B2 checks assignment destructuring and B3 checks the loop-binding boundary. |
| Refutable let-else binding | Rust checks that the failure block diverges and exposes successful bindings in the enclosing scope. B7 verifies the PHS early-return and typed local alternative. [Rust let statements](https://doc.rust-lang.org/reference/statements.html#let-statements). |
| Literal, range, or- and rest patterns | A02/A10. PHS C6a and K1 verify bounded label and boolean dispatch. B7 covers an endpoint match with a rest pattern. Range and or-pattern bindings remain separate. |
| Pattern binding modes and guards | A10/A14. Separate guard control flow from binding by move, copy or reference. PHS K2 and Q1 test nominal narrowing and a remaining-arm proof. |
| Exhaustiveness and unreachable arms | A10. C6b covers the missing PHS edit guarantee for a closed backed enum. Analyze wildcard policy and unreachable branches separately. |
| Inherent implementations and item ownership | Rust permits inherent implementations on nominal types defined in the same crate. PHS J4 verifies the separate typed free-function alternative for a final type in another source. |
| Orphan rules for trait implementations | Q7 compares implementing a local trait on an external Rust type with PHS's nominal declaration requirement. Rust's full local-type and uncovered-parameter rules are reference-based. |
| Overlapping implementations | Rust coherence rejects trait implementations that can apply to the same trait/type pair. PHS J1–2 test lexical trait contributions and member conflicts, a separate admission problem. |
| Blanket implementations and specialization | Reference-based and partly open. Blanket implementation overlap differs from specializing an existing generic collection type. Stabilized forms and nightly specialization require separate dispositions. |
| Associated types, const items and trait defaults | A07/A08/A18. PHS callable signatures and metadata-owned collection applications are concrete. A dependent result type or default implementation supplied by a trait needs a separate example. |
| Generic associated types and required bounds | A08/A14/A16. A lending iterator associates a family of item types with the cursor, indexed by the borrow for each call. The design table compares the receiver-borrowed case with SG3 and the PHS reference-return probe. [Rust associated types](https://doc.rust-lang.org/reference/items/associated-items.html#required-where-clauses-on-generic-associated-types). |
| Optional, higher-ranked and multiple trait bounds | A08/A14. Q2 checks the one-class/one-interface intersection case. Ordinary author-defined generics and parameterized lifetime relations remain separate. |
| Lifetime quantified over callback invocations | O4 and O5 cover two fixed PHS provenance rules. A Rust bound of the form `for<'a> Fn(&'a T) -> U` permits invocation at the lifetime of a particular local or temporary. General lifetime quantification is reference-based. [Rust higher-ranked bounds](https://doc.rust-lang.org/reference/trait-bounds.html#higher-ranked-trait-bounds). |
| Const contexts, const functions and evaluation errors | A04/A05/A18. RC1 checks folded integer dependencies and cycles. RC2 checks the unavailable ordinary function call in the tested constant initializer. |
| Const generics and associated constants | A03/A08/A18. An integer declaration consumed by a match arm is verified. An authored type parameterized by an arithmetic value and trait-associated const constraints are open. |

[Rust patterns](https://doc.rust-lang.org/reference/patterns.html), [Implementations](https://doc.rust-lang.org/reference/items/implementations.html), [Trait bounds](https://doc.rust-lang.org/reference/trait-bounds.html), [Constant evaluation](https://doc.rust-lang.org/reference/const_eval.html).


## Swift entry and module ledger

The entry controls built and ran on Swift 6.2.3 in Swift 6 mode. The import edit emitted a new provider module and typechecked the client independently.

| Swift feature | Evidence and PHS comparison |
|---|---|
| Top-level code and `@main` | EN2 compares a single selected startup declaration or file. Swift built a `main.swift` with declaration-only `Helper.swift`, then rejected an executable expression added to the helper. A separate `@main` build ran and printed 42. Combining both entry forms failed with the entry conflict diagnostic. PHS reports executable statements in a secondary source. |
| Entry call shape | The executed Swift entry used a parameterless `static func main() throws` with no result value. PHS's source entry is parameterless with a checked native integer process status conversion for a value return. |
| Command-line arguments | The Swift top-level entry read `CommandLine.arguments[1]` and printed the passed string `audit`. PHS obtains arguments through the generated native bridge and published runtime readers, as exercised by EN1. |
| Import scope and selected declarations | The client typechecked with `import func Billing.rate` and an unqualified call to `rate()`. PHS `use function Billing\rate as unit_rate` resolves a declaration into a file-local alias. |
| Module qualifier versus namespace | Swift access control treats each build target's module as a visibility boundary. PHS namespaces can reopen across selected sources, with project dependencies separately determining source visibility. See M1 and the access-control ledger below. |
| Required argument across a module boundary | Changing the emitted Billing API from `rate()` to `rate(units: Int)` made the unchanged client fail with a missing-argument diagnostic. Updating the client to `rate(units: 1)` repaired typechecking. The source change is analogous to ES1. |

[Swift declarations](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md), [Swift entry attribute](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Attributes.md), [Swift command-line arguments](https://developer.apple.com/documentation/swift/commandline/arguments), [Single-entry probe](cases.md#one-startup-body-in-a-multifile-build).

## Swift access-control ledger

The cross-module controls used Swift 6.2.3 in Swift 6 mode. The provider was emitted as a separate module with a package name and testing enabled. The client was typechecked independently.

| Swift feature | Evidence and PHS disposition |
|---|---|
| Declaration privacy | PHS confines a private field to its declaring record. Swift also grants access to extensions of that declaration in the same file. |
| File privacy | Swift `fileprivate` lets peer declarations in the same file share a helper without exposing it through the module. The PHS namespace contract defers configurable declaration visibility. |
| Module privacy and defaults | Swift defaults most declarations to `internal`. PHS project inventory and import identity are covered in M1. A normal import could not name the provider’s internal function. |
| Package privacy | Swift `package` shares a declaration across modules within one package. PHS project metadata selects sources and dependencies. The same-package client compiled its call. Changing only the client package name made the declaration unavailable. |
| Public use and external subclassing | Swift separates public use from external subclassing and overriding via `open`. PHS supports finality. The provider subclassed its public class internally. The imported client was rejected for inheriting from that public class, then accepted when it inherited from an open class. |
| Visibility of signature types | Swift requires parameter and result types to be visible wherever the declaration is visible. PHS resolves these types during preparation. Swift rejected a public function returning an internal type. |
| Narrower setters | Compare P1 and P4. Swift scopes setters independently for stored and computed properties and subscripts. PHS P4 gives descendant reads and declaring-record writes on a stored property. |
| Test access | With the provider built for testing, `@testable import` made the tested internal function visible. PHS equivalent declaration-level admission remains open. |

[Swift language guide source](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AccessControl.md), [PHS namespace contract](../../namespaces_v0_2.md).

## Rust lexical and edition boundaries

| Feature | Edition and PHS comparison |
|---|---|
| Identifier normalization | Rust's reference specifies NFC for identifiers, with ASCII-only exceptions for certain external names. LX3 verifies the PHS ASCII boundary and compares a canonical-equivalence example. |
| Raw identifiers and reserved keywords | The `gen` migration is Edition 2024 reference evidence. `r#gen` preserves the underlying name. PHS admits `gen` directly and rejected the attempted raw spelling for its reserved `match` name. |
| Guarded string and reserved hash tokens | The Edition 2024 guide reserves unprefixed guarded string forms and contiguous hash tokens. PHS uses hash comments with an attribute exception. Their grammars do not supply one common tokenization rule. Cross-edition macro token-tree behavior remains open. |
| Trivia and source framing | LX2 and LX8 provide PHS comment and initial-line evidence. The [source-framing ledger](#rust-source-framing-and-comments) records focused BOM, UTF-8, newline, shebang and comment dispositions. |

[Rust identifiers](https://doc.rust-lang.org/reference/identifiers.html), [Edition 2024 gen](https://doc.rust-lang.org/edition-guide/rust-2024/gen-keyword.html), [Edition 2024 reserved syntax](https://doc.rust-lang.org/edition-guide/rust-2024/reserved-syntax.html).

## Conditional compilation by configuration

| Feature | Evidence and PHS comparison |
|---|---|
| Rust `cfg` item selection | A false attribute predicate excludes an attached form from compilation. NI6 verifies equivalent provider selection through an explicit PHS project inventory. Rustc 1.88.0 printed 42 with the portable declaration and diagnosed the missing provider with `--cfg fast`. |
| Rust `cfg!` value expression | The macro produces a boolean and leaves the surrounding source subject to checks. Compare the tested PHS literal-false body, whose nonexistent function still caused preparation to fail. |
| Rust `cfg_attr` and configuration predicates | Rustc 1.88.0 verified that `#[cfg_attr(not(fast), cfg(any()))]` excluded an item only when `fast` was absent. PHS project source selection handles NI6, while attributes have a separate admission contract in MP3. |
| Swift compilation blocks | Swift 6.2.3 checked inactive-clause parsing and distinguished language-mode checks from compiler-version checks. A `canImport` condition selected the fallback when the named module was absent. [Execution controls](cases.md#conditional-compilation-admission-controls). In tested PHS syntax, `#if` and `#endif` are hash-comment lines, leaving the intervening call subject to preparation. |

[Rust conditional compilation](https://doc.rust-lang.org/reference/conditional-compilation.html), [Swift compilation control statements](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md), [PHS project probe](cases.md#selecting-compatible-providers-per-build).

## Rust macro expansion ledger

These are reference-based, unscored comparisons. The report's magenta macro entry covers mixed-site hygiene. MP1–MP4 cover project-specific generation and attribute handling.

| Rust feature | PHS boundary |
|---|---|
| Invocation position | Rust macro invocations may occupy expressions, statements, patterns, types and items, among other positions. The PHS registered introducer followed by braces selects a provider in expression position. Generating declarations through a macro invocation in item position is a separate capability. |
| Declarative matching and fragments | Rust `macro_rules!` can dispatch on ordered token-tree matchers and capture grammar fragments such as `expr` or `pat`. The definition's edition affects which forms some fragment specifiers accept. A PHS provider parses its own braced syntax through the installed extension. |
| Repetition | Rust pairs matcher and transcriber repetitions using fragment bindings and optional separators. A PHS extension can parse repeated input internally. The host contract still checks the resulting site's captures and call compatibility. |
| Hygiene and lookup | Rust resolves local variables and labels at the definition site and other symbols at the invocation site under mixed-site hygiene. Textual and path-based macro lookup and `$crate` affect reuse across modules. PHS passes simple local captures explicitly and binds to a qualified factory or a compiler-assigned function. |
| Function-like procedural expansion | A Rust procedural macro maps an input token stream to an output token stream at supported invocation positions. The PHS PHP-script adapter returns a qualified source-declared factory. The executable adapter supplies a statement body for a compiler-created companion function with a compiler-assigned declaration. |
| Derive and attribute expansion | Rust derive expansion appends items after its input item. An attribute macro can replace its attached item with returned tokens. PHS attributes and selector-driven generation have their own contracts. MP2 and MP3 cover two tested attribute boundaries separately. |
| Token spans and diagnostics | Rust procedural macro token spans carry source information and can be reassigned to generated tokens. PHS providers report diagnostics against authored source offsets and the PHS compiler checks the prepared call. |

[Rust invocation syntax](https://doc.rust-lang.org/reference/macros.html), [Rust declarative macros](https://doc.rust-lang.org/reference/macros-by-example.html), [Rust procedural macros](https://doc.rust-lang.org/reference/procedural-macros.html), [PHS expression providers](../../expression_providers.md), [PHS executable provider protocol](../../expression_provider_protocol.md).

## Swift subscript and operator declarations

Swift dispositions below are reference-based. IX1 already scores a typed cell read and a checked write, including the Swift subscript spelling. The additional rows identify which guarantees vary when a declaration changes.

| Swift feature | PHS disposition |
|---|---|
| Instance getter and setter | IX1 runs typed PHS `at` and `put` methods with validation before mutation. PHS indexing has a provider-owned result type and write policy. Authored index operator declarations are deferred in the indexing contract. |
| Multiple indices and labelled indices | Swift can declare `matrix[row, column]` or add explicit labels. PHS can state both coordinates and label their roles in an ordinary typed method. Its bracket contract admits at most one argument. |
| Default and variadic subscript arguments | Swift allows defaults and variadics, with no `inout` subscript parameters. PHS defaults and variadics apply to ordinary calls, including the existing G1 and A22a comparisons. PHS brackets have their own arity contract. |
| Generic and overloaded subscripts | Swift allows generic constraints and overloads that differ in parameter or result type. PHS authored generic and overload comparisons live under A08 and A12. Provider dispatch for brackets does not add user-declared overloads. |
| Type and inherited subscripts | Swift can publish a static type subscript or an overridable class subscript. PHS's ordinary method call surface covers the type and instance distinction. User-declared type and override brackets remain deferred with authored index operators. |
| Protocol subscript requirements | Swift can require an instance or static subscript and express whether a setter is mandatory. A PHS interface can require separate typed read and write methods. The indexed site itself has no corresponding authored interface requirement in the current indexing contract. |
| Operator implementation and spelling | Swift can implement an existing operator for a user type or introduce a new global operator spelling with prefix, postfix or infix fixity. A named PHS method or function can express the operation. User-authored operator declarations remain separate from the current indexing slice. |
| Infix precedence groups | Swift can declare relative precedence and associativity and mark an assignment group, including the effect of assignment grouping on optional chaining. PHS uses the grammar's precedence with parentheses at the expression site. See the unscored Swift custom infix precedence design in the report. |

[Swift declaration grammar](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md), [Swift subscript guide](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Subscripts.md), [Swift operator guide](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AdvancedOperators.md), [PHS indexing contract](../../index_operator.md), [IX1 comparison](report.md).

## Swift macro roles

Focused examples of all listed macro roles and generated-name violations ran on the pinned Swift toolchain in both language modes. Broader role restrictions still use reference evidence. [Toolchain observations](#swift-623-focused-toolchain-observations). Swift checks expansions in the context allowed by the declared role. The PHS comparisons use the existing expression-provider and selector contracts.

| Swift feature | PHS disposition |
|---|---|
| Freestanding expression | An expression macro has a declared parameter and result signature. A PHS braced expression selects an installed provider, and its prepared factory or companion signature determines the resulting typed call. |
| Freestanding declaration | Swift 5.9 can expand a freestanding macro into declarations. The PHS provider introducer starts in expression position and the compiler owns any companion declaration. |
| Attached peer | The expansion can add a declaration beside the one carrying the attribute, such as a second method alongside the original. PHS selector output is produced through an explicit generation entry point. |
| Attached member | The expansion can add members inside the annotated type or extension. PHS ordinary authored members and generated selector output have their own publication paths. |
| Attached member attribute | The expansion can add attributes to members of an annotated type. PHS MP2 and MP3 cover reading authored attributes and checking their arguments. Neither executes a transformation of member attributes. |
| Attached accessor | The expansion can supply accessors or property observers within the role's restrictions. Compare the PHS narrower-setter cases for write admission. The provider expression contract supplies no property-accessor expansion. |
| Attached extension | Swift 5.9 can produce an extension including protocol conformance and allowed members. PHS can declare the nominal interface on the authored type. The selector and provider mechanisms do not attach conformances to that type. |
| Attached body | The macro can supply a body for an annotated callable, with the type check applied after expansion. PHS's executable provider supplies statements for a separate compiler-assigned companion and the source expression calls that companion. |
| Generated names and scope | Swift distinguishes fixed, overloaded, affixed and arbitrary names, with restrictions on arbitrary names at global scope. PHS assigns the executable provider's companion name and uses the prepared call target. |
| Multiple roles | One Swift macro may declare multiple attached roles, such as publishing members and a conformance from one attribute. PHS's registration selects the braced expression contract and its generated call, with project generation as a separate entry point. |
| Peer collision and source body admission | Swift 6.2.3 diagnosed a generated peer with the same signature as an authored function. A replacement body hid an unresolved call in the original body but did not hide malformed syntax. [Macro edit controls](cases.md#swift-peer-collisions-and-body-macro-edits). |
| Multiple body attributes on one function | The reference specifies at most one body macro. Swift 6.2.3 accepted the tested pair of distinct body macros in both language modes. Reversing the attributes reversed which result was observed. This is a pinned-toolchain discrepancy. [Macro edit controls](cases.md#swift-peer-collisions-and-body-macro-edits). |
| Compiler-provided warning and error | Swift 6.2.3 emitted an active warning and continued, stopped at an active error, and skipped an inactive error. A variable message was rejected in the tested warning form. PHS treated the corresponding lines as hash comments. [Diagnostic controls](cases.md#swift-authored-diagnostics-and-source-locations). |
| Authored source location | Swift used the remapped file and line for a diagnostic and source-location literals, then restored physical counting. PHS treated the attempted directive as a hash comment and reported the next diagnostic at its physical source line. [Location controls](cases.md#swift-authored-diagnostics-and-source-locations). |

[Swift macro guide](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Macros.md), [Swift role and name rules](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Attributes.md), [Swift Evolution implementation index](https://www.swift.org/swift-evolution/), [PHS provider protocol](../../expression_provider_protocol.md), [PHS selector contract](../../selector_writers.md).

## Rust lifetime bounds and variance

Rust is reference-based for these entries. The PHS comparisons link tested nominal conversions and storage checks. Rust lifetime subtyping, PHS nominal ancestry, and PHS call compatibility each have their own rules.

| Rust feature | PHS disposition |
|---|---|
| Lifetime subtyping of shared references | A longer-lived shared reference can satisfy a shorter lifetime. O1–O3 exercise the PHS same-origin share and rejection of tested escapes. The PHS source cases expose no named lifetime parameter to shorten. |
| Mutable reference lifetime versus payload | Rust `&'a mut T` is covariant in the borrow lifetime and invariant in the payload. PHS WB1 verifies typed writeback to a declared field. That call tests storage access and a concrete payload type. |
| Raw pointer variance | Rust `*const T` is covariant in its pointee and `*mut T` is invariant. PHS R5–R6 cover native linkage and an opaque owner separately. Those cases give no generic pointer-variance guarantee. |
| Function pointer inputs and outputs | Rust function-pointer inputs are contravariant and outputs covariant under its subtyping rules. PHS J5–J6 verify analogous directions for nominal method overrides. ES3 establishes a separate exact stored-callable boundary for the tested defaulted-parameter edit. |
| Trait-object type and lifetime parameters | Rust trait objects are covariant in the object lifetime and invariant in trait type parameters. PHS Q4 uses runtime selection through a nominal interface. It does not expose a caller-selected object lifetime parameter. |
| Composite variance | Rust derives the variance of a record or enum parameter from positions where its fields use that parameter. PHS A08 covers concrete specialization and authored generic admission. The tested shared ancestry and override rules do not establish position-derived variance of an arbitrary authored generic record. |
| Explicit outlives relation | Rust can write `'a: 'b` or `T: 'a` explicitly. The PHS native-reference contract uses origin and escape rules for the supported borrowed views. |
| Implied outlives relation | Rust can infer lifetime bounds needed to make a field or signature type well formed. Trait bounds are a separate requirement. PHS O1–O3 provide separate evidence for checked reference origin. |
| Higher-ranked lifetime requirements | With `for<'a>`, a Rust bound can require a callable that works for any borrow lifetime and can be used at a selected instantiation. The PHS callable cases distinguish reference inputs and captured environment escape. The report's lending iterator design covers a related lifetime-indexed result. |

[Rust subtyping and variance](https://doc.rust-lang.org/reference/subtyping.html), [Rust trait and lifetime bounds](https://doc.rust-lang.org/reference/trait-bounds.html), [PHS native-reference safety](../../native_reference_safety.md), [Scored comparisons](report.md).

## Rust implementation coherence

The Rust results here are reference-based. Q7 covers the PHS requirement to give a final imported type a local conformance. J1–J2 cover contribution of existing method bodies and name collisions when a PHS type explicitly uses traits.

| Rust feature | PHS disposition |
|---|---|
| Inherent implementation ownership | A crate can add multiple inherent implementation blocks for its own nominal type, including in separate modules. PHS member declarations and trait use are attached to the record. The Q7 final imported class offers no local attachment point. |
| Local trait for foreign type | A locally defined Rust trait can be implemented for a type from another crate, subject to overlap rules. Q7 tested the corresponding PHS admission boundary. Q5 verified a nominal adapter with an explicit stored receiver and forwarding method. |
| Foreign trait for local type | A locally defined Rust type can implement a foreign trait when the orphan rules permit the implementation. A PHS record can declare that it implements an available interface and supply compatible members. Q9 tests two independent interface call contracts on one object. |
| Foreign trait and foreign types | Rust rejects a trait implementation with neither a local trait nor a permitted local type. PHS Q7 also needs a declaration or wrapper for the external final class. The Rust restriction applies to the implementation header rather than converting the value at a call. |
| Ordered local-type and parameter coverage rule | For a foreign trait, Rust checks the position of the first local type and forbids earlier uncovered type parameters. Fundamental wrappers have special treatment. No corresponding authored PHS retroactive implementation header was admitted by Q7. |
| Blanket and specific implementation overlap | Rust rejects overlapping implementations that can apply to the same trait/type combination. PHS J2's ambiguity arises when two selected traits contribute a member with the same name. The collision is local to the consuming record. |
| Explicit qualification of a trait member | Rust can call a particular trait's implementation with `<T as Trait>::name(...)` when separate trait implementations supply the same name. PHS J1 verifies a local alias of a contributed body. Q9 verifies selecting named-argument and default contracts through separate interfaces. |

[Rust implementation grammar and coherence](https://doc.rust-lang.org/reference/items/implementations.html#trait-implementation-coherence), [Rust orphan rules](https://doc.rust-lang.org/reference/items/implementations.html#orphan-rules), [PHS comparison report](report.md).

## Swift noncopyable values

The nominal declaration, borrowing and consuming boundaries, generic and conditional copyability, partial consumption and enum payload dispatch were compiled on the pinned Swift toolchain in both language modes. [Toolchain observations](#swift-623-focused-toolchain-observations). PHS U1 verifies local unique-handle transfer, U3 tests a unique child field, and U7 scores declaring an inline record move-only even when its fields are copyable.

| Swift feature | PHS disposition |
|---|---|
| Opt out at a nominal declaration | A Swift struct or enum can declare `~Copyable`. U7's PHS inline record copied even with a destructor. The tested move-only handle is a different storage form. |
| Borrow without consuming | Swift can declare a `borrowing` parameter for inspection. PHS supports read-only reference input in specific shapes, such as C5's vector input. A generic borrow of an arbitrary move-only inline record is outside that test. |
| Consume at the parameter boundary | Swift `consuming` lets the callee take ownership of the argument. Compare PHS U1's explicit local handle transfer. The verified PHS operation covers named owner slots and the emptied source. |
| Noncopyable enum payloads | Swift permits noncopyable payloads with the applicable enum declaration and ownership rules. PHS Q6 represents alternatives with a class union. U3 establishes the separate unique field constraint. |
| Generic suppression of implicit copyability | Swift 6.0 `T: ~Copyable` allows a generic operation to accept either copyable or noncopyable arguments. PHS A08 covers tested concrete and authored generic forms. U7 does not provide an inline move-only type for this bound comparison. |
| Explicit conditional copyability | A Swift wrapper can suppress implicit copyability and add conditional `Copyable` conformance when its type parameter permits it. The proposal requires an explicit declaration for this design. PHS destructor rules preserve memberwise copy admission. They do not establish this generic conformance rule. |
| Partial consumption | Swift permits consuming a noncopyable stored field from eligible aggregates, with restrictions including an aggregate deinitializer. PHS U3's tested unique child field was rejected before transfer could be checked. |
| Borrowing and consuming pattern dispatch | Swift distinguishes matching that borrows a noncopyable value from matching that consumes it under the pattern rules. PHS Q6 uses type tests over shared case objects. This verifies variant dispatch independently of ownership transfer. |

[Swift Evolution implementation index](https://www.swift.org/swift-evolution/), [Noncopyable generics](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0427-noncopyable-generics.md), [Partial consumption](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0429-partial-consumption.md), [PHS ownership](../../ownership_slice.md), [PHS comparisons](report.md).

## Swift typed error propagation

The typed throws controls ran on Swift 6.2.3 in Swift 5 and 6 language modes. EX4 already scores the concrete producer edit where a function starts throwing an error outside its declared type. The entries below examine related boundaries independently.

| Swift feature | PHS disposition |
|---|---|
| Declared thrown type | `throws(ParseError)` constrains the propagated error. EX4 records the tested PHS rejection of an analogous effect annotation. PHS can still use a declared exception class in its runtime dispatch. |
| Catch binding from a typed producer | A catch around an operation with a single thrown type can bind that error type. A fully handled failure no longer escapes. PHS EX2 verifies ordering a specific catch before a general fallback and diagnosing the reverse order. |
| Erasure to any error | The erasing adapter accepted `() throws(any Error) -> Int` and published ordinary `throws`. The caller caught the original Parse case by dynamic type. Propagating the erased effect unchanged from a `throws(Parse)` function was rejected in both modes. PHS ordinarily propagates thrown exceptions via runtime exception handling. EX1 distinguishes preserving the active failure with bare rethrow from throwing a reassigned binding. |
| Nonthrowing as an effect | A protocol implementation declaring `throws(Never)` was callable through the generic forwarding function without `try` and returned 42. PHS destructor cleanup has a separate nonthrowing boundary, where an escaping exception terminates. The Y4 observation does not establish an authored nonthrowing function effect. |
| Generic effect forwarding | A Swift higher-order function accepted `() throws(E) -> T` and propagated `throws(E)`. The typed Parse producer used it on both success and failure. PHS N2 forwards structured failure explicitly through a result value. T6 separately records the arbitrary callable signature boundary. |
| Calling through a protocol | Swift can relate the required thrown type to a protocol's associated error type, including a nonthrowing implementation where the associated type is `Never`. PHS Q9 tests interface method call contracts, with EX4 recording the missing typed exception signature. |
| Converting between effects and values | Swift captured the computation in `Result<Int, Parse>`. Its `get()` returned zero on success and threw the Parse case on failure. The catch bound the error to a local declared as Parse. PHS tests use `take` to consume the result, check status, then read the success or diagnostic output. That extraction is observable separately from exception propagation. |

[Swift Evolution SE-0413](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0413-typed-throws.md), [Swift error handling](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/ErrorHandling.md), [PHS exception contract](../../exceptions_v0_2.md), [PHS result carrier](../../carrier_slice.md), [Scored comparisons](report.md).

## Swift isolation and transfer rules

Actor reentrancy, Sendable enforcement, a sending parameter, default isolation and an actor-isolated conformance were checked in Swift 5 and 6 language modes. Sending results were also checked in both language modes with complete concurrency checking. Untested isolation shapes use reference evidence. [Toolchain observations](#swift-623-focused-toolchain-observations).

| Swift feature | PHS disposition |
|---|---|
| Actor instance isolation | An actor can own mutable state and restrict access to its isolated context. A cross-actor call can suspend to enter that context. PHS S1 verifies typed direct await. It exercises no isolation admission. |
| Actor reentrancy across suspension | After an actor method suspends, another actor operation can run before it resumes. PHS S4–S5 verify saved return and error state across a suspension. They provide no actor-state interleaving evidence. |
| Global actor annotation | A global actor can associate operations and storage with one named isolation context, including `MainActor`. The PHS task cases verify worker grants and overlap rejection. They have no corresponding global declaration annotation. |
| Default isolation inference | Swift 6.2 permits configuring a module's default actor isolation. This changes the isolation inferred for affected declarations. PHS project configuration has no demonstrated equivalent. Module source selection and async admission are tracked independently. |
| Sendable type and closure checks | Swift uses `Sendable` and `@Sendable` to constrain values and closure captures that cross isolation boundaries. PHS F1–F2 cover local capture and escape. CT1–CT2 cover bounded cross-thread grants. |
| Region-based isolation | Swift 6.0 can use value relationships to permit transferring a disconnected value that lacks general `Sendable` conformance. The PHS local `move` operation in U1 transfers ownership between named slots. It does not show cross-domain alias analysis. |
| Sending parameters and results | A fresh non-Sendable class instance crossed the actor boundary as a `sending` result and the caller mutated it to 43. Returning an actor-owned instance produced a warning in Swift 5 mode and an error in Swift 6 mode, even in the tested variant that replaced the stored field before returning the prior instance. PHS direct async signatures admit supported owned values. Worker transfer and segment permissions follow their separate task contract. |
| Actor-isolated conformance | Swift 6.2 can declare a conformance isolated to a global actor. Using the conformance must respect the isolation. PHS Q9 verifies two nominal interface views with separate calling contracts. Isolation is outside those interface checks. |

[Swift Evolution implementation index](https://www.swift.org/swift-evolution/), [Swift 6 migration and isolation changes](https://www.swift.org/migration/documentation/swift-6-concurrency-migration-guide/sourcecompatibility/), [Swift actor model](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0306-actors.md), [Swift sending parameters and results](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0430-transferring-parameters-and-results.md), [PHS direct async contract](../../async_await.md), [PHS scored comparisons](report.md).

## Rust unsafe and native boundaries

Rust entries are reference-based. R5–R10 distinguish exported PHS values, same-toolchain ownership, layout publication and native-handle parameter and return positions.

| Rust feature | PHS disposition |
|---|---|
| Unsafe function and unsafe block | A Rust unsafe function can place requirements on its caller, and an unsafe block authorizes otherwise restricted operations in the body. PHS R5 verifies consumption of an exported typed function. It does not expose a caller-authored unsafe block or an audited imported safe-unsafe declaration toggle. |
| Raw pointer dereference | Rust separates opaque storage of a pointer from unsafe dereference with validity obligations. PHS R6 verifies a retained native owner with hidden layout. It does not establish a general source-level raw-pointer dereference operation. |
| Reference validity and aliasing | Rust imposes validity requirements that unsafe code must uphold even inside an unsafe block. PHS O1–O4 and WB1 verify selected reference-origin and writeback checks. They do not model Rust's full reference-validity contract. |
| Unsafe trait implementation | Rust requires an unsafe implementation marker for a trait whose contract carries additional safety obligations. PHS J1 and Q9 verify ordinary typed interface contracts and reuse. No unsafe trait declaration is demonstrated. |
| External declarations and ABI | Rust external blocks declare an ABI and distinguish unsafe access from explicitly safe declarations where allowed. PHS R5 verifies a generated header consumed by the same C++ toolchain. The tested authored external linkage boundary remains distinct. |
| C representation | Rust `repr(C)` supplies C representation rules for supported record, union and enum forms. PHS R2 checks the layout query boundary and R8 tests publishing an inline fixed-byte field. R6 instead hides the layout. |
| Packed layout and alignment | Rust representation modifiers can change alignment. Packed field access must respect alignment even when a value can be copied out. PHS compact layout contracts and native layout facts govern their own representations. R8's source execution does not establish publication of a packed native field. |
| Union field access | Rust can overlay fields, with unsafe reads and validity obligations. PHS R3 records the tested restricted union declaration boundary. No reinterpretation of a stored PHS union field was verified. |
| Unwind across an ABI boundary | Rust distinguishes ABIs that allow unwinding from those that do not. PHS EX3 separates source exceptions and entry-boundary runtime guards. R5's successful scalar export does not verify unwinding into a native consumer. |

[Rust unsafety](https://doc.rust-lang.org/reference/unsafety.html), [Rust undefined behavior and validity](https://doc.rust-lang.org/reference/behavior-considered-undefined.html), [Rust external blocks](https://doc.rust-lang.org/reference/items/external-blocks.html), [Rust type layout](https://doc.rust-lang.org/reference/type-layout.html), [PHS reference safety](../../native_reference_safety.md), [PHS compact layout](../../compact_layout_types.md), [PHS representation cases](report.md#records-and-native-representation).

## Swift property observers and initialization accessors

The Swift observer and initialization-accessor controls ran in both language modes. The branch-local PHS control used a typed explicit assignment method plus a private setter. [Toolchain observations](#swift-623-focused-toolchain-observations). It traced both a changed value and assignment of the same value.

| Swift feature | PHS disposition |
|---|---|
| Stored property observers | `willSet` sees the incoming value and `didSet` can observe the old value. PHS P1 uses an owner-written field. A direct Swift-like observer block after its initializer failed PHS parsing. |
| Assignment of the same value | Swift invokes observers on a set even when the value compares equal. The explicit PHS method traced both writes as `0>42,42>42,42`, with the last value read by the caller. |
| Inherited property observation | Swift can add an observer to an inherited property in an override. PHS P4 verifies inherited read access and declaring-owner write admission. It does not expose a subclass observation hook in that case. |
| Computed property setter | Swift can implement observation directly in a computed property's setter. PHS P3 verifies an explicitly named computed reader and P1 verifies a controlled write path. |
| Writeback through an in-out access | Swift property observers can run when an in-out operation writes a value back. PHS WB1 verifies typed writeback to a declared field. The tested PHS field has no attached observer. |
| Accessor initialization effect | A Swift `init` accessor can initialize an explicitly named set of backing fields. PHS IC1–IC2 cover constructor arguments bound to declared fields and defaults. |
| Required earlier storage | A Swift init accessor can declare which stored values must already exist before it runs. PHS IC5 checks a required field on normal constructor exits. An init accessor that declares separate read and write sets has no tested PHS equivalent. |
| Init versus setter dispatch | Swift selects the init accessor before complete initialization and the setter after it. PHS uses explicit constructor initialization and explicit later mutation. The runtime control above exercised repeated later mutation. |

[Swift property observers](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Properties.md), [Swift Evolution init accessors](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0400-init-accessors.md), [PHS comparison report](report.md).

## Swift lexical forms

Swift examples are reference-based. The branch-local PHS checks used the checkout launcher and the lexical comparisons already in the report.

| Swift feature | PHS disposition |
|---|---|
| Identifier quoting | Swift can use backticks to spell a keyword as an identifier where permitted. A PHS dollar-prefixed field with a backticked keyword failed at the name. LX5 documents the separate bare-keyword member access issue. |
| Unicode identifiers | Swift's grammar admits a specified range of Unicode scalars in identifiers. LX3 documents PHS rejection of two tested non-ASCII spellings. This entry compares admission independently of canonical equivalence. |
| Nested block comments | Swift permits nested block comments. PHS printed 42 for an ordinary block comment inserted between arithmetic tokens. Adding an inner comment caused a syntax error after its closing delimiter. |
| Numeric separators and bases | Swift admits binary, octal and hexadecimal literals, and underscores for numeric readability. PHS LX1 verifies base prefixes and LX7 records the tested unseparated bit mask and decimal limit. |
| Extended string delimiters | Swift can balance matching runs of number signs around a string. A matching number of signs after a backslash re-enables escaping or interpolation within it. PHS rejected the tested extended-delimiter spelling and accepted an ordinary quoted control. LX4 verifies verbatim pattern bytes with PHS single quotes. |
| Multiline indentation | Swift multiline literals use the closing delimiter's indentation to establish the common prefix. L3 verifies literal line breaks in PHS. A PHS indentation-stripping guarantee was outside that probe. |
| Operator whitespace and fixity | Swift uses whitespace and adjacency rules to distinguish infix, prefix and postfix operators. PHS LX11 verifies one split postfix expression. The custom infix magenta example covers authored precedence separately. |
| Unqualified decimal and hexadecimal floats | Swift floating grammar includes decimal and hexadecimal forms with different exponent markers. PHS accepts decimal point and exponent forms. The tested hexadecimal floating spellings were rejected. Decimal overflow at the literal boundary rejected before execution while sufficiently small finite inputs rounded to zero. [PHS literal checks](cases.md#floating-literal-admission-and-range). |

[Swift lexical grammar](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/LexicalStructure.md), [PHS lexical comparisons](report.md).

## Rust edition-sensitive cleanup and captures

Rust controls ran on rustc 1.86.0 in Editions 2018, 2021 and 2024. The branch-local PHS control used an authored destructor around a conditional check. It distinguishes a temporary owner in a call argument from a named owner retained across the branch.

| Rust edition rule | PHS disposition |
|---|---|
| Rust 2024 unsuccessful `if let` | On the unmatched path, the temporary dropped after the else marker in Editions 2018 and 2021, and before it in Edition 2024. In the PHS control, `$ok bool = accepts(new Guard());` printed `test,drop,else,after` across a false condition. |
| Rust 2024 successful `if let` | The temporary survived through the successful branch in all three modes and dropped before the following statement. PHS can state retention explicitly with a named local in an enclosing block. Its false-branch control printed `test,else,drop,after` for the named-owner case. |
| Rust match scrutinee | The equivalent Rust match retained the temporary through the selected arm in all three modes. PHS uses explicit local storage to choose the lifetime in these controls. The direct method form stopped during scalar lowering. The follow-up isolated the tested interaction to a class declaring both an ordinary method and an authored destructor. The executed PHS controls used a destructor-only class and a free function. [Reduction](cases.md#instance-method-on-a-class-with-an-authored-destructor). |
| Rust 2024 block tail temporaries | A guard created in the final expression of a function or block dropped after the named local in Edition 2021 and before it in Edition 2024. The value in both versions was 42. PHS Y1 and X1 verify nested local cleanup and a pending return. |
| Borrowed guard at the tail | Ending a Rust function with `owner.borrow().len()` failed with E0597 in Edition 2021 and returned 2 in Edition 2024. Binding the computed length before the tail compiled in both editions. |
| Borrow of an unnamed tail temporary | Calling `.len()` outside a block whose tail expression borrowed a temporary string ran in Edition 2021 and failed with E0716 in Edition 2024. Binding the block result directly to a local allowed Rust temporary lifetime extension in both modes. |
| Rust 2021 disjoint field capture | A move closure used the first element of a tuple of guards. In Edition 2018, both guards dropped during the call. In Editions 2021 and 2024, the second guard dropped at the end of the enclosing scope. PHS F1–F2 verify whole-local capture and reference escape. |
| Forcing an enclosing capture | Adding `let _ = &whole` made both guards drop during the call in all three modes. PHS U4 verifies lifetime of an owning capture through closure release. |
| Returning a closure over a local | The Rust integer snapshot returned 42 with `move`. The unqualified closure borrowing the local failed with E0373 in Edition 2024. PHS F1 returns a snapshot, and F2 records the escape restriction for an explicit borrowed environment. |

[Rust if-let temporary scope](https://doc.rust-lang.org/edition-guide/rust-2024/temporary-if-let-scope.html), [Rust tail expression temporary scope](https://doc.rust-lang.org/edition-guide/rust-2024/temporary-tail-expr-scope.html), [Rust disjoint capture](https://doc.rust-lang.org/edition-guide/rust-2021/disjoint-capture-in-closures.html), [PHS ownership](../../ownership_slice.md), [PHS destruction](../../destructors_v0_2.md).

## Rust pattern guards and binding modes

Rust behavior below is reference-based. PHS label, guard and range controls ran through the branch-local launcher.

| Rust pattern feature | PHS disposition |
|---|---|
| Irrefutable parameters and locals | Rust can bind a guaranteed shape directly in a parameter or local pattern. PHS B2 verifies positional assignment and B8 verifies literal-key binding. A PHS destructuring assignment can still fail when an entry is missing. |
| Refutable let-else | Rust exposes success bindings after a failure arm which must diverge. PHS B7 uses an explicit early return and extracts values from the proven shape. |
| Inclusive range pattern | Rust can match a range in a pattern. A PHS range written in a constant-label match was rejected. An ordered boolean match using explicit lower and upper comparisons ran. |
| Alternative patterns and common bindings | Rust or-pattern alternatives must agree on their bindings and binding modes. PHS accepted two comma-separated labels selecting one result. Those labels do not bind parts of the subject. |
| Guard after a pattern | Rust can refine a successful pattern with a guard. A PHS guarded constant label using the Rust-style `if` was rejected. The PHS `match (true)` control ran one combined condition, skipped later conditions and printed `1,42`. |
| Guard evaluated for multiple alternatives | Rust can run the same guard more than once when multiple alternatives match and the guard returns false. PHS's ordered boolean match executes separate conditions in source order. The magenta example identifies the Rust-specific evaluation behavior. |
| Borrow and move of matched values | Rust can borrow matched storage during guard evaluation and move or copy on the successful arm. PHS K2 and Q1 verify nominal proofs for selection. The tested PHS labels and boolean conditions do not establish borrowed subpattern bindings. |

[Rust patterns](https://doc.rust-lang.org/reference/patterns.html), [Rust let statements](https://doc.rust-lang.org/reference/statements.html#let-statements), [Rust match guards](https://doc.rust-lang.org/reference/expressions/match-expr.html#match-guards), [PHS match contract](../../match_v0_2.md).

## Rust representation validity

These Rust dispositions are reference-based. The PHS case identifiers refer to existing source-level evidence. They distinguish admission of authored values from obligations on bytes supplied by a native caller.

| Rust validity rule | PHS disposition |
|---|---|
| Value production | Reading, assigning, passing or returning an invalid typed value can itself make Rust execution undefined. PHS D1 and V2 exercise checked extraction and definite initialization at authored boundaries. The native export control R5 covers valid scalar input. |
| Boolean encoding | Rust restricts the representation of a boolean value to the two boolean encodings. PHS D1 concerns source-value kind checks. Admission of malformed native boolean representations remains unverified. |
| Function pointer | Rust requires a non-null function pointer value. PHS nullable callable and indirect invocation cases concern authored callable objects. The native function-pointer representation is a separate ABI question. |
| Character scalar | Rust restricts a character value to a Unicode scalar. PHS ML1 verifies exact byte-string content including an embedded zero. A byte sequence alone offers no scalar-value guarantee. |
| Uninhabited value | Producing a Rust never value violates validity. An authored PHS exit or throw specifies control flow, as exercised by EX3. It does not demonstrate a source representation of an uninhabited value. |
| Initialized scalar storage | Rust requires initialized integer, floating-point and raw-pointer values. PHS V2 checks a branch-dependent local read and IC5 checks a required child on normal constructor exit. Both checks concern source paths. |
| String storage | Rust requires initialized bytes in a string slice and documents UTF-8 separately as a library invariant. PHS ML1 exercises byte content. Unicode decoding and validation belong to the separate API audit unless a language rule requires them. |
| Enum validity | Rust requires a valid discriminant and valid fields for the chosen variant. PHS enum match and domain-model cases cover authored selection and state. Native discriminant validation remains unverified. |
| Aggregate validity | Rust applies validity recursively to tuple fields, record fields and array elements. PHS IC5 and the typed destructuring controls cover selected construction and extraction rules. They do not establish recursive validation of arbitrary native storage. |
| Union validity | The Rust Reference leaves the complete rule open and specifies some sufficient cases. PHS R3 records a restricted declaration probe. Cross-member validity remains outside its execution evidence. |
| References and boxes | Rust requires suitable alignment, non-nullness and live storage. The Reference flags the pointee-validity clause as under discussion. PHS O1–O4, WB1 and R6 cover checked origins, writeback and a retained opaque owner. General raw reference construction is outside those controls. |
| Wide pointer metadata | Rust constrains metadata to the unsized tail and bounds the size derivable from reference and box metadata. The Reference flags part of raw trait-object metadata validity as unsettled. PHS R6 hides the native layout and provides no authored wide pointer construction in the tested controls. |
| Restricted scalar range | Rust recognizes representation validity ranges for standard types such as `NonZero<T>`. User-defined compiler attributes for scalar validity are unstable. PHS C5 exercises an author-written positivity test during traversal. A similar condition can enforce an application boundary without establishing a compiler-recognized native representation range. |
| Constant provenance | Rust constant evaluation imposes additional restrictions on which bytes can carry pointer provenance. PHS constant expression cases cover authored folding. A source-level counterpart would require an evidenced constant pointer reinterpretation surface. |

[Rust validity rules](https://doc.rust-lang.org/reference/behavior-considered-undefined.html#invalid-values), [PHS checked conversions](report.md#checked-conversions-and-typed-failure), [PHS native representation](report.md#records-and-native-representation), [Scored case index](case-index.md).

## Swift language modes and compatibility

These entries describe the Swift 6.0 migration baseline using primary references. Swift was unavailable on the local command path, so diagnostic severity and toolchain behavior here remain reference-based. The Swift version in an Evolution implementation note identifies a compiler release.

| Swift compatibility boundary | PHS disposition |
|---|---|
| Compiler release and target language mode | One Swift 6.0 compiler can compile modules in different language modes. A target can adopt Swift 6 while a dependency remains in Swift 5 mode. PHS project flavor selection chooses source syntax. It supplies no demonstrated per-target version of Swift-style compatibility semantics. |
| Explicitly previewing an upcoming feature | A target can enable an implemented source-compatibility change by feature name before the language mode that implies it. The feature can remain disabled for targets using the earlier mode. The PHS frontend contract applies typing even when an author omits PHP's strict-types directive. |
| Compile-time feature detection | `#if hasFeature(X)` selects code based on an enabled feature. Pair it with a compiler-version condition where older parsers cannot handle the new syntax. PHS source/module selection is explicit in the audited project checks. It does not establish a source feature predicate. |
| Concurrency diagnostic severity | Swift 5 mode with complete checking can expose potential data races as warnings. Complete checking is unconditional in Swift 6 mode, where those violations generally become errors. PHS CT1 documents its own enforced parallel grant boundary and has no corresponding migration warning mode in the tested controls. |
| Imported concurrency annotations | `@preconcurrency import` reduces the severity of applicable diagnostics associated with imported types. The treatment depends on language mode and whether the type is explicitly non-sendable. PHS imports resolve declarations during preparation, as exercised by M1. Its controls do not establish concurrency-annotation compatibility at an import. |
| Existential syntax availability and enforcement | Swift supports explicit `any P`. The requirement to use it uniformly was deferred from the Swift 6 default. Audit comparisons that write `any P` use explicit interface storage, without implying bare protocol spelling fails in every Swift 6 compilation. PHS Q9 exercises typed interface views. |
| Import visibility and default access | SE-0409 introduced explicit import access levels. The steering group's decision removed the planned default activation of `InternalImportsByDefault` in Swift 6. PHS namespace imports in M1 and NI1–NI2 use file-local aliases and do not imply Swift's access-level annotations for dependencies. |

[Swift 6 migration guide](https://www.swift.org/migration/documentation/migrationguide/), [Complete concurrency checking](https://www.swift.org/documentation/concurrency/), [SE-0362 upcoming features](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0362-piecemeal-future-features.md), [SE-0337 concurrency migration](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0337-support-incremental-migration-to-concurrency-checking.md), [Steering group decision on existential syntax](https://forums.swift.org/t/progress-toward-the-swift-6-language-mode/68315/1), [Steering group decision on import access](https://forums.swift.org/t/accepted-with-modifications-se-0409-access-level-modifiers-on-import-declarations/67666/3), [PHS frontend contract](../../compiler_frontends.md#starting-a-php-flavor-source).

## Rust declarative macro composition

Rust entries are reference-based. PHS comparisons refer to the tested source import, selector and provider workflows. The report's macro hygiene design remains unscored.

| Rust macro rule | PHS disposition |
|---|---|
| First matching arm | A declarative macro uses the first matcher that succeeds. If expanding that arm produces an error, later arms are not retried. PHS braced expressions select an installed provider through the project registration. The provider owns its grammar and the compiler validates the returned plan. |
| Opaque forwarded fragments | Forwarding a captured expression preserves its parsed kind. A downstream matcher cannot inspect it using a literal-token arm. The expression provider protocol separates a provider's authored text input from the compiler-checked capture and result types. It provides no downstream declarative matcher. |
| Literal matching after token forwarding | Rust allows literal matching of forwarded identifiers, lifetimes and token trees. PHS MP1 checks a source-declared member path for generation. The path's checked identity does not require token forwarding between authored macros. |
| Transcription repetition shape | Rust requires metavariable repetition nesting to agree between the matcher and transcription, and variables driving one repetition must have matching lengths. A PHS provider can build repeated output within its own implementation while supplying the compiler's declared companion result. |
| Follow-set restrictions | Rust limits tokens that may follow some captured fragments, so a matcher remains predictable as the grammar evolves. PHS LX6 checks compact nested type delimiters alongside expression shifts. That parser rule governs authored PHS rather than a user-supplied matcher. |
| Definition edition changes expression matching | A 2024 definition's `expr` accepts top-level const blocks and the underscore expression in fragment matching. The `expr_2021` specifier retains the prior top-level boundary. Changing the definition's edition can make an earlier matcher succeed. The PHS provider selects a DSL by module registration, with no demonstrated edition-dependent fragment matcher. |
| Definition edition changes pattern matching | A 2021 or later definition's `pat` accepts top-level alternatives. `pat_param` retains the narrower match. PHS match labels and boolean guards are authored directly, as exercised by the pattern controls. |
| Textual and path-based lookup | An unqualified macro name checks textual scope before path-based scope. A qualified invocation uses path lookup. PHS NI1–NI4 verify aliases and qualified source declarations. Those controls cover ordinary names and do not establish macro scope. |
| Export and helper lookup | `macro_export` makes the macro path-addressable at its crate root. A helper path beginning with `$crate` starts in the defining crate and still observes visibility. PHS NI5 exercises a typed façade over an explicitly selected provider. |
| Legacy migration attributes | `macro_use` can import exported macros into the macro-use prelude. `local_inner_macros` prefixes single-segment macro calls in an exported definition with `$crate::`. These govern compatibility with older Rust macro lookup. PHS's explicit file-local imports are covered separately. |

[Rust declarative macros](https://doc.rust-lang.org/reference/macros-by-example.html), [PHS expression provider contract](../../expression_providers.md), [PHS file-local imports](report.md#file-local-imports-of-types-functions-and-constants), [Provider workflows](workflows.md).

## Rust procedural macro expansion boundaries

Rust entries are reference-based. PHS evidence comes from the registered expression contracts, the OpenM3 provider workflow, and the attribute and selector cases MP1–MP4.

| Rust expansion boundary | PHS disposition |
|---|---|
| Definition crate and consumer | Procedural macros are exported from a dedicated proc-macro crate and are invoked by consumers outside their defining crate. PHS registers an installed provider in the entry module. OpenM3 exercises a separately built executable provider over the compiler protocol. |
| Token input and inline replacement | A function-like macro receives the token stream inside its delimiters and replaces the invocation with returned tokens. PHS supplies the original file and a brace offset. The returned plan binds the expression to a typed factory or compiler-assigned companion; the body text stays within the provider grammar. |
| Attachment targets and output placement | A derive receives a struct, enum or union and appends generated items. An attribute macro receives its arguments and its attached item in separate streams and can replace the item. MP1 verifies generated selection of a declared property. MP2 and MP3 record gaps in enumerating and checking arbitrary authored attributes. |
| Inert derive helper attributes | A derive can declare helper attributes visible on the item after the derive and on its fields and variants. Other macros can observe them. The Reference records earlier use before the introducing derive as deprecated. PHS MP3 admits parsed metadata without demonstrating an equivalent consuming derive declaration. |
| Generated name resolution | Procedural output participates in surrounding name resolution. Absolute paths can avoid dependence on imports and distinct generated names can reduce collisions. PHS's script adapter binds a qualified factory. Its executable protocol assigns the companion identity and checks its publication. |
| Token spans versus diagnostic ranges | Procedural macro code can attach spans to output tokens. PHS diagnostics refer to byte offsets in authored sources. The OpenM3 probes observed separately located failures for a missing mapped field and a capture type mismatch. |
| Expansion failure | A procedural macro can signal a compile error through its output or panic, which the compiler reports as an error. The PHS negative declared-input edit rejected a parse, suppressed generation and preserved the last published bundle. A subsequent valid edit recovered in the same compiler session. |
| Token boundary conversion | Crossing into the procedural token model can split punctuation and represent lifetimes using a quote and identifier. Returning tokens can glue punctuation or synthesize delimiters. These are compiler-to-extension representation rules. PHS providers parse the original source bytes and report capture positions in that representation instead. |

[Rust procedural macros](https://doc.rust-lang.org/reference/procedural-macros.html), [PHS expression provider contract](../../expression_providers.md#expression-lifetime), [PHS executable provider protocol](../../expression_provider_protocol.md), [OpenM3 diagnostic workflow](workflows.md#compiler-diagnostics-and-a-storage-name-edit), [Retained recovery](workflows.md#retained-recovery-after-an-invalid-provider-input).

## Rust 2024 syntax and inference changes

The syntax controls ran on rustc 1.86.0 in Editions 2021 and 2024. The let-chain rejection, nested pattern control and historical never fallback also ran on that compiler. Rustc 1.88.0 separately verified stable let-chain admission in Edition 2024. The fallback change documented for 1.100 remains reference-based. The branch-local PHS control tested guard ordering and nullable extraction at a typed call.

| Rust edition or release boundary | PHS disposition |
|---|---|
| Let chains in conditions | Rust 1.88 stabilized pattern bindings interleaved with boolean conditions for Edition 2024. Later conditions and the success body can use the bindings. Rustc 1.86.0 reported E0658 for the chain in both editions. Rustc 1.88.0 still reported E0658 in Edition 2021. In Edition 2024 the chain printed `skip` then `guard,42`, matching the nested control on 1.86.0. A separate `while let` chain processed zero, skipped the guard on pattern failure and left the subsequent value unconsumed. The initial PHS K6 nullable guard control used an explicit typed local and printed `load,0;load,guard,42`. Passing the narrowed nullable directly to the typed call on the right of `&&` failed at `ast_name_expression` during lowering. |
| Match binding modifiers after implicit dereference | `let [ref x] = &[42]` printed 42 in Edition 2021. Edition 2024 rejected the modifier because the implicit dereference had already changed the default binding mode. PHS B2 and B8 verify assignment destructuring. They do not derive ownership from a scrutinee's reference pattern. |
| Nested reference patterns | `let [&x] = &[&42]` printed 42 in Edition 2021. Edition 2024 rejected the explicit reference pattern after the implicit dereference. PHS O1 binds an explicit storage alias and applies its own origin checks. |
| Opaque return lifetime capture | For a bare function or inherent method, Edition 2024 includes in-scope lifetimes in implicit return-position opaque capture. Earlier editions captured those lifetimes when their names appeared in the bounds. The tested opaque result survived its input scope in Edition 2021 and received E0597 in Edition 2024. Adding `+ use<>` compiled in both editions. PHS F1–F2 verify authored callback captures and escape constraints. They do not infer an opaque result's lifetime parameters. |
| Never coercion fallback | On rustc 1.86.0, `accept(\|\| panic!())` with `accept<R: Unit>(_: impl FnOnce() -> R)` and `impl Unit for ()` compiled with the unit-fallback warning in Edition 2021. It failed with E0277 on `!: Unit` in Edition 2024. The explicit return annotation `accept(\|\| -> () { panic!() })` compiled in both editions. The current Edition Guide specifies fallback to `!` across all editions starting with Rust 1.100. PHS EX3 covers authored failure and supplies no corresponding generic inference observation. |
| Reserved tokens at a macro call | Edition 2021 passed `##` and `#"a"#` to token-tree matchers and both expansions printed 42. Edition 2024 rejected them before matching. PHS LX2 and the lexical ledger cover hash comments and attributes with their own boundaries. |
| Language edition and style edition | The release introduced independent formatter style settings. These settings are a tooling disposition. The PHS audit compares admission and semantics rather than formatter output. |

The let-chain probe used `if let Some(n) = value && { print!("guard,"); n > 0 }` with inputs `None` and `Some(41)`. The nested control used `if let Some(n) = value` outside the same boolean guard, preserving its conditional execution and the binding in the success body. This isolates the release gate from the runtime ordering used by [K6](report.md#selection-and-loop-exits).

[Rust 1.85 release](https://blog.rust-lang.org/2025/02/20/Rust-1.85.0/), [Rust 1.88 let chains](https://blog.rust-lang.org/2025/06/26/Rust-1.88.0/#let-chains), [Match ergonomics](https://doc.rust-lang.org/edition-guide/rust-2024/match-ergonomics.html), [Opaque lifetime capture](https://doc.rust-lang.org/edition-guide/rust-2024/rpit-lifetime-capture.html), [Never fallback](https://doc.rust-lang.org/edition-guide/rust-2024/never-type-fallback.html), [Reserved syntax](https://doc.rust-lang.org/edition-guide/rust-2024/reserved-syntax.html).

## Rust edition-sensitive prelude and iteration

The Rust method-call controls ran on rustc 1.86.0 in Editions 2021 and 2024, with Edition 2018 also checked for arrays. The branch-local PHS control walked one scalar vector with ordinary and writable binders.

| Rust compatibility rule | PHS disposition |
|---|---|
| Prelude names and explicit imports | Rust imports a standard prelude implicitly. A manually imported name has priority over the prelude name. PHS NI1–NI2 verify explicit file-local aliases and competing declarations under PHS preparation rules. |
| Future traits in the 2024 prelude | An authored `into_future` method printed 42 in Edition 2021. Edition 2024 reported E0034 when the same receiver also implemented the prelude’s `IntoFuture`. PHS S1–S2 exercise direct awaited calls. Those authoring shapes do not rely on an edition-added trait candidate. |
| Explicit trait method qualification | `Mine::into_future(Thing)` selected the authored trait and printed 42 in both editions. PHS NI3 verifies qualified selection between namespace and root functions, and Q9 verifies distinct typed interface views. |
| Array ownership in method syntax | Rust 1.53 added by-value array iteration in every edition. The tested method call on an array produced an owned String in Editions 2021 and 2024. In Edition 2018 the same typed destination received E0308 because the element was a reference. The PHS scalar control assigned 8 and 43 to the ordinary foreach binder while the source remained 7 and 42. |
| Boxed slice ownership in method syntax | Rust 1.80 added by-value boxed-slice iteration. The tested method call yielded a shared reference in Edition 2021. In Edition 2024 it yielded an owned value, and reading the source afterward received E0382. PHS selects its visitation behavior from the collection type and binder contract. |
| Ownership through a loop source or qualified call | In versions supporting the respective implementations, `for x in array` and `for x in boxed_slice` can consume their sources in every edition. For these types, `IntoIterator::into_iter(source)` returned an owned String from the boxed slice in both tested editions. The PHS scalar control's ordinary loop preserved the vector, and its writable loop edited the existing slots. |
| Explicit borrowing keeps traversal intent stable | Rust `.iter()` yields shared element references for arrays and boxed slices across these edition boundaries. PHS `foreach ($values as &$item)` selects writable slot access for this vector and produced 8 and 43 in the source after the loop. Ordinary scalar foreach supplies independent binder values. The PHS controls verify copy and writeback behavior independently of Rust's shared borrow. |

[Rust 2024 prelude](https://doc.rust-lang.org/edition-guide/rust-2024/prelude.html), [Rust 2021 array iteration](https://doc.rust-lang.org/edition-guide/rust-2021/IntoIterator-for-arrays.html), [Rust 2024 boxed-slice iteration](https://doc.rust-lang.org/edition-guide/rust-2024/intoiterator-box-slice.html), [PHS traversal contract](../../collection_traversal.md), [PHS writable traversal cases](report.md#writable-traversal-and-alias-lifetime).

## Rust source framing and comments

Rust entries are reference-based. PHS observations used raw bytes at the branch-local stdin entry.

| Rust source rule | PHS disposition |
|---|---|
| UTF-8 validation | Rust requires valid UTF-8 throughout a source file. PHS rejected byte FF in a line comment and in a quoted literal with an invalid-source diagnosis. This does not preclude a valid escape spelling for a non-UTF-8 byte in a runtime string. |
| Leading byte-order mark | Rust removes an initial U+FEFF before tokenization. PHS LX12 rejected both BOM followed by an ordinary statement and BOM followed by the migration PHP tag, at line 1 column 1. The tag at byte zero ran and emitted its migration warning. |
| CRLF source normalization | Rust replaces each original CRLF pair with LF before tokenization and treats other CR as whitespace. PHS accepted CRLF after a line comment and bare CR between the tested tokens. The quoted PHS literal preserved its original CRLF bytes at output. |
| First-line interpreter marker | Rust strips a recognized source shebang before tokenization. Both the first-line and second-line PHS interpreter-marker spellings ran and printed 42 under the launcher's ordinary hash-comment handling. These stdin checks do not test execution directly by the OS. |
| Nested block comments | Rust permits nested block comments. The PHS nested-delimiter control closed at the inner terminator and rejected the remaining source. LX2 covers ordinary comment boundaries. |
| Documentation comments | Rust documentation comment forms lower to inner or outer doc attributes. Ordinary comments act as whitespace. PHS attribute admission and exposure are separately covered by MP2–MP3. Those controls do not establish comment-to-attribute conversion. |
| Source inclusion versus data inclusion | The Rust Reference distinguishes normalization by source `include!` from the byte and text inclusion macros. Source shebang removal through `include!` also depends on its invocation context. The PHS callable-file contract compiles a selected source body, and the launcher probes above verify the bytes at a standalone entry. |

[Rust input format](https://doc.rust-lang.org/reference/input-format.html), [Rust comment grammar](https://doc.rust-lang.org/reference/comments.html), [PHS frontend contract](../../compiler_frontends.md#starting-a-php-flavor-source), [PHS scored case index](case-index.md).

## Swift closure arguments and deferred evaluation

The Swift controls ran on Swift 6.2.3 in Swift 5 and 6 language modes. The PHS controls ran through the branch-local launcher.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Contextual closure signature | Swift infers closure argument and result types from a function argument's expected type. The shorthand closure `{ $0 + 2 }` used the expected input type and returned 42 in the control. PHS F1 verifies an explicitly typed callable boundary and an exact signature diagnostic. |
| Parameter default escape rule | Swift closure parameters are nonescaping by default. Returning the tested nonescaping parameter failed in both modes. The explicitly escaping control retained a callable. The PHS owned callback case verifies an escaped value capture and rejection of an erased borrowed environment. |
| First trailing closure | Swift allows an initial trailing closure outside the call parentheses with its argument label omitted. PHS accepted an inline closure argument in the parentheses. The attempted trailing block after `diagnostic()` failed with `Expected ;`. |
| Additional trailing closures | The tested two trailing closures ran and returned 42. A mismatched second label failed during compilation in both modes. PHS uses explicit callable arguments, which still permit distinct typed roles in the declaration. |
| Autoclosure | The Swift `@autoclosure` control evaluated the effectful operand only for the true call and printed the results 0 and 42. The PHS control spelled the argument `fn() => compute()`. The false and true paths together printed `0E42`, verifying the compute side effect occurred only on the true path. |
| Escaping autoclosure | Combining `@autoclosure` and `@escaping` retained the expression without evaluating it. Calling the saved value twice produced the side effect twice and returned 7 both times. PHS can author and retain an explicit owned closure with an admissible capture. Its capture restrictions still apply. |

[Swift closure guide source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/LanguageGuide/Closures.md), [Swift multiple trailing closures](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0279-multiple-trailing-closures.md), [PHS closure probe](probes/closures.phs).

## Rust compound patterns and constant admission

The Rust rules are reference-based. The named label, checked endpoints and named range bounds ran through the branch-local PHS launcher.

| Rust pattern feature | PHS disposition |
|---|---|
| Identifier or constant path | Name resolution decides whether a bare identifier in a Rust pattern resolves to a constant path or introduces a binding. A PHS label names a constant without binding the subject. `const int LIMIT = 7; echo match (7) { LIMIT => 42, default => 0 };` printed 42. |
| Structural equality of constant patterns | Rust checks `PartialEq` and recursive structural equality of the constant value. A derived struct comparison can qualify when its fields qualify. PHS label admission uses the documented subject domains of exact integers, byte strings and matching nominal enums. |
| Compile-time availability and exhaustiveness | Rust requires the constant value during pattern construction. A qualifying constant participates in exhaustiveness as a pattern. PHS resolves admissible named labels and still requires a default in a match expression. |
| Whole-value binding plus a range | Rust `n @ MIN..=MAX` tests named bounds while binding the accepted subject. In PHS a typed parameter already names the subject. An ordered boolean arm using both named comparisons returned `0,1,3,0` for `0,1,3,4` with bounds 1 and 3. |
| Bound slice remainder | Rust `[first, middle @ .., last]` on a borrowed slice can bind endpoints and retain a borrowed view of the middle. PHS B7 checks length and binds the two typed endpoint locals. That control returned `0,42` for vectors of length one and three. It checks endpoint access only. |
| Mixed move and reference bindings | A Rust compound pattern can move one noncopyable field and borrow another, restricting later use of the original aggregate. PHS ownership cases use explicit field access and named moves. Positional destructuring B2 verifies integer extraction and does not establish mixed field ownership transfer. |

[Rust identifier patterns](https://doc.rust-lang.org/reference/patterns.html#identifier-patterns), [Rust constant patterns](https://doc.rust-lang.org/reference/patterns.html#constant-patterns), [Rust rest patterns](https://doc.rust-lang.org/reference/patterns.html#rest-pattern), [PHS match contract](../../match_v0_2.md), [PHS endpoint case B7](report.md).

## Swift switch patterns and evolving enums

The closed and nonfrozen enum coverage checks ran in both Swift language modes. Other Swift patterns here use reference evidence. The branch-local PHS controls exercised ordered predicates, computed-label rejection and a nullable element specialization boundary.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Expression pattern evaluation | Swift uses `~=` for expression patterns, including range membership. PHS rejected `label()` as a constant match label with `Match label requires a literal, named constant or enum case`. |
| Overloaded pattern matching | Swift can overload `~=` to compare a custom pattern with a subject of another type. PHS can call a typed predicate by name in a boolean match. A range predicate probe printed `PP42`: the first test failed, the second succeeded, and the third was skipped. |
| Tuple pattern context | Swift permits nested expression patterns in a switch tuple case, such as `case (0, 0)`. The same tuple pattern is invalid as the ordinary binder in a `for-in` loop. PHS B2 verifies positional assignment and B3 records the separate traversal-binder rejection. |
| Optional pattern in traversal | Swift `for case let value? in values` filters absent entries and binds the present payload, including zero. The branch rejected the tested PHS `vector<?int>` at specialization. PHS IX3 verifies explicit indexed traversal for an available nullable text vector and records the foreach lowering boundary. |
| Case-local cast and predicate | Swift can use `case let literal as Literal where literal.value >= 0` to cast, bind and check the refined payload in one arm. PHS K4 uses an early subtype check followed by a typed field read and a separate predicate. |
| Library enum fallback | A switch over a nonfrozen library enum needs coverage for future cases. Swift's `@unknown default` also diagnoses currently known cases that lack explicit coverage. PHS C6b and the compiler namespace-separator edit show a newly added flavor reaching an ordinary default without a build diagnostic. |

[Swift patterns reference source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/ReferenceManual/Patterns.md), [Swift switching over future enumeration cases](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/ReferenceManual/Statements.md#switching-over-future-enumeration-cases), [PHS match contract](../../match_v0_2.md), [Compiler flavor edit](workflows.md#edit-to-add-a-flavor-with-a-dot-separator).

## Rust loop results and named exits

Rust dispositions use the language reference. The PHS controls ran through the branch-local launcher.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Value-producing loop | Rust can initialize a local from `loop { ... break value; }`. PHS rejected the tested loop expression. Inside a PHS statement loop, `break 42` is parsed as a transfer depth and failed with `Exit depth exceeds enclosing eligible targets`. |
| Explicit hit and exhaustion values | A Rust `loop` advancing an iterator can break with `Some(hit)` or `None` on exhaustion. The PHS alternative used a function returning `?int`, an early return on zero and `return null` after traversal. The caller proved presence, extracted into an explicit `int` local and printed `0,missing` for the two inputs. |
| Named loop destination | Rust labels select an enclosing loop for either break or continue. PHS rejected the attempted named loop spelling. Its numbered transfers select eligible enclosing constructs, so adding another eligible construct can change which depth is needed. |
| Labeled block result | Rust can use `'done: { if invalid { break 'done fallback; } compute() }` to exit a value-producing block. A typed PHS function can put both outcomes behind a result boundary and use an early return for the fallback. |
| Type joining and unit exits | Rust joins its loop break operand types using least upper bound coercion. Bare break contributes unit. A labeled block also includes its final operand in the join. A PHS typed function admits each return at the declared return boundary. |
| Cleanup during transfer | Rust exit expressions leave enclosing scopes and their locals are dropped according to the drop scope rules. The branch-local PHS loop-finally probe passed, verifying cleanup before the numbered transfer reached its destination. |

[Rust loop and labeled block expressions](https://doc.rust-lang.org/reference/expressions/loop-expr.html), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes), [PHS loop-finally probe](probes/loop-finally.phs), [PHS statement selection and exits](../../match_v0_2.md#statement-selection-with-switch).

## Swift guard and conditional binding

The guard binding and failure-exit controls ran in both Swift language modes. The remaining Swift dispositions use the language reference and Swift Evolution. The PHS controls ran through the branch-local launcher.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Binding scope | Swift `if let` exposes the unwrapped binding in the successful branch. `guard let` exposes it for the rest of the enclosing scope after the guard. PHS can declare the concrete payload local after an explicit early return. The attempted `guard let` syntax failed to parse. |
| Ordered checks and dependent inputs | Swift allows comma-separated bindings and Boolean checks in sequence, so a later lookup can use the earlier payload. In PHS, an explicit nullable test and typed local preceded the dependent lookup. The two calls printed `A-1,AB42`, showing that the lookup was skipped on absence and received the present zero on success. |
| Required exit on failure | Swift requires the guard failure branch to leave the enclosing scope or call a function returning `Never`. Removing the early return from the PHS control still allowed compilation. The subsequent extraction failed at runtime with `carrier_no_value` for null. |
| Shorthand shadowing | Swift 5.7 introduced `if let value` and `guard let value` for an existing optional binding. PHS rejected redeclaring the parameter name as a concrete local in the same scope with `Duplicate local: input`. A distinct payload name makes the typed boundary available after the check. |
| Mutable optional binding | Swift `if var` introduces a mutable unwrapped binding whose reassignment does not replace the original optional. For a scalar PHS value, the explicit payload local supplies an independent destination for later assignment. The executed PHS control verifies extraction and ordered use. |

[Swift guard statement source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/ReferenceManual/Statements.md#guard-statement), [Swift optional binding source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/LanguageGuide/TheBasics.md#optional-binding), [Swift optional binding shorthand](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0345-if-let-shorthand.md), [PHS typed authoring guide](../../authoring_guide.md).

## Swift deferred cleanup and protected regions

The Swift cleanup and transfer controls ran on Swift 6.2.3 in both language modes. The PHS controls ran through the branch-local launcher. [Toolchain observations](#swift-623-focused-toolchain-observations).

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Cleanup starts after registration | Swift `defer` applies after execution reaches its declaration. In PHS a second protected region can start only after the later acquisition. Returning before that region ran only the outer finalizer in the probe, printing `ABO00` including the returned zero. |
| Reverse registration order | Multiple Swift defers in one scope run newest first. The nested PHS regions ran the inner cleanup then the outer cleanup on return and throw. Inside-out order followed from the nesting. |
| Cleanup observes local state | Swift's deferred code executes at scope exit. In PHS the inner finalizer read the current value 7 and changed it to 42, which the outer finalizer then observed. The caller still received the return value 7, evaluated before cleanup. The trace was `ABCI7O427`. |
| Cleanup scope | Swift can register same-scope cleanup after binding the resource it will use. A PHS local declared only inside a protected body was invisible in its corresponding finally. In the successful control the cleanup state was declared before the protected region. |
| Nonlocal transfer from cleanup | Swift rejects control transfer out of a defer, including a thrown error. PHS rejects a return or loop transfer escaping finally. It allows a cleanup throw to replace pending completion. A nested probe caught `cleanup` after both the work body and finalizer threw. |
| Surface spelling | PHS rejected the attempted standalone `defer { ... }` spelling. The X1 and LF1 comparisons show PHS cleanup attached to an explicit protected region for return, throw and loop exit. |

[Swift defer statement source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/ReferenceManual/Statements.md#defer-statement), [Swift cleanup guide source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/LanguageGuide/ErrorHandling.md#specifying-cleanup-actions), [PHS exception and finalizer contract](../../exceptions_v0_2.md), [OpenM3 nested cleanup edit](workflows.md#edit-to-recover-from-a-missing-required-alias).

## Rust iterator completion and fused traversal

The Rust controls ran on rustc 1.86.0 in Edition 2024. The PHS controls ran through the branch-local launcher.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Item and end representation | Rust `next(&mut self) -> Option<Item>` uses an enum result. PHS custom `Iterator<int>` uses `next(int &$value): bool` and exposes the output only on success during foreach. Both models can deliver zero as an item. |
| First end signal and subsequent traversal | The Rust iterator returned `Some(0)`, `None`, and `Some(42)` over three pulls. A PHS custom cursor returned true with zero, false, then true with 42. Two successive traversals of the same cursor printed `0\|42`, showing that false ends the current traversal and a new traversal can ask again. |
| Permanent completion | Wrapping the same iterator in `fuse()` satisfied an explicit `FusedIterator` bound. Three pulls returned `Some(0)`, `None`, and `None`, with only two calls to the underlying iterator. The PHS generated cursor contract promises permanent completion. In the probe, the first traversal printed `A0` and broke. The second resumed and printed `F` during completion. The third emitted nothing. This promise came from the generated cursor contract, independent of the custom cursor control. |
| Borrowed traversal | The Rust loop consumed zero through a mutable borrow and broke. Moving the iterator through a generic identity function then resumed with 42. PHS foreach borrows a named generated cursor. The same completion probe observed the suspended producer resume after the break. |
| Advance failure | Collecting a mutable borrow of an iterator of results stopped at `Err("row")`. A later pull on the same iterator returned `Some(Ok(42))`, distinguishing failure within the item type from the end signal. A PHS generated cursor with a division by zero during its second yield emitted the first item, then failed at the runtime boundary. A separate producer calling an authored throwing helper failed scalar lowering in the tested command, so that variant did not verify resumption after an authored throw. |

[Rust iterator and fuse](https://doc.rust-lang.org/std/iter/trait.Iterator.html#method.fuse), [Rust FusedIterator](https://doc.rust-lang.org/std/iter/trait.FusedIterator.html), [PHS generated cursor contract](../../generators_v0_2.md), [PHS custom iterator fixture](../../../compiler/tests/iterator.php).

## Swift conditional expression typing

Selected Swift expression forms and exhaustiveness controls ran in both language modes. The remaining dispositions use the accepted SE-0380 design. The PHS controls ran through the branch-local launcher.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Value-producing if | Swift admits an `if` expression with an explicit else and a value expression in each ordinary branch. The attempted PHS direct `if` initializer failed to parse. The PHS ternary uses an expression in both arms. |
| Exhaustive switch expression | A Swift switch expression can cover all cases of a closed enum without default. The branch rejected a PHS match with both cases of its two-case enum listed and no default. |
| Independent arm inference | SE-0380 discusses independent branch type checking. The Swift 6.2.3 class controls below also admit a common superclass. PHS rejected integer and floating arms of a match even with a declared floating local, with `Match result types must be identical`. |
| Supplied superclass in conditional expressions | Swift 6.2.3 inferred `Base` from a required child and required base in either arm order in Swift 6 mode. An `inout Base` parameter confirmed the inferred binding type. The ternary spelling also inferred the base. The tested PHS supplied-ancestor join was rejected. |
| Inferred superclass for siblings | In Swift 5 and 6 modes on 6.2.3, the `if` expression over two sibling classes inferred their common `Base`. The mutable result bound to `inout Base`. The PHS contract requires a supplied common type. |
| Optional child and required base fallback | In both Swift modes, `Child? ?? Base` inferred a required `Base` and selected the fallback on nil. The Swift 6 identity control mutated the selected present child and observed the update through the original reference. The tested PHS mixed-nullability coalesce was rejected. |
| Explicit contextual destination | Swift permits an explicit destination type to supply context to branches. PHS also supports a contextual boundary for selected forms. Its declared floating return with integer and floating ternary arms printed `42,0.5`. The match test above retained strict arm agreement. |
| Throwing and diverging branches | Swift permits a throwing branch and allows `Never` branches without a value of the common result type. PHS admits a throwing default. Its integer boolean-condition match printed `42,miss` across hit and caught miss. The string-valued control remains a lowering discrepancy. |
| Pattern-bound branch values | A Swift switch expression can bind a case payload and use it in the branch expression. PHS K4 expresses a related typed payload read with a subtype check and a named local. PHS constant labels do not establish payload bindings. |

[Swift if and switch expressions](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0380-if-switch-expressions.md), [PHS match contract](../../match_v0_2.md), [PHS ternary result rules](../../conditional_expression_matrix.md#v02-full-ternary-selection), [PHS throwing-default matrix](phs-reference-index.md#throwing-match-defaults-by-result-type).

## Swift optional-chain mutation and completion

The Swift completion, optional subscript update and result-composition controls ran on Swift 6.2.3 in both language modes. The PHS controls ran through the branch-local launcher. [Toolchain observations](#swift-623-focused-toolchain-observations).

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Optional property assignment | Swift can assign directly through an optional receiver and skip the value expression on absence. PHS OP7 achieves the effect through a typed setter on a nullsafe receiver. Its compound assignment through the field was rejected with `Cannot write through the nullsafe operator (?->)`. |
| Optional subscript write and update | Swift can set or increment an array slot through an optional dictionary entry, skipping the write when the entry is absent. PHS nullsafe chains can feed checked index reads. Conditional mutation needs an explicitly selected receiver or destination. |
| Observing completion of a void call | Swift lifts a method's void result to `Void?` on an optional call, so the caller can observe whether the method ran. PHS admitted the nullsafe void call as a statement and printed `A42` only for the present receiver. Assigning the call result failed with `Void call cannot be used as a value`. |
| Authored completion marker | A PHS setter returning true on completion can place the marker in `?bool` when called through `?->`. The control printed `skipped,Aupdated`. It changes the method's declared result and preserves the skipped argument effect. |
| Optional result composition | Swift chains through methods or properties that already return an optional without adding another optional layer. A PHS `?int` return under a nullsafe call likewise fit a single `?int` local. Absent receiver, absent method result and present zero printed `7,7,0` with a fallback of 7. |

[Swift optional chaining guide source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/LanguageGuide/OptionalChaining.md), [PHS nullsafe contract](../../conditional_expression_matrix.md#php-nullsafe-access), [PHS optional receiver comparisons](report.md).

## Rust residual propagation and result carriers

The Rust controls ran on rustc 1.86.0 in Edition 2024. The user-defined `Try` boundary is reference-based. The PHS controls ran through the branch-local launcher.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Result payload and early exit | Rust `stage(valid)?` retained successful zero and ran the transform only on success. PHS used a direct `take` guard and explicit failed return. The checked-results probe verified zero on success and the original diagnostic on failure. The attempted postfix `stage()?` did not parse. |
| Error conversion | The failing Rust call invoked the authored `From<Stage>` conversion once and returned the message in the enclosing function’s distinct error type. PHS can explicitly wrap the extracted diagnostic in the failure return. The test printed `SPSrelay: invalid`, with the success effect absent on failure and the caller's prior output preserved. The wrapper produced a new diagnostic with added context. |
| Option propagation | The Rust option control produced `Some(1)` from `Some(0)` and returned `None` early for absence. Applying `?` directly to an option in a result-returning function failed with E0277. PHS K6 uses an explicit null test and a typed payload local. PHS can return null from a nullable function. |
| Non-error early stop | The Rust `ControlFlow` control incremented its continue value and returned `Break(42)` unchanged. PHS SG7 verifies an authored status enum and typed output. It requires the caller to choose and execute the exit. |
| Poll propagation boundary | In both Rust poll carriers, `?` let Pending continue through the function and returned a ready error early after conversion. In the nested carrier, ready absence also continued, separately from Pending and present zero. PHS SG7 tests only the three-state value boundary and SR2 records the tested nested result specialization failure. |
| Extensibility and context | Rust's reference marks user implementations of the underlying `Try` trait unstable. PHS binds extraction to its published carriers and recognized contexts. Combining `take(...)` into a larger `\|\|` expression failed the direct-use diagnostic in the probe. |

[Rust try propagation expression](https://doc.rust-lang.org/reference/expressions/operator-expr.html#the-try-propagation-expression), [Rust From conversion](https://doc.rust-lang.org/std/convert/trait.From.html), [PHS checked carriers](../../carrier_slice.md), [PHS checked result probe](probes/checked-results.phs).

## Swift 6.2.3 focused toolchain observations

These probes used `swiftc` from Swift 6.2.3 RELEASE, target `x86_64-unknown-linux-gnu`, with a writable module cache under `/tmp`. Every row used both `-swift-version 5` and `-swift-version 6`. The Sendable diagnostic also used `-strict-concurrency=complete`.

| Focused comparison | Swift 5 language mode | Swift 6 language mode |
|---|---|---|
| Typed errors | Compiled and ran explicit typed closure forwarding, `throws(Never)` assignment to a nonthrowing function type, an associated `Never` protocol failure, and typed `Result.get()` catch binding. The injected incompatible error was rejected as `StorageError` could not convert to `ParseError`. | Same results. |
| Noncopyable ownership | A `~Copyable` ticket was borrowed, then consumed and printed 42. A subsequent borrow after consumption failed during compilation. | Same results. |
| Partial consumption and deinitialization | Consuming the left field and then inspecting and consuming the right field printed 42. A whole-pair borrow after consuming the first field failed. Adding a pair deinitializer also made partial consumption fail. | Same results. |
| Generic and conditional copyability | A generic `borrowing T` with `T: ~Copyable` inspected the remaining ticket. Conditional `Copyable` admitted copying `Box<Int>` and rejected copying `Box<Ticket>`; the positive control printed `42 7`. | Same results. |
| Enum payload dispatch | Borrowing a local enum inspected its noncopyable payload and a later consuming switch transferred that payload, printing 42. Moving the enum binding to global scope made the consume fail. | Same results. |
| Sendable constraint | A mutable class without conformance passed typechecking with a Sendable warning. | The same source failed typechecking with a Sendable error. |
| Actor hop and reentrancy | An actor method suspended on a checked continuation. A separate awaited actor call changed the state and resumed it, so it printed `0 42`. Removing `await` from the external call produced an isolation warning. | Same runtime result. The removed await produced an isolation error. |
| Transfer and subsequent use | An actor accepted a newly created mutable class instance through a `sending` parameter and later read 42. Reading the original instance after the transfer produced a data-race warning. | Same runtime result. Reusing the instance produced a data-race error. |
| Default isolation | The unannotated global function ran from a nonisolated caller with `-default-isolation nonisolated`. Switching only the default to `MainActor` produced an isolation warning. | The nonisolated build ran and the MainActor build failed with an isolation error. |
| Actor-isolated conformance | Passing a value through a `@MainActor` protocol conformance in the matching context printed 42. Changing only the caller to nonisolated produced an isolated-conformance warning. | Same runtime result. The nonisolated caller failed typechecking. |
| Optional mutation and completion | A void method called through an optional receiver produced `Void?`. The absent case skipped the argument, the present case stored 42 with exactly one argument evaluation. An optional dictionary-array update skipped a missing entry and updated the present element. Calling a method returning `Int?` through an optional receiver fit a single `Int?` destination. | Same results. |
| Deferred cleanup | Early return before the second registration produced `O0`. After both registrations, return and throw both produced `I7O42`; the normal caller still received 7. A throw or return escaping a defer was rejected. | Same results. |
| Guard failure exit | Optional binding accepted present zero and returned the fallback on nil. Deleting the failure return while keeping an effect in the else block was rejected as guard fallthrough. | Same results. |
| Conditional and switch expression | A contextual `Double` return admitted integer and fractional branch expressions. A string-valued switch expression labeled two integer tags and threw on an unknown tag. The input counter verified one evaluation for each of the three calls. | Same results. |
| Closed and evolving enum coverage | Adding a third case to a closed local enum failed exhaustiveness. A separate library built with library evolution exposed three cases to a client. The client with two explicit arms and `@unknown default` produced a warning naming the omitted known case. Covering it passed with warnings treated as errors. | Same results, including the warning for the library case. |
| User-defined expression and attached roles | A freestanding expression expanded to 42. A single attached attribute added a `solve()` member and the protocol conformance that admitted the generated member through a generic caller. The executable printed `42 42`. Changing the declared member name to `other` failed with `declaration name 'solve()' is not covered`. | Same results. |
| User-defined declaration role and source layout | Declaring and expanding a freestanding macro in a library source and calling its generated function from a separate entry source printed 42. Declaring, expanding and calling it in the same tested executable source failed at native compilation with multiple definitions of the generated symbol. An alternate local expansion did not expose the generated function to the following statement. An advertised-name mismatch was rejected during typechecking. | Same results. |
| Peer, member attribute and accessor roles | A fixed-name peer generated a sibling callable. A member-attribute macro added an accessor macro to the model property, and the composed probe printed `1 42 42` for the authored function, peer and computed getter. Removing the member attribute restored a required stored-property initializer argument. Changing the global peer's name declaration to `arbitrary` was rejected. | Same results. |
| Attached body signature | A body macro filled a bodyless function with `return 42` and the executable printed 42. Keeping the expansion fixed while changing the authored return type to `String` produced a type error in the expansion. | Same results. |
| Property observers and in-out writeback | Constructor assignment emitted no observer events. A first write, a repeated equal write and passing the field to a read-only in-out function each emitted the base will-set, base did-set and child did-set events in that order. | Same results. |
| Initialization accessor order | A computed property initialized backing storage from an already-initialized offset and its incoming value, producing 42. A later assignment used the setter and stored 9. Reversing the two constructor assignments failed with `variable 'self.offset' used before being initialized`. | Same results. |
| Property-wrapper initialization and projection | A synthesized memberwise initializer mapped the supplied integer to the wrapper initializer. The projected write count started at zero and became two after equal assignments. The probe printed `42 2`. | Same results. |
| Result-builder branch and loop checks | A typed route builder produced `[0, 42, 8, 9]` on the true path and `[0, 7, 8, 9]` on the false path. Changing the false branch to text caused a type error even though a caller chose true. Removing `buildArray` rejected the loop. The PHS explicit vector counterpart printed `0,42,8,9`. | Same results. |
| Existential and opaque results | An `any Reader` factory selected two different concrete structs and printed `7 42`. The same edit in a `some Reader` factory was rejected. Two calls to the same opaque factory shared a generic type argument. A call to a second opaque factory conflicted with that argument even when both implementations returned the same concrete type. | Same results. |
| Implicit existential opening | An `any Source` value passed to a generic function that read its associated item. The result was available as `Any` and contained integer 42. A typed `Int` destination failed without extraction. | Same results. |
| Standard macro expansion | The `#fileID` expression compiled and produced the expected module-relative file identifier. An `@Observable` class compiled and notified a tracked reader on the first update. | Same results. |

These observations apply to the exercised source forms. The user-defined plugin used the toolchain-bundled SwiftSyntax modules and compiler plugin message interface. The probe did not require a separate package download. The remaining macro-role combinations and isolation shapes still require individual controls. [Typed errors](#swift-typed-error-propagation), [Noncopyable values](#swift-noncopyable-values), [Macro roles](#swift-macro-roles), [Isolation and transfer](#swift-isolation-and-transfer-rules).

## Rust method candidates and qualified receivers

Rust dispositions use the language reference and official book. The PHS controls ran through the branch-local launcher.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Ordered receiver candidates | Rust constructs receiver candidates by dereferencing, trying the associated borrowed forms, and considering array unsizing at the end. Selection can therefore find an earlier borrowed trait receiver before a later candidate. PHS member calls use the prepared receiver type. Its explicit interface-view control returned 42. |
| Inherent and trait methods at one candidate | Rust searches inherent methods and visible trait methods for each candidate, with type-parameter bounds taking precedence among trait sources for a type parameter. PHS resolves an ordinary declared member on its receiver. Q9 separately tests the interface-specific parameter names and defaults. |
| Explicit method implementation selection | Rust `<T as Trait>::name(&value)` names both implementation and receiver. PHS rejected `First::get($value)` with `Instance method requires a receiver: First::get`. Binding the value through the nominal interface and using member-call syntax ran. |
| Associated function without a receiver | Rust can use `<Dog as Animal>::baby_name()` to select an associated function's implementation when a receiver is unavailable to infer the implementing type. PHS has explicit static qualification and separate called-type behavior. The attempted instance call above does not establish a trait-qualified static form. |
| Ancestor implementation versus trait implementation | Rust trait qualification selects the implementation for the named type and trait. PHS `parent::rank(...)` selects a lexical ancestor body on the current instance. The branch-local ancestor probe verified that this direct call can coexist with a virtual call reaching the derived override. |

[Rust method call lookup](https://doc.rust-lang.org/reference/expressions/method-call-expr.html), [Rust fully qualified syntax](https://doc.rust-lang.org/book/ch20-02-advanced-traits.html#fully-qualified-syntax-for-disambiguation-calling-methods-with-the-same-name), [PHS ancestor dispatch probe](probes/ancestor-dispatch.phs), [PHS interface and inheritance contract](../../inheritance_v0_2.md).

[Swift property wrapper proposal](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0258-property-wrappers.md), [Swift result builder proposal](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0289-result-builders.md).

## Rust coercion sites and common result types

The Rust controls ran on rustc 1.86.0 in Edition 2024. The Linux x86-64 compiler and standard library came from the official distribution and passed the published SHA-256 checks. The PHS controls ran through the branch-local launcher.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Expected type at a coercion site | Rust applies eligible coercions at typed bindings, arguments, returns and certain nested expression sites. PHS likewise uses enclosing types at specific destinations. Its checked callback and declared return probes record the exact admitted conversions. |
| Common type across branches | With an explicit `&dyn Reader` destination, both a match returning references to two different concrete implementations and an if expression bound to a typed local compiled and dispatched correctly. Removing the destination type from the tested if expression produced E0308. PHS exact match admission rejected two distinct concrete implementations even under a declared `Reader` return. A ternary selecting two functions already returning `Reader` passed and printed `CA7CB42`. Directly placing the two constructors in the ternary reached an unsupported scalar-lowering diagnostic in the tested command. |
| Trait object coercion | Rust can erase a concrete type to a dynamically dispatched trait object at an eligible unsizing site. PHS can convert a concrete object to its declared nominal interface at a function return. Its interface factory probe preserves dispatch after representation changes across that boundary. |
| Common trait-object type supplied by one branch | Rust 1.88.0 in Edition 2024 inferred the supplied `&dyn Reader` type when the other branch was `&Concrete`. Both branch orders compiled and executed without annotating the result. PHS SW3 rejected its analogous concrete/interface join in the tested paths. |
| Coercion while constructing a wrapper | `let nested: Option<&dyn Reader> = Some(&concrete);` compiled and dispatched the inner reference. Moving `Some(&concrete)` to its own inferred local first produced `Option<&Concrete>`. Assigning that formed value to `Option<&dyn Reader>` failed with E0308. The argument to `Some` is the coercion site in the successful form. |
| Supertrait object coercion | Rust coerced `&dyn Named` to `&dyn Reader` and dispatched the parent method to return 42. In PHS a nominal interface view chooses a declared contract. The verified interface cases cover multiple views of the same instance and inherited interface admission independently. |
| Array-to-slice unsizing | Rust passed a borrowed two-element fixed array to a function taking `&[i32]`, which observed length 2. The PHS fixed-array probe checked named extent, copy isolation and bounded indexing. Its result is a fixed-shape value. Collection reference inputs are separately typed. |
| Deref coercion and shared reborrow | Passing a borrowed `Deref<Target = i32>` wrapper and a mutable integer reference to the same `&i32` parameter returned 42 and 7 respectively. `DerefMut` remains reference-based here. The PHS scalar callback probe admitted an exact read-only reference input and printed 42. It verifies the declared borrow boundary without an authored dereference protocol. |

[Rust type coercions](https://doc.rust-lang.org/reference/type-coercions.html), [PHS conditional interface probe](probes/conditional-interface-choice.phs), [PHS fixed-array probe](probes/fixed-shape.phs), [PHS read-only callback probe](probes/readonly-callback-slot.phs).

## Swift parameter packs and per-position contracts

The Swift controls ran on Swift 6.2.3 in Swift 5 and 6 language modes and produced the same results. The PHS controls used the branch-local launcher.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Heterogeneous pack expansion | A function taking `repeat each T` returned a tuple checked as `(Int, String, Bool)`, preserving each position's type. A PHS homogeneous integer tail admitted empty and populated calls and rejected the string argument. The attempted `each T` generic declaration failed parsing. |
| Equal shape and element types | One `each T: Equatable` pack tied the two tuple parameters together. A shorter second tuple failed the expected-type check. A same-length tuple with an integer substituted for a string failed with conflicting generic pack arguments. |
| Exit from pack iteration | A `for ... in repeat` loop stopped after evaluating its first two element expressions. An empty pack ran no effects. The populated probe recorded only zero and text before its break, leaving the Boolean unevaluated by the loop expression. Argument evaluation at the call is a separate boundary. |
| Runtime sequence expansion | PHS A22a–c verify homogeneous tails including forwarding a typed vector in a supported call shape. The Swift probe's pack comes from a statically typed argument list and does not expand a runtime array into arbitrary generic type positions. |

[Swift parameter packs](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0393-parameter-packs.md), [Swift pack iteration](https://raw.githubusercontent.com/swiftlang/swift-evolution/main/proposals/0408-pack-iteration.md), [PHS variadic comparisons](report.md).


## Swift ARC capture and observer lifetime

The Swift controls ran on Swift 6.2.3 in Swift 6 mode. The PHS controls used the branch-local launcher.

| Swift boundary | Evidence and PHS disposition |
|---|---|
| Weak capture while live and after expiry | The callback read 42 while a strong owner existed. Clearing that owner ran deinitialization and the weak capture returned nil. The PHS weak observer likewise changed from a successful lock to absence once the nullable owner was cleared. |
| Unowned capture after expiry | The callback read 42 while the owner was live. A separate process calling the same capture after deallocation terminated with the unowned reference diagnostic. PHS weak locking instead supplies a nullable result at the tested boundary. |
| Strong closure cycle | The owner retained its callback and the callback captured the owner strongly. Clearing the external owner left the weak observer live. Clearing the callback through that observer broke the cycle, ran deinitialization and left the weak observer nil. PHS U4 verifies owning closure capture and explicit release on a separate lifecycle shape. |

[Swift ARC guide](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AutomaticReferenceCounting.md), [PHS moving and observing owners](report.md#moving-and-observing-owners).

## Rust layout guarantees and target observations

The probe used rustc 1.88.0 in Edition 2024 on x86-64 Linux and avoided constructing invalid values.

| Type or boundary | Contract and observed layout | PHS disposition |
|---|---|---|
| Transparent wrapper | `#[repr(transparent)] struct Id(NonZeroU32, PhantomData<String>);` delegates layout and ABI to its nonzero field. The tested size and alignment were both 4. ABI equivalence comes from the reference. | The PHS tests use authored nominal records and native layout facts. They supply no transparent wrapper with a delegated ABI. |
| Guaranteed optional representation | `Option<Id>` measured 4 bytes with alignment 4. `Option<fn()>` matched its function pointer at 8 bytes with alignment 8. The library promises equal size, alignment and call ABI for the listed types and states when all-zero bytes represent absence. | PHS nullable and callable cases compare absence and dispatch at the source boundary. They do not prove an optional native layout guarantee. [Optional ID design](cases.md#optional-positive-id-and-native-representation). |
| Optional types outside the stated list | `Option<u32>` measured 8 bytes and `Option<*const u8>` measured 16 bytes, compared with payload sizes of 4 and 8. These are target and compiler observations. | PHS source-level numeric and native pointer comparisons make no matching size assertion. |
| C-sized padding and packed alignment | The C-order record containing `u8` and `u32` measured size 8, alignment 4 and second-field offset 4. The packed C-order record measured 5, 1 and 1. An outer C-order record with a leading byte and that packed record measured 6, 1 and payload offset 1. The reference gives the layout algorithms. The numeric results are for the tested target. | R2 tracks source access to target field offsets and R8 the native publication of a fixed-byte field. |
| Packed access by value and by reference | Copying the packed field by value printed 42. The otherwise identical edit borrowing it failed with E0793. | PHS whole-field borrowing tests use admitted stable fields. They supply no aligned-reference guarantee for a packed native field. |

[Type layout](https://doc.rust-lang.org/reference/type-layout.html), [Option representation guarantees](https://doc.rust-lang.org/1.88.0/std/option/index.html#representation), [PHS native record comparisons](report.md#records-and-native-representation).

## Rust partially initialized owners and field destruction

Rust 1.88.0 in Edition 2024 ran an aggregate with two noncopyable resources. Each resource's destructor printed its label. The branch-local PHS controls used a source-authored `Leaf` and typed unique slots.

| Rust boundary | Evidence and PHS disposition |
|---|---|
| Move one field and use its sibling | Explicitly destroying the first field by value printed `first`. The code then read the surviving field and printed `body:next`. Scope exit printed `next` once. The PHS `unique<Leaf>` field was rejected before execution with `Instance fields with unique owners require move-only aggregate support`. See U3 for the aggregate ownership gap. |
| Reinitialize the moved field on one path | Reassigning the first field before leaving the scope caused cleanup to print `replacement,next` in declaration order. The unrepaired path printed only `next` at scope exit. A PHS named unique local accepted a fresh allocation after `move` and read its replacement value 42. That control covers whole-slot reuse. |
| Parent destructor restricts field extraction | Adding a `Drop` implementation to the Rust parent rejected the same field move with E0509. The source place restriction applies even when the parent's drop body is empty. The PHS aggregate declaration already fails with the diagnostic above. |

[Rust movable places](https://doc.rust-lang.org/reference/expressions.html#moved-and-copied-types), [Rust destruction](https://doc.rust-lang.org/reference/destructors.html), [PHS ownership contract](../../ownership_slice.md), [PHS ownership comparisons](report.md#moving-and-observing-owners).

## Swift class initializer phases and delegation

Swift 6.2.3 ran these controls in Swift 6 mode. The PHS controls used the branch-local launcher.

| Initializer boundary | Evidence and PHS disposition |
|---|---|
| Child-owned initialization and parent delegation | Swift assigned the child's stored constant, delegated to the parent and then read both values. It printed 7, 42 and 49 in that order. Reversing the assignments around the superclass call was rejected. PHS printed 42 then 7 with the parent call first. Moving the required parent call below the child assignment caused rejection with an argument-count diagnostic for the implicit base initialization path. |
| Inherited property access | A Swift child modified the inherited value after delegation and returned 49. Moving an inherited property assignment before delegation produced a diagnostic for using the receiver before the superclass call. PHS establishes the base subobject before entering the child body. |
| Convenience initializer inheritance | Calling `Child()` ran the inherited convenience initializer and delegated to the child's override of the sole designated initializer. The result included the child's customization. PHS separately supports an effective inherited constructor when the child declares none. See the constructor-boundary comparisons for the tested PHS calls. |

[Swift initializer rules](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/initialization/), [PHS inheritance](../../inheritance_v0_2.md), [PHS constructor comparisons](report.md#constructor-parameters-bound-to-fields).

## Rust import renames and reexports

Rust 1.88.0 built these controls in Edition 2024.

| Import boundary | Evidence and PHS comparison |
|---|---|
| Provider rename while preserving the local alias | With separate `main.rs` and `billing.rs`, `use crate::billing::rate as unit_rate` printed 42. A provider-only rename caused E0432. Changing the import target to `price` restored 42 while retaining the same local call. PHS M1 verified the same edit through a file-local function alias. |
| Public route through a private module | A provider module exposed `detail::amount` through `pub use detail::amount as price`. A consumer imported the provider module using a grouped `self as billing` and obtained 42 from `billing::price()`. Reaching through `billing::detail` directly failed with E0603. PHS file-local aliases and project source selection serve distinct purposes. See NI4–NI6 for the tested PHS boundaries. |
| One imported spelling in two namespaces | The same alias `Token` named a tuple struct in a local type annotation and resolved to its constructor in a value expression. PHS NI1 verifies source imports selected by declaration kind. |

[Rust use declarations](https://doc.rust-lang.org/reference/items/use-declarations.html), [PHS namespaces](../../namespaces_v0_2.md), [PHS file-local imports](report.md#file-local-imports-of-types-functions-and-constants).

## Rust process arguments and entry status

Rust 1.88.0 in Edition 2024 ran on the audit Linux host. The argument readers are standard-library APIs. The entry return type is a compiler-checked boundary used by the standard runtime.

| Boundary | Executed evidence and PHS comparison |
|---|---|
| Distinct argument values | `std::env::args_os().skip(1)` yielded an empty byte sequence followed by the bytes for `two words`. PHS EN1 verified the same argument boundaries on a directly launched generated executable. |
| Non-Unicode argument | With a single argument containing byte 255, `args_os()` preserved the byte on Linux. Iterating `args()` over the same argument panicked. A separate PHS binary preserved the same byte through `cli_argv()`. [PHS argument bridge evidence](phs-reference-index.md#native-argument-bridge-and-snapshot-boundaries). |
| Typed return at the process boundary | A custom `Termination` implementation returned `ExitCode::from(7)` from its `report` method. The executable exited 7 on normal return. The branch-local PHS stdin program `return 7;` also exited 7, through its source integer status path. |

[Rust Unicode arguments](https://doc.rust-lang.org/std/env/fn.args.html), [Rust OS arguments](https://doc.rust-lang.org/std/env/fn.args_os.html), [Rust Termination](https://doc.rust-lang.org/std/process/trait.Termination.html), [PHS entry comparison](report.md#program-arguments).

## Swift constrained existential payloads

Swift 6.2.3 ran these controls in Swift 6 mode. The branch-local PHS runner accepted an interface named `IntSlot` with integer getter and setter methods and explicit implementations. The interface-typed client stored and read 42. A declaration using `interface Slot<T>` failed to parse.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Different implementations and one visible payload type | A function returning `any Slot<Int>` selected between two concrete structs. Its caller used the property setter and read its result into an `Int` destination. PHS expressed the specific integer method contract through the nominal interface. |
| Removing the payload constraint | Changing only the factory return to `any Slot` made the setter unavailable, and the getter produced `Any` in the attempted typed destination. The named PHS interface states its particular payload type on each relevant member signature. |
| Opaque result with a visible associated type | The probe read an `Int` from `some Slot<Int>` while leaving the concrete result type hidden. The known payload comes from the same-type constraint. The opaque identity rule has its own probe above. |
| Conditional refinement at runtime | Casting `any Slot` to `any Slot<Int>` preserved the integer cell and returned nil for a text cell containing digits. PHS uses nominal declarations for the tested dispatch and exact dynamic guards for boxed payloads. |
| Invariance of a constrained existential | Returning `any Collection<String>` as `any Collection<Any>` failed typechecking. This is the constrained existential boundary, independent of concrete array conversions. |

[Swift Evolution SE-0353](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0353-constrained-existential-types.md), [PHS interface contract](../../inheritance_v0_2.md), [PHS optional projection controls](report.md#optional-projected-columns).

## Rust trait-object payload types

Rust 1.88.0 ran these controls in Edition 2024.

| Trait-object boundary | Executed disposition and PHS comparison |
|---|---|
| One associated payload type across implementations | A factory returned `Box<dyn Slot<Value = i32>>` with either of two concrete implementations. Both callers wrote and read signed integer 42 through the trait object. The PHS `IntSlot` control used typed methods through a fixed nominal interface. |
| Removing the associated type binding | Changing only the Rust factory signature to `Box<dyn Slot>` failed with E0191. Swift's unconstrained existential exists with a reduced callable surface and can be refined by a conditional cast. The PHS generic interface spelling was rejected in the related control. |

[Rust trait object reference](https://doc.rust-lang.org/reference/types/trait-object.html), [Swift and PHS controls](#swift-constrained-existential-payloads).

## Rust future polling and captured lifetime

Rust 1.88.0 in Edition 2024 ran focused polls using the standard-library task context. The harness controlled each poll directly. Its traces describe these source futures and do not imply an executor's scheduling policy.

| Future boundary | Executed disposition and PHS comparison |
|---|---|
| Dropping before the first poll | Creating and dropping the future destroyed its owned input. The body did not print its entry marker or construct its local. The PHS direct-call contract does not expose a task local to drop. |
| Dropping after a pending poll | The first poll entered the body and reached `Pending`. Dropping the pinned future destroyed the initialized local and input, in that order. The body did not reach its return. The PHS suspended finally probes cover a pending source exit and the S3 comparison covers the missing task control. |
| Ready output has its own lifetime | A ready poll destroyed its local and input. Dropping the completed future left the returned record alive until its separate owner was dropped. PHS separately returns a typed result through await and preserves a shared result's identity. |
| Mutable borrow over a pending poll | A future borrowed a caller integer, suspended for one poll, then updated it to 42. A read inserted between the two polls failed with E0502 while the future still held its mutable borrow. PHS rejects a writable reference parameter on an async declaration. It separately admits a synchronous reference call with an awaited sibling argument. |

[Rust async function declarations](https://doc.rust-lang.org/reference/items/functions.html#async-functions), [Rust Future polling](https://doc.rust-lang.org/std/future/trait.Future.html#tymethod.poll), [PHS async dispositions](phs-reference-index.md#async-expression-and-exit-dispositions), [Awaiting work comparisons](report.md#awaiting-work).

## Swift async in-out access and actor storage

Swift 6.2.3 ran these controls in Swift 6 mode. The helper awaited `Task.yield()` before writing 42.

| Storage boundary | Executed disposition and PHS comparison |
|---|---|
| Function-local variable | An async caller passed a local with `await update(&local)` and read 42 afterward. The PHS `async function update(int &$value)` control failed its owned by-value parameter check. |
| Actor-isolated property | Passing the actor's stored property directly to the async helper failed even inside the actor. The same property passed to a synchronous helper from an isolated method and then read as 42. The PHS actor-hop case S6 tracks the separate absence of actor isolation. |
| Staged actor update | An isolated method copied the property into a function-local variable, awaited the in-out helper, then assigned the updated local back to the property. It read 42 in the exercised run. The two property accesses are explicit and occur on opposite sides of the await. |
| Top-level isolated variable | In the tested Swift executable, passing a mutable top-level variable to the same async helper failed with an actor-isolated variable diagnostic. Moving the variable into an async function admitted it. |

[Swift actor declarations](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md), [Swift in-out parameters](https://docs.swift.org/latest/documentation/the-swift-programming-language/functions/#In-Out-Parameters), [PHS async parameter dispositions](phs-reference-index.md#async-expression-and-exit-dispositions), [Actor-hop comparison](report.md#awaiting-work).

## Rust exact floating payload selection

Rust 1.88.0 in Edition 2024 ran both the closed enum comparator and the erased value control.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Closed enumeration | Pattern matching classified the authored float, integer, text and null alternatives. The float arm returned a typed payload for 1.25 and negative zero. Integer, digit text and null produced absence. PHS D5 classifies the boxed kinds successfully. D3 records the separate payload extraction failure. |
| Erased runtime type | The standard-library `Any` check extracted `f64` from the erased reference, preserving the bit representation of negative zero. It returned absence for `i64`, digit text and unit. This control is closer to an open dynamic input type, with unit used only as a nonfloat test case. |

[Rust enumerations](https://doc.rust-lang.org/reference/items/enumerations.html), [Rust Any runtime type check](https://doc.rust-lang.org/std/any/trait.Any.html#method.downcast_ref), [PHS boxed float evidence](cases.md#boxed-floating-extraction).

## Rust numeric literal tokens and contextual types

Rust 1.88.0 in Edition 2024 ran these controls. The PHS comparator used the branch-local launcher and the earlier literal boundary probes.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Prefixes and separators | Rust printed `10 42 42 42` for `010`, `0x_2a`, `4__2_` and `0b10_1010`. It rejected uppercase `0X2A`. PHS accepts decimal leading zeroes and uppercase hexadecimal, while rejecting the tested separator and binary forms. |
| Inferred and suffixed types | Rust reported `i32` for bare `42`, `u8` for `42u8`, `f32` for `2f32` and `f64` for `2.`. An unsuffixed 42 at a `u8` argument site compiled. PHS rejected `42u8` and uses declared destinations and casts for narrow widths. |
| Literal token versus expression | A declarative macro with a literal fragment captured `42widgets` and stringified the spelling. The same spelling used as a numeric expression failed with an invalid-suffix diagnostic. PHS supplies no corresponding authored macro fragment matcher in this probe. |
| Overflowing-literal lint versus value construction | Rust rejected `256u8` and `1e9999f64` with its default overflowing-literal lint. Allowing that lint produced zero and infinity respectively. A magnitude one greater than the maximum `u128` failed the literal conversion. PHS rejected the overflowing finite-range float spelling. |
| Fractional spelling and underflow | Rust rejected `.42` for lacking an integer part and accepted `1e-9999f64` as zero. PHS accepted the point-leading fraction and also produced zero for the tested underflow literal. |

[Rust numeric tokens](https://doc.rust-lang.org/reference/tokens.html#number-literals), [Rust literal expressions](https://doc.rust-lang.org/reference/expressions/literal-expr.html#integer-literal-expressions), [PHS literal comparisons](report.md#literal-bases-and-dense-index-boundaries).

## Swift numeric literal grammar and literal protocols

The controls used Swift 6.2.3 in Swift 6 mode and the branch-local PHS runner.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Prefixes and separators | Swift printed 10 for `010` and 42 for both `4__2_` and `0b101010`. It rejected `0x_2a` and `0X2A`. These observations distinguish separator placement in the grammar from the common between-digits style. PHS rejects the tested digit separators and binary prefix but accepts uppercase hexadecimal. |
| Hexadecimal floating exponent | Swift evaluated `0x1.5p5` to 42 and `0xFp-2` to 3.75. Its hexadecimal fractional spelling without an exponent failed. PHS rejected the tested hexadecimal float. |
| Decimal point and exponent spelling | Swift rejected both `.42` and `42.`, which the PHS controls accepted. Swift accepted an exponent with an internal separator, `1e1_0`. |
| Floating range diagnostics | Swift compiled `1e9999` with an overflow warning and printed infinity. It printed zero for the observed underflow literal. The PHS controls rejected the overflow literal and admitted underflow to zero. |
| Contextual builtin types | Swift inferred `Int` for bare 42, admitted that token in a `UInt8` destination, and admitted the direct signed minimum in an `Int64` constant. PHS LX13 also accepts the signed decimal minimum in a typed constant, with different admission in an ordinary return expression. |
| Literal protocol on a nominal type | A Swift struct conforming to `ExpressibleByIntegerLiteral` with a `UInt8` input accepted `let mask: BitMask = 42` and stored byte 42. A typed PHS `BitMask` constructor call returned 42. Supplying the bare integer to the nominal parameter failed preparation. |

[Swift lexical structure](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/LexicalStructure.md), [PHS literal comparisons](report.md#literal-bases-and-dense-index-boundaries).

## Swift enum raw values and lookup

Swift 6.2.3 ran these controls in Swift 6 mode.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Implicit narrow integer values | A `UInt8` enum assigned its first implicit case 0 and the case following 254 the value 255. An implicit successor to 255 failed with an overflow diagnostic. PHS requires each backed case to state its value. |
| Raw-value uniqueness and literal formation | Swift rejected the pair `42` and `0x2a` as duplicate raw values. It rejected `40 + 2` because that case required a literal. The PHS controls reproduced those two restrictions. |
| String and floating raw values | An implicit string raw value preserved the case name. A Double-backed enum retained the authored literal 1.25, and lookup of 1.0 returned nil. PHS rejected both the omitted string backing and the floating literal in a case declaration. |
| Failed lookup with a representable integer | A representable `UInt8` with no case returned nil from `init(rawValue:)`. The PHS byte-backed lookup reached a native diagnostic for the corresponding miss. |

[Swift raw-value enumerations](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md), [PHS enum backing checks](phs-reference-index.md#enum-literal-backing-and-membership-boundaries).

## Rust enum discriminant assignment and casting

Rust 1.88.0 ran these controls in Edition 2024.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Constant expressions and implicit progression | A unit-only `#[repr(u8)]` enum printed 0, 254 and 255. The middle discriminant used `250 + 4`, and the other values were implicit. PHS requires an explicit literal backing. |
| Duplicate and overflow diagnostics | A discriminant of `0x2a` collided with 42 and produced E0081. A successor to 255 failed with E0370. PHS also diagnoses duplicates after decoding and checks explicit backings against the declared width. |
| Payload-bearing variant with explicit discriminant | Rust admitted a tuple variant with an explicit discriminant under `repr(u8)`. A pattern extracted its integer payload, and `std::mem::discriminant` distinguished it from the unit variant. Casting the payload-bearing enum directly to `u8` failed with E0605. PHS backed enums expose the scalar through an explicit projection. PHS nominal payload alternatives are covered separately. |

[Rust enumerations](https://doc.rust-lang.org/reference/items/enumerations.html#assigning-discriminant-values), [PHS enum backing checks](phs-reference-index.md#enum-literal-backing-and-membership-boundaries), [PHS enum comparisons](report.md#decoding-backed-enum-values).


## Rust refutable binding syntax and control flow

Rust 1.88.0 ran these controls in Edition 2024.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Binding endpoints in an outer block | The Rust B7 probe returned −1 for empty and singleton slices and 42 for both successful slices. The PHS probe checked the length and bound typed endpoints with indexed reads. |
| Continue and enclosing loop exit | A failed pattern continued the current loop. The next element bound two values, and a labelled break returned their sum as the enclosing loop's value. PHS B7 uses an explicit branch and typed extraction. |
| Failure with possible fallthrough | An arm containing only a logging call failed with E0308. An arm containing a return guarded by a runtime condition produced the same diagnostic. |
| Irrefutable binding with recovery syntax | A tuple pattern with an else arm compiled and produced 42. The compiler warned that the pattern was irrefutable. |
| Initializer ending in a closing brace | A bare block initializer was rejected before else. Parenthesizing that same initializer admitted it and produced 42. |
| Top-level lazy boolean initializer | A bare logical conjunction was rejected before else. Parenthesizing the conjunction admitted it and reached the continuation. |

[Rust let statements](https://doc.rust-lang.org/reference/statements.html#let-statements), [Executed endpoint comparison](cases.md#refutable-sequence-binding).

## Rust block item declarations and statement attributes

Rust 1.88.0 ran these controls in Edition 2024. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Forward reference within a block | A Rust call before the textual declaration of a block-local function printed 42. A named declaration inside a PHS function was rejected. |
| Visibility beyond the declaring block | Rust rejected an outer call to a function declared inside a nested block with E0425. |
| Access to an enclosing value | Rust rejected a function item reading an enclosing local with E0434. A PHS local callable declared with explicit value capture printed 42. |
| Access to an enclosing type parameter | Rust rejected the use of the outer item's generic parameter in the nested function signature with E0401. Declaring the nested item's own type parameter and inferring it at the call produced 42. |
| Associated item outside an implementation's lexical block | An inherent implementation declared in a nested block provided its method to a call made after that block. Rust printed 42 and warned about the nonlocal implementation. |
| Configuration attribute on a local statement | A false configuration attribute removed a let statement whose initializer referenced an unresolved name. Rust compiled the continuation and printed 42. |

[Rust item declaration statements](https://doc.rust-lang.org/reference/statements.html#item-declarations), [Rust statement attributes](https://doc.rust-lang.org/reference/statements.html#attributes-on-statements), [PHS capture comparisons](report.md#callbacks-and-capture-lifetime).

## Swift statement label targets

Swift 6.2.3 ran these controls in Swift 6 mode.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Named transfer through added nesting | A switch inside an inserted loop used `continue scan` for row 0 and `break scan` for row 2. Only row 1 and the completion marker printed. PHS K3 records how inserting a loop changes the destination of an unchanged numbered exit. |
| Break from a labelled nonloop statement | Labelled break admitted an if, a do block and a switch as targets. The executable reached the continuation after all three. PHS admits a switch as a break target and rejected the tested statement-label spelling. |
| Continue and target kind | Swift rejected continued if and switch targets. A bounded labelled do control reentered the block and printed an inside counter of 2 before reaching the continuation. This is a Swift 6.2.3 observation. PHS counts only loop targets for continue. |
| Numeric exit operand | Swift rejected `break 2` in the tested loop. In PHS this syntax selects the second enclosing break target when one exists. |

[Swift statement and transfer labels](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md#labeled-statement), [PHS exit contract](../../compiler_frontends.md), [PHS selection and loop exits](report.md#selection-and-loop-exits).

## Swift slice indices and detached edits

Swift 6.2.3 ran these controls in Swift 6 mode on `[0, 7, 42, 9]`.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Preserved starting index | The Swift slice `source[1..<3]` had start 1 and end 3 and read 7 at index 1. The PHS copied window used index 0 for its first item. |
| Empty slice coordinates | A Swift slice of `2..<2` had equal start and end at 2 and returned nil from `first`. The PHS materialized empty window had count zero. |
| Explicit dense materialization | `Array(window)` used a zero-based domain and read 7 at index 0. PHS CV2 materializes a dense vector directly. |
| Local mutation and replacement | Replacing a slice element and growing a subrange produced `[8,11,12]` at indices 1 through 3. The original source kept `[0,7,42,9]`. PHS verified independent editing of the copied vector. |
| Iteration offsets and collection indices | After dropping the first item, the Swift slice's indices were 2 and 3, while enumeration offsets were 0 and 1. An enumeration offset therefore cannot be used directly as an index here. |

Apple documents that a slice can retain the backing storage of the original array. That retention is reference evidence. The execution controls verified indices and mutation behavior. [Swift ArraySlice](https://developer.apple.com/documentation/swift/arrayslice), [PHS dense window and replacement comparisons](report.md#literal-bases-and-dense-index-boundaries).

## Rust fixed and borrowed slice patterns

Rust 1.88.0 ran these controls in Edition 2024. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Irrefutable fixed-array remainder | Destructuring a three-element array into a first value and a bound rest produced 42 and a statically typed two-element array. Matching the same array with only two positions failed with E0527. |
| Runtime slice length and borrowed middle | Shared slices of length two and three bound endpoints with an empty and a one-element borrowed middle respectively. Length one took the failure arm. A plain refutable local binding failed with E0005. |
| One rest occurrence per slice pattern | Rust rejected a pattern attempting to bind a rest on both sides of a literal token. PHS rejected the tested single starred destructuring target. |
| Disjoint mutable pattern bindings | A mutable array pattern exposed two endpoints and the middle as disjoint mutable bindings. Updates produced `[1,8,43]`. PHS produced the same values through checked indexed writes. |
| Vector growth while pattern borrows remain live | Rust rejected `push` while the three selected bindings remained live with E0499. The PHS attempt to pass indexed endpoints as ordinary mutable reference arguments failed the named-storage check. Its writable foreach has a separate mutation guard. |

A follow-up function used the mutable pattern on a vector and appended after the final use of the bindings. It left a singleton unchanged, updated a pair and appended 99 with an empty middle, and updated all three regions of a longer input before appending. Moving a use of the last binding after the append failed with E0499. PHS verified the singleton and pair results through a length guard, indexed updates and append.

[Rust slice patterns](https://doc.rust-lang.org/reference/patterns.html#slice-patterns), [PHS checked endpoint comparison](cases.md#refutable-sequence-binding), [PHS reference arguments](../../expression_evaluation.md).

## Swift dictionary default subscript writeback

Swift 6.2.3 ran these controls in Swift 6 mode. The comparison uses the branch-local PHS launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Lazy read and missing-key insertion | Reading a present zero skipped the default producer. Reading a missing key returned its default and left the key absent. PHS indexed coalescing reproduced the result and the absence of an inserted key. |
| Compound update on a missing entry | Swift evaluated the default once and inserted 8 after incrementing a default of 7. PHS reproduced it with indexed `??=` followed by an indexed increment assignment. |
| Direct assignment and fallback side effects | Swift 6.2.3 skipped the default on assignment to an existing key. It evaluated the default on direct assignment to a missing key before storing 42. A PHS direct indexed store has no default expression. |
| Inout access with no callee write | Swift passed a missing defaulted entry to a no-op inout function and left the default 7 stored. PHS rejected the indexed mutable argument with its named stable-storage requirement. |
| Present nil versus key removal | For a dictionary whose value type is optional, reading a present nil skipped the default. Assigning nil through the defaulted subscript kept the key. Assigning nil through the ordinary optional subscript removed it. |
| Member mutation through a class reference | Mutating the member through a defaulted class value updated the referenced object. On a miss, the dictionary still had no entry. Assigning an object directly to that subscript installed the reference. |

[Swift Dictionary default subscript](https://developer.apple.com/documentation/swift/dictionary/subscript(_:default:)), [PHS indexed coalescing and conditional store](../../collection_traversal.md#protocol), [PHS missing-key comparisons](report.md#missing-keys-and-present-null-entries).

## Rust occupied and vacant hash entry operations

Rust 1.88.0 ran these controls in Edition 2024. The ledger covers ownership, evaluation and writeback behavior at the entry boundary.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Eager and lazy defaults | Both calls retained a present zero. The eager argument produced its fallback before the call. The closure form skipped the fallback while occupied. PHS OP2 verifies the lazy `??=` path. |
| Key-derived default | A vacant owned string key reached the default closure by reference. The closure returned its length, 3, and the entry retained the key. PHS OP10 verifies key staging when a fallback mutates the original key variable. |
| Mutable access on vacancy | A no-op function taking the mutable result of `or_insert_with` left 7 inserted. PHS can state insertion separately through indexed `??=`; its ordinary mutable parameter binder rejected an indexed slot in the corresponding Swift comparison. |
| Conditional modification and insertion | Chaining occupied-only modification with fallback insertion changed existing zero to 1 and inserted a new value of 42 without modifying it first. |
| Present optional payload | An existing key storing None was occupied. The default closure did not run, and the lookup returned Some(None). PHS OP8 checks an operation whose policy fills both missing and null. |
| Removal and borrow conflicts | Consuming an occupied entry returned the stored pair and removed it. A separate probe rejected inserting elsewhere in the map while a mutable entry reference had a later use, producing E0499. |

[Rust HashMap Entry](https://doc.rust-lang.org/std/collections/hash_map/enum.Entry.html), [Rust OccupiedEntry removal](https://doc.rust-lang.org/std/collections/hash_map/struct.OccupiedEntry.html#method.remove_entry), [PHS missing-key comparisons](report.md#missing-keys-and-present-null-entries), [Swift defaulted subscript](#swift-dictionary-default-subscript-writeback).

## Rust compound assignment evaluation order

Rust 1.88.0 ran these controls in Edition 2024. The right operand marked its evaluation and changed the index from zero to one before returning 35. The branch-local PHS probe used the same two initial values, 7 and 9.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Primitive addition assignment | Rust evaluated the RHS before the index. The write reached index 1 and left `[7,44]`. PHS evaluated the index first and printed `42:9`. |
| Overloaded addition assignment | A Rust nominal counter implementing `AddAssign<i32>` evaluated its indexed place first, then the RHS, then the trait body. The two values ended at 42 and 9. |
| Bounds failure before or after RHS effects | With an out-of-range index, the primitive Rust control ran the RHS before the bounds panic. The nominal control and PHS attempted the destination first and skipped the RHS. |
| Result of assignment | Rust admitted compound assignment as a unit-valued block operand. The tested PHS PHP-flavor standalone forms rejected nesting the scalar or indexed assignment in a parenthesized value expression. The PHS evaluation contract describes the result for admitted expression forms. |

[Rust compound assignment reference](https://doc.rust-lang.org/reference/expressions/operator-expr.html#compound-assignment-expressions), [PHS evaluation contract](../../expression_evaluation.md#compound-updates--2026-10-10), [PHS indexed compound assignment](../../array_semantics.md#indexed-compound-updates).

## Swift subscript selection and inout writeback

Swift 6.2.3 ran these controls in Swift 6 mode using custom integer subscripts. The matching PHS compound control ran through the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Compound assignment index and getter ordering | Swift evaluated the computed index, then the right operand, then the selected getter and setter. Changing the index variable on the right left the selected index at zero. |
| Direct assignment | The Swift setter used the index saved before RHS evaluation and ran once. The getter did not run. |
| Retained class receiver and late value read | A Swift RHS changed the original object's selected value from 7 to 100 and rebound the receiver variable to another object. The getter read 100 from the retained original and the setter wrote 135 there. The replacement kept 7. PHS saved the old indexed value before the RHS, so the matching old-value control wrote 42. |
| Computed writeback after a throw or no-op | Passing the computed Swift subscript as inout invoked both getter and setter even when the function did nothing. A separate function assigned 99 and threw. The setter wrote back 99 before control reached the catch. |
| Yielded mutable accessor cleanup | A Swift `_modify` accessor yielded its array slot to the same throwing helper. Its defer ran during unwind and the stored slot was 99. This accessor spelling is recorded as a tested Swift implementation facility. |

[Swift inout parameters](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md#in-out-parameters), [PHS compound update contract](../../expression_evaluation.md#compound-updates--2026-10-10), [Swift default-entry writeback](#swift-dictionary-default-subscript-writeback).
