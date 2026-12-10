# Python 3.14 reference reconciliation

Doc Status: planning

Every numbered second-level section of the language reference has an audit action below. Each action still needs feature-level examples and dispositions. Python's separately specified typing rules belong to A08, including inference, callable types, overloads, generics, protocols and narrowing. [Language reference](https://docs.python.org/3.14/reference/), [Typing specification](https://typing.python.org/en/latest/spec/index.html).

| Section | Audit actions and disposition |
|---|---|
| 1.1–1.2 | Reference context. Record implementation differences when observable in a case and use the notation to interpret the grammar. |
| 2.1–2.2 | A02. Source decoding, physical and logical lines, indentation and token separation are covered by the lexical ledger below and LX2. |
| 2.3 | A02/A03. LX3 and LX5 cover normalized names and keyword name positions. The lexical ledger also verifies three Python soft keywords as ordinary bindings. |
| 2.4–2.5 | A02/A04. L2 and LX4 cover authored strings, bytes and raw escapes. The formatted and template string ledger below verifies separate evaluation and result boundaries. The [escape diagnostics ledger](#python-escape-diagnostics-and-bytes-source) records literal-specific warnings and errors. |
| 2.6 | A02/A04. LX1 and LX7 cover numeric bases and separators. The lexical ledger verifies Python separator placement. |
| 2.7 | A02/A05. LX6 covers adjacent type delimiters and shift tokens. Operator evaluation is reconciled in chapter 6. |
| 3.1 | A04/A06/A14. The identity ledger verifies comparison, aliasing and mutable contents of immutable containers. |
| 3.2 | A04/A06/A11/A14. The identity ledger verifies selected built-in and authored hash keys. Remaining type families retain their dispositions in the data-model section. |
| 3.3–3.4 | A20 covers special-method protocols including attribute access, descriptors and operators. A16 covers coroutine protocol and suspension. |
| 4.1–4.2 | A01, A03 and A17 cover program units, scopes, name binding and visibility. The [class and dynamic name resolution ledger](#python-class-and-dynamic-name-resolution) verifies the relevant scope boundaries. |
| 4.3 | A15. Exception handling and propagation are reconciled in the try, grouped-failure and raise ledgers. |
| 4.4 | A06/A20. Runtime entry through object construction, attribute access and other special methods is reconciled in the corresponding protocol ledgers. |
| 5.1–5.9 | A17 covers packages, relative imports, resolution, caching, loading, custom import hooks, and entry-module behavior. Section 5.9 is supporting bibliography. |
| 6.1 | A05 covers numeric coercion. |
| 6.2 | A02/A11/A16. Formatted literals, collection comprehensions and generator expressions have focused ledgers below. The collection display ledger covers parenthesized tuples, iterable and mapping unpacking, and repeated keys. |
| 6.3 | A06/A11/A12/A20. Attribute lookup and the call binding ledger below have executed dispositions. The subscription ledger verifies key construction and built-in range behavior. IX2 and CV2 compare typed indexing and slices. |
| 6.4 | A16. The coroutine ledger verifies admitted awaitables, stored coroutine values and the async context boundary. |
| 6.5–6.8 | A05. Power, unary and binary arithmetic and shifts are reconciled in the numeric dispatch and scalar operator ledgers. |
| 6.9–6.11 | A05. Bitwise cases link to BW1–3. The conditional evaluation ledger verifies chained comparisons, operand truth and short-circuit effects. |
| 6.12 | A03. The expression ledger verifies named-expression binding and parenthesis constraints. |
| 6.13 | A10. The conditional evaluation and expression ledgers verify selection and effects. |
| 6.14 | A13. The expression ledger verifies a lambda conditional body and an assignment expression inside a lambda. |
| 6.15 | A11. The parenthesized and display ledger verifies grouping and tuple creation. |
| 6.16 | A05. Call, assignment, subscription and expression ledgers verify ordering at the corresponding sites. |
| 6.17 | A05. The scalar and expression ledgers verify power, unary and conditional grouping. |
| 7.1 | A01/A05. Expression statements evaluate for effect in complete programs. The entry and input ledger verifies display of an expression value in interactive input. |
| 7.2 | A03/A05/A11. Ordinary and augmented assignment, declaration-only annotations and annotated writes have separate executed dispositions below. |
| 7.3 | A15. Assertion condition, message and optimization effects are executed below. |
| 7.4 | A10. The no-op suite is executed below. |
| 7.5 | A03, A11 and A20. Name unbinding and deletion hooks are executed below. |
| 7.6 | A12, A15 and A16. Return placement, cleanup and generator terminal values are executed below. |
| 7.7 | A16. The generator delegation ledger covers yield expressions, injected input and delegated yields. |
| 7.8 | A15. Bare rethrow, automatic context and explicit cause are distinguished below. |
| 7.9–7.10 | A10 covers break, continue and their effect on loop else. |
| 7.11 | A17. The import reconciliation ledger covers named bindings, package execution and loading effects. |
| 7.12 | A03. The scope declaration ledger verifies global rebinding and parser boundaries. |
| 7.13 | A03/A13. The scope declaration ledger verifies nearest enclosing rebinding and missing names. |
| 7.14 | A08. The deferred aliases ledger covers type alias declaration and evaluation. |
| 8.1–8.3 | A10 and A11 cover if, while, for and loop else. |
| 8.4–8.6 | A15, A14 and A10 cover try, context managers and structural matching. |
| 8.7 | A12/A18. Function defaults, wrapper application and name publication have executed dispositions below. Type parameter timing is linked from 8.10. |
| 8.8 | A06/A07/A18. The class creation ledger covers bases, metaclasses, descriptor naming, subclass hooks and class decorators. |
| 8.9 | A16. Coroutine, async generator and async comprehension ledgers record distinct executed forms. |
| 8.10 | A08. The variadic type and type-parameter default ledgers cover declared parameter shapes and evaluation. |
| 8.11 | A08. The annotation and deferred alias ledgers verify supported runtime evaluation modes. |
| 9.1 | A01/A17. Startup namespace and host invocation are verified in the entry ledger. |
| 9.2 | A01. Full file grammar and standard input are verified in the entry ledger. |
| 9.3 | A01/A03. Stateful interactive input and single-statement grammar are verified in the entry ledger. |
| 9.4 | A01/A05. Expression-only input is verified separately from full source and interactive input. |

The magenta table includes context-manager exception suppression and module attribute hooks. Descriptor-based attribute access is tracked separately. A scored row for an application operation may still use the same mechanism where it fits that operation.

## Python typing specification

The typing specification complements the language reference. Rows distinguish a checker guarantee from runtime introspection or annotation evaluation. The Python examples used for T1 and C5 rely on a checker. [Python typing specification](https://typing.python.org/en/latest/spec/index.html).

| Reference area | Features to disposition against PHS |
|---|---|
| Goals, interpretation and conventions | Scope evidence. Identify when a typing rule guides tools and when an annotation is a runtime object. |
| Type relations | A04/A08. Gradual types and materialization, Any versus a closed static alternative, assignability, nominal identity and structural conformance. |
| Eager annotation evaluation | A03/A08. CPython 3.12.3 raised NameError on the tested forward reference and evaluated a call in an annotation at definition time. |
| Stringified annotations | A03/A08/A18. With the future import, CPython 3.12.3 stored the annotation as text and resolved it with explicit introspection. Calling the function did not evaluate it. |
| Deferred annotation evaluation | A03/A08/A18. The CPython 3.14.11 control verified deferred default evaluation. Annotation evaluation occurs when requested. PHS instead resolves a forward type during preparation and rejects an unknown type even on an unused function. |
| Annotation introspection formats | Python 3.14 annotationlib exposes value, forward-reference and string formats. CPython 3.14.11 verified missing-name handling in all three formats for a function signature and a type alias. |
| Type forms | A08/A18. TypeForm and how type expressions become runtime values. Verify availability against the pinned Python release and typing tooling. |
| Special types | A04/A08/A09. Any, None, named sentinels, Never, numeric assignability and class objects as type values. |
| Mutable collection invariance | Q8 verifies PHS writable vector rejection and Python runtime acceptance. Python's static rule separates invariant mutable lists from covariant read-only sequence views. |
| Generic declarations and type parameter scope | T2 checks the PHS authored generic boundary. Python scope, erasure, bounds, defaults and variance need separate checker dispositions. |
| ParamSpec and forwarding a callable signature | T6 verifies runtime forwarding with a required keyword-only input, and the PHS concrete versus generic boundary. Static preservation of calling conventions is reference-based. |
| Variadic type variables and Self | The pack ledger below covers TypeVarTuple declarations, substitution shapes and callable forwarding. Self in concrete descendants remains separate. |
| Qualifiers and class assignment | A06/A07/A08/A18. Final values, final classes/methods, ClassVar, override intent, Annotated metadata and who enforces each rule. |
| Aliases and nominal distinctions | A08. Type aliases, generic aliases, and NewType. Check whether a scalar domain identity survives checking and runtime representation. |
| Literal typing | A04/A08. Finite literal-value types and LiteralString. Keep exact-value constraints distinct from a string representation guarantee. |
| Protocols | A07/A08/A20. Structural conformance, mutable members, generic and recursive protocols, composition, self types, module implementations and runtime-checkable witnesses. |
| Callable parameter kinds and callback protocols | T6 compares a keyword-only input with the PHS positional erased-callable contract. Defaults and callback protocol assignability remain separate. |
| Overload declarations, selection and implementation compatibility | T5 records Python checker overload declarations and the PHS duplicate-name diagnostic. See the [overload evaluation ledger](#python-overload-evaluation) for reference-based selection and ambiguity rules. |
| Constructors | A06/A08/A12/A18. Metaclass call, allocation versus initialization, generic specialization and converting a constructor into a callable signature. |
| Exceptions and context managers | A14/A15/A20. Executed context suppression and propagation are recorded in the protocol ledger. The checker’s view of a possibly suppressed exit remains reference-based. |
| Dataclasses | A06/A18. Generated initialization, frozen behavior and third-party decorator declarations through dataclass_transform. |
| TypedDict presence and null values | A08/A09/A11. Python 3.12.3 verified omitted, null and empty-string patch values. PA1 and HK2 cover PHS producer intent and boxed membership. The annotation does not validate the dictionary at runtime. |
| Totality, Required and NotRequired | Python 3.12.3 runtime metadata distinguished required and optional keys across a base and subclass. Static assignment rules remain reference-based. |
| ReadOnly items | Python 3.13 adds the qualifier for a checker. It governs whether an item can be changed through the typed dictionary view, separately from mutability of the stored value. PHS IC4 tests a readonly reference with a mutable child. |
| Open and closed typed dictionaries | PEP 728 specifies the 3.15 `closed` option. This is outside the pinned 3.14 standard-library baseline and reference-based here. |
| Typed extra keys and assignability | PEP 728 also specifies `extra_items`, with separate writable and read-only assignability rules. HK3 compares a flat typed mapping with a record containing a typed hash. The installed CPython 3.12.3 and typing_extensions 4.10.0 did not accept the new declaration option. PEP 728 behavior and checker guarantees are reference-based. |
| Unpack into named keyword arguments | Python 3.12.3 ran a kwargs annotation using `Unpack[Inputs]` and still accepted an unexpected runtime key. B6 separately verifies the omitted, null and zero keyword calls and contrasts them with a PHS wrapper. The checker rule comes from PEP 692. PHS A22c binds declared fixed names and spreads a typed positional tail. [PEP 692](https://peps.python.org/pep-0692/). |
| Tuple and named tuple | A04/A06/A08/A10. Fixed and variadic shapes, heterogeneous elements, unpacking, generated accessors and nominal declarations with structural uses. |
| Enumerations | A04/A08/A09/A10. Membership, name and value typing, finite literal expansion and exhaustiveness checking. |
| Direct nominal refinement | K2 and K4 verify subtype-only member access and the compound-condition boundary. |
| TypeGuard predicate | K5 runs the Python predicate and compares a PHS helper returning the refined value. TypeGuard's positive-branch narrowing is checker evidence from the typing specification. |
| TypeIs predicate and invalidation | Python 3.13 adds TypeIs with positive and negative narrowing and a compatible input/result restriction. These rules are reference-based. Narrowing invalidation after mutation remains a separate check. |
| Checker directives and shipping types | A08/A17/A18. Reveal/assert directives, static casts, suppressions, conditional imports, deprecation and stub distribution. Keep packaging details for the later tooling pass where they supply no language guarantee. |
| Historical and deprecated forms | Cross-check legacy syntax against the chosen Python release. Record aliases and alternate spellings with the equivalent case. |

## Python data-model protocol ledger

| Reference area | Feature and PHS disposition |
|---|---|
| 3.1–3.2 Objects and types | A04/A06/A14. Track identity, mutability, copying and collection kinds. PHS R1, U1–2 and D1–2 verify concrete value, handle and boxed cases. |
| 3.3.1 Construction, destruction and comparison | A06/A14/A15/A20. Python separates allocation and initialization, and object finalization has its own lifecycle. PHS Y1–2 verify deterministic nested inline cleanup. Rich comparison and delegating comparison results remain separate. |
| 3.3.2 Attribute access and descriptors | A06/A07/A20. PHS P1–3 cover declared fields and a computed method. Python runtime attribute precedence and fallback are verified in the descriptor ledger. |
| 3.3.3–3.3.4 Class creation and instance/subclass checks | A06–A08/A18/A20. Metaclasses, class hooks and dynamic subclass tests require separate cases. K2 and Q1–2 cover PHS nominal refinement and a guarded intersection. |
| 3.3.5–3.3.6 Generic emulation and callable objects | A08/A12/A20. Compare runtime subscription of a class and special call hooks. PHS T2 checks the authored generic declaration boundary and the PHP-gap probe rejected invocation of a nominal instance. |
| 3.3.7 Container protocol | A09/A11/A20. Membership may invoke a user hook in Python. PY1 checks the PHS typed-hash presence operation and a present zero. CV2 compares a detached slice and IX1 compares typed indexed access. The [fallback ledger](#python-container-and-truth-protocol-fallbacks) traces membership, reverse traversal and truth testing. |
| 3.3.8 Numeric protocol | A05/A20. The [numeric dispatch ledger](#python-numeric-and-indexing-dispatch) covers reflected operators, in-place fallback, equality and exact indexing. NE1–2 compare exact and promoted numeric values. DA1 tests Python additive dispatch and L4 compares nominal string conversion. |
| 3.3.9 Context managers | A14/A15/A20. Y1 verifies reverse cleanup order on early return in Python and PHS. A nested manager probe verified selective suppression, outer observation, failed entry and replacement of a pending error. The clause ledger below covers hook lookup, target assignment and nonexceptional transfers. [Executed cases](cases.md#context-manager-suppression-and-outer-observation). |
| 3.3.10–3.4 Special lookup and coroutines | A07/A16/A20. Separate type-level special lookup from ordinary per-instance lookup. G2 and S1 check bounded PHS yield and await, with generators and task locals carrying separate restrictions. |
| 8.3 Loop completion | A10. PY2 compares a Python completion clause with explicit control flow in PHS. A PHS spelling with a foreach completion clause was rejected. |

[Python data model](https://docs.python.org/3.14/reference/datamodel.html), [Membership operations](https://docs.python.org/3.14/reference/expressions.html#membership-test-operations), [For statement](https://docs.python.org/3.14/reference/compound_stmts.html#the-for-statement).


[TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html), [ReadOnly items, PEP 705](https://peps.python.org/pep-0705/), [Typed extra items, PEP 728](https://peps.python.org/pep-0728/), [Keyword typing with Unpack, PEP 692](https://peps.python.org/pep-0692/).

## Python import feature ledger

| Reference area | Evidence and PHS comparison |
|---|---|
| 5.1 and 7.11 · Import and name binding | M1 compares a renamed provider. CPython 3.12.3 verified that a from-import binds the selected object in the consumer and that replacing the provider attribute leaves the existing alias intact. PHS resolves the alias to a declaration during preparation. |
| 5.2.1 · Regular packages | The tested package used `__init__.py` and a relative import between contained files. PHS namespaces can span source files. They require no executable package initializer for that relationship. |
| 5.2.2 · Namespace packages | Two directories on the Python search path contributed modules to the same package name without an initializer. The qualified functions in the PHS namespace reopening probe came from files selected by the project. |
| 5.3.1 · Module cache and identity | Two Python imports of one module returned the same module object. Evicting the cache and importing again created a second module object. Reload kept the same object. Assigning `None` to the cache slot blocked the next import. PHS publication tracks source and symbol identity during compilation. |
| 5.3.2–5.3.4 · Finders, loaders and meta path | The reference assigns search to finders and module loading to loaders. PHS module source selection uses the project inventory. A scoped meta-path finder and loader produced a synthetic module, and the loader observed the cache entry before module execution. |
| 5.4 · Partially initialized modules | A Python cycle using an early from-import failed with a partially initialized module diagnostic. Reading the attribute later through a module reference succeeded. The PHS mutual-import probe resolved both functions from its collected declarations before entry. |
| 5.4.1–5.4.5 · Load protocol, submodule registration and module attributes | The failing child was removed from the cache and was absent as a parent attribute. Its successfully initialized sibling remained cached. Retrying installed the child on the parent and reused the sibling. |
| 5.4.1 · Module returned by a loader | CPython 3.12.3 passed the cached initial module to `exec_module`. The loader replaced the cache slot with a module that supplied `rate = 42` and returned a third object. The import bound the cache replacement, and a subsequent import returned that same object. PHS M1 binds the selected declaration at preparation. |
| 5.5.1 · Path-hook selection | A first hook declined a synthetic path by raising `ImportError`. After the finder cache entry was cleared, a second hook accepted the path and the finder supplied a spec for the virtual module. This is a runtime resolution extension. PHS uses explicit project source selection for the matched workflow. |
| 5.5.1 · Negative path-finder caching | With every hook declining, CPython cached `None` for the path. Installing an accepting hook left the next import blocked until the cache key was removed. The path-finder cache is distinct from the per-module object cache. PHS compiler artifact invalidation is covered in the project workflows. |
| 5.5.1 · Current directory sentinel | CPython 3.14.11 used `sys.path = ['']` and resolved distinct modules after two directory changes. Finder-cache keys were the resolved directories. A lookup after deleting the working directory missed without adding a key. PHS callable-file inclusion resolves relative to the calling file under its source-selection contract. |
| 5.5.2 · Namespace portions from finders | Two custom path-entry finders returned specs with search locations and no loader for the namespace. CPython combined the portions in search order and loaded the child through the second portion. PHS namespace reopening can span selected sources without assembling a runtime search path. |
| 5.6 · Import statement interception | A scoped `__import__` replacement made the import statement bind the original module while `importlib.import_module` still returned the cached replacement. This hook can affect statement binding independently from the finder and loader protocol. PHS M1 uses an explicit compile-time alias. |
| 5.6 · Replacing the default meta path | With every standard finder removed, one custom finder provided distinct modules for an import statement and `importlib.import_module()`. A cached `sys` still resolved. An uncached filesystem module failed until the original finders were restored. PHS has no corresponding runtime module-object lookup in its tested import workflow. |
| 5.7–5.8 · Relative imports and entry metadata | `python3 -m billing.main` resolved `from .rates import rate` and printed 42. Directly invoking the same file failed because it had no known parent package. PHS selects its entry and the provider sources explicitly. |
| Data model · Module attribute fallback | CPython ran the module hook for qualified access and from-import of a missing compatibility name. A bare name in the provider remained unresolved. |
| 7.11 and PEP 562 · Wildcard export and discovery | `__all__` selected the names bound by star import, including a dynamically supplied compatibility name. The separately defined `__dir__` controlled discovery. M1 uses an explicit PHS import alias. |

[Python import system](https://docs.python.org/3.14/reference/import.html), [Python from-import evidence](cases.md#python-provider-rename-and-binding-identity), [PHS mutual imports](cases.md#mutual-imports-and-namespace-reopening), [CPython failure and hook probes](cases.md#python-import-failure-retry-and-hooks), [CPython custom import controls](cases.md#python-path-and-meta-finder-controls), [PHS frontend contract](../../compiler_frontends.md#starting-a-php-flavor-source).

## Python grouped failure ledger

| Feature | Evidence and disposition |
|---|---|
| Exception group versus ordinary exception | The batch is a single raised object carrying multiple errors. PHS EX1–4 cover ordinary exception flow. The magenta comparison covers Python group processing. |
| Recursive subgroup matching | CPython 3.12.3 retained the nested grouping around a matching `ValueError` leaf and separately preserved the group path of an unmatched `OSError`. |
| Independent handlers and propagation | Two distinct `except*` handlers ran for matching siblings. The unmatched branch propagated to the caller in the separate partial-handler case. |
| Syntax and control restrictions | CPython rejected a mixture of ordinary and starred clauses on the same try. Rules for branching out of a starred handler and for forbidden condition types are reference-based. |
| Derivation, chaining and merge | PEP 654 describes splitting, preserving metadata and merging new, reraised and unmatched errors. The test verifies nested splitting and unmatched propagation. Custom group subclass derivation and merged new failures remain reference-based. |

[PEP 654](https://peps.python.org/pep-0654/), [Executed group checks](cases.md#grouped-failures-and-selective-handling).

## Python pattern-matching ledger

| Feature | Evidence and PHS comparison |
|---|---|
| Literal, value, capture and wildcard patterns | K1 and C6 cover PHS expression dispatch. Python matched a literal alternative and bound the whole successful subject with `as`. Qualified-value comparison and capture-pattern placement restrictions remain reference-based. |
| Alternatives and binding sets | CPython 3.12.3 rejected an OR pattern whose alternatives bound different names. The same-name sets rule is separate from recognizing either value. |
| Guard evaluation | A class pattern captured the field first, then checked the guard. Zero and a subclass matched the nonnegative guard. A negative value and an unrelated subject reached the fallback. PHS K4 expresses the type test, binding and guard separately. |
| Sequence and rest patterns | B7 verifies endpoint binding in Python and records PHS's checked-index alternative. |
| Mapping and rest patterns | Python preserved a present zero and captured the unmatched keys. A missing key failed the match without invoking the tested dictionary's `__missing__`. PHS HK2 verifies explicit boxed membership. |
| Class attributes and positional metadata | Keyword patterns read the named attribute, and dataclass `__match_args__` enabled the positional form. A property getter ran before its guard in the observed CPython example. An absent matching attribute caused fallback. PHS rejected the tested record subject in a pattern-style match. |

[PEP 634](https://peps.python.org/pep-0634/), [Execution notes](cases.md#class-and-mapping-patterns).

## Python descriptor and attribute lookup ledger

| Feature | Evidence and PHS comparison |
|---|---|
| Data descriptor precedence | A getter with a rejecting setter kept precedence over a same-name entry injected into an instance dictionary. Analogous PHS shielding comes from the declared field and write access rules. |
| Non-data descriptor shadowing | A getter-only descriptor could be shadowed by a normal instance assignment. Deleting that instance entry exposed the class descriptor again. |
| Distinct class and instance access | The tested descriptor returned its own object when accessed through the class and dispatched to the computation when accessed through an instance. PHS distinguishes class members and instance methods in declarations. |
| Named descriptor setup | Class creation called `__set_name__` and supplied the member name. A descriptor assigned after class creation did not receive automatic setup in the probe. |
| Missing-attribute fallback | A missing instance attribute invoked `__getattr__`. Assigning a real instance attribute of that name then bypassed the fallback. PHS rejected an undeclared field even in the presence of an authored method named `__get`. |
| Explicit access override and special method lookup | The data model distinguishes `__getattribute__` from fallback and documents implicit special-method lookup. These broader lookup paths remain reference-based. |

[Python data model](https://docs.python.org/3.12/reference/datamodel.html#customizing-attribute-access), [Python descriptor guide](https://docs.python.org/3.12/howto/descriptor.html), [Execution notes](cases.md#descriptor-precedence-and-declared-fields).

## Python annotation evaluation modes

The Python 3.12.3 checks below used the interpreter available in the workspace. The Python 3.14 controls used CPython 3.14.11 from the SHA-256-verified [20261208 Linux x86-64 build](https://github.com/astral-sh/python-build-standalone/releases/tag/20261208). The branch-local PHS checks used `./scpp -`. These rows concern the timing and result of evaluating annotation expressions. Static checker enforcement has separate entries.

| Python feature | PHS disposition |
|---|---|
| Eager definition-time evaluation | Python 3.12.3 rejected `def read(value: Model): pass` before the class existed. A PHS function using `Model` as a parameter type before the class declaration ran and printed 42. Preparation resolved the type before execution. |
| Quoted forward reference | In Python 3.12.3 a quoted `"Model"` survived function definition. `typing.get_type_hints(read)` raised `NameError` before the class definition and returned the class afterward. PHS requires a resolvable type name during preparation. The missing-type probe failed even though it never called the function. |
| Future annotation stringification | Python 3.12.3 with `from __future__ import annotations` stored the bare name as a string and reproduced the same early and late lookup outcomes. PEP 749 retains this opt-in behavior in Python 3.14. PHS has no corresponding mode that stores signature type names for later application lookup. |
| Default deferred evaluation | Python 3.14 defers evaluating annotations by default. The tested function definition succeeded before its annotated class existed. Requesting values raised NameError before the class declaration and returned the resolved class inside the list type afterward. This is the existing magenta design. PHS resolves forward-declared parameter types during preparation. |
| Forward reference result format | With `Format.FORWARDREF`, the tested composite annotation held a ForwardRef inside `list[Model]`, while the independent integer annotation was already the `int` type. PHS preparation produces resolved type facts or a diagnostic for the tested signature. |
| String result format | The tested `Format.STRING` call returned the strings `list[Model]` and `int` before Model existed. The reference allows representations to differ from the original spelling. PHS type preparation and attribute source metadata are separate boundaries. |
| Scope and later evaluation | The captured ForwardRef evaluated to Model after the class declaration without supplying a namespace. The reference also specifies explicit owner, namespace and type-parameter options. The tested PHS reference binds during compilation from the declared module scope. |
| Deferred alias values and type-parameter bounds | The alias evaluator raised NameError in VALUE mode, returned a ForwardRef or string in the other two formats and later resolved the declared class. A type parameter also exposed a missing bound as a ForwardRef and its default as a string, then resolved both after their names were bound. The separate type-parameter controls below verify constraint evaluation and both variadic default shapes. PHS alias and generic admission are tracked under A08, including T4 for the imported-alias boundary. |
| Generic function annotation versus decorator and default | With a global `T = str`, CPython 3.14.11 evaluated the decorator and ordinary parameter default using `str`. The deferred annotation resolved to the function's actual type parameter `T`. PHS T2 records the authored generic declaration boundary. |
| Generic class base versus decorator | For generic `Child[T]` declaring `Base[T]` as its base, a decorator argument `T` resolved to the global `str`, while the parameterized base captured the child's type parameter. The runtime control checked the original base arguments by identity. |
| Type parameter rebinding from a nested function | An inner `nonlocal T` targeting a type parameter produced a syntax error. Ordinary closure captures in PHS use their own authored reference and value rules. |
| Expression restrictions stop at the scope boundary | A named expression directly in a type alias produced a syntax error. Moving it into an immediately invoked lambda inside the deferred alias expression produced 42. A separate lambda in an alias had qualified name `<lambda>` without an annotation-scope component. |

[Python 3.14 evaluation and introspection](https://docs.python.org/3.14/library/annotationlib.html), [PEP 649](https://peps.python.org/pep-0649/), [PEP 749](https://peps.python.org/pep-0749/), [PHS namespaces](../../namespaces_v0_2.md), [Magenta design](report.md).

## Python callable and narrowing checker rules

Mypy 1.19.1 in strict mode verified the selected static outcomes below on Python 3.12.3. The typing specification defines their intended semantics. T6 and K5 separately record interpreter controls. [Checker evidence](cases.md#python-typing-checker-controls).

| Checker rule | PHS disposition |
|---|---|
| ParamSpec captures argument structure | `Callable[P, R]` preserves the calling convention inferred for `P`. T6 verifies that concrete PHS callable signatures can be wrapped, while the attempted authored signature-generic wrapper was rejected. |
| Forward arguments as a pair | Python's `P.args` and `P.kwargs` describe the positional and keyword portions of the same captured signature and can be recombined at a forwarding call. PHS A22a–c verify homogeneous variadic tails and the tested spread restrictions. They cover a different argument structure. |
| Concatenate a fixed positional prefix | `Concatenate` can add a fixed positional prefix to a captured signature. It has no simple keyword-only addition form. PHS can state a fixed leading parameter and a typed tail. T6 covers the missing arbitrary-signature abstraction. |
| Callable effects of defaults | A Python callable accepting a defaulted additional parameter can satisfy a simpler callable type when it accepts all the calls promised by that type. ES3 tests changing a PHS target declaration after a stored unary callable has been authored and records the compatibility failure. |
| Single-branch custom predicate | `TypeGuard` narrows the checked argument in the true branch and can describe some refinements between invariant containers. K5 instead returns a refined value explicitly in PHS. |
| Two-branch custom predicate | `TypeIs` constrains the result type to one assignable to the input and can narrow both branches. PHS K2 and K4 verify built-in nominal evidence and the tested compound-condition boundary. |
| Predicate substitutability | Because `TypeIs` affects both branches it is invariant in its output type argument. A predicate recognizing a narrower subtype can yield false for a value that the wider predicate should accept. PHS J5's return covariance concerns ordinary nominal values. A custom narrowing-proof signature remains outside that case. |
| Read-only TypedDict views | A read-only typed key restricts mutation through the view without making its value deeply immutable. Compare IC4 for PHS field assignment versus mutation of the child. HK3 covers typed extra data through an explicit hash field. |

[Python generics specification](https://typing.python.org/en/latest/spec/generics.html#paramspec), [Python callable assignability](https://typing.python.org/en/latest/spec/callables.html), [Python narrowing specification](https://typing.python.org/en/latest/spec/narrowing.html), [Python TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html), [PHS comparison report](report.md).

## Python class creation hooks

Python 3.12.3 ran a single class definition tracing the stages below. The class body accessed a value injected by namespace preparation. The branch-local PHS control declared the member explicitly and printed 42.

| Python feature | PHS disposition |
|---|---|
| Resolving non-type bases | `__mro_entries__` ran first and replaced a placeholder object with a declared base. The resulting class reported that base in `__bases__`. PHS names its base directly and checks it during preparation. |
| Selecting the metaclass | The metaclass must be compatible with the bases' metaclasses. The independent Python conflict control raised `TypeError`. The PHS `class Model(metaclass: Meta)` spelling failed parsing. |
| Preparing the class namespace | `__prepare__` ran before the body, providing a class-local value of 42 for use in it. The PHS control used an authored typed field with a declared initializer. |
| Executing the body before constructing the class | The Python class body traced its access to the namespace value before a custom `__new__` constructed the type. PHS member preparation and runtime instance initialization are distinct stages. |
| Naming a descriptor | The constructed type called `__set_name__` with the declared field name. The descriptor ledger covers assignment after class creation. PHS attributes on fields are tracked under MP1–MP3. |
| Initializing a subclass | `__init_subclass__` ran after descriptor naming and received a class-definition keyword. PHS inheritance and member preparation have no corresponding tested runtime subclass hook. |
| Applying a class decorator | The decorator observed the already created class and ran after subclass initialization. PHS expression providers generate from a registered braced expression. They do not attach a decorator to the class statement. |
| Stage failure | The incompatible metaclass example failed before it could create the class. In PHS the tested declaration syntax failed before execution, and the typed field control ran successfully. |

The full Python trace was `bases,prepare,body:42,new,name:field,subclass:invoice,decorate`. [Python class creation reference](https://docs.python.org/3.14/reference/datamodel.html#customizing-class-creation), [PHS inheritance](../../inheritance_v0_2.md), [PHS generation and attributes](report.md#derived-declarations-and-attributes).

## Python overload evaluation

Static selection below is specification-based. Python 3.12.3 verified that two annotated variants were visible to `get_overloads`, while a call with an unlisted `None` argument still reached the single runtime implementation. PHS T5 reproducibly rejected two authored functions sharing the same name.

| Python checker step | PHS disposition |
|---|---|
| Declaring variants and the implementation | Python uses `@overload` signatures plus an ordinary implementation in source, subject to the specification's exceptions. Only the signatures participate in static call selection. T5's two PHS function bodies cannot share a published name. |
| Implementation consistency | The checker compares the implementation signature against the accepted inputs and returns of every overload. The executed Python runtime accepted a value outside those advertised inputs. PHS validates a call against the declared target during preparation. |
| Plausibility by argument shape | The checker first filters by position and keyword shape. PHS G1 and ES1 verify argument binding and call-site diagnostics for one published signature. |
| Compatibility by argument type | The checker evaluates each candidate against the supplied types without emitting every candidate's error. PHS T5 fails at declaration publication, before the call can select a body. |
| Expanding unions | If all initial candidates fail, the checker can expand union inputs left to right and combine successful return types. PHS T3 rejected the tested direct scalar union. Q6 separately verifies supported nominal alternatives. |
| Indeterminate argument tails | Overload evaluation can prefer a matching variadic parameter when an expanded argument provides an indeterminate number of values. PHS A22a–c test one variadic signature and call shape. |
| Gradual ambiguity | Candidates can be pruned by materializations of a gradual type. Where unequal return possibilities still remain, the typing specification permits a suitable gradual result. PHS dynamic values and typed extraction are tracked separately under A04. |
| First remaining candidate | The checker can select the first remaining overload after the earlier rules. PHS duplicate declarations do not create an order-based candidate list in the tested authored function case. |

[Python overload typing specification](https://typing.python.org/en/latest/spec/overload.html), [PHS type-information comparisons](report.md#reusing-type-information).

## Python lexical binding and comprehension scope

Python 3.12.3 ran the focused examples. The PHS comparisons link the branch-local controls to explicit declaration and capture rules.

| Python feature | PHS disposition |
|---|---|
| Whole-function local binding | A later assignment caused a preceding read of the same name to raise `UnboundLocalError` even with a module-level value available. PHS V2 detects a possibly uninitialized local during preparation. |
| Module global name | Python `global` in a function identifies a module name for reading or rebinding. PHS V1 verifies publishing a typed global independently of entry-local variables. |
| Nonlocal rebinding | A returned Python closure incremented an enclosing binding through `nonlocal` and returned 8, then 9. PHS F2 verifies local reference capture and its tested escape restriction. The Python-style statement spelling was rejected in the PHS probe. |
| Comprehension induction variable | A Python list comprehension produced `[0,1,2]` while an outer variable with the same name stayed 99. The tested PHS comprehension syntax failed parsing. CV3 verifies explicit traversal into a typed output vector. |
| Assignment expression in a comprehension | A Python assignment expression wrote the enclosing `last` binding on each iteration. It ended as 2. PHS expression and loop cases cover explicit storage updates. An equivalent implicit comprehension scope was outside the tested PHS surface. |
| Class body and comprehension body | A comprehension body could not resolve the enclosing class's ordinary local member and raised `NameError`. Its leftmost iterable expression could read that name in the class body. PHS declares fields and methods through separate member and local rules. |
| Scope embedded in a class declaration | Python's annotation scopes have special rules for class namespace access. The earlier annotation ledger distinguishes the tested Python 3.12 modes from Python 3.14 reference evidence. PHS TR1 verifies a later class name resolved during signature preparation. |

[Python execution model](https://docs.python.org/3.14/reference/executionmodel.html#naming-and-binding), [Python comprehensions](https://docs.python.org/3.14/reference/expressions.html#displays-for-lists-sets-and-dictionaries), [Assignment expression scope](https://peps.python.org/pep-0572/#scope-of-the-target), [PHS comparison report](report.md).

## Python augmented assignment and writeback

Python 3.12.3 ran the object and subscription controls. PHS ran the indexed integer control through the branch-local launcher.

| Python feature | PHS disposition |
|---|---|
| Target evaluation and read | A marked Python subscription evaluated its key and read the selected value before the right operand ran. PHS EV4 and CW1 verify the corresponding destination check and ordered effects for a vector slot. |
| In-place operation | Python list `+=` changed the original object, so an alias observed the append. PHS R1 and E3 cover concrete value copies. NB2 separately covers nested shared boxed storage. |
| Failed final writeback after in-place effects | `outer[0] += [2]` on a tuple holding a list raised TypeError when assigning the result to the tuple. The list already contained 1 and 2. PHS compound arithmetic has a checked scalar writeback phase, as exercised by CW2. |
| Ordinary assignment contrast | In Python, `outer[0] = outer[0] + [2]` also failed the tuple assignment but left the original list containing only 1. Its binary operation created a new list. |
| Separate hooks on a subscription | The Python class probe traced `key,get,rhs,set` once each and then caught the setter's ValueError. PHS IX1 covers typed read/write behavior through explicit methods. |
| Independent effects before failure | PHS indexed division called an RHS function that wrote 9 into another slot and returned zero. Finally observed `right,7,9` before the entry error. The failed compound write left the selected old value 7. The earlier RHS effect survived. |

[Python augmented assignment](https://docs.python.org/3.14/reference/simple_stmts.html#augmented-assignment-statements), [Python tuple and list FAQ](https://docs.python.org/3.14/faq/programming.html#why-does-a-tuple-i-item-raise-an-exception-when-the-addition-works), [PHS indexed compound update](../../array_semantics.md#indexed-compound-updates), [PHS comparisons](report.md).

### Subscription writeback after a right-hand-side edit

CPython 3.14.11 and the branch-local PHS launcher ran these follow-up controls.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Augmented assignment after receiver and key rebinding | Python read the original object's first entry, ran the RHS, then stored 42 at the same object's first key. The replacement object retained 9. PHS saved the index and old value, then wrote 42 at the saved index of current vector storage after the RHS replaced the vector. The other position retained 9. |
| Ordinary assignment after receiver and key rebinding | Python ran the RHS before evaluating the target. An ordinary subscription assignment therefore wrote 35 under the new key on the replacement object. |
| Retained key object with repeated index conversion | Python evaluated the key expression once but the built-in list converted that object through its index hook on read and again on write. The RHS changed the index hook's result from 0 to 1, so a read of 7 at index 0 produced a write of 42 at index 1. The PHS vector control saved its concrete integer index. |
| Slot removed before writeback | A Python RHS cleared the selected list. The final store raised IndexError and the list stayed empty. PHS reproduced the empty-vector state in finally and reported a sequence bounds error on writeback. |

[Python assignment evaluation order](https://docs.python.org/3.14/reference/simple_stmts.html#augmented-assignment-statements), [PHS indexed compound update](../../array_semantics.md#indexed-compound-updates), [JavaScript conversion comparison](script-reference-index.md#reference-prediction-and-v8-key-conversion).

## Python container and truth protocol fallbacks

The Python controls ran on CPython 3.12.3. The PHS controls ran through the branch-local launcher.

| Python rule | PHS disposition |
|---|---|
| Membership hook takes precedence | A class-level `__contains__` returned false for a value its iterator would yield. The trace contained only the membership hook. PHS PY1 verifies typed-hash key presence with a present zero. An authored typed predicate can express a separate membership policy. |
| Membership falls back to iteration | With no membership hook, the control called `__iter__` and found the requested value without consulting indexed access. A PHS class declaring a method named `__iter__` was rejected as a foreach source. This control does not determine other iterable surfaces. |
| Membership falls back to sequential indexing | With neither hook, the control queried indices 0, 1 and 2, then treated `IndexError` at 2 as exhaustion. An instance-only `__contains__` attribute was ignored. PHS IX1 exposes explicit typed indexing methods. Its authored method names do not install this lookup sequence. |
| Disabling iteration blocks the indexing fallback | Setting `__iter__ = None` caused membership to raise `TypeError` before indexing. A separate indexing-only object raised `KeyError` through membership. PHS reports an inadmissible foreach source at compilation in the class control. |
| Reverse traversal fallback | With no `__reversed__`, the control used the length and read indices 1 and 0, yielding 42 and 0. PHS CV2 demonstrates a typed collection and explicit bounds. A descending index loop expresses the reverse traversal when that is the required policy. |
| Truth hook and length fallback | Python used `__bool__` when supplied and otherwise evaluated `__len__`. The PHS instance condition evaluated true and printed 42 without executing the ordinary methods named `__bool__` and `__len__`. A named boolean method makes that decision explicit in PHS. |
| Length estimate versus exhaustion | The reference treats `__length_hint__` as an optional allocation estimate. It does not specify when iteration ends. This row is reference-based. PHS native traversal captures a physical extent under its collection contract, with element visitation governed by that contract. |

[Python membership rules](https://docs.python.org/3.14/reference/expressions.html#membership-test-operations), [Python data model](https://docs.python.org/3.14/reference/datamodel.html), [PHS collection traversal](../../collection_traversal.md), [PHS scored case index](case-index.md).

## Python numeric and indexing dispatch

CPython 3.12.3 ran the dispatch and conversion controls below. The release-sensitive controls ran on both CPython 3.12.3 and 3.14.11. The branch-local PHS control tested explicit and implicit indexing with the same authored object.

| Python rule | PHS disposition |
|---|---|
| Reflected arithmetic after a decline | A left addition returned `NotImplemented`, then an unrelated right operand's reflected method returned 42. PHS DA1 uses a named, typed method whose parameter and result identify the domain operation. |
| Reflected priority for a proper subclass | With a subclass on the right, its overridden reflected addition returned 7 without invoking the left implementation. The PHS DA1 control does not negotiate between the operands. |
| Same operand type | When both operands were the same class and left addition declined, CPython raised `TypeError` without executing that class's reflected addition. PHS DA1 checks argument admission at its declared method boundary. |
| In-place operator decline | The control first tried in-place addition, then left and reflected addition. The result rebound the destination to 42 while a prior alias still pointed to the old object. PHS's authored writeback cases cover typed storage and single evaluation independently of user-defined operator negotiation. |
| Rich equality decline | Two declined equalities fell back to identity. The same object compared equal and a second instance did not. The reference gives ordering comparisons a separate failure rule when neither operand implements the comparison. PHS NE1 checks exact numeric equality and does not model this object dispatch. |
| Lossless indexing protocol | A value with `__index__` selected element 1. Adding only `__int__` did not admit the object as an index. In the PHS IX2 control an implicit class index failed with `Vector index requires int64`, while calling its explicitly typed integer method first returned the expected element 42. |
| Numeric construction fallback | With only `__index__` supplied, both `int()` and `float()` converted the control object. The PHS control exposes the value via a typed method. Built-in numeric conversion then follows the scalar contract. |
| Release-sensitive truncation conversion | `int()` called `__trunc__` on a truncation-only object in 3.12.3 and returned 42 with a deprecation warning. In 3.14.11 it raised TypeError without calling the hook. Both versions ran the hook via `math.trunc()` and chose `__index__` when the object supplied both hooks. PHS uses explicit conversion or a declared method, as in IX2. |
| Reflected modular power | With unrelated operand classes, two-argument power ran the declining left method and then the right reflected method in both versions. With modulus 11, 3.12.3 stopped after the left decline. In 3.14.11 the right method also received 11 and returned 42. A proper subclass on the right took priority in 3.14.11 and skipped the left call. PHS DA1 expresses nominal domain operations with an explicit method. |
| Modulus role in dispatch | Giving the third operand its own reflected hook did not make it an exponent candidate in either version. The left method received the modulus object and declined, and the same-type base and exponent raised TypeError. The PHS checked power cases cover built-in scalar evaluation. |

[Python numeric emulation](https://docs.python.org/3.14/reference/datamodel.html#emulating-numeric-types), [Python built-in conversions](https://docs.python.org/3.14/builtins/functions.html#int), [PHS checked conversions](../../checked_conversions.md), [PHS scored case index](case-index.md).

## Python TypedDict structural assignment and mutation

Pyright 1.1.407 targeting Python 3.14 verified the structural and extra-item rules. Mypy 1.19.1 rejected the declaration options; 2.4.1 accepted `closed=True` and still rejected `extra_items`. [Checker controls](cases.md#python-variance-and-typed-dictionary-assignability). CPython 3.12.3 with typing_extensions 4.10.0 ran the applicable ordinary-dictionary controls.

| TypedDict rule | Evidence and PHS disposition |
|---|---|
| Mutable item value types | A client that can assign null through an integer-or-null view cannot safely receive a mutable integer-only item. The runtime control accepted the call and overwrote the integer with null. PHS HK3 enforces declared record and typed-table writes through its compiler. |
| Read-only item covariance | A read-only view can admit a narrower value type. The view does not grant writers the wider set of values. PHS IC4 covers a declared readonly reference and controlled access to its child. It does not infer a structural dictionary relation. |
| Read-only is shallow | The Python runtime control appended 42 to the list stored under the read-only annotated key. It also accepted a replacement of the key's value, which a checker would reject. PHS IC4 exercised child mutation and the assignment restriction separately. |
| Required and writable non-required items | A mutable non-required view can delete an item, so it cannot accept a required item merely because the value type agrees. The runtime control did delete a required annotated key through such a function. PHS IC5 checks required field initialization at constructor exits, and indexed removal is a separate collection operation. |
| Structural openness versus explicit closure | A closed destination requires a closed source with no additional named items. An open view supports structural extension under the specification's item rules. PHS HK3 places arbitrary entries in a specifically typed member and keeps the required declaration on the record. |
| Read-only extra items | A subtype can close the table or narrow the extra-value type, subject to the known items exposed as extras. Pyright accepted both source forms in the tested read-only view. PHS has an explicit homogeneous hash for the extension portion in HK3. |
| Mutable extra items | Compatibility preserves the permitted writes across the source and destination. Equivalent types are required for mutable extra-item subtyping, and inheritance constrains new required keys. These checks are reference-based. |
| Read-only Mapping conversion | All TypedDicts can be viewed as `Mapping[str, object]`. A narrower mapping view depends on the type of every item that can be observed, including extras. The Python control passed a standard dictionary object through the annotated view. PHS uses explicit read-only typed references where demonstrated. |
| Mutable dict conversion | The specification permits conversion to `dict[str, VT]` when extras and every declared item allow the corresponding mutations, with equivalent value types and no required or read-only items. Such a client may clear the table. PHS HK3 keeps the nominal record and extensible hash distinct. |
| Arbitrary key reads and presence | The specification permits arbitrary string membership and `get` calls, with result types reflecting the possible entries. The runtime control observed the same `get` result for absent and present-null states, while membership distinguished them. PHS HK5 checks presence before extracting the nullable payload. |

[Python TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html#subtyping-and-assignability), [Supported operations](https://typing.python.org/en/latest/spec/typeddict.html#supported-and-unsupported-operations), [PHS case index](case-index.md).

## Python variance inference and generic substitutability

Mypy 1.19.1 in strict mode verified inferred and explicit variance through assignment. CPython 3.12.3 separately ran a callable substitution control and exposed the request for inference in PEP 695 parameter metadata. [Checker controls](cases.md#python-variance-and-typed-dictionary-assignability).

| Python variance rule | PHS disposition |
|---|---|
| Output-only generic class | A class exposing its parameter through a read operation can infer covariance when the wider specialization can safely receive the narrower one. PHS Q4 uses a concrete interface result, and T2 records the authored generic declaration boundary. |
| Input-only generic class | A class exposing the parameter through input positions can infer contravariance. A consumer that accepts a base value can accept a child. PHS concrete parameters express one nominal acceptance contract. The report does not infer a generic wrapper from that admission. |
| Read-write generic storage | Read-write positions can require invariance. Either widening or narrowing can otherwise make an allowed write or read invalid. PHS Q8 verifies rejection of a writable vector substitution that could insert a base-only object into a child vector. |
| Traditional TypeVar variance | Traditional type variables can declare covariance or contravariance, or request inference where supported. The checker's inference compares specializations while holding other parameters fixed. PHS T2 records the tested absence of a comparable user-authored type parameter. |
| Generic protocol consistency | The specification rejects a declared protocol variance that conflicts with its structural member use. A mutable protocol member can force invariance. PHS Q9 exercises distinct declared interface views, with signatures supplied by each interface. |
| Callable result covariance | Python permits a narrower result when the receiving signature accepts its supertype. A PHS target declared as `function adapt(Base $item): Child` failed when assigned to `function<Base(Base)>` with a callback signature mismatch. |
| Callable parameter contravariance | Python permits a callback taking a wider parameter when the receiving signature calls it only with a narrower value. The PHS `function<Child(Child)>` binding to that same declaration also failed with a signature mismatch. The exact `function<Child(Base)>` binding reached a separate `ast_callable_reference` lowering failure, and the explicit reference-valued forwarding closure reached `ast_lambda_expression`. These controls establish the observed declaration and lowering boundaries for this nominal example. |

[Python variance inference](https://typing.python.org/en/latest/spec/generics.html#variance-inference), [Python generic protocols](https://typing.python.org/en/latest/spec/protocol.html#generic-protocols), [Python callable assignability](https://typing.python.org/en/latest/spec/callables.html#assignability-rules-for-callables), [PHS scored case index](case-index.md).

## Python match evaluation and pattern diagnostics

The Python controls ran on CPython 3.12.3. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Subject and guard effects | A subject-producing function ran once. A failed sequence pattern skipped its guard. The two successful patterns called their guards in source order, and the second guard selected the case. PHS constant dispatch likewise evaluated its subject once and ran only the selected result. The attempted inline `if` guard after a constant label failed with `Expected =>`. An authored conditional can express the predicate explicitly. |
| Capture lifetime | A capture from the selected Python case remained available as a local after the match and held 42. The Python reference leaves partial bindings from a failed pattern implementation-dependent. The PHS constant-label expression returns a selected value and introduces no pattern-bound local. |
| Irrefutable case placement | An unguarded capture followed by a literal case was rejected as unreachable. A PHS `default` may appear before a matching constant arm. The verified program printed `SA42` for the subject effect, selected arm effect and result, with no default effect. |
| Duplicate mapping keys | Repeating a literal key in one pattern failed compilation. Two differently spelled qualified constants with equal keys raised `ValueError` when the mapping pattern ran against the tested subject. PHS duplicate constant labels fail at preparation, while explicit mapping reads use the collection surface. |
| Text and byte subjects | Two-element sequence patterns did not match `str`, `bytes` or `bytearray` inputs of length two. PHS checked endpoint reads use a vector boundary, and PHS byte-string constant labels compare whole values. |
| Class positional and keyword overlap | A positional field translated through `__match_args__` to the same name supplied by keyword and caused `TypeError`. PHS typed field selection spells the member at the use site. |

[Python matching specification](https://peps.python.org/pep-0634/), [PHS match contract](../../match_v0_2.md), [PHS and Python case evidence](cases.md#class-and-mapping-patterns).

## Python loop completion and cleanup

The Python controls ran on CPython 3.12.3. The PHS controls ran through the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Empty iteration and initially false test | The Python `for` else ran on an empty list. A `while` condition that returned false initially ran once, followed by its else suite. PHS rejected the attempted `while ... else` syntax. PY2 verifies an explicit post-loop miss result. |
| Continue and exhaustion | Python ran the finalizer before continuing the only iteration, then ran loop else on exhaustion. PHS ran the finalizer and reached the explicit miss result in the corresponding vector search. |
| Break and cleanup | Python ran the finalizer on a break and skipped loop else. PHS used an explicit hit flag set before breaking. The three vector inputs `[]`, `[-1]` and `[0]` printed `miss,Fmiss,Fhit`. |
| Nested break | Breaking the inner Python loop skipped its own else during each iteration. The outer loop completed normally and ran its else. PHS has explicit transfer depths and can model per-loop completion with a local flag or a search helper. |
| Return and exception | Both exits bypassed the Python loop else. PHS can place its miss handling after the loop, where a return or propagated exception also bypasses it. |
| Transfer authored inside finally | On CPython 3.12.3, `continue` in finally suppressed a pending exception. The loop then exhausted and its else returned 42. Python 3.14 documents a compiler warning for transfers out of finally. PHS rejected the corresponding continue with `Break/continue cannot leave a finally block`. |

[Python while and for statements](https://docs.python.org/3.12/reference/compound_stmts.html#the-while-statement), [Python 3.14 transfer warning](https://peps.python.org/pep-0765/), [PHS exception and cleanup contract](../../exceptions_v0_2.md), [PHS loop transfer probe](probes/loop-finally.phs).

## Python try success and recovery boundaries

The controls used CPython 3.12.3 and the branch-local PHS launcher. The PHS variant placed the recoverable work and its catch in an inner try, set a typed completion flag only at the end of successful work, and placed the success continuation outside that catch but inside the outer finally.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Work completes normally | Python's else performed the success action before cleanup, and post-region code then ran. Both forms printed `WSFT` for work, success, finalizer and tail. |
| Work fails and recovery completes | Catching the work failure did not enable the success action. Both forms printed `WCFT` for work, catch, finalizer and tail. |
| Work returns early | The finalizer ran, while the success action and tail were skipped. Both forms printed `WF`. The PHS flag assignment is reached only by normal completion of the work. |
| Success action fails | A failure from the Python else bypassed the work handler and reached the outer handler after cleanup. The PHS nested form had the same boundary. Both printed `WSFOT`. |
| Syntax admission | Python provides a dedicated else suite after ordinary or grouped exception handlers. The PHS parser rejected the attempted `try { ... } catch (...) { ... } else { ... }` spelling. The executed PHS reconstruction covers the ordinary catch and finally path. |
| Except target cleanup | An `except ... as target` that reused an existing function-local name replaced and cleared the name. Reading it afterward raised `UnboundLocalError`. PHS EX8 uses arm-local shadowing. |
| Closure over an exception target | A lambda reading the target by lexical name failed with `NameError` after the handler. A lambda capturing the object in a default argument still read its message. |
| Active exception restoration | In nested handlers, `sys.exception()` identified the inner exception while its handler was active, then the outer exception, then null after the outer handler. [Execution evidence](cases.md#exception-handler-bindings-and-outer-locals). |

[Python try statement reference](https://docs.python.org/3.12/reference/compound_stmts.html#the-try-statement), [PHS exception contract](../../exceptions_v0_2.md), [OpenM3 recovery and cleanup workflow](workflows.md#edit-to-recover-from-a-missing-required-alias).

## Python generator delegation and explicit closing

The original Python executions used CPython 3.12.3. The focused close-result and failure checks also ran on CPython 3.14.11. The PHS lifetime control used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Forwarding an injected exception | The outer generator's `throw(error)` delivered the same exception object to its delegate. The delegate caught it and yielded a recovery item. PHS producers in the tested slice have no corresponding injection or handler region. |
| Forwarding input and retrieving a terminal value | The outer `send(41)` resumed the delegate, which returned 42. The relay received that value from `yield from` and returned it to the caller as `StopIteration.value`. SG4 records the tested PHS rejection of an input binding at yield and of a terminal return value. |
| Delegate without send or throw | Sending a non-None value through a list iterator delegate raised `AttributeError`. Injecting an exception through that delegate propagated the original exception object from the relay. The relay finalizer ran in both cases. |
| Close order and suspended work | Closing a started relay ran the delegate finalizer first, then the relay finalizer, skipping the ordinary post-delegation continuation. Closing an unstarted relay ran neither. PHS releases resources held by an abandoned cursor at owner lifetime boundaries. The ownership probe again printed `AUDASBD` for unstarted and suspended cursors. |
| Delegate refuses closure | A delegate that yielded after receiving `GeneratorExit` caused outer `close()` to raise `RuntimeError`. The outer finalizer still ran. PHS resource release on cursor abandonment has no matching user-level close injection in the tested producer contract. |
| Versioned close result | A started generator caught `GeneratorExit` and returned 42. Direct `close()` returned None in 3.12.3 and 42 in 3.14.11. Both versions ran its finalizer once and returned None on a second close. Closing the unstarted generator returned None without executing its body. The branch-local PHS control rejected a direct cursor `close()` call as an unknown method. |
| Delegated result on close versus exhaustion | In 3.14.11 the relay called the delegate's close and discarded its return value. When the relay caught `GeneratorExit` and returned 9 itself, its close returned 9. Normal exhaustion in both versions instead carried the delegate's ordinary return 7 through the relay as `StopIteration.value`. |
| Cleanup failure | A generator raising `LookupError("cleanup")` while closing propagated that error in both versions. A second close returned None. PHS cursor scope release was checked with the ownership probe, which uses a nonthrowing destructor. |

[Python delegation specification](https://peps.python.org/pep-0380/), [Python 3.14 generator methods](https://docs.python.org/3.14/reference/expressions.html#generator-iterator-methods), [PHS generator lifetime contract](../../generators_v0_2.md), [PHS cursor ownership probe](probes/generator-argument-ownership.phs).

## Python conditional evaluation and operand values

The Python controls ran on CPython 3.12.3. The PHS controls ran through the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Chained comparison order | The Python range test evaluated left, midpoint and right once on success. A false first comparison skipped the right probe. PHS rejected `0 < 1 < 2`. A typed midpoint local and two comparisons joined by `&&` reproduced the effect order, printing `LMHT,LMF` for success and first-comparison failure. |
| Operand identity from Boolean operations | Python returned the original falsey list by identity for `items and rhs()`, skipping the call. PHS publishes a Boolean result for `&&` and `\|\|`. The false-left `0 \|\| val()` control called the fallback and produced true. |
| Truth fallback versus absence | Python `0 or val()` called the fallback and returned 42. A Python conditional checking `is not None` preserved zero. PHS `??` preserved a present nullable zero, and `?:` called the fallback for plain zero. |
| Binding before a test | Python `(slot := load()) is not None` exposes the assigned value for subsequent use. PHS K6 uses a typed nullable local before the test and a typed payload local after the explicit early return. The staged form exposes the conversion at its destination. |
| Custom comparison result | A Python comparison method returned the string `proof`. A standalone comparison returned that string, and a chain tested the first result for truth before returning the final comparison result. The admitted PHS integer comparisons in the range test were Boolean and had no authored comparison hook. |

[Python comparisons and Boolean operations](https://docs.python.org/3.12/reference/expressions.html#comparisons), [PHS expression evaluation](../../expression_evaluation.md), [PHS conditional selection contract](../../conditional_expression_matrix.md), [Typed guard evidence](cases.md#typed-call-after-a-null-guard).

## Python cooperative ancestor dispatch

The Python controls ran on CPython 3.12.3. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Next implementation in the receiver's order | Calling `First.run()` on a First instance logged first then base. On a derived instance with a second cooperative branch, that same method logged first, second, base. The PHS ancestor-dispatch probe used the lexical parent method followed by ordinary virtual dispatch where authored. |
| Descriptor receiver after ancestor lookup | A property selected through `super()` read the derived object's own payload. A classmethod selected through the same lookup bound the derived class. PHS inherited methods operate on the current typed receiver, with static called-type behavior audited separately. |
| Explicit versus implicit receiver in a nested function | The nested function using zero-argument `super()` raised a no-arguments error. The companion using `super(First, self)` resumed lookup after First and called Second then Base. |
| Consistent class ordering | An impossible ordering of the tested Python bases raised `TypeError` on class definition. PHS rejected the attempted two-class `extends` list at parsing. PHS traits and interfaces have separate composition contracts. |

[Python super](https://docs.python.org/3.12/library/functions.html#super), [Python zero-argument super](https://peps.python.org/pep-3135/), [PHS ancestor dispatch probe](probes/ancestor-dispatch.phs), [PHS inheritance contract](../../inheritance_v0_2.md).

## Python deferred aliases and bounds

The Python executions used CPython 3.12.3. The 3.13 introduction is reference-based. The 3.14 evaluation-format controls appear in the annotation evaluation ledger above. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Forward reference and retry | Reading the alias for a later class raised NameError before the class declaration ran. A second read after the declaration returned the class object. A PHS signature referring to a class declared later compiled and returned 42. A separate unresolved type failed preparation at its declaration even though the function was unused. |
| Class namespace | A class-scoped Python alias defined before its nested class later evaluated to that nested class. This lookup runs in the annotation scope and can see the enclosing class namespace. PHS resolves signature types during preparation. |
| Independent evaluation and reuse | Two type parameters used the same module name as a bound. After reading the first bound, the control rebound the name from `int` to `str`. Reading both bounds then gave `int` and `str` respectively. The first successful result was retained and the second bound observed the later binding. |
| Restrictions in the alias expression | Direct assignment, yield and await expressions in the three tested alias right-hand sides each raised SyntaxError. The restriction applies in the annotation scope itself. |
| Expansion across versions | Python 3.13 extends annotation scopes to type-parameter defaults. Python 3.14 extends them to ordinary annotations and specifies additional evaluation formats. A08 tracks PHS type aliases and generic admission. |

[Python annotation scopes and lazy evaluation](https://docs.python.org/3.14/reference/executionmodel.html#annotation-scopes), [PEP 695 lazy evaluation](https://peps.python.org/pep-0695/#lazy-evaluation), [PHS signature preparation evidence](cases.md).

## Python variadic type shape and callable forwarding

The annotation and execution controls ran on CPython 3.12.3. Static dispositions refer to the typing specification. A pinned checker was unavailable on the local command path.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Binding positional arguments to a type pack | `def tuple_from[*Ts](*items: *Ts) -> tuple[*Ts]` executed with zero arguments and with an integer, string and Boolean. Runtime introspection reported an unpacked type parameter inside the tuple result. The branch-local PHS integer variadic admitted empty and populated homogeneous tails. |
| Reused type pack | Reusing `Ts` can relate the shape and element types of two parameters at a static boundary. The specification leaves some inference choices for different supplied element types to checkers. CPython ran both a shorter tuple and a same-length differently typed tuple without checking the annotations. |
| Callable signature paired with a tuple | `Callable[[*Ts], int]` and `tuple[*Ts]` can describe a positional invocation. The runtime control forwarded an integer and string to the original callable and got 42. Swapping the arguments failed inside the body, which attempted to measure the integer's length. PHS A22a–c verify homogeneous tail forwarding, and T6 records the separate arbitrary signature boundary. |
| Prefixing a pack in a generic alias | The Python declaration `type Prefixed[*Ts] = tuple[int, *Ts]` exposed a fixed integer prefix and an unpacked pack in the alias value. The PHS fixed-input-plus-variadic declaration spells an individual call boundary, without the tested generic type substitution syntax. |
| Pack typing versus call-time unpacking | A `TypeVarTuple` describes per-position types to a checker. Ordinary Python unpacking executes a call even without the annotation. The PHS typed variadic signature itself enforces the declared homogeneous element type, and its runtime vector expansion has separate syntax limits. |

[Python variadic generics specification](https://typing.python.org/en/latest/spec/generics.html#typevartuple), [PEP 646](https://peps.python.org/pep-0646/), [Swift pack execution controls](systems-reference-index.md#swift-parameter-packs-and-per-position-contracts).


## Python type-parameter constraints and defaults

These controls ran on CPython 3.14.11. Checker rules are reference-based.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Deferred constraint tuple | For `class Choice[T: (First, Second)]`, VALUE mode raised NameError before the names existed. FORWARDREF produced two proxies in a tuple and STRING represented the tuple expression. After binding the names, the constraints resolved to `(int, str)`. |
| ParamSpec default | `class Callback[**P = [Arg, str]]` reported a default before Arg existed. FORWARDREF returned a list with one proxy and the resolved string type. The late VALUE read returned `[int, str]`. An explicit empty list supplied an empty parameter list. PHS T6 covers concrete callable signatures and the tested signature-generic boundary. |
| TypeVarTuple default | `class Shape[*Ts = *tuple[Arg, str]]` exposed the unpacked tuple expression in STRING mode. After resolving Arg, `Shape[()]` used the two default elements and `Shape[bool]` kept the one explicit element. PHS variadic call tails use a declared homogeneous element type. |
| Default identity and runtime specialization | The parameter with no declared default returned `typing.NoDefault`. For `class Pair[T, U = T]`, CPython returned `(int, T)` from `get_args(Pair[int])` and `(int, str)` for the two explicit inputs. The typing specification requires substituting the earlier type argument for the default in static specialization. |
| Ordering diagnostics | A required scalar type parameter after a defaulted one failed compilation with SyntaxError. A defaulted scalar after a TypeVarTuple compiled to a code object, then failed while defining the class with TypeError. The PHS tests for ordinary parameter defaults concern value signatures. |

[Python type variable evaluation](https://docs.python.org/3.14/library/typing.html#typing.TypeVar), [Python introspection formats](https://docs.python.org/3.14/library/annotationlib.html#annotationlib.call_evaluate_function), [PEP 696 defaults and specialization](https://peps.python.org/pep-0696/), [PHS callable comparisons](report.md).


## Python assertion, pass and deletion

The Python controls ran on CPython 3.14.11 in normal and optimized mode. PHS controls used the branch-local launcher.

| Reference section | Evidence and PHS disposition |
|---|---|
| 7.3 · Assertion condition and message | Normal execution evaluated each condition once, evaluated the message only for the failed check, and caught AssertionError with that message. Under `-O`, neither condition nor message ran. The tested PHS `assert(false)` call failed as unknown. An authored `if` and throw executed and was catchable. |
| 7.4 · Empty suite | Python `pass` supplied the required statement in a function suite and the function returned None. PHS admitted an empty braced void function body. |
| 7.5 · Name deletion | After `del name`, Python raised NameError on lookup. PHS rejected `unset` on the tested nonnullable integer. NR1 verifies the distinct operation of clearing a nullable payload while retaining its typed storage. |
| 7.5 · Delegated deletion and order | A Python deletion list invoked the index, attribute and slice hooks in left-to-right order, with a slice object supplied for the slice target. PHS indexed collection changes use the collection’s typed surface. The audited nominal indexed receiver did not admit direct subscription, as recorded in IX2. |

[Python assert](https://docs.python.org/3.14/reference/simple_stmts.html#the-assert-statement), [Python pass](https://docs.python.org/3.14/reference/simple_stmts.html#the-pass-statement), [Python del](https://docs.python.org/3.14/reference/simple_stmts.html#the-del-statement), [PHS nullable reset](report.md#resetting-a-nullable-slot).


## Python return, yield and raise

The Python controls ran on CPython 3.14.11. The PHS controls used the branch-local launcher.

| Reference section | Evidence and PHS disposition |
|---|---|
| 7.6 · Return placement and cleanup | CPython rejected a top-level return and a return in a class nested in a function. The Python and PHS function controls ran cleanup before delivering the saved value 42. The PHS standalone entry also has a separately documented program exit return. |
| 7.6–7.7 · Synchronous producer return | The Python generator yielded zero, then reported 42 through `StopIteration.value`. The PHS SG4 control checks the difference between an emitted item and a terminal return payload in the supported generator slice. |
| 7.6–7.7 · Asynchronous producer return | CPython rejected a valued return in an async generator at compilation. The empty return let the consumer read zero and then observe StopAsyncIteration. PHS SG5 ran an explicit async pull function and recorded rejection of the combined async producer with yield. |
| 7.8 · Implicit context and explicit cause | A replacement raised while handling an earlier error retained it in `__context__`. `raise replacement from error` additionally set `__cause__`. `from None` suppressed context display while leaving the context object accessible. The tested PHS `throw ... from $old` failed parsing. Its exception contract permits an authored class to carry an explicit cause field. |
| 7.8 · Bare rethrow admission | Python compiled bare raise at module level and raised RuntimeError when it ran without an active exception. PHS rejected bare throw outside an enclosing catch body before execution. The PHS rethrow probe checks the admitted catch case. |

[Python return](https://docs.python.org/3.14/reference/simple_stmts.html#the-return-statement), [Python yield](https://docs.python.org/3.14/reference/simple_stmts.html#the-yield-statement), [Python raise](https://docs.python.org/3.14/reference/simple_stmts.html#the-raise-statement), [PHS exceptions](../../exceptions_v0_2.md), [PHS rethrow probe](probes/rethrow.phs).


## Python source decoding and lexical boundaries

The Python controls ran on CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Source encoding declaration | A Latin-1 cookie allowed a non-UTF-8 byte in the source string and printed café. Omitting the cookie failed decoding. Combining the Latin-1 cookie with a UTF-8 BOM also failed. PHS rejected the Latin-1 byte with `Invalid UTF-8 source` despite the hash comment. |
| Physical newline normalization | A Python triple-quoted literal with CR, CRLF and LF contained three LF separators after parsing. The PHS double-quoted control emitted its original CR, CRLF and LF bytes. |
| Explicit and implicit joining | Python printed 42 with a backslash continuation, and with an inline comment followed by a line break inside parentheses. A comment after the continuation backslash failed. PHS printed 42 for the parenthesized multiline expression with a comment, and rejected the continuation backslash. |
| Indentation | Python rejected inconsistent tab and space indentation with TabError. Braces delimited the tested PHS body and it executed with its statements unindented. |
| Soft keyword contexts | CPython admitted `match`, `case` and `type` as ordinary local names in assignment statements. The PHS sigil-prefixed spellings also ran and produced 42. LX5 records a separate member-name boundary. |
| Numeric separator placement | CPython accepted `0x_FF` and `1_000` and rejected `1__000`. LX7 records the branch-local PHS spelling and the tested separator rejection. |

[Python lexical analysis](https://docs.python.org/3.14/reference/lexical_analysis.html), [PHS frontend contract](../../compiler_frontends.md), [Source framing comparison](report.md#source-file-framing).


## Python formatted and template string literals

The Python controls ran on CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Replacement field order | The f-string evaluated the first expression, evaluated its nested width field, called the formatter with that width, then evaluated the second expression. It preserved a present zero. PHS interpolation runs admitted insertions in source order. The tested function call in braces without a PHS interpolation marker stayed literal text. A stored local interpolated to 42. |
| Debug field and multiline expression | The debug field retained its expression spelling and spaces and rendered the inspected value. A comment and line break inside the replacement expression were admitted and the expression returned 42. PHS admits defined local, field and keyed insertion shapes. Calls and formatting specifiers fall outside the contract. |
| Template construction | The t-string evaluated the value and nested format specification immediately. The resulting object retained literal segments, the original value by identity, the source expression, conversion marker and evaluated specifier. The value’s formatting and repr effects did not execute during construction. PHS interpolation renders its admitted values into text. |
| Literal adjacency | Two adjacent t-strings produced one template. Juxtaposing a t-string and an ordinary string failed at compilation. PHS source string composition and registered braced expressions have separate contracts. |

[Python formatted string grammar](https://docs.python.org/3.14/reference/lexical_analysis.html#f-strings), [PEP 750 template strings](https://peps.python.org/pep-0750/), [PHS interpolation contract](../../string_interpolation.md), [Magenta design](report.md#language-specific-designs).


## Python entry and input modes

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Reference section | Evidence and PHS disposition |
|---|---|
| 9.1 · Whole program and argument boundary | Python file, stdin, command string and module invocation all ran with `__name__ == "__main__"` and preserved the supplied argument. The initial argument identified the selected file, `-`, `-c`, or the resolved module file respectively. The branch-local launcher accepted a single source selector and returned usage status 2 when passed an extra argument. The separate native entry evidence covers arguments when invoking the compiled binary directly. |
| 9.2 · File input | The Python `exec` mode compiled successive assignment statements as one source unit. The branch-local `scpp` ran a named file and the same program from stdin, each printing 42. A bare arithmetic expression without an output statement was rejected in the tested stdin source. |
| 9.3 · Interactive input | With `-i` and piped input, the Python session retained a binding across statements and displayed the value of the next expression. Compiling in `single` mode likewise displayed a bare expression and rejected two independent statements in one input. The PHS stdin launcher collects the full input before compiling it as one unit. |
| 9.4 · Expression input | Python `eval` mode returned 42 for the expression and rejected an ordinary assignment statement. PHS exposes the tested file and stdin program forms through the launcher. |

[Python top-level components](https://docs.python.org/3.14/reference/toplevel_components.html), [CPython command-line options](https://docs.python.org/3.14/using/cmdline.html), [PHS entry and output comparisons](report.md#program-arguments), [PHS native argument evidence](inventory.md#argument-and-process-boundary).


## Python ordinary assignment and destructuring

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| One RHS evaluation and shared identity | The Python chained assignment called the list factory once. The second name saw an append through the first. PHS reports value copies and shared handles separately because assignment behavior depends on the destination type. |
| Target order with overlapping inputs | In Python `index, items[index] = 1, 42` updated the index first and wrote into slot 1. The tested PHS flat destructuring pattern rejected an indexed target and admits local binders. |
| Flat arity failure | Python left both existing targets unchanged when a flat pair received one item. The PHS short-vector pattern wrote 42 into the first local, retained the second local’s previous 9, then propagated its bounds failure. B4’s explicit count guard checks arity before either write. |
| Nested arity failure | Python assigned the first outer target before rejecting the short nested pair. The previous nested target value remained. The verified PHS pattern is flat. |
| Excess values from an iterator | CPython requested 7, 42 and the first excess value 99 from a four-value generator before rejecting its assignment to two targets. The target retained 0. Branch-local PHS accepted a four-entry vector and bound its first two entries. |
| Repeated local as a destination | Python unpacking `value, value = [7, 42]` ended at 42. A PHS repeated target also ended at 42, including when its vector supplied extra entries. |
| Replacing the receiver's local during unpacking | Python used the original outer list to supply both values even when the first target rebound its name. Branch-local PHS read both original entries of a boxed list even though the first binding replaced the receiver's local with the first nested list. Typed reads printed `7,42`. |
| Starred target and size-changing slice | The Python assignment bound the starred middle as a list and a separate slice assignment grew the original list. The branch rejected the tested PHS starred destructuring syntax. B7 verifies checked endpoint reads, with no request to materialize middle entries. |

[Python assignment statements](https://docs.python.org/3.14/reference/simple_stmts.html#assignment-statements), [PHS flat destructuring](../../array_semantics.md#php-flat-destructuring-assignment), [PHS bindings table](report.md#defaults-and-binding-patterns).


## Python annotated assignment and initialization

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Simple class target versus parenthesized name | A declaration-only plain name created deferred class annotation metadata without creating a class attribute. The parenthesized name did not appear in the annotation dictionary. The annotation function ran once on inspection. |
| Indexed annotated target | An annotation without an assigned value evaluated the receiver and index but skipped the setter. Adding an assigned value ran the receiver, index and setter. Neither form evaluated the annotation expression in the tested compound target. PHS typed indexed assignments enforce the declared collection element type. |
| Annotation-only function local | Python treated the annotated name as local, skipped evaluating its annotation expression and raised UnboundLocalError when reading it, even with a global of the same name. The PHS integer declaration without an initializer was rejected before execution. A plain struct local without an initializer was admitted and its integer field read as zero. |
| Annotation versus conversion | Python executed `declared: int = "text"` and retained the string. The PHS typed scalar destination rejected nonnumeric text with `Invalid decimal integer text` and converted the separate literal `"42"` to integer 42. The Python check exercised runtime semantics. |

[Python annotated assignment](https://docs.python.org/3.14/reference/simple_stmts.html#annotated-assignment-statements), [PHS entry binding and types](../../compiler_entry_v0_2.md), [PHS local initialization evidence](cases.md).


## Python comprehension and generator expression evaluation

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Ordered clauses and filtering | A nested list comprehension evaluated the leftmost source once. Its false outer filter skipped the inner source. On the true path it evaluated the inner source and emitted items in traversal order. The PHS explicit typed output loop printed `GGV42`, confirming both guard evaluations and the single selected value. |
| Dictionary key and value order | A dictionary comprehension producing the same key twice evaluated each key before its paired value and retained the second value, 42. The typed PHS hash cases cover writes and key presence through collection operations. |
| Generator construction versus advance | The leftmost iterable expression ran at construction. Each item expression ran on its corresponding pull and preserved zero. The noniterable leftmost source raised TypeError at construction. The PHS generated cursor contract separates argument evaluation from starting the producer body. |
| Asynchronous comprehension | Inside an async function, the comprehension requested and filtered zero and 42 serially and produced `[42]`. The same async list comprehension at ordinary module level was rejected. PHS SG5 uses an explicit await loop with a typed cursor owner. |
| PHS expression admission | The tested list comprehension spelling in a typed PHS vector initializer failed at `Expected ]`. CV3's explicit loop runs the filter and transform and keeps the element type visible at the destination. |

[Python comprehensions](https://docs.python.org/3.14/reference/expressions.html#displays-for-lists-sets-and-dictionaries), [Python generator expressions](https://docs.python.org/3.14/reference/expressions.html#generator-expressions), [PHS cursor lifetime](../../generators_v0_2.md), [PHS collection comparisons](report.md#literal-bases-and-dense-index-boundaries).


## Python parenthesized forms and collection displays

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Reference feature | Evidence and PHS disposition |
|---|---|
| 6.2.4 · Grouping and tuple construction | Python reported integer for `(42)`, tuple for `(42,)`, and an empty tuple for `()`. The PHS fixed-shape cases use authored typed records and tuple bindings. |
| 6.2.6 · Iterable unpacking in a list display | Python evaluated the leading element, tuple operand and trailing element in source order and constructed `[0, 7, 42]`. PHS rejected vector-literal unpacking in the tested form. An explicit traversal with appends produced the same values. A22 concerns a different unpacking site, the call argument list. |
| 6.2.6 · Failure during unpacking | A Python iterable yielded once then raised during list construction. The preceding operand ran and the trailing operand was skipped. The tested PHS vector display has no corresponding spread operand. |
| 6.2.7 · Set display | The Python set display consumed its iterable operand and collapsed a duplicate 7. PHS collection membership and hash-backed set cases cover explicit key operations. |
| 6.2.8 · Mapping unpacking and repeated keys | A later Python mapping operand replaced the earlier value for the same key. An iterable of pairs did not satisfy display unpacking's mapping requirement. PHS rejected the tested keyed literal spread and diagnosed a repeated literal key. A subsequent indexed assignment replaced the stored value with 42. |

[Python parenthesized and display forms](https://docs.python.org/3.14/reference/expressions.html#parenthesized-forms), [PHS collection semantics](../../array_semantics.md), [PHS fixed-shape results](report.md#fixed-shape-results).


## Python subscription and slice keys

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Receiver and key evaluation order | Python evaluated the receiver, first key, then slice start, stop and step. The hook received one tuple containing an integer and a slice object. PHS rejected both the comma-separated index and colon slice in the tested vector subscript. |
| Raw negative key versus sequence normalization | The authored Python hook received negative one as written. A built-in list resolved the same key to its last item, 42. PHS reported `sequence_index_out_of_range` for the tested negative vector index and returned 42 with the explicit `count($items)-1` index on the nonempty input. |
| Slice clipping, stepping and invalid bounds | Python clipped a slice whose endpoints extended beyond the list, stepped by two, and reversed the list for an omitted-endpoint negative step. A zero step raised ValueError and a single out-of-range index raised IndexError. PHS CV1 and CV2 track checked single indices and an explicit copied window. |
| Starred subscription key | A starred pair supplied the authored Python hook with one tuple key containing 0 and 42. PHS IX2 records the tested integer index requirement on a typed vector. |
| Class subscription | An authored Python `__class_getitem__` received the integer type from `Model[int]`. This executes user code at runtime. PHS typed collection syntax selects its element type during preparation. T2 records the authored generic declaration boundary. |

[Python subscriptions and slicings](https://docs.python.org/3.14/reference/expressions.html#subscriptions-and-slicings), [Python class subscription](https://docs.python.org/3.14/reference/datamodel.html#class-getitem-versus-getitem), [PHS collection semantics](../../array_semantics.md), [PHS indexed access cases](report.md#indexed-model-access).


## Python call binding and argument effects

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Positional-only name and keyword-only requirement | With `def call(a, /, b=2, *, c, **options)`, the positional input set `a`, the keyword set `c`, and an additional keyword named `a` reached `options`. Passing only the keyword left the required positional input missing. The tested PHS declarations rejected both bare separator spellings. Fixed PHS declarations admit their declared argument labels. |
| Starred argument after a keyword | The Python call written with an effectful named argument before an effectful starred argument evaluated the starred expression first and bound its value positionally. The PHS named-only control evaluated two reordered labels in written order and returned 42. A22c tracks the PHS final-vector expansion and written-order guarantee. |
| Duplicate expanded labels and error timing | A Python mapping expansion duplicated an earlier keyword. The earlier keyword and duplicate mapping expressions ran, then the duplicate error skipped the later expansion. The separate nonstring-key probe failed with TypeError. PHS checks fixed labels against the declared signature and uses a typed vector for the tested expanded tail. |
| Mutable function default | Python evaluated the list default at definition and reused it, returning 1 then 2 over two omitted calls. Supplying an explicit empty list returned 1. The PHS default control returned 1 twice for separate omitted calls into a typed empty vector. |

[Python call reference](https://docs.python.org/3.14/reference/expressions.html#calls), [PHS call entry contract](../../compiler_entry_v0_2.md), [PHS variadic comparisons](report.md#variable-argument-tails), [PHS default execution](script-reference-index.md#ecmascript-default-parameter-evaluation).


## Python function definition and decorator effects

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Decorator expressions, defaults and application | Python selected the outer decorator, selected the inner decorator, evaluated the default, then applied the decorators inner to outer. The subsequent call ran outer wrapper, inner wrapper and original body, and returned 42. A PHS typed forwarding closure returned 42 with trace `call,body,42`, with wrapping explicit at the binding site. PHS attribute metadata has its own generation contract. |
| Publication after a failing decorator | The second Python definition evaluated its decorator expressions but a decorator threw before rebinding the function name. The prior function remained available and returned 7. PHS declaration publication and recovery are traced in the retained compiler workflow. |
| Required parameter after a default | Python rejected the tested positional parameter order and accepted a required keyword-only parameter after a defaulted keyword-only parameter. PHS rejected the tested fixed signature with a required parameter following an optional parameter. |
| Timing of default expressions | Python ran the default function while defining the decorated function. The PHS attempted scalar call default failed with the literal-default diagnostic. The separate PHS object default and collection probes verify evaluation and storage for the admitted forms. |

[Python function definitions](https://docs.python.org/3.14/reference/compound_stmts.html#function-definitions), [PHS attributes and generation](report.md#derived-declarations-and-attributes), [PHS default controls](script-reference-index.md#ecmascript-default-parameter-evaluation), [Compiler publication workflow](workflows.md#compiler-symbol-publication).


## Python coroutine and awaitable boundaries

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Saved coroutine and first execution | Calling the async function produced a value the caller saved before the body printed its start marker. Awaiting it ran the body and returned 42. A second await of that completed object raised RuntimeError. The PHS direct nested call returned 42, while the tested saved-task await was rejected. |
| Authored awaitable protocol | A Python class implemented `__await__` as a generator, suspended through the test scheduler and returned 7. A class returning a list from the hook received TypeError because the result must be an iterator. The PHS tested syntax uses a direct call to a declared async function. |
| Generator-based compatibility | A Python generator marked with `types.coroutine` suspended and returned 9 through await. This is a standard-library bridge to the language protocol. PHS reports generated cursor and async call surfaces separately, and SG5 records the rejected combined producer. |
| Invalid operand and context | CPython rejected await inside an ordinary function at compilation and raised TypeError for an integer operand inside an async function. The branch-local PHS integer operand failed parsing. Its supported executable entry can directly await a declared async function. |

[Python coroutine data model](https://docs.python.org/3.14/reference/datamodel.html#coroutines), [Python await expression](https://docs.python.org/3.14/reference/expressions.html#await-expression), [PHS async contract](../../async_await.md), [PHS suspension comparisons](report.md).


## Python scalar operator boundaries

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Power precedence and associativity | Python and PHS both produced negative four for `-2**2` and 512 for `2**3**2`. Python produced 0.25 for an integer base with negative integer exponent. PHS rejected that runtime integer exponent with `power_negative_exponent`. The two expressions therefore agree on grouping in the tested cases and differ at the integer domain boundary. |
| Fractional power of a negative base | Python produced a complex value for `(-1)**0.5`. The checked PHS integer power cases and published floating domain are tracked independently. This control does not infer a complex result type for PHS. |
| Floor quotient and remainder | Python `-7 // 3` returned negative three with remainder two. For `7 // -3` it returned negative three with remainder negative two. PHS integer division returned negative two in both controls, and the respective remainders were negative one and one. Python true division produced a floating result. |
| Shift width and kind | Python `1 << 64` produced an integer larger than unsigned 64-bit range, while a large right shift of negative one preserved negative one. A negative count raised ValueError and a floating count raised TypeError. PHS BW1–3 verify its fixed-width and invalid-count paths. |
| Mixed arithmetic and invalid divisor | Python added an integer and floating operand to produce 5.0. Integer floor division by zero raised ZeroDivisionError. PHS numeric promotion and failure cases distinguish destination conversion, arithmetic domain and cleanup effects. |

[Python power and arithmetic expressions](https://docs.python.org/3.14/reference/expressions.html#the-power-operator), [Python shifts](https://docs.python.org/3.14/reference/expressions.html#shifting-operations), [PHS tested power boundary](report.md#checked-integer-power), [PHS signed quotient and remainder](report.md#signed-quotient-and-remainder).


## Python expression grouping and evaluation order

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Condition before either value | A Python conditional tested the condition first even though its true expression appeared first in the source. It evaluated only the false value on the tested path. The equivalent PHS ternary produced the same condition and false-arm trace. |
| Right grouping with left-to-right effects | An effectful power chain called A, B and D in that order and returned 512 in both languages. The grouping was right-associative. |
| Assignment expression yields the assigned value | Python evaluated the RHS once, bound 42, then returned 42 as the value used by the enclosing expression. PHS rejected both the Python token and the attempted ordinary parenthesized assignment in an echo operand. |
| Lambda and assignment parentheses | Python accepted an unparenthesized conditional as a lambda body and evaluated it at invocation. It rejected a bare assignment expression directly in a lambda body and accepted the explicitly parenthesized form. PHS callable cases use typed parameter and return declarations with a separate assignment-in-condition boundary. |

[Python assignment expressions through precedence](https://docs.python.org/3.14/reference/expressions.html#assignment-expressions), [PHS expression evaluation](../../expression_evaluation.md), [PHS conditional comparison](cases.md#typed-call-after-a-null-guard).


## Python global and nonlocal declarations

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Module-global rebinding | The Python function declared `global x` and changed the module binding from 7 to 42. A PHS file-level `global $x int = 7` remained readable from an ordinary function. Assigning `$x = 42` inside a separate tested function created a local, while the subsequent global read stayed 7. PHS rejected the function-body global declaration. |
| Global directive placement | CPython rejected a preceding read of the declared name in the same function and rejected declaring a parameter global. PHS declares the global at its owner scope. V1 verifies same-namespace reads of that declaration. |
| Independently compiled code | A Python `global x` inside `exec` changed the module variable to 99 and left the enclosing function’s local at 7. The directive applied within the executed string’s code block. PHS entry and module cases prepare declarations from source units. |
| Nearest enclosing function binding | In three nested Python functions, `nonlocal x` updated the middle function’s binding to 42 and preserved the outer 7. A PHS local closure performed the declared reference capture and changed its live captured local from 7 to 42. |
| Invalid nonlocal declaration | CPython rejected a nonlocal name without an enclosing binding and a read before the directive. PHS uses explicit capture syntax for the tested named local. F2 records the additional escape constraint. |

[Python global statement](https://docs.python.org/3.14/reference/simple_stmts.html#the-global-statement), [Python nonlocal statement](https://docs.python.org/3.14/reference/simple_stmts.html#the-nonlocal-statement), [PHS entry bindings](../../compiler_entry_v0_2.md), [PHS scoped binding cases](report.md).


## Python object identity, value and hash keys

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Identity versus value equality | Two Python lists with equal elements compared equal and had distinct identities. Each list alias retained the original identity. PHS strict comparison distinguished separately constructed class instances and recognized an alias to the same instance. A write through the alias changed only the shared owner. |
| Mutable content inside an immutable container | Appending to a Python list already stored in a tuple changed the list observed through that tuple. Hashing the tuple failed because its element was unhashable. Copying a PHS integer vector and appending to the copy kept separate lengths. PHS shared handles provide the separately tested identity model. |
| Equal built-in keys across types | Python merged true, integer one and floating one into a single dictionary entry and retained the last value. PHS HK4 uses an explicitly typed shared-object key and compares its identity. |
| Authored value key versus identity key | Two frozen Python dataclass keys with equal fields occupied one entry even though they were distinct objects. The PHS shared-key comparison uses allocation identity, with table copies preserving that identity. |
| Membership can recognize identity | An object whose custom equality returned false even for itself still matched its own entry in a one-element Python list. PHS PY1 tests membership of a declared key independently of the associated value. |

[Python object model](https://docs.python.org/3.14/reference/datamodel.html#objects-values-and-types), [Python membership](https://docs.python.org/3.14/reference/expressions.html#membership-test-operations), [PHS shared-key comparison](report.md#missing-keys-and-present-null-entries).


## Python allocation and instance initialization

The Python executions used CPython 3.14.11. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Allocation may select a different result | Python called an authored `__new__` and returned integer 42 from the class call. Its instance initializer was skipped because the result was outside the class. PHS `new Model()` ran the constructor. An ordinary static method named `__new` ran only when explicitly called in the control. |
| Returning an existing instance | Python returned a cached instance on both calls and ran its class initializer on both. The first alias observed the second value, 42. A PHS static factory can explicitly direct construction. The private-constructor control returned a typed model and ran its initialization once. |
| Instance initializer return | Python raised TypeError when `__init__` returned an integer. PHS rejected a valued constructor return during preparation with `Void function cannot return a value`. |
| Metaclass call can bypass allocation | A Python metaclass’s call hook returned 42 and skipped the class’s authored allocation hook. The PHS factory control used an ordinary explicitly called static declaration and the checked constructor it invoked. |

[Python basic customization](https://docs.python.org/3.14/reference/datamodel.html#basic-customization), [Python calls](https://docs.python.org/3.14/reference/expressions.html#calls), [PHS constructor access](../../inheritance_v0_2.md), [PHS constructor comparisons](report.md#constructor-parameters-bound-to-fields).

## Python class and dynamic name resolution

CPython 3.14.11 ran these controls against the reference's class-block and dynamic-namespace rules.

| Resolution boundary | Observation and PHS comparison |
|---|---|
| Unbound name during class execution | A global `rate = 7` supplied a class body's `before = rate` before the body assigned its own `rate = 42`. The PHS control used an independently declared global constant and a qualified class constant. It printed `7:42`. |
| Default expression versus method body | A method default referring to class-body `rate` retained 42. A bare read of `rate` inside the method returned the global 7. PHS diagnosed an unqualified reference to a class-only constant. |
| Comprehension binding and first iterable | `[n for n in (rate,)]` inside the class produced `[42]`. A separate comprehension whose body used a class-only name raised `NameError`. The first iterable and the comprehension body use different name-resolution contexts. |
| Annotation scope adjacent to a class | `type Alias = Child` resolved to the nested class declared later in the same class body. PHS TR1 checks forward nominal type references during preparation. |
| Distinct dynamic global and local namespaces | `exec` with global `rate = 7` and local `rate = 42` copied 42 into the local namespace in its top-level statement. The function defined by the same code returned 7 from its global namespace. The tested PHS runtime source evaluation remains unavailable. |
| Lexical closure versus dynamic free-name lookup | A lexical closure read 43 after the parent reassigned its captured variable from 42. An inner function whose only reference to an enclosing variable was inside an `eval` string failed to find it. Providing a dictionary resolved the dynamic lookup. PHS closure examples govern explicit source captures. |
| Function locals snapshots | CPython 3.14.11 returned distinct dictionaries from two calls to `locals()` around rebinding a variable from 7 to 42. The first snapshot retained 7. Updating the second dictionary to 99 left the variable at 42. CPython 3.12.3 reused the dictionary in the same probe, while writing to it also left the live variable at 42. |
| Live class namespace | In the class body, both calls to `locals()` returned the same mapping. Writing through it created an attribute binding, and a later normal assignment to that name updated the mapping to 42. |
| Write-through frame introspection | On CPython 3.14.11, two accesses to the current frame's `f_locals` produced distinct proxies. Setting a declared slot through one immediately updated the variable and the other proxy. Extra keys were shared between the proxies. Deleting a declared slot raised `ValueError`. This is a frame introspection disposition. [Magenta design control](cases.md#live-frame-locals-and-explicit-slot-borrows). |
| Default dynamic execution in a function | `exec("x=42")` left the function's local `x` at 7 on the tested interpreters. A subsequent default `eval("x")` also read 7. An explicit namespace is the authored way to publish dynamic bindings across calls. |
| Local views in comprehensions and generator expressions | Inside a function, `locals()` in the list comprehension included the enclosing local and the iteration binding. In the generator expression it included only the iteration binding among those two names. CPython 3.12.3 and 3.14.11 agreed in this probe. PHS rejected the attempted runtime `locals()` call as unknown. |

[Python naming and binding](https://docs.python.org/3.14/reference/executionmodel.html#naming-and-binding), [PHS constant and callable comparisons](report.md), [Python locals](https://docs.python.org/3.14/library/functions.html#locals), [PEP 667 namespace views](https://peps.python.org/pep-0667/).

## Python context-manager clause boundaries

The controls used CPython 3.14.11 and the branch-local PHS launcher.

| Python boundary | Observation and PHS comparison |
|---|---|
| Special method lookup | An instance attribute named `__exit__` was ignored by `with`. The exit hook came from the class. PHS expresses cleanup with a lexical `finally` block and ordinary calls inside it. |
| Exit selection before entry | Replacing the class exit hook inside `__enter__` left the first statement using its originally selected hook. A subsequent statement selected the replacement. PHS has explicit cleanup code in the protected construct. |
| Target assignment belongs to protected work | Entry returned a one-element list for a two-name target. The exit hook received `ValueError` and a traceback. Its true result suppressed the error and the suite was skipped. In PHS an author places fallible assignment inside the protected region and names any recoverable source exception in a catch. Runtime guard failures follow the exception contract. |
| Nonexceptional transfers | A truthy exit result left a return of 42 intact. Both continue and break invoked the exit hook, and all three transfers supplied three `None` arguments. PHS X1 and LF1 cover the corresponding explicit cleanup and transfer. |

[Python with statement](https://docs.python.org/3.14/reference/compound_stmts.html#the-with-statement), [Executed observations](cases.md#context-manager-suppression-and-outer-observation), [PHS exception contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02), [PHS loop transfers](report.md#loop-transfer-cleanup).

## Python asynchronous iteration and context boundaries

CPython 3.14.11 ran these controls using a local event loop. The branch-local PHS runner accepted explicit await in finally and rejected the attempted `async with` and `async foreach` statements.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Suspended cleanup on return | An async context's exit hook received no exception, suspended, resumed and then allowed the pending integer return to reach its caller. The PHS `finally` control likewise printed its exit and resume markers before returning 42. |
| Selective suppression after cleanup resumes | The async exit hook received `ValueError` and returned true after suspension. Code after the context ran. In PHS the author can place a typed catch inside an explicit async cleanup region. |
| Breaking and closing an async cursor | A loop broke after its first item while retaining the generator. No second request or cleanup occurred at break. Explicitly awaiting `aclose()` ran the generator's suspended finally. On normal exhaustion the generator cleaned up before the loop's else suite. PHS SG5 checks explicit awaited pulls and stopping without requesting another item. |
| Iterator acquisition and stepping | A normal `__aiter__` returned the iterator. Making that method async returned a coroutine that the loop rejected with TypeError. The probe also observed the unawaited-coroutine warning. Suspension is supported in the step operation. |
| Termination raised in the body | An authored `StopAsyncIteration` in the loop body escaped to the surrounding catch and skipped the else suite. The iteration protocol interprets a termination from the step as exhaustion. |

[Python async iteration](https://docs.python.org/3.14/reference/compound_stmts.html#the-async-for-statement), [Python async context managers](https://docs.python.org/3.14/reference/compound_stmts.html#the-async-with-statement), [PHS await contract](../../async_await.md), [PHS asynchronous producer comparisons](report.md#keyed-producers-and-delegation).

## Python numeric literal spelling and limits

The lexical controls used CPython 3.14.11 and the branch-local PHS runner.

| Literal boundary | Executed disposition and PHS comparison |
|---|---|
| Leading zeroes in decimal integers | Python accepted `000` and `0_0` as zero while rejecting `0123`. PHS accepted `000` and interpreted `0123` as decimal 123. It rejected the separator form. |
| Separators and radix prefixes | Python accepted `1_000` and `0x_2a`, and rejected the double-underscore variants. PHS rejected both tested separator positions. |
| Fraction and exponent spellings | Both accepted `077.010`, `.42`, `42.` and `1e+2`. PHS passed the latter two into a typed floating parameter. Both rejected `1e_2`. |
| Imaginary suffix | Python accepted `3+4.2J` and `1_0j`, and rejected `0x2aj`. PHS rejected the tested imaginary literal forms. |
| Large integers and the spelling of the signed minimum | CPython accepted a decimal of 4,300 digits and rejected 4,301 digits at its default limit. Hexadecimal with 4,301 digits compiled. In execution expressions PHS rejected the out-of-range magnitude in both `9223372036854775808` and `-9223372036854775808`. The PHS expression `-9223372036854775807 - 1` computed the signed minimum. The direct signed hexadecimal form also works. [Signed minimum evidence](cases.md#signed-64-bit-minimum-spellings). |
| Floating literal beyond finite range | CPython evaluated `1e9999` to positive infinity. Branch-local PHS rejected that literal before execution. |

[Python numeric literals](https://docs.python.org/3.14/reference/lexical_analysis.html#numeric-literals), [PHS lexical comparisons](report.md#literal-bases-and-dense-index-boundaries).

## Python enum aliases and scalar lookup

CPython 3.14.11 ran these controls against the standard-library Enum protocol. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Duplicate backing values and ordered listing | Python made the declaration with `0x2a` an alias of the earlier member backed by 42. The members mapping listed both spellings, and ordinary iteration listed only the canonical member. Applying `unique` raised ValueError. PHS reports the duplicate during preparation. |
| Authored progression and backing model | After the 42-valued declaration and its alias, an `auto()` member got 43. A string enum's automatic member had the lowercased name as its value. PHS backed cases require explicit literal values. |
| Lookup uses runtime value equality | Python recovered the integer-backed case for `42.0` and raised ValueError for the text `"42"`. PHS rejected both the float and text inputs at the integer helper boundary. |
| Adding compatibility aliases after declaration | CPython accepted a new case name and a new lookup value for an existing member. Trying to assign the new value to a different member raised ValueError. PHS enums publish cases at preparation. The attempted enum-typed constant initialized from an existing case also failed its initializer check. |
| Enum identity and scalar mixins | Two ordinary Python enum cases from distinct declarations compared false. Two integer-mixin cases of value 42 compared true. Adding 1 to an integer-mixin case returned an ordinary integer, and uppercasing a string-mixin case returned an ordinary string. PHS EB2 diagnoses comparison across nominal enum types. |

[Python enum behavior](https://docs.python.org/3.14/howto/enum.html), [Python enum alias methods](https://docs.python.org/3.14/library/enum.html), [PHS enum backing checks](phs-reference-index.md#enum-literal-backing-and-membership-boundaries).


## Python escape diagnostics and bytes source

CPython 3.14.11 ran these controls with warnings enabled. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Unrecognized escape in quoted text | CPython preserved the backslash in `'\q'` and emitted SyntaxWarning. PHS double quotes diagnosed the unsupported escape. LX4 demonstrates preservation in PHS single quotes. |
| Unicode escape in a bytes literal | CPython preserved the six source bytes of `\u0041` in `b'\u0041'` and emitted SyntaxWarning. The PHS probe diagnosed the attempted double-quoted `\u{0100}` escape. |
| Octal escape above the byte range | CPython emitted SyntaxWarning for each occurrence of `\400`. Text evaluation produced U+0100 and bytes evaluation produced a zero byte. PHS rejected the tested double-quoted escape. |
| Literal encoding and bytes syntax | CPython rejected authored non-ASCII text inside a bytes literal. PHS accepted the single-quoted UTF-8 character `é` and emitted bytes C3 A9. L2 records the PHS representation boundary. |
| Raw literal with a trailing backslash | CPython rejected a raw string that ended with one backslash before the closing quote. LX4 records the delimiter and backslash tradeoffs for PHS single quotes. |

[Python string and bytes literals](https://docs.python.org/3.14/reference/lexical_analysis.html#string-and-bytes-literals), [PHS pattern literal comparison](report.md#backslash-heavy-text).

## Python partial target writes and slice replacement

CPython 3.14.11 ran these controls. The direct PHS slice write used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| A later assignment target rejects its write | Python called the first subscription setter with 0 and the second setter with 42. The second raised ValueError, and the final target retained 9. PHS flat destructuring separately demonstrates partial publication when a later extraction fails. |
| Starred target with required suffix | Python exhausted a four-value generator and bound the first value, middle list and last value. When a generator supplied only one item, all three previously bound targets retained their values. PHS B7 verifies explicit length checking before reading endpoints. |
| Extended slice replacement length | A built-in list rejected a one-item replacement for a two-position stride and retained its original contents. A generator supplying exactly two values updated only the two selected positions. |
| Contiguous slice resizing | Assigning three values to a two-position contiguous slice grew the list by one and preserved the suffix. PHS rejected the tested colon syntax in an indexed write. |
| Custom subscription receives a slice object | Python gave a custom setter the slice object with start None, stop 4 and step 2, along with the assigned list. The built-in list's length rule belongs to its implementation. |

[Python assignment targets and slicing](https://docs.python.org/3.14/reference/simple_stmts.html#assignment-statements), [PHS flat destructuring](../../array_semantics.md#php-flat-destructuring-assignment), [PHS endpoint case](report.md#defaults-and-binding-patterns).

## Python buffer protocol and binary view lifetime

CPython 3.14.11 ran these controls against a Python-authored exporter backed by a bytearray. These entries cover protocol dispatch and ownership behavior.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Authored exporter and required return kind | Creating a memoryview invoked the exporter's `__buffer__` method with request flags. Returning bytes directly instead of a memoryview caused TypeError. |
| Read-only view and detached snapshot | A write through a mutable slice changed the value seen by its read-only view. A bytes snapshot kept the original value. The read-only view itself rejected assignment. PHS CV2 verifies independent editing after copying a window. |
| Fixed-size view assignment and exporter resize | Assigning one byte to a two-byte view caused ValueError. Appending to the underlying bytearray while the view was exported caused BufferError. It succeeded after the last dependent view released. PHS writable traversal has a separate resize guard tied to the selected element. |
| Parent release and surviving dependent views | Context exit released the parent view, while the surviving child still read the buffer. Releasing the last dependent view invoked the exporter's `__release_buffer__` hook once. Access through a released view raised ValueError. |
| Strided view and cast admission | A reverse step of two created a view with stride −2 and the expected reordered bytes. Casting that noncontiguous view to a character format failed with TypeError. |

[Python buffer protocol](https://docs.python.org/3.14/reference/datamodel.html#emulating-buffer-types), [Python memory views](https://docs.python.org/3.14/library/stdtypes.html#memory-views), [PHS collection comparisons](report.md#literal-bases-and-dense-index-boundaries), [PHS writable traversal](report.md#writable-traversal-and-alias-lifetime).

## Python list and dictionary iteration under mutation

CPython 3.14.11 ran these controls. The dictionary same-size observations describe this runtime, while the reference allows failure or skipped entries during structural edits.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Forward list growth and shrink | Appending after the first visit made Python visit the new tail. Clearing stopped the next advance. PHS vector traversal also stopped after shrink but capped growth at the original extent. |
| Moving positional cursor and rebinding the source name | Deleting the visited first slot shifted the next value behind the cursor and skipped it. Overwriting the next slot was visible. Rebinding the local to a replacement left the Python iterator on the original list. The PHS direct traversal in CV8 instead continued at the current position in the replacement. |
| Reverse cursor and completed iteration | Appending after the first reverse visit did not add a visit at the new tail. Appending after a forward iterator had already exhausted left it exhausted. |
| Live dictionary view and replacement values | An existing items view reflected a value replacement, and an active iterator returned the replacement at the next key. The PHS keyed hash control likewise saw the replacement value. |
| Dictionary size change | Adding a key caused RuntimeError at the next Python advance. The PHS keyed control appended a new key and kept its initial traversal limit, so only the original positions were visited. |
| Dictionary delete and append with the original size restored | Replacing an unvisited key made CPython visit the new key in the tested ordering. Replacing the already visited key caused a keys-changed RuntimeError after the surviving original key. PHS removed the unvisited key, skipped its hole and did not visit the newly appended key beyond the initial limit. |

[Python mutable sequence iteration](https://docs.python.org/3.14/library/stdtypes.html#common-sequence-operations), [Python dictionary views](https://docs.python.org/3.14/library/stdtypes.html#dictionary-view-objects), [PHS bounded native traversal](../../collection_traversal.md#protocol), [PHS stable scan comparison](cases.md#finish-the-original-token-scan-after-replacement).
