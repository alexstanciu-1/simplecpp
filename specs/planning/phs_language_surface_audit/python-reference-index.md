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
| 4.4 | Runtime components. The execution model distinguishes host, process and thread resources from Python runtime, interpreter and thread state. See the [PY01 chapter map](#py01--python-lexical-rules-scope-and-imports). |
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

## Python simple statement reconciliation

This map covers the simple statement families in Python 3.14 chapter 7. The added deletion controls ran on CPython 3.12.3 and the branch-local PHS launcher.

| Grammar family | Evidence and PHS disposition |
|---|---|
| Expression statements | The grammar distinguishes expression evaluation and interactive display of non-None results. PHS source entry probes record explicit output and exit behavior. [Entry and output](coverage.md#completion-evidence-by-backlog-gate). |
| Ordinary, augmented and annotated assignment | Flat and nested target order, writeback and annotation timing have separate dispositions. PHS compares prepared targets, checked conversions and explicit staging. [Ordinary assignments](#python-ordinary-assignment-and-destructuring), [Augmented writeback](#python-augmented-assignment-and-writeback), [Annotated initialization](#python-annotated-assignment-and-initialization). |
| Assert and pass | Python's optimized mode removes assertion effects, and pass provides an empty suite statement. PHS executed an authored guard and an empty void body. [Assertion and pass checks](#python-assertion-pass-and-deletion). |
| Deletion | Deleting indices zero and one from `[7, 8, 42]` in one Python statement left `[8]` because the second deletion saw the shortened list. If the second index was out of bounds, the first removal still persisted. Two explicit PHS vector removals produced the same successful retained value and length. [Delegated deletion and name lifetime](#python-assertion-pass-and-deletion). |
| Return, yield and raise | Return values, yielded values and propagated failures have distinct control and cleanup rules. [Return and raise controls](#python-return-yield-and-raise), [Generator delegation](#python-generator-delegation-and-explicit-closing). |
| Break and continue | Exit and continuation follow the enclosing loop's cleanup and completion rules. PHS also compares numeric targets where supported. [Loop completion](#python-loop-completion-and-cleanup), [Loop exit comparisons](report.md#selection-and-loop-exits). |
| Import and future statements | Import binds and may execute a module. Future statements change interpretation of a source unit, including the tested annotation mode. PHS lexical imports bind prepared symbols. [Import features](#python-import-feature-ledger), [Annotation evaluation](#python-annotation-evaluation-modes). |
| Global and nonlocal | Python declarations redirect name binding in a function body. PHS separates explicit published global storage from local bindings and controls references through typed storage rules. [Global and nonlocal controls](#python-global-and-nonlocal-declarations). |
| Type alias statement | A Python type statement creates a runtime alias object and its value is evaluated lazily. PHS's authored type alias boundary is covered by T4. [Deferred aliases and bounds](#python-deferred-aliases-and-bounds), [Type reuse comparisons](report.md#reusing-type-information). |

[Python simple statement grammar](https://docs.python.org/3.14/reference/simple_stmts.html), [PHS checked collection access](../../index_operator.md).

## Python compound statement reconciliation

This map covers the compound statement families and suite rules of Python 3.14 chapter 8. New suite and conditional controls ran on CPython 3.12.3 and the branch-local PHS launcher. The linked ledgers describe the scope of other executions.

| Grammar family | Evidence and PHS disposition |
|---|---|
| Suites and `if` | Python treated both simple statements on a one-line suite as conditional, rejected a nested compound statement written on that line, and chose the inner else in an indented nested control. PHS with braced bodies skipped both statements on false and chose the inner else in the equivalent nested control. |
| `while` and `for` | Loop completion, break and continue determine when Python executes a loop else clause and when cleanup runs. PHS uses explicit completion state where needed. [Loop completion controls](#python-loop-completion-and-cleanup). |
| `try` | Ordinary handlers, exception groups and finalization have distinct propagation rules. PHS supported source catches, rethrows and finally, with separate runtime-failure boundaries. [Exception table](report.md#rethrow-and-replacement), [Cleanup comparison](report.md#cleanup-across-exits). |
| `with` | Multiple acquisitions, failures before binding, reverse unwinding and suppression are observed protocol behavior. PHS uses explicit cleanup or declared owner lifetimes. [Context-manager clause evidence](#python-context-manager-clause-boundaries). |
| `match` | Subject evaluation, guard timing and each pattern family have a section in the Python ledger. PHS bounded match and explicit guards have separate dispositions. [Pattern ledger](#python-pattern-matching-ledger), [Match diagnostics](#python-match-evaluation-and-pattern-diagnostics). |
| Function definitions | Signature binding, annotation timing, default evaluation, decorator order and callable lifetime are separate from calling the function body. [Definition and decorator controls](#python-function-definition-and-decorator-effects), [Annotation evaluation](#python-annotation-evaluation-modes). |
| Class definitions | Base rewriting, namespace preparation, descriptor setup and subclass hooks affect what the statement publishes. PHS compares explicit class declarations and prepared nominal relationships. [Class creation](#python-class-creation-hooks), [Base rewriting](#python-base-rewriting-and-metaclass-admission), [Cooperative subclass hooks](#python-cooperative-subclass-hooks). |
| `async with` | Async context acquisition and exit can suspend. PHS S4–S5 exercise pending return or error through await in cleanup, with explicit delivery. [Async context evidence](#python-asynchronous-iteration-and-context-boundaries). |
| `async for` | Python awaits iterator advances and uses a separate completion exception in its protocol. PHS direct awaits and typed synchronous cursors are tested independently. [Async iteration evidence](#python-asynchronous-iteration-and-context-boundaries). |
| Async function definitions | Python distinguishes coroutine and generator production, demand, cancellation and ownership of pending work. [Async comparison tables](report.md#awaiting-work), [Generator delegation and close](#python-generator-delegation-and-explicit-closing). |

[Python compound statement grammar](https://docs.python.org/3.14/reference/compound_stmts.html), [PHS statements](report.md#selection-and-loop-exits).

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
| Generic declarations and type parameter scope | T2 checks the PHS authored generic boundary. Mypy exercised selected inferred and explicit variance rules. CPython separately exercised deferred alias and bound evaluation. Declaration scopes, defaults and erasure retain reference evidence where no focused check is linked. [Variance checks](#python-variance-inference-and-generic-substitutability), [Deferred aliases and bounds](#python-deferred-aliases-and-bounds). |
| ParamSpec and forwarding a callable signature | Mypy 1.19.1 verified preservation of positional-only and keyword-only arguments through a forwarding wrapper and a positional-prefix wrapper. T6 separately records the runtime call and concrete PHS callable boundary. [Callable checks](#python-callable-and-narrowing-checker-rules). |
| Variadic type variables and Self | The pack ledger below covers TypeVarTuple declarations, substitution shapes and callable forwarding. Self in concrete descendants remains separate. |
| Qualifiers and class assignment | A06/A07/A08/A18. Final values, final classes/methods, ClassVar, override intent, Annotated metadata and who enforces each rule. |
| Aliases and nominal distinctions | A08. Type aliases, generic aliases, and NewType. Check whether a scalar domain identity survives checking and runtime representation. |
| Literal typing | A04/A08. Finite literal-value types and LiteralString. Keep exact-value constraints distinct from a string representation guarantee. |
| Protocols | A07/A08/A20. Structural conformance, mutable members, generic and recursive protocols, composition, self types, module implementations and runtime-checkable witnesses. |
| Callable parameter kinds and callback protocols | T6 compares a keyword-only input with the PHS positional erased-callable contract. Mypy accepted assigning a callable with an optional extra argument to a simpler callable type. Broader callback protocol rules remain reference-based. [Callable checks](#python-callable-and-narrowing-checker-rules). |
| Overload declarations, selection and implementation compatibility | T5 records Python checker overload declarations and the PHS duplicate-name diagnostic. See the [overload evaluation ledger](#python-overload-evaluation) for reference-based selection and ambiguity rules. |
| Constructors | A06/A08/A12/A18. Metaclass call, allocation versus initialization, generic specialization and converting a constructor into a callable signature. |
| Exceptions and context managers | A14/A15/A20. Executed context suppression and propagation are recorded in the protocol ledger. The checker’s view of a possibly suppressed exit remains reference-based. |
| Dataclasses | A06/A18. Generated initialization, frozen behavior and third-party decorator declarations through dataclass_transform. |
| TypedDict presence and null values | A08/A09/A11. Python 3.12.3 verified omitted, null and empty-string patch values. PA1 and HK2 cover PHS producer intent and boxed membership. The annotation does not validate the dictionary at runtime. |
| Totality, Required and NotRequired | CPython 3.12.3 runtime metadata distinguished required and optional keys across a base and subclass. Pyright controls separately exercised structural assignment across required and non-required views. [Structural assignment](#python-typeddict-structural-assignment-and-mutation). |
| ReadOnly items | Mypy 1.19.1 accepted mutating an existing list under a read-only key and rejected replacing the list through that key. PHS IC4 tests a readonly reference with a mutable child. [Checker controls](cases.md#python-typing-checker-controls). |
| Open and closed typed dictionaries | PEP 728 specifies the 3.15 runtime baseline for the options. Pyright 1.1.407 targeting 3.14 already checked selected closed and open structural assignments. Mypy 1.19.1 rejected the declaration option and 2.4.1 accepted the tested closed form. [Structural assignment](#python-typeddict-structural-assignment-and-mutation). |
| Typed extra keys and assignability | Pyright 1.1.407 checked selected read-only extra-item views and dict conversions. The tested mypy versions rejected the declaration option, and CPython 3.12.3 with typing_extensions 4.10.0 did not accept it. Remaining mutable extra-item subtyping rules are reference-based. [Structural assignment](#python-typeddict-structural-assignment-and-mutation). |
| Unpack into named keyword arguments | Python 3.12.3 ran a kwargs annotation using `Unpack[Inputs]` and still accepted an unexpected runtime key. B6 separately verifies the omitted, null and zero keyword calls and contrasts them with a PHS wrapper. The checker rule comes from PEP 692. PHS A22c binds declared fixed names and spreads a typed positional tail. [PEP 692](https://peps.python.org/pep-0692/). |
| Tuple and named tuple | A04/A06/A08/A10. Fixed and variadic shapes, heterogeneous elements, unpacking, generated accessors and nominal declarations with structural uses. |
| Enumerations | A04/A08/A09/A10. Membership, name and value typing, finite literal expansion and exhaustiveness checking. |
| Direct nominal refinement | K2 and K4 verify subtype-only member access and the compound-condition boundary. |
| TypeGuard predicate | Mypy 1.19.1 verified positive-only narrowing of an invariant list through TypeGuard. K5 separately runs the Python predicate and compares a PHS helper returning the refined value. [Checker controls](cases.md#python-typing-checker-controls). |
| TypeIs predicate and invalidation | Mypy 1.19.1 verified two-branch narrowing, rejected a narrowing output that was not a subtype of its input, and rejected the tested invariant predicate substitution. Invalidation after mutation remains a separate check. [Checker controls](cases.md#python-typing-checker-controls). |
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
| Reload · Kept namespace and deleted source names | CPython 3.12.3 re-executed an edited module in the same object and dictionary. The new value rebinding took effect, and a name removed from the source remained in the retained dictionary. [Python reload contract](https://docs.python.org/3.14/library/importlib.html#importlib.reload). |
| Reload · Old bindings, functions and instances | An earlier from-import kept integer 7 while a qualified read returned 42. A held function kept its old code and read the updated global from the retained dictionary. An old instance still used its original class and returned 7, while an instance of the newly published class returned 42. [Python reload contract](https://docs.python.org/3.14/library/importlib.html#importlib.reload). |
| Reload · Failing edit and partial effects | An edited module stored 99 and introduced another binding before throwing. The existing module remained cached, retaining those two writes and an earlier class definition. This execution concerns reload of an existing module. PHS compiler recovery preserves the previous generated bundle after failed preparation in the [publication edit](workflows.md#compiler-symbol-publication). |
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
| Syntax and control restrictions | CPython 3.12.3 rejected ordinary and starred clauses on the same try. It also rejected return and jumps from a starred handler to an enclosing loop. |
| Handler condition | Matching leaf types works recursively. Using `ExceptionGroup` itself as an `except*` condition raised `TypeError` on dispatch. |
| Custom group derivation | A `derive` override preserved the subclass and a batch tag in both results of `split`. CPython carried the original traceback, cause, context and note contents into both results. |
| Merging handler failures | A newly raised replacement propagated alongside a residual group containing both the reraised and unmatched leaves. The replacement's explicit cause was the matched subgroup. |
| Multiple handler types without parentheses | CPython 3.12.3 rejected the unparenthesized list in ordinary and starred handlers, with or without an exception binding. It admitted the parenthesized controls. Python 3.14 permits the unparenthesized list for both handler forms when there is no `as` binding. The 3.14 rule is reference-based here. [PEP 758](https://peps.python.org/pep-0758/). |

[PEP 654](https://peps.python.org/pep-0654/), [Executed group checks](cases.md#grouped-failures-and-selective-handling).

## Python pattern-matching ledger

| Feature | Evidence and PHS comparison |
|---|---|
| Literal, value, capture and wildcard patterns | K1 and C6 cover PHS expression dispatch. Python matched a literal alternative and bound the whole successful subject with `as`. CPython 3.12.3 used subject equality against a dotted name that could change between executions. Parentheses retained the enclosed pattern. A guarded bare capture could precede later cases, while an unguarded bare capture or wildcard made subsequent cases unreachable. Repeated capture of the same name within one sequence pattern was rejected. See the [value lookup and capture probes](cases.md#value-lookup-and-capture-placement). |
| Alternatives and binding sets | CPython 3.12.3 rejected an OR pattern whose alternatives bound different names. A same-name binding survived the match and was available afterward. The observed OR comparisons ran from left to right and stopped at the first successful alternative. Numeric literals used equality and the singleton `True` used identity. [Literal and OR probes](cases.md#literal-comparisons-and-or-bindings). |
| Guard evaluation | A class pattern captured the field first, then checked the guard. Zero and a subclass matched the nonnegative guard. A negative value and an unrelated subject reached the fallback. PHS K4 expresses the type test, binding and guard separately. |
| Sequence and rest patterns | B7 verifies endpoint binding in Python and records PHS's checked-index alternative. CPython 3.12.3 distinguished registered sequences from unregistered indexable objects and iterators. A starred middle captured a list, possibly empty, and a second star failed compilation. [Sequence admission probes](cases.md#sequence-pattern-admission-and-rest-capture). |
| Mapping and rest patterns | Python preserved a present zero and captured the unmatched keys. A missing key failed the match without invoking the tested dictionary's `__missing__`. PHS HK2 verifies explicit boxed membership. CPython 3.12.3 used two-argument `get`, rejected duplicate literal keys during compilation, and raised `ValueError` on equal dotted keys when key matching ran. [Mapping probes](cases.md#mapping-pattern-lookup-and-duplicate-keys). |
| Class attributes and positional metadata | Keyword patterns read the named attribute, and dataclass `__match_args__` enabled the positional form. A property getter ran before its guard in the observed CPython example. An absent matching attribute caused fallback. PHS rejected the tested record subject in a pattern-style match. CPython 3.12.3 validated positional metadata after checking the subject type, propagated getter exceptions other than `AttributeError`, and bound the whole integer in `int(value)`. [Class pattern probes](cases.md#class-pattern-metadata-and-attribute-failures). |

[PEP 634](https://peps.python.org/pep-0634/), [Execution notes](cases.md#class-and-mapping-patterns).

## Python descriptor and attribute lookup ledger

| Feature | Evidence and PHS comparison |
|---|---|
| Data descriptor precedence | A getter with a rejecting setter kept precedence over a same-name entry injected into an instance dictionary. Analogous PHS shielding comes from the declared field and write access rules. |
| Non-data descriptor shadowing | A getter-only descriptor could be shadowed by a normal instance assignment. Deleting that instance entry exposed the class descriptor again. |
| Distinct class and instance access | The tested descriptor returned its own object when accessed through the class and dispatched to the computation when accessed through an instance. PHS distinguishes class members and instance methods in declarations. |
| Named descriptor setup | Class creation called `__set_name__` and supplied the member name. A descriptor assigned after class creation did not receive automatic setup in the probe. |
| Missing-attribute fallback | A missing instance attribute invoked `__getattr__`. Assigning a real instance attribute of that name then bypassed the fallback. PHS rejected an undeclared field even in the presence of an authored method named `__get`. |
| Explicit access override and special method lookup | The data model distinguishes `__getattribute__` from fallback and documents implicit special-method lookup. The [implicit lookup ledger](#python-implicit-special-method-lookup) verifies the distinction with executed controls. |
| Class access and metaclass precedence | CPython 3.12.3 invoked a metaclass data descriptor ahead of the same name in the class dictionary. The getter received the class as the object and the metaclass as the owner. A metaclass getter-only descriptor lost to the class dictionary in the same control. |
| Lookup through super | In a three-level hierarchy, an instance entry shadowed an inherited getter-only descriptor. Both instance-bound and class-bound `super` started after the supplied middle class and reached the base descriptor. The getter received the instance in the first case and `None` in the second, with the most-derived class as owner in both. See the [PHS ancestor dispatch comparison](cases.md#ancestor-dispatch) for explicit parent calls. |
| Subclass entry shadows a data descriptor in a base | A plain subclass entry won the class-hierarchy search before the base descriptor could participate. Assigning the name on the instance then stored and read 42. Data-descriptor precedence applies to the member selected by the class-hierarchy lookup. |
| Descriptor hooks looked up on the descriptor type | Assigning a replacement `__get__` to the descriptor instance itself did not change dotted lookup. CPython 3.12.3 still invoked the getter defined by its type. |

[Python data model](https://docs.python.org/3.12/reference/datamodel.html#customizing-attribute-access), [Python descriptor guide](https://docs.python.org/3.12/howto/descriptor.html), [CPython 3.12.3 type lookup](https://github.com/python/cpython/blob/v3.12.3/Objects/typeobject.c), [Execution notes](cases.md#descriptor-precedence-and-declared-fields).

## Python descriptor deletion and attribute fallback

The descriptor controls ran on CPython 3.12.3. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition |
|---|---|
| Delete-capable descriptor with a getter | A descriptor with `__get__` and `__delete__` routed deletion through the descriptor and exposed its fallback value on the next read. Ordinary assignment raised `AttributeError` without a setter. Class access returned the descriptor object. |
| Delete-only descriptor | With no getter, a same-named entry in the instance dictionary supplied the ordinary read. Deleting the attribute called `__delete__`, which removed the instance entry, and the next read returned the descriptor itself. |
| Descriptor failure and fallback | A getter raising `AttributeError` reached the instance's `__getattr__` and returned 42. A direct call to `object.__getattribute__` propagated that error. A getter raising `ValueError` propagated it through ordinary access without running the fallback. |
| Declared PHS field and explicit clear | The tested PHS typed nullable field rejected `unset` with “Field unset requires a weak instance field”. An owner method assigning null kept its declared field and made the read return the explicit fallback 42. The typed before-and-after values were 7 and 42. |

[Python descriptor invocation](https://docs.python.org/3.14/reference/datamodel.html#invoking-descriptors), [PHS instance declaration rules](../../instance_methods_v0_2.md), [PHS computed reads](report.md#state-owned-by-a-record).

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
| Argument selected for user-defined narrowing | The typing specification applies a `TypeGuard` or `TypeIs` to the first positional argument, after the implicit receiver for instance or class methods. Other operands do not receive that guard's refinement. This rule is reference-based. |
| Mutable value changes after a guard | CPython 3.12.3 ran a `TypeGuard` over a one-element list. An alias then appended null. Summing the original failed at runtime, while an earlier tuple snapshot still summed to 41. This demonstrates mutation after the guard. No new checker result is asserted. |
| Local null check across a mutating call | CPython 3.12.3 raised `TypeError` when a nested function reset a previously checked local through `nonlocal`. PHS also admitted the analogous nullable integer check and a synchronous call resetting the slot through a writable reference. A later payload read failed with `carrier_no_value`. Copying to an explicit integer before the call printed 42 in PHS, and reading the changed slot with a fresh fallback printed −1. [Two-file PHS control](cases.md#missing-exit-before-nullable-extraction). |
| Read-only TypedDict views | A read-only typed key restricts mutation through the view without making its value deeply immutable. Compare IC4 for PHS field assignment versus mutation of the child. HK3 covers typed extra data through an explicit hash field. |

[Python generics specification](https://typing.python.org/en/latest/spec/generics.html#paramspec), [Python callable assignability](https://typing.python.org/en/latest/spec/callables.html), [Python narrowing specification](https://typing.python.org/en/latest/spec/narrowing.html), [Python typing guide on invalidated narrowing](https://typing.python.org/en/latest/guides/type_narrowing.html#invalidated-assumptions), [Python TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html), [PHS comparison report](report.md).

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

## Python assignment expressions inside comprehensions

The Python controls ran on CPython 3.12.3. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition |
|---|---|
| Binding outside nested comprehensions | Two nested list comprehensions assigned an enclosing function's `last` binding. The produced rows were `[[1, 2], [11, 12]]` and the enclosing binding ended as 12. The comprehension's iteration names remained separate from that binding. |
| Assignment on generator advance | Constructing a generator expression with an assignment left its enclosing local at −1. The next two advances updated it to zero and seven. PHS verified the same observed values by updating an explicitly declared local in the consumer's loop. The tested PHS `:=` expression failed parsing. |
| Explicit global and nonlocal targets | A comprehension in a function declaring `global last` changed the module slot to 42. A nested function declaring `nonlocal last` assigned in a dictionary key, and the paired value immediately read the new binding. It produced `{0: 1, 42: 43}` and left the outer function slot at 42. PHS requires explicitly staging the key and corresponding state write in the authored loop. [Dictionary evaluation order](#python-comprehension-and-generator-expression-evaluation). |
| Writes on filtered-out iterations | A list comprehension filtering `(0, 42, 0)` with `if (last := x)` produced `[42]` and left `last` at zero. The assignment runs before the filter decides whether to evaluate the output expression. In the PHS explicit-loop equivalent, the write must precede the filtering branch. |
| Iteration-name and iterable restrictions | Python rejected assignment to an enclosing comprehension's iteration variable and rejected a conflicting target even in a short-circuited branch. It also rejected an assignment expression in the iterable clause. |
| Class body and lambda boundary | A Python class body rejected a comprehension assignment that would target the class namespace. Moving the comprehension into an immediately called lambda was admitted because the lambda supplies a function scope. PHS explicit loop and local assignments model the state update without this comprehension-specific scope rule. |

[PEP 572 target scope](https://peps.python.org/pep-0572/#scope-of-the-target), [PHS explicit loop and selection comparisons](report.md#selection-and-loop-exits).

## Python augmented assignment and writeback

Python 3.12.3 ran the object and subscription controls. PHS ran the indexed integer control through the branch-local launcher.

| Python feature | PHS disposition |
|---|---|
| Target evaluation and read | A marked Python subscription evaluated its key and read the selected value before the right operand ran. PHS EV4 and CW1 verify the corresponding destination check and ordered effects for a vector slot. |
| In-place operation | Python list `+=` changed the original object, so an alias observed the append. PHS R1 and E3 cover concrete value copies. NB2 separately covers nested shared boxed storage. |
| In-place dispatch, fallback and rebinding | In Python 3.12.3, a subscription read once before dispatch. Returning 7 from `__iadd__` wrote 7 without invoking either binary method. Returning `NotImplemented` invoked `__add__`, then `__radd__`, and wrote 42. Omitting `__iadd__` took the same binary path. Raising from `__iadd__` skipped both the fallback and the setter. PHS EV4 and CW1 cover concrete typed updates. DA1 shows explicit named domain operations in place of authored arithmetic dispatch. [Python in-place arithmetic protocol](https://docs.python.org/3.14/reference/datamodel.html#object.__iadd__). |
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
| Capture lifetime | A capture from the selected Python case remained available as a local after the match and held 42. CPython 3.12.3 kept the previous local when the last subpattern failed in the tested tuple. Partial binding after a failed pattern is unspecified. A complete capture survived a false guard, and a raising guard stopped the match. [Binding and guard probes](cases.md#partial-bindings-and-guard-completion). The PHS constant-label expression returns a selected value and introduces no pattern-bound local. |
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
| Transfer authored inside finally | On CPython 3.12.3, `continue` in finally suppressed a pending exception. The loop then exhausted and its else returned 42. Python 3.14 documents a compiler warning for transfers out of finally. PHS rejected the corresponding continue with `Break/continue cannot leave a finally block`. The X5 comparator verifies an explicit nullable saved error, cleanup and delayed rethrow with identity. [X5 completion queue](workflows.md#edit-to-clear-completion-actions-when-an-observer-throws). |
| Transfer confined to a finally suite | A loop wholly inside the finally suite can break or continue inside that suite. On CPython 3.12.3, the enclosing exception still reached the caller. The PHS loop ran its confined transfers and printed `T2FD`. A separate PHS return from finally was rejected. PEP 765 permits a compiler warning or error only for a transfer out of the suite. CPython 3.14 emits a compile-time `SyntaxWarning` for that outward transfer. |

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
| 7.5 and 4.2 · Deletion participates in scope resolution | CPython 3.12.3 treated a name targeted only by `del` in a function as local throughout that function. Reading it before deletion raised `UnboundLocalError` even though a module name existed and retained its value. A `global` declaration instead selected the module binding, which was absent after the call. PHS NR1 retains declared storage when clearing its payload. [Python name binding rules](https://docs.python.org/3.14/reference/executionmodel.html#binding-of-names). |
| 7.5 and 4.2 · Deletion through a nonlocal binding | One CPython 3.12.3 closure deleted an enclosing local with `nonlocal`. An independent reader of the shared cell returned 42 before deletion, raised `NameError` after deletion, and returned 43 after another closure rebound it. The PHS closure and nullable-reset cases cover explicit storage and presence changes without Python's binding deletion rule. |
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


## Python starred assignment targets and iterator completion

The Python controls ran on CPython 3.12.3. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition |
|---|---|
| Starred target placement | Python rejected a bare starred target and two starred targets in the same list. It accepted one star in an outer list and one in a nested list. PHS rejected the tested starred middle target in a flat vector binding with “Expected variable name”. |
| Iterator completion before publishing flat destinations | Python consumed the iterator to split first, middle and last. Two items produced an empty middle list, and four produced the two middle entries in order. A singleton and a generator that raised after yielding two values both left all three prior destinations unchanged. For a PHS typed vector, a size guard followed by checked endpoints and an explicit typed middle copy produced the two successful shapes and rejected a singleton before binding. |
| Remainder container and element identity | In Python the captured middle was a separate mutable list. Appending to it left the original sequence length unchanged. Mutating a dictionary in the middle was visible through the original sequence because both held the same element. The PHS control copied integer elements and establishes no object-copy guarantee. |

[Python assignment reference](https://docs.python.org/3.14/reference/simple_stmts.html#assignment-statements), [PHS flat destructuring](../../array_semantics.md#php-flat-destructuring-assignment), [PHS endpoint case](cases.md#refutable-sequence-binding).

## Python annotated assignment and initialization

The Python executions used CPython 3.14.11 unless a row identifies an earlier version. The PHS controls used the branch-local launcher.

| Python boundary | Evidence and PHS disposition |
|---|---|
| Simple class target versus parenthesized name | A declaration-only plain name created deferred class annotation metadata without creating a class attribute. The parenthesized name did not appear in the annotation dictionary. The annotation function ran once on inspection. |
| Indexed annotated target | An annotation without an assigned value evaluated the receiver and index but skipped the setter. Adding an assigned value ran the receiver, index and setter. Neither form evaluated the annotation expression in the tested compound target. PHS typed indexed assignments enforce the declared collection element type. |
| Nested attribute target and final setter | On CPython 3.12.3, `receiver().leaf.value: annotation()` evaluated the receiver and intermediate property getter, then evaluated the annotation. It skipped the final setter. Adding an assigned value ran the RHS first, then the receiver, getter, setter and annotation. A throwing RHS skipped the whole target and annotation. Python 3.14 keeps the target evaluation and final-setter rules but specifies that a nonsimple target's annotation is never evaluated. That 3.14 disposition is reference-based for this attribute form. PHS compares explicit evaluation and field writes, without an annotation-time effect. |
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
| Condition before either value | A Python conditional tested the condition first even though its true expression appeared first in the source. It evaluated only the false value on the tested path. The equivalent PHS ternary produced the same condition and false-arm trace. SW5 separately checks lazy fallback and identity on a nullable reader. [SW5 workflow evidence](workflows.md#edit-change-the-payload-of-an-interface-slot). |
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

### Allocation result subtype and initialization failure

CPython 3.12.3 ran these follow-up controls.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Returning a subtype from allocation | Calling the base class with 42 invoked its allocator with the base type. The allocator returned a child instance, and the child initializer received the original argument and stored 42. The base initializer did not run. |
| Immutable payload and instance metadata | An integer subtype selected its immutable numeric value in the allocator. Its initializer separately recorded the original input. The constructed instance had integer value 2 and metadata 42. |
| Finalization after failed initialization | An allocated object set a field and then raised from its initializer. The observed finalizer later read that field as 42. A separate allocator threw before creating an object and produced no finalizer marker. In the PHS partial-construction probe, authored destruction of the incomplete object was skipped. |

[Python basic customization and finalization](https://docs.python.org/3.14/reference/datamodel.html#basic-customization), [PHS partial construction](cases.md#partial-construction-and-assignment).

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

### Task-group propagation through async context exit

| Boundary | Executed disposition |
|---|---|
| Child failure during an active body | In CPython 3.12.3, a failed child interrupted the waiting body and canceled the sibling. The sibling's finally ran before the caller's `except* ValueError` received the group. Events pinned the trace to `ready,fail,cleanup,catch`. |
| Child cancellation without group failure | A child that raised `CancelledError` remained canceled, while its sibling returned 42 and the context completed normally. |
| Body failure combined with cleanup failure | On CPython 3.12.3, the body raised `ValueError` after the child signaled readiness. Cancellation entered the child's finally, where a new `TypeError` escaped. After cleanup, separate starred handlers each received exactly one original failure. The trace was `ready,body,cleanup,caught-body,caught-cleanup`. |

The probe covers how the asynchronous context manager and grouped exception syntax expose child outcomes. The task-construction API catalog belongs to the helpers pass. PHS [post-admission worker failure](phs-reference-index.md#capped-worker-failure-after-admission) exhibited continued execution in its capped batch. [Python task groups](https://docs.python.org/3.14/library/asyncio-task.html#task-groups).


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
| Owned bytearray copy and resize | In [FX4](report.md#fixed-capacity-values), CPython 3.12.3 copied the selected row of a list of bytearrays. Editing and then growing the copy left the source row at two bytes, and source index two raised `IndexError`. The PHS row copy has a fixed extent. [Python mutable sequences](https://docs.python.org/3.14/library/stdtypes.html#mutable-sequence-types). |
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

## Python base rewriting and metaclass admission

CPython 3.12.3 ran these class construction controls. The branch-local PHS ancestor-dispatch probe passed with authored base declarations and explicit parent dispatch.

| Boundary | Executed disposition |
|---|---|
| Rewritten bases and original bases | A placeholder supplying a real base produced that type in `__bases__` while the original-bases query returned the placeholder. An empty replacement tuple omitted the placeholder and left `object` as the effective base. |
| Required substitution result | Returning a list of types from `__mro_entries__` raised TypeError. The substitution requires a tuple. |
| Conflicting metaclass candidates | Two bases with unrelated metaclasses caused TypeError. Explicitly choosing a metaclass derived from both admitted the class. |
| Callable metaclass and published binding | An explicit function received the class name, executed namespace and extra keyword. Its return value of 42 became the class statement's binding. |
| Lexical class cell propagation | A metaclass that discarded `__classcell__` before calling `type.__new__` caused RuntimeError when the body defined a method using zero-argument `super()`. |

[Python class creation](https://docs.python.org/3.14/reference/datamodel.html#customizing-class-creation), [PHS ancestor dispatch](probes/ancestor-dispatch.phs).

## Python cooperative subclass hooks

CPython 3.12.3 ran these class construction controls.

| Boundary | Executed disposition |
|---|---|
| Descriptor setup precedes cooperative dispatch | The descriptor received its owner and field name first. The first base hook read the initialized descriptor and received zero from the class header. Its call to super passed the remaining keyword to the second base, which received 42. |
| A base stops the hook chain | When the first base hook omitted the super call, the second base hook did not run. Python starts dispatch at the next class in the new class's method resolution order. |
| Unconsumed class-header keyword | Forwarding an unconsumed keyword all the way to the default hook caused TypeError. The failed class statement did not bind its name. |
| Metaclass spelling is consumed separately | A class that explicitly selected type as metaclass passed an empty keyword dictionary to the subclass hook. |
| Descriptor setup failure | A descriptor raising ValueError during naming prevented subclass-hook execution and class-name publication. CPython 3.12.3 propagated the ValueError with a note identifying the failing descriptor. |

[Python class creation and subclass hooks](https://docs.python.org/3.14/reference/datamodel.html#customizing-class-creation), [PHS inheritance](../../inheritance_v0_2.md), [Python metaclass controls](#python-base-rewriting-and-metaclass-admission).

## Python slots and inherited instance layout

CPython 3.12.3 ran these slot controls. The branch-local PHS probe diagnosed a write to an undeclared field during preparation.

| Boundary | Executed disposition |
|---|---|
| Inherited fixed fields and dynamic subclass fields | A slotted base and a subclass with empty slots rejected a new field. A subclass that omitted slots accepted it and exposed an instance dictionary. |
| Weak-reference support has its own slot | Adding `__weakref__` to a slotted subclass allowed weak references while the object still rejected undeclared fields. |
| Combining base layouts | Combining one field-bearing slotted base and one empty slotted base worked. Two independently field-bearing slotted bases failed with a layout conflict. |
| Defaults and variable-sized built-in bases | A same-name class attribute conflicted with the declared slot. A tuple subtype rejected nonempty slots. |
| Single slot spelling and deletion | A string declared one slot name. The slot was absent before the first assignment and absent again after deletion. |

[Python slots reference](https://docs.python.org/3.14/reference/datamodel.html#slots), [PHS inheritance](../../inheritance_v0_2.md).

## Python implicit special method lookup

CPython 3.12.3 ran these controls. The related PHS truth probe treats methods with Python hook spellings as ordinary methods.

| Boundary | Executed disposition |
|---|---|
| Instance override and explicit lookup | Explicitly calling the instance's `__len__` returned 42 and ran its attribute-access hook. Calling the class method with the instance explicitly ran the metaclass's attribute-access hook and returned 7. |
| Implicit lookup bypasses ordinary access hooks | `len(instance)` called the type's length method and returned 7 without running either attribute-access hook or the per-instance override. |
| Implicit lookup on a class object | `len(Class)` used the metaclass's length method and returned 3. |
| Late installation on the type | An instance-only length method did not satisfy `len`. Adding the method to its class made implicit length return 9 while explicit instance lookup still returned 42. |
| Suppressing an iteration fallback | The sequence protocol initially iterated through indexed reads and stopped on IndexError. Installing `__iter__ = None` on the class made iteration raise TypeError despite the surviving index method. |

[Python special method lookup](https://docs.python.org/3.14/reference/datamodel.html#special-method-lookup), [PHS truth comparison](#python-container-and-truth-protocol-fallbacks).

## Python finalization and rescued objects

CPython 3.12.3 ran these controls. Exact weak-reference and finalizer timing is attributed to the runtime and tested object graphs.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Rescue during last-reference release | Saving the receiver during finalization kept the existing weak reference usable. The object was marked finalized. Releasing the rescued reference cleared the weak reference without a second finalizer call. PHS rejected copying the receiver from its authored destructor. |
| Rescue during cyclic collection | The collector cleared the weak reference and called its callback before the finalizer rescued the self-cycle. The rescued object was reachable through the saved strong reference while the original weak reference remained cleared. A subsequent collection did not rerun the finalizer. |
| Exception inside a finalizer | A raising finalizer reached the unraisable-exception hook with ValueError. The caller releasing the object did not receive that error as a regular exception. PHS specifies a nonthrowing destructor boundary. |

[Python object finalization](https://docs.python.org/3.14/reference/datamodel.html#object.__del__), [CPython cyclic finalization](https://peps.python.org/pep-0442/), [PHS receiver escape comparison](script-reference-index.md#php-destructor-invocation-and-resurrection-after-failure).

## Python class subscription and generic alias behavior

CPython 3.12.3 ran these controls. The branch-local PHS launcher rejected type arguments on an ordinary authored class.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Inherited class hook and tuple argument | Subscription on a child invoked the inherited class hook with the child as receiver. Two comma-separated type arguments arrived as a tuple. |
| Metaclass precedence and ordinary instance lookup | A metaclass index hook won over the class subscription hook for the class object. Subscribing an ordinary instance still ran the instance's own type method. |
| Explicit non-callable metaclass index hook | A metaclass defining its index hook as None produced TypeError when subscribed. The operation did not fall through to the class subscription hook. |
| Built-in generic alias construction and instance checks | A list alias retained its origin and type arguments and constructed a list when called. Using that same parameterized alias in the tested instance check raised TypeError. |
| Alias as a base declaration | Inheriting from a parameterized list alias installed the unparameterized list as the effective base. Original-base inspection retained the alias with its type argument. PHS's authored nominal class probe rejected specialization syntax during preparation. |

[Python class subscription dispatch](https://docs.python.org/3.14/reference/datamodel.html#class-getitem-versus-getitem), [Python generic aliases](https://docs.python.org/3.14/library/stdtypes.html#types-genericalias), [PHS generic boundary](report.md#reusing-type-information).

## Python runtime type tests and structural protocols

CPython 3.12.3 ran these controls. The tested PHS nominal refinement uses a declared interface and checks the concrete type.

| Boundary | Executed disposition |
|---|---|
| Ordered union checks | Testing zero against an integer-first union succeeded before reaching a parameterized list alias. Putting the alias first raised TypeError for zero. Testing a list reached the alias and raised TypeError either way. |
| Metaclass-defined virtual checks | Custom metaclass hooks accepted an unrelated object and its type under instance and subclass checks. The tested type's method resolution order did not gain the checked class. |
| Runtime-checkable protocol checks presence | A text field satisfied a protocol attributing integer type to that field. A non-callable integer satisfied the tested method name, while None failed the method presence check. |
| Static lookup and frozen members | A property satisfied the protocol without evaluating its throwing getter. A fallback attribute supplied only through the dynamic getter did not satisfy it. Adding an extra requirement to the protocol class afterward did not change the result. |
| Data protocol and subclass tests | A runtime-checkable protocol with a data member admitted instance checks and rejected the corresponding subclass check with TypeError. |

[Python runtime type checks](https://docs.python.org/3.14/reference/datamodel.html#customizing-instance-and-subclass-checks), [Python runtime-checkable protocols](https://docs.python.org/3.14/library/typing.html#typing.runtime_checkable), [PHS subtype guard](report.md#selection-and-loop-exits).

## Python 3.14 release boundaries

Deferred annotations and template strings are language changes with their own ledgers. Python 3.14 handler syntax and warnings for control that exits a finally suite affect authored code directly. The garbage collector changed within the 3.14 patch series. Python 3.14.5 restored the earlier generational collector after the incremental collector in 3.14.0–3.14.4. The collector algorithm is an implementation disposition and its explicit collection API is helper scope. Syntax coloring and import completion in the default interactive shell are tooling. [Python 3.14 release notes](https://docs.python.org/3.14/whatsnew/3.14.html#other-language-changes), [Handler syntax](#python-grouped-failure-ledger), [Finally transfers](#python-loop-completion-and-cleanup), [Annotation evaluation](#python-annotation-evaluation-modes), [Template strings](#python-formatted-and-template-string-literals).

| Python 3.14 source or runtime change | Evidence and disposition |
|---|---|
| Optimization-independent syntax checks | In CPython 3.12.3, the same source with an invalid assignment to `__debug__`, top-level `await`, or top-level async comprehension in an assertion failed at optimization level zero and compiled at level one. Python 3.14 lists all three as errors even when assertions are removed. The 3.14 change is reference-based. |
| Mixed real and complex arithmetic | Python 3.14 applies C99 mixed-mode rules. The CPython 3.12.3 control multiplying `complex(inf, nan)` by integer 2 produced NaN in both components. The CPython change was motivated by preserving the infinite real component in this mixed arithmetic case. The PHS scalar matrix covers real numbers in the audited slice. [CPython mixed-mode issue](https://github.com/python/cpython/issues/69639). |
| C slots on extension subclasses and Windows codecs | The documented C-slot inheritance change belongs to CPython's native type implementation. Windows code-page codec catalog expansion belongs to the platform and helpers review. |
| Fractional grouping in format specifications | Python 3.14 permits comma or underscore grouping after precision in floating-point format specifications. CPython 3.12.3 rejected both markers in that position and accepted the independent integer-part grouping control. The change applies to the format specification used inside f-strings as well as by `format()`. [Python format grammar](https://docs.python.org/3.14/library/string.html#format-specification-mini-language). |
| Generic memoryview spelling | Python 3.14 permits subscription of the `memoryview` type. The CPython 3.12.3 expression `memoryview[int]` raised `TypeError`. Type subscription is separate from the existing runtime indexing and lifetime rules on memoryview instances. [Python 3.14 built-in changes](https://docs.python.org/3.14/whatsnew/3.14.html#built-ins). |

The previously verified `int()` change belongs to the [numeric dispatch ledger](#python-numeric-and-indexing-dispatch). The separate strict `map()` option, from-hex input expansion and from-number conversion APIs belong to the helpers pass.

### Python 3.14 interpreter highlights cross-check

The release summary lists ten interpreter highlights. Their audit dispositions are as follows. [Python 3.14 release summary](https://docs.python.org/3.14/whatsnew/3.14.html#summary-release-highlights).

- **Four source changes.** Deferred annotations, template strings, multiple handler types without parentheses, and warnings for control that leaves finally are linked in the release ledger above.
- **Multiple interpreters.** The new library exposes isolated interpreters that share a process and do not share ordinary mutable state by default. Interpreter creation and cross-interpreter communication APIs belong to the helpers pass. PHS worker-owned parallel storage is covered under A16.
- **External debugger interface, interpreter dispatch and error presentation.** These three items belong to tooling or CPython implementation. More informative diagnostics do not change the source admissions they report.
- **Free-threaded improvements.** Keep build-dependent behavior explicit. The new thread-context inheritance and context-aware warning flags default to enabled in the free-threaded build and disabled in the GIL-enabled build. Their use through threading and warnings APIs belongs to the helpers pass. Neither flag is a source syntax change.
- **Garbage collection.** The collector history is pinned to patch releases above. Language-level finalization and object rescue have [separate probe evidence](#python-finalization-and-rescued-objects).

## PY04 · Python typing specification

The immutable reference is [python/typing at 80b3583ac804ed5714dca1493d41f9b8768dab60](https://github.com/python/typing/blob/80b3583ac804ed5714dca1493d41f9b8768dab60/docs/spec/index.rst). Its index and all 26 chapters were retrieved at that revision. The hosted index lists the same chapters. Python 3.14 remains the interpreter baseline. The living specification also describes requirements and backports that can postdate Python 3.14, so these rows state when a rule is specification-only. Published checker results retain their original checker and target versions.

| Specification chapter | Evidence | Reconciliation |
|---|---|---|
| Type system | Reuse | Purpose, interpretation and scope provide the evidence rules. Offline type checking and runtime annotation inspection are distinct. Preserve this distinction in comparisons with PHS preparation. [Specification](https://typing.python.org/en/latest/spec/type-system.html) |
| Meta-topics | Reuse | Changes and adoption procedure are reference context for the milestone. Checker conformance evidence remains attributed to its own version. [Specification](https://typing.python.org/en/latest/spec/meta.html) |
| Concepts | Reuse | Map fully static and gradual types, materialization, consistency, subtype/equivalence and assignability separately. A gradual component represents incomplete type information. Structural and nominal rules can coexist. Unions describe alternative values, including singleton and None forms. PHS mixed, dynamic and carriers must retain their own storage and admission semantics. [Specification](https://typing.python.org/en/latest/spec/concepts.html), [PHS storage](phs-reference-index.md#p1--storage-and-carriers) |
| Annotations | Reuse | Separate valid static type expressions and contextual annotation forms from runtime evaluation. Existing CPython tests cover eager, stringified and deferred annotations and introspection formats. Generator yield, send and return types, coroutine results and inferred receiver types describe signatures to the checker. [Specification](https://typing.python.org/en/latest/spec/annotations.html), [Annotation evidence](#python-annotation-evaluation-modes), [Generator evidence](#python-generator-delegation-and-explicit-closing) |
| Type forms | Probe | The spec distinguishes a runtime type expression object from its static covariant `TypeForm[T]` type. Implicit and explicit forms require valid contextual type expressions, and evaluation of an explicit form returns its argument. The local CPython 3.12.3 control observed that `list[int]` retained its type argument as a generic alias. Its `typing` and `typing_extensions` 4.10.0 lacked `TypeForm`. Static checks and explicit-wrapper execution remain reference-based. [Specification](https://typing.python.org/en/latest/spec/type-forms.html) |
| Special types | Reuse | `Any` grants gradual latitude, `None` supplies the absence value, `Never` and `NoReturn` denote the empty type, and class objects use `type[T]`. Numeric assignability conveniences for floats and complex numbers belong to the checker. Named sentinel declarations and identity-based narrowing are normative here. The built-in sentinel begins in Python 3.15 and a backport is separately versioned. [Specification](https://typing.python.org/en/latest/spec/special-types.html), [PHS storage](phs-reference-index.md#p1--storage-and-carriers) |
| Generics | Reuse | Declarations, type variable scopes, erasure, inheritance and abstract types establish generic admission. Distinguish bounds and constraints, declared and inferred variance, and receiver-relative `Self` across methods, attributes and protocols. Default ordering, scope, substitution and specialization cover ordinary parameters and the separate `ParamSpec` and `TypeVarTuple` forms. Signature forwarding and per-position type packs differ from a homogeneous PHS variadic tail. [Specification](https://typing.python.org/en/latest/spec/generics.html), [Variance controls](#python-variance-inference-and-generic-substitutability), [Default and specialization controls](#python-type-parameter-constraints-and-defaults), [Pack controls](#python-variadic-type-shape-and-callable-forwarding) |
| Type qualifiers | Probe | `@final` closes subclassing or overriding for the checker, while `Final` restricts reassignment without freezing reachable objects. `Annotated` adds metadata without changing the underlying type for consumers that ignore it. A CPython control subclassed an annotated final class and overwrote a Final field while explicit introspection retrieved the metadata. [Specification](https://typing.python.org/en/latest/spec/qualifiers.html), [PHS object rules](phs-reference-index.md#p3--objects-and-dispatch) |
| Class type assignability | Probe | `ClassVar` marks class-only storage in static analysis. `@override` requires a compatible inherited member, with strict per-project policies also described. The qualifier probe also observed that CPython allowed an instance to shadow a ClassVar and ran a decorated method with no overridden base member. The Python check and PHS preparation remain separate admission domains. [Specification](https://typing.python.org/en/latest/spec/class-compat.html), [PHS dispatch](phs-reference-index.md#p3--objects-and-dispatch) |
| Type aliases | Probe | Explicit legacy aliases and `type` aliases refer to another static type. `NewType` creates a nominal static distinction over an existing type. CPython 3.12.3 confirmed that an applied NewType returned the identical input and the type-statement alias exposed its value through `__value__` but was not callable. [Specification](https://typing.python.org/en/latest/spec/aliases.html), [Deferred alias controls](#python-deferred-aliases-and-bounds) |
| Literals | Reuse | `Literal` constrains the exact finite values, with rules for admissible parameters, inference and combination with other types. `LiteralString` preserves statically established literal-derived string provenance through specified operations. These requirements differ from a PHS scalar representation or constant branch label. [Specification](https://typing.python.org/en/latest/spec/literal.html), [PHS values](phs-reference-index.md#ph01-completion-sweep) |
| Protocols | Reuse | Cover implicit and explicit implementation, member compatibility and mutability, extension and composition, generic, recursive and self types, acceptable class/module objects and alias boundaries. Runtime-checkable protocol tests serve a distinct narrower role than static assignment. PHS interface dispatch uses explicit declared interfaces. [Specification](https://typing.python.org/en/latest/spec/protocol.html), [Runtime protocol checks](#python-runtime-type-tests-and-structural-protocols), [Variance controls](#python-variance-inference-and-generic-substitutability) |
| Callables | Reuse | A substitute must accept the promised calls and return a compatible result. Cover positional-only and keyword-only kinds, defaults, variadic arguments, ellipsis, callback protocols, overload sets, and captured `ParamSpec` structure. Keyword `Unpack` tracks TypedDict keys, requiredness, read-only views and name collisions. PHS erased callables preserve a concrete positional contract. [Specification](https://typing.python.org/en/latest/spec/callables.html), [Callable and narrowing controls](#python-callable-and-narrowing-checker-rules), [Runtime argument binding](#python-call-binding-and-argument-effects) |
| Constructors | Reuse | A checker derives a call from metaclass `__call__`, allocation and initialization rules. Consider alternative allocation results, inherited defaults, `type[T]`, generic specialization, signature consistency and conversion to a callable. Existing allocation and class hooks are interpreter evidence. [Specification](https://typing.python.org/en/latest/spec/constructors.html), [Allocation evidence](#allocation-result-subtype-and-initialization-failure), [PHS initialization](phs-reference-index.md#p3--objects-and-dispatch) |
| Overloads | Probe | Declaration requirements, implementation compatibility, staged call resolution, argument expansion and ambiguity govern checker behavior. In CPython, two overload signatures remained introspectable and the implementation ran an object argument covered by neither declaration. Existing T5 records the PHS duplicate-name boundary. [Specification](https://typing.python.org/en/latest/spec/overload.html), [Selection ledger](#python-overload-evaluation) |
| Exceptions | Reuse | For flow analysis of a context manager, the checker considers `bool` and `Literal[True]` as possible suppression. Other annotated exit returns, including `bool \| None`, fall under the convention of assuming propagation. Interpreter truthiness and the actual exception protocol have separate evidence. [Specification](https://typing.python.org/en/latest/spec/exceptions.html), [Context-manager controls](#python-context-manager-clause-boundaries) |
| Dataclasses | Probe | Track generated initialization and field semantics, decorators, wrappers and base/metaclass transforms, options and field specifiers, converters and explicitly undefined combinations. CPython 3.12.3 showed that freezing blocked field replacement while allowing child mutation. A no-op decorated by `dataclass_transform` generated no runtime initializer. Checker requirements, including newer converter clauses, remain reference-based. [Specification](https://typing.python.org/en/latest/spec/dataclasses.html), [PHS initialization](phs-reference-index.md#p3--objects-and-dispatch) |
| Typed dictionaries | Reuse | Preserve construction forms, inheritance and overrides, requiredness, read-only items, openness and extras, structural assignment, Mapping/dict conversions, operations and backwards compatibility. Existing Pyright and mypy conclusions differ for selected newer syntax. The PHS comparisons use nominal records plus explicitly typed extra storage. [Specification](https://typing.python.org/en/latest/spec/typeddict.html), [TypedDict controls](#python-typeddict-structural-assignment-and-mutation) |
| Tuples | Reuse | Check fixed, empty and unbounded homogeneous shapes, unpacked tuple forms, immutable element covariance and length-based compatibility. PHS homogeneous vectors and authored records cover different subsets of the shape. [Specification](https://typing.python.org/en/latest/spec/tuples.html), [Variadic shape controls](#python-variadic-type-shape-and-callable-forwarding), [PHS collections](phs-reference-index.md#p2--collections-and-traversal) |
| Named tuples | Reuse | Class and functional forms declare named ordered fields and construction defaults. Member access preserves the declared names while fixed shape and covariance govern tuple assignment. Compare PHS declared records and collection packing separately. [Specification](https://typing.python.org/en/latest/spec/namedtuples.html), [PHS records](phs-reference-index.md#p3--objects-and-dispatch) |
| Enumerations | Reuse | Cover declaration admission, member versus nonmember attributes, alias/name/value behavior, and the finite literal expansion used for narrowing and exhaustiveness, with flag combinations excluded from that expansion. Python runtime enum identity is separate from those checker deductions. [Specification](https://typing.python.org/en/latest/spec/enums.html), [Enum alias controls](#python-enum-aliases-and-scalar-lookup), [PHS values](phs-reference-index.md#ph01-completion-sweep) |
| Type narrowing | Reuse | `TypeGuard` narrows the positive branch and permits a target that need not be assignable to the input. `TypeIs` requires compatibility and narrows both branches. Existing evidence records checker diagnostics and separately demonstrates that mutation can invalidate a runtime assumption. [Specification](https://typing.python.org/en/latest/spec/narrowing.html), [Narrowing controls](#python-callable-and-narrowing-checker-rules) |
| Checker directives | Probe | Cover assert/reveal, suppression, static cast, conditional checking imports, optional no-type-check handling, platform/version branching, deprecation, and disjoint-base effects on static overlap and inheritance. The CPython control observed argument identity for `cast`, `assert_type` and `reveal_type`, and false `TYPE_CHECKING`. The current disjoint-base rule is a reference disposition. [Specification](https://typing.python.org/en/latest/spec/directives.html), [PHS diagnostics](phs-reference-index.md#p6--author-entry-text-and-diagnostics) |
| Distributing type information | Reuse | Include stub structure and static admission, public/private export conventions and import-resolution precedence as language-typing boundaries. Typeshed hosting, publishing and package mechanics belong to tooling scope. [Specification](https://typing.python.org/en/latest/spec/distributing.html), [Runtime import ledger](#python-import-feature-ledger) |
| Historical and deprecated forms | Reuse | Type comments, the old positional-only convention, deprecated collection aliases, Optional/Union and Unpack spelling are compatibility dispositions with active forms linked by the typing spec. They add no new scored task. [Specification](https://typing.python.org/en/latest/spec/historical.html) |
| Glossary | Reuse | Terminology of relations, expressions, types and optional qualifiers is reference context. Terms with observable behavior map to their owning rows above. [Specification](https://typing.python.org/en/latest/spec/glossary.html) |

Six isolated runtime invocations with up to two concurrent CPython 3.12.3 processes completed in 0.197 seconds of pool wall time. One invocation covered both class assignability and qualifier controls. Representative checks used `NewType("Token", str)(value) is value`, `get_overloads(run)`, and `cast(int, value) is value`. The local command path had no checker, so static results come from the pinned specification and versioned existing checker controls. No chapter remains unmapped.

## PY02 · Python data-model chapter reconciliation

The baseline is [Python 3.14 Language Reference, chapter 3](https://docs.python.org/3.14/reference/datamodel.html). The six new isolated runtime checks below ran on the available CPython 3.12.3, and are attributed to that interpreter. Existing executions retain their original version. Library APIs and interpreter implementation details are recorded where they delimit a language protocol.

| Clauses | Evidence | Disposition |
|---|---|---|
| 3.1 · Objects, values and types | Reuse | Identity, type and value are separate. Immutability constrains the contents directly managed by the object. Collection of unreachable objects and identity reuse remain implementation-sensitive. [Identity ledger](#python-object-identity-value-and-hash-keys), [Finalization](#python-finalization-and-rescued-objects). |
| 3.2.1–3.2.4 · Singletons and numeric hierarchy | Reuse | None marks absence in authored code, NotImplemented delegates operation dispatch, and Ellipsis is a singleton with source spelling. Integer precision, Boolean's integer subtype, floating and complex categories are mapped by representation and conversion. [Numeric literals](#python-numeric-literal-spelling-and-limits), [Operator boundaries](#python-scalar-operator-boundaries), [Numeric dispatch](#python-numeric-and-indexing-dispatch). |
| 3.2.5–3.2.7 · Sequences, sets and mappings | Probe | Cover slices, mutable and immutable sequences, set uniqueness and dictionary key equality and insertion order. A tuple retained its list identity while the list mutated, equal heterogeneous numeric keys collapsed in set and dict with the original dict key retained on overwrite, and the sample text had two code points while bytes iteration yielded integers. [Displays](#python-parenthesized-forms-and-collection-displays), [Subscriptions](#python-subscription-and-slice-keys), [Iteration](#python-list-and-dictionary-iteration-under-mutation). |
| 3.2.8.1 · User-defined functions | Reuse | Separate writable function metadata and default/closure bindings from versioned annotation and type-parameter attributes. Lazy annotation behavior uses the 3.14 ledger. [Function declarations](#python-function-definition-and-decorator-effects), [Annotations](#python-annotation-evaluation-modes). |
| 3.2.8.2, 3.2.8.6–3.2.8.9 · Methods and other callable kinds | Probe | A bound user method exposed its instance and function, called with the bound receiver, and allowed ordinary instance shadowing. Built-in list append exposed its bound list; built-ins, classes and callable instances remain distinct categories. [Descriptor lookup](#python-descriptor-and-attribute-lookup-ledger), [Call binding](#python-call-binding-and-argument-effects). |
| 3.2.8.3–3.2.8.5 · Generator, coroutine and async-generator functions | Reuse | Invocation creates a resumable object rather than running the entire body. Scope the resumption/exhaustion/cleanup behavior to the relevant protocol. [Delegation](#python-generator-delegation-and-explicit-closing), [Awaitables](#python-coroutine-and-awaitable-boundaries), [Async iteration](#python-asynchronous-iteration-and-context-boundaries). |
| 3.2.9 and 3.3.2.1 · Modules, import attributes and customization | Probe | Import machinery supplies module loading metadata under versioned rules. Module dot access invoked a user-defined module `__getattr__`; evaluating the same missing name directly in its globals raised NameError. Optional module class reassignment belongs to module customization, and loader/search APIs to import infrastructure. [Import ledger](#python-import-feature-ledger), [Module attributes](https://docs.python.org/3.14/reference/datamodel.html#customizing-module-attribute-access). |
| 3.2.10–3.2.11 · Classes and class instances | Reuse | Class namespaces and lookup, base and MRO exposure, instance dictionaries and slots are observable runtime structure. Attribute catalogs have their chapter assignments. [Class creation](#python-class-creation-hooks), [Lookup](#python-class-and-dynamic-name-resolution), [Instance layout](#python-slots-and-inherited-instance-layout). |
| 3.2.12 · I/O objects | Reference | File objects participate in context management and iteration where the type supplies those methods. Stream creation, encodings, buffering and I/O catalogs belong to the helpers pass. [I/O objects](https://docs.python.org/3.14/reference/datamodel.html#i-o-objects-also-known-as-file-objects), [Context hooks](#python-context-manager-clause-boundaries). |
| 3.2.13.1–3.2.13.4 · Code, frames, tracebacks and slices | Probe | Code metadata and execution-state objects are observable. The CPython control matched a retrieved frame to its function code and globals and observed a traceback's frame. Slice normalization returned (5, 8, 2) for the tested negative start and step. CPython frame inspection and interpreter metadata APIs are scoped by implementation. [Internal types](https://docs.python.org/3.14/reference/datamodel.html#internal-types), [Slice keys](#python-subscription-and-slice-keys). |
| 3.2.13.5–3.2.13.6 · Static and class method objects | Reuse | Static methods return the wrapped callable without receiver injection and class methods bind the class, including when accessed through an instance. [Descriptors](#python-descriptor-and-attribute-lookup-ledger), [Callable kinds](https://docs.python.org/3.14/reference/datamodel.html#callable-types). |
| 3.3.1 · Construction, finalization and basic representations | Reuse | `__new__` controls allocation, `__init__` initializes, and finalization has separate resurrection and shutdown limits. String, repr, bytes and format hooks are separated by output contract and explicit conversion. [Allocation](#python-allocation-and-instance-initialization), [Finalization](#python-finalization-and-rescued-objects), [Formatted literals](#python-formatted-and-template-string-literals). |
| 3.3.1 and 3.3.8 · Comparison, hashing and arithmetic dispatch | Probe | Existing controls cover NotImplemented, equality and in-place fallback. The new control verified that a strict right subtype's reflected addition won over the base implementation and that overriding equality without supplying hash made instances unhashable. [Identity and hash](#python-object-identity-value-and-hash-keys), [Numeric dispatch](#python-numeric-and-indexing-dispatch). |
| 3.3.2, 3.3.2.2–3.3.2.4 · Instance attributes, descriptors and slots | Reuse | Read/write/delete dispatch, data versus non-data priority, automatic binding and slots have separate evidence. [Descriptor lookup](#python-descriptor-and-attribute-lookup-ledger), [Deletion and fallback](#python-descriptor-deletion-and-attribute-fallback), [Slots](#python-slots-and-inherited-instance-layout). |
| 3.3.3 · Class creation and metaclass mechanics | Reuse | Map base rewriting, metaclass selection/prepare, body execution, class construction, subclass and descriptor hooks. [Class creation](#python-class-creation-hooks), [Base rewriting](#python-base-rewriting-and-metaclass-admission), [Subclass hooks](#python-cooperative-subclass-hooks). |
| 3.3.4–3.3.6 · Runtime type tests, generic emulation and invocation | Reuse | Record metaclass type-check hooks, protocol restrictions, metaclass subscription precedence and `__call__` dispatch. Generic aliases describe runtime subscription results separately from static type-checker judgments. [Type tests](#python-runtime-type-tests-and-structural-protocols), [Class subscription](#python-class-subscription-and-generic-alias-behavior), [Call binding](#python-call-binding-and-argument-effects). |
| 3.3.7 · Container emulation | Reuse | Length/truth, keyed and indexed access, reverse traversal, iteration and membership fallback have distinct hooks and exception boundaries. [Fallback ledger](#python-container-and-truth-protocol-fallbacks), [Slice keys](#python-subscription-and-slice-keys). |
| 3.3.9–3.3.10 · Context managers and positional match | Reuse | `with` type-level hook lookup, cleanup and exception suppression are covered. Class patterns use the positional field mapping and separately validate malformed mappings and capture effects. [Context managers](#python-context-manager-clause-boundaries), [Patterns](#python-match-evaluation-and-pattern-diagnostics). |
| 3.3.11–3.3.13 · Buffer, annotations and implicit special lookup | Reuse | Buffer export and release govern view lifetime; generic or deferred annotations have distinct reflection and checker boundaries; implicit special lookup generally starts on the type. [Buffer](#python-buffer-protocol-and-binary-view-lifetime), [Annotations](#python-annotation-evaluation-modes), [Special lookup](#python-implicit-special-method-lookup). |
| 3.4.1–3.4.2 · Awaitable and coroutine objects | Probe | Existing evidence distinguishes coroutine and awaitable protocols. Driving the tested native coroutine through `__await__` returned a StopIteration value of 42 and a later send raised RuntimeError. Mode and lifecycle differences remain attributed by version. [Coroutine boundaries](#python-coroutine-and-awaitable-boundaries). |
| 3.4.3–3.4.4 · Async iterators and async context managers | Reuse | Async iteration and async context hooks carry their own admission, await and cleanup contracts. Scheduling APIs are separate from authored effects. [Async iteration and context](#python-asynchronous-iteration-and-context-boundaries). |

Six independent CPython invocations ran with two concurrent workers in separate temporary directories. The probe pool took 0.081 seconds. No score changes follow from this reconciliation alone.

## PY01 · Python lexical rules, scope and imports

The chapter baseline is Python 3.14. New controls ran on CPython 3.12.3 and retain that attribution. Earlier runs retain their recorded version. This sweep assigns syntax, name resolution and import protocol dispositions, with typing rules and expression evaluation owned by their linked batches. [Introduction](https://docs.python.org/3.14/reference/introduction.html), [Lexical analysis](https://docs.python.org/3.14/reference/lexical_analysis.html), [Execution model](https://docs.python.org/3.14/reference/executionmodel.html), [Import system](https://docs.python.org/3.14/reference/import.html).

| Section or group | Evidence | Disposition |
|---|---|---|
| 1.1–1.2 · Implementation and grammar notation | Reuse | Treat glossary and grammar notation as reference context, and attribute CPython observations to the tested interpreter. [Inventory](inventory.md). |
| 2.1 · Source text, physical and logical lines | Reuse | Source encoding declarations, BOM, newline conversion, comments, explicit continuation, implicit continuation and blank-line handling belong to lexical admission. Existing controls distinguish admitted text from layout. [Source decoding](#python-source-decoding-and-lexical-boundaries). |
| 2.1–2.2 · Indentation, whitespace and token boundaries | Probe | The tested same-column tab/space mixture raised TabError. A NUL in a source text string raised SyntaxError. Existing controls cover continuations, indentation tokens and token separation. [Source decoding](#python-source-decoding-and-lexical-boundaries). |
| 2.3 · Identifier normalization | Probe | A source assignment to the Kelvin-sign spelling was readable as ASCII `K`. String-based globals lookup found `K` and did not find the Kelvin-sign key. The 3.14 reference identifies NFKC normalization in the parser. [Names](https://docs.python.org/3.14/reference/lexical_analysis.html#names-identifiers-and-keywords). |
| 2.3 · Keywords, soft keywords and reserved names | Reuse | Keyword status is distinct from identifier convention, parser-context soft names, and class-private name mangling. Existing lexical and class-scope controls define the compared boundaries. [Lexical binding](#python-lexical-binding-and-comprehension-scope), [Source decoding](#python-source-decoding-and-lexical-boundaries), [Class and dynamic names](#python-class-and-dynamic-name-resolution). |
| 2.4–2.5 · Literals, raw spelling, escapes and bytes | Reuse | Shared literal syntax has type-specific escape and non-ASCII admission. Adjacent literal concatenation and raw trailing backslash rules follow the lexical grammar. [Escape diagnostics](#python-escape-diagnostics-and-bytes-source), [Formatted and template strings](#python-formatted-and-template-string-literals). |
| 2.5 · Formatted and template strings | Probe | CPython 3.12.3 evaluated the f-string control to 42 and rejected the t-string syntax. Prior Python 3.14 evidence owns retained interpolation values, conversion and format-spec behavior. [Template evidence](#python-formatted-and-template-string-literals), [3.14 lexical reference](https://docs.python.org/3.14/reference/lexical_analysis.html#t-strings). |
| 2.6–2.7 · Numeric literals, operators and delimiters | Reuse | Integer bases, separators, floating/exponent and imaginary spelling are lexical questions. Unary signs and operator precedence belong to evaluation. [Numeric spelling](#python-numeric-literal-spelling-and-limits), [Expression grouping](#python-expression-grouping-and-evaluation-order). |
| 4.1 · Code blocks, frames and entry | Reuse | Module, function and class blocks and dynamically compiled code have distinct execution environments. The chapter covers frame-based execution context, with runtime objects mapped in PY02. [Entry and input](#python-entry-and-input-modes), [Data model](#py02--python-data-model-chapter-reconciliation). |
| 4.2.1 · Name binding and compile-time local classification | Reuse | Parameters, definitions, imports, assignment forms and pattern captures produce bindings. A binding operation in a function block can make earlier reads local. Uninitialized local reads and missing-name diagnostics are distinct. [Lexical binding](#python-lexical-binding-and-comprehension-scope), [Match diagnostics](#python-match-evaluation-and-pattern-diagnostics). |
| 4.2.2, 4.2.5–4.2.6 · Lookup, directives and dynamic code | Reuse | Module/global/builtins lookup, explicitly global and nonlocal bindings, class scope, comprehension scope, and exec/eval namespace behavior are reconciled by earlier traces. Builtins module implementation hooks remain at their boundary. [Global and nonlocal](#python-global-and-nonlocal-declarations), [Class and dynamic names](#python-class-and-dynamic-name-resolution). |
| 4.2.3–4.2.4 · Annotation scope and lazy evaluation | Probe | A class-body type alias resolved a member of its enclosing class namespace. Forcing a second alias after its referenced module name was bound resolved to str. Both are CPython 3.12.3 type-alias observations. Python 3.14 general annotation evaluation retains separate versioned evidence. [Annotation modes](#python-annotation-evaluation-modes), [Aliases and bounds](#python-deferred-aliases-and-bounds). |
| 4.3 · Exceptions | Reuse | Lookup and execution failure propagate under the ordinary exception model. Handling order, grouped failures and explicit re-raise belong to their linked ledgers. [Try boundaries](#python-try-success-and-recovery-boundaries), [Grouped failures](#python-grouped-failure-ledger), [Raise](#python-return-yield-and-raise). |
| 4.4 · Runtime components and entry environment | Reference | The chapter distinguishes host, process and thread resources from Python runtime state, interpreter state and Python thread state. It presents conceptual layers and allows implementation variation where the layers are unexposed. Threading and interpreter-control APIs remain helper or runtime scope. [Runtime components](https://docs.python.org/3.14/reference/executionmodel.html#runtime-components), [Entry and input](#python-entry-and-input-modes). |
| 5.1–5.2 · Import library and package forms | Probe | Adding a second path after loading one portion of a namespace package exposed its second portion. The package showed two search paths and bound the first submodule as an attribute. This augments earlier regular-package and search-path results. [Packages](https://docs.python.org/3.14/reference/import.html#packages), [Import ledger](#python-import-feature-ledger). |
| 5.3.1 · Cache hits, explicit failure and retry | Probe | Setting an existing candidate module's `sys.modules` entry to None caused ModuleNotFoundError for the matching name. Removing the entry admitted a new import and returned 42. [Module cache](https://docs.python.org/3.14/reference/import.html#the-module-cache), [Import failure and retry](cases.md#python-import-failure-retry-and-hooks). |
| 5.3.2–5.3.4 · Finders, loaders, hooks and meta path | Reuse | Existing controls distinguish discovery, decline, failure and loader execution. Importlib construction utilities are implementation or helper context where they do not change authored import effects. [Import hooks and retry](cases.md#python-import-failure-retry-and-hooks), [Finder controls](cases.md#python-path-and-meta-finder-controls). |
| 5.4 · Loading, submodule binding, specs and import attributes | Reuse | Existing traces cover registration before execution, cleanup of failed loads, retained successful dependencies, separate submodule and caller-name binding, and spec-based resolution. Bibliographic and compatibility flags receive reference dispositions. [Import feature ledger](#python-import-feature-ledger), [Loading](https://docs.python.org/3.14/reference/import.html#loading). |
| 5.5–5.6 · Path-based discovery and replacement | Reuse | Existing path hooks and path importer cache results map filesystem/path discovery. Alternate import machinery is an extension boundary with observable behavior attributed to the tested import protocol. [Path and meta finders](cases.md#python-path-and-meta-finder-controls), [Finder reference](https://docs.python.org/3.14/reference/import.html#the-path-based-finder). |
| 5.7–5.9 · Relative imports, main module and references | Reuse | Dots select package-relative context. Direct execution and module execution carry distinct `__main__` metadata and binding identities. Chapter reference links are provenance. [Entry and input](#python-entry-and-input-modes), [Import ledger](#python-import-feature-ledger). |

Six isolated invocations ran with up to two concurrent CPython 3.12.3 processes and took 0.097 seconds of pool wall time. Reference and probe observations update the coverage map without changing comparison scores.

## PY03 · Python expressions, statements and input grammar

Python 3.14 is the reference baseline. Fresh controls ran on CPython 3.12.3, and earlier experiments retain their interpreter attribution. Five fresh runs confirmed existing dispositions; the grammar-mode run adds an admission result for semicolon-separated input. [Expressions](https://docs.python.org/3.14/reference/expressions.html), [Simple statements](https://docs.python.org/3.14/reference/simple_stmts.html), [Compound statements](https://docs.python.org/3.14/reference/compound_stmts.html), [Top-level components](https://docs.python.org/3.14/reference/toplevel_components.html), [Full grammar](https://docs.python.org/3.14/reference/grammar.html).

| Section or group | Evidence | Disposition |
|---|---|---|
| 6.1 and 6.5–6.9 · Arithmetic conversion, unary/binary operators and bitwise forms | Reuse | Numeric coercion, reflected operation dispatch, floor division, signs and shift rules retain separate value and evaluation comparisons. [Scalar operators](#python-scalar-operator-boundaries), [Numeric dispatch](#python-numeric-and-indexing-dispatch), [PHS evaluation](../../expression_evaluation.md). |
| 6.2 · Atoms, grouping and displays | Reuse | Map constants, names, source literals, parentheses, tuples, list/set/dict displays and unpacking to the lexical, expression and collection ledgers. Generator-expression source is prepared before deferred work as scoped in the comprehension evidence. [Display evidence](#python-parenthesized-forms-and-collection-displays), [Lexical chapter](#py01--python-lexical-rules-scope-and-imports). |
| 6.2 · Comprehension effects and scope | Reuse + confirmation | The CPython control again evaluated each dictionary key before its paired value. Reuse scoped-name, assignment-expression, outer iterable and nested-loop dispositions. [Comprehension evaluation](#python-comprehension-and-generator-expression-evaluation), [Assignment expressions](#python-assignment-expressions-inside-comprehensions). |
| 6.3.1–6.3.3 · Attribute, subscription and slice primaries | Reuse | Object attribute lookup, subscription key construction and slice behavior have distinct protocols, plus type and container-specific evidence. [Descriptors](#python-descriptor-and-attribute-lookup-ledger), [Subscription and slice keys](#python-subscription-and-slice-keys). |
| 6.3.4 · Calls and binding | Reuse + confirmation | A source-positioned keyword expression before a starred positional expression still executed after the star expression on CPython 3.12.3; values bound to a positional formal and a keyword-only formal. Duplicate and missing argument handling remain covered. [Call binding](#python-call-binding-and-argument-effects). |
| 6.2, 6.4 and 7.7 · Yield, delegation and await | Reuse | Generator consumption, explicit send/throw and close, delegation return and awaitable admission have independent execution evidence. [Delegation](#python-generator-delegation-and-explicit-closing), [Awaitables](#python-coroutine-and-awaitable-boundaries). |
| 6.10–6.13 · Comparisons, Boolean operations, named and conditional expressions | Reuse | Chaining evaluates middle expressions once and may short-circuit. Operand-valued Boolean operations, lazy conditional choice and binding restrictions each have specific controls. [Conditional effects](#python-conditional-evaluation-and-operand-values), [Expression grouping](#python-expression-grouping-and-evaluation-order). |
| 6.14–6.17 · Lambda, expression lists, order and precedence | Reuse | Distinguish lambda expression-only body, tuple formation, operand order and grammar-driven grouping. Specific call and assignment rules own their order. [Expression grouping](#python-expression-grouping-and-evaluation-order), [Display evidence](#python-parenthesized-forms-and-collection-displays). |
| 7.1, 7.3–7.5 · Expression statement, assert, pass and delete | Reuse | Interactive display and complete-program execution differ; assert has optimization semantics. Pass and each deletion target form retain their admission and effect controls. [Entry and input](#python-entry-and-input-modes), [Assert, pass and deletion](#python-assertion-pass-and-deletion). |
| 7.2 · Ordinary, annotated and augmented assignments | Reuse + confirmation | The overlapping target test changed index to 1 before the indexed target consumed it and wrote 42 into slot 1. Existing evidence covers unpack completion, partial writes, augmented write-back and declaration-only annotation behavior. [Ordinary assignment](#python-ordinary-assignment-and-destructuring), [Augmented writeback](#python-augmented-assignment-and-writeback), [Annotations](#python-annotated-assignment-and-initialization). |
| 7.6, 7.8–7.10 · Return, raise, break and continue | Reuse | Distinct completion modes preserve their cleanup and target rules. Existing evidence covers rethrow, automatic context, cause, loop else and transfer through cleanup. [Return and raise](#python-return-yield-and-raise), [Loop completion](#python-loop-completion-and-cleanup). |
| 7.11–7.14 · Import and future, global, nonlocal and type alias | Reuse | Map import binding/publication, file-level future settings, scope directives and deferred alias evaluation to their owner ledgers. [Import features](#python-import-feature-ledger), [Global and nonlocal](#python-global-and-nonlocal-declarations), [Deferred aliases](#python-deferred-aliases-and-bounds). |
| 8.1–8.3 · Suites, conditionals and loops | Reuse | Same-line suites and indentation boundaries constrain nesting; loop else represents successful completion through exhaustion or a false condition. Existing controls distinguish this from break. [Compound statement reconciliation](#python-compound-statement-reconciliation), [Loop completion](#python-loop-completion-and-cleanup). |
| 8.4 · Try, except, except*, else and finally | Reuse | Existing cases cover clause order, cancellation/recovery boundaries, grouped matching, finally override and 3.14 admission changes and diagnostics. [Try boundaries](#python-try-success-and-recovery-boundaries), [Grouped failures](#python-grouped-failure-ledger), [3.14 boundaries](#python-314-release-boundaries). |
| 8.5 · Context managers and protected targets | Reuse + confirmation | Failed binding of a one-element result to two targets invoked the exit hook with ValueError. The hook suppressed it and the suite was skipped. Existing evidence covers pre-entry exit lookup, reverse unwinding and pending transfers. [Context-manager clauses](#python-context-manager-clause-boundaries). |
| 8.6 · Match, pattern families and guard order | Reuse + confirmation | The subject ran once, a successful structural match exposed the captured value to a false guard, and the next arm selected. Existing literal, capture, wildcard, or, as, sequence, mapping and class pattern controls own admission. [Pattern ledger](#python-pattern-matching-ledger), [Match diagnostics](#python-match-evaluation-and-pattern-diagnostics). |
| 8.7–8.8 · Function and class definition | Reuse | Function declaration order, defaults, decorators and final name binding have separate evidence from call order. Class bases, namespace creation, hooks, descriptor setup and decorators have separate dispositions. [Function definition](#python-function-definition-and-decorator-effects), [Class creation](#python-class-creation-hooks). |
| 8.9 · Coroutine, async for and async with forms | Reuse | Map asynchronous function and generator production, await/resume, iteration completion and exit suppression to protocol and cleanup evidence. [Asynchronous iteration and context](#python-asynchronous-iteration-and-context-boundaries), [Awaitables](#python-coroutine-and-awaitable-boundaries). |
| 8.10–8.11 · Type parameter lists and annotations | Reuse | Syntax and lazy evaluation of aliases, bounds, defaults, parameter forms and annotations preserve release attribution. Static inference and checker rules remain covered by PY04. [Type parameter defaults](#python-type-parameter-constraints-and-defaults), [Annotation modes](#python-annotation-evaluation-modes), [Typing map](#py04--python-typing-specification). |
| 9.1–9.2 · Complete programs and file input | Reuse | Source, stdin, command and module entry modes retain existing caller argument and main-namespace observations. File input admits a statement sequence. [Entry and input](#python-entry-and-input-modes). |
| 9.3–9.4 and 10 · Interactive, expression and grammar starts | Probe | On CPython 3.12.3, source `40+2; 7` compiled in single and exec modes and failed eval. Two newline-separated statements compiled in exec and failed single. An expression compiled in all three modes. The full PEG grammar supplies syntax and start productions; parser notation and grammar-internal error handling are reference context. [Entry and input](#python-entry-and-input-modes), [Grammar](https://docs.python.org/3.14/reference/grammar.html). |

Six isolated controls ran in a two-worker pool in 0.077 seconds. Confirmation launches count as executions while their five review groups stay classified as existing. This mapping adds no scored rows.
