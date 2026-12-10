# PHP and ECMAScript reference reconciliation

Doc Status: planning

These chapter assignments establish where to investigate each feature. Feature-level evidence and scores belong to the linked backlog actions. PHP's live manual also includes older and future features. Establish availability on PHP 8.5 before comparing. [PHP language reference](https://www.php.net/manual/en/langref.php), [ECMAScript 2025](https://262.ecma-international.org/16.0/).

## PHP

| Reference area | Actions and questions |
|---|---|
| Basic syntax | A01–A02. PHP tags, switching between source and literal output, separators and comments. |
| Types | A04–A09, A11–A12. Scalars and numeric strings, ordered arrays, objects, enums, resources, callables, relative and singleton types, iterables, union/intersection declarations, strict mode and coercion. |
| Variables, constants and predefined variables | A01, A03, A17–A18. Scope and static locals, globals, dynamic variable names, magic constants, superglobals and script arguments. HTTP and session variables are host inputs. |
| Expressions and operators | A05, A09, A11, A13, A15, A19. Evaluation order, assignments, updates, comparisons, string and array operators, type tests, suppression, execution and callable composition. |
| Control structures | A10–A12, A15, A17. Loops, alternate template syntax, selection, labels, directives, return, file-body inclusion, exception handling and cleanup. The PHP inclusion ledger below verifies failure, scope and once semantics. |
| Functions | A12–A13. Argument order and modes, defaults, variadics, dynamic and first-class callables, closures, arrow capture and version-specific callable forms. See the PHP release-sensitive call syntax ledger. |
| Classes and objects | A06–A08, A14, A17–A18, A20. Construction, readonly, property hooks, access, inheritance, interfaces, traits, anonymous classes, magic access, iteration, cloning, comparison, late static binding, object serialization hooks, variance and lazy objects. |
| Namespaces and enumerations | A03, A07–A10, A17. Imports, dynamic names and fallback, nominal case identity, backed values, constants, methods, enumeration and serialization. |
| Errors and predefined throwable classes | A15. Catchability, diagnostic categories, error handlers and runtime failure types. |
| Fibers and generators | A11, A14, A16. Suspension, resumption, send/throw and delegation, return values and lifetime. |
| Attributes | A18. Targets, repetition, constructor arguments and reflective reading. |
| References | A03, A12, A14. Binding aliases, passing/returning by reference, object-handle semantics and unsetting a binding. |
| Predefined interfaces and classes | A11, A14–A16, A18, A20 for classes that participate in language protocols. API catalog entries go to the helpers pass. |
| Context options and parameters and supported protocols/wrappers | Helper and runtime API pass. A01 or A19 owns syntax or host integration effects when they are observable in a language case. |

## ECMAScript

| Clauses | Actions and questions |
|---|---|
| 1–5 | Reference context, specification notation, conformance and host boundaries. Record strict and implementation-defined behavior with the relevant feature. |
| 6–7 | A04–A06, A09, A20. Values, properties, conversion, equality, abstract call operations and protocols. Track observable effects of specification machinery. |
| 8–10 | A02–A03, A06–A07, A12–A13, A17, A20. Source text, environments, realms, jobs, ordinary and exotic object behavior and function invocation. |
| 11–14 | A02–A06, A09–A13, A15. Lexical forms, expressions, optional chaining, private names, assignment and evaluation, declarations and statements. |
| 15–16 | A01, A06–A07, A12–A13, A16–A17. Functions, classes, generators, async, script/module goals, import/export and top-level await. |
| 17–20 | A01, A04–A07, A12, A15, A18, A20. Standard objects, globals, object and function protocols, wrapper behavior, symbols, and exceptions. |
| 21–22 | A02, A04–A05, A20. Numeric conversions and text semantics, regular-expression literals and language-facing protocols. Method catalogs go to the helpers pass. |
| 23–25 | A11, A19–A20. Indexed and keyed collections, holes, typed arrays, buffers and views, shared backing storage, and observable access or conversion hooks. Serialization functions belong to the helper pass while conversion hooks belong under A20. |
| 26–27 | A11, A14, A16. Weak references, finalization, iterators, generators and promises. |
| 28–29 | A16, A18–A20. Proxy traps and invariants, reflection, shared memory and atomics. |
| Annexes | The legacy and informative annex ledger below reconciles Annex B against strict scripts and modules. |

Magenta candidates include PHP property hooks, and ECMAScript proxy invariants and tagged templates. Each needs a representative example and a clear statement of which author-visible guarantee makes the design worth discussing.

## ECMAScript object feature ledger

| Clause | Feature | PHS disposition |
|---|---|---|
| 6.1.5, 6.1.7 | Symbol keys, string keys, identity, internal object operations | A04/A06/A20. Typed PHS hash keys have explicit types. Symbols as independent keys still need a scoped comparison. |
| 6.2.6, 7.3 | Data vs accessor descriptors, writable/enumerable/configurable flags, own property operations | A06/A20. P1–2 test access and writability by declaration. An editable descriptor has runtime policy beyond setter visibility. |
| 10.1 | Inherited member access and receiver selection | Read for context on ES2015 class members. Direct prototype delegation is outside the comparison scope. |
| 10.4 | Arrays, indexed exotic access, mapped arguments, module namespace live exports | A11/A12/A17. Keep these open as independent semantics. Ordered hashes do not answer them. |
| 10.5 | Proxy traps and fixed-property invariants | A20. Magenta MZ1, with a Node exception check. |
| 13.3 | Member access, calls and optional chains | A06/A09/A12. Compare receiver binding and effect skipping. The fixed-member guard and nullable cases cover only part of the clause. |
| 15.7 | Public/private fields, private brands, class evaluation, static blocks and inheritance | A06/A07/A17. A name-like private field also carries a runtime brand. Verify each form independently. |
| 20.1.2.14 | Own property query and explicit undefined vs missing | A09/A20. Node check covers the distinction from prototype visibility and reading a missing value. |

[ECMAScript 2025](https://262.ecma-international.org/16.0/). The Node probe exercises the selected observable rules. Equivalence for the remaining rows requires a narrower operation and evidence.

## PHP suspension feature ledger

| Feature | PHS disposition and evidence |
|---|---|
| Value yields and lazy entry | G2. Native execution verifies creation without starting the body and no second advance after a break. |
| Explicit keys and values | SG1. Native execution preserves both types and yields in order. |
| Yield without an explicit value | SG4 verifies that PHP yields null and the branch-local PHS compiler rejects the bare spelling. |
| Yield by reference | The producer contract defers reference yields. Keep external mutation through a yielded alias separate from ordinary writable iteration. |
| Yield as an expression with a sent value | SG4 verifies PHP send into the suspended expression. The PHS compiler rejected the edited producer, and its contract defers resumption inputs. |
| Terminal result distinct from yielded items | SG4 verifies PHP getReturn after exhaustion and the PHS value-return diagnostic. |
| Delegation and key forwarding | Direct `yield from` failed. A producer traversing another producer got “Nested cursor traversal is deferred”. Composing producers at the consumer remains a different operation. |
| Cleanup at suspension and generator lifetime | Generator try/finally received a source admission error. G2 observes skipped work. G3 verifies destruction on abandonment and resumption of a named cursor. |
| Instance generator | Direct method declaration with yield failed with “Yield producers must be free functions”. |
| Fiber stack suspension | The magenta Fiber case verifies suspension from an ordinary nested function. The PHS probe rejects `Fiber::suspend` and requires an async declaration for a timer await. |
| Fiber resumption input and final return | The PHP probe resumed with 40 and recovered the ordinary nested function's terminal 42. S2–3 verify the separate PHS retained-task boundary. |
| Fiber exception injection and cleanup | The PHP probe injected an exception at suspension, ran finally, observed termination and propagated the same exception object. The separate lifetime controls verify forced closure, ordinary destructor suspension and state observations. [Lifetime controls](#php-fiber-lifetime-and-forced-cleanup). |

[PHP generator syntax](https://www.php.net/manual/en/language.generators.syntax.php), [PHP fibers](https://www.php.net/manual/en/language.fibers.php), [PHS generator contract](../../generators_v0_2.md), [PHS async contract](../../async_await.md).

## ECMAScript coercion and identity ledger

| Clause | Feature | Evidence and PHS comparison |
|---|---|---|
| 6.1.1–6.1.3 | Separate undefined and null, and boolean primitives | C4 and W1 concern explicit absence at typed boundaries. The object ledger distinguishes missing, present undefined and inherited. A universal undefined value is not part of those PHS examples. |
| 6.1.4–6.1.5 | String code units and symbol identity | L2 verifies PHS byte length with UTF-8 data. Code-unit indexing, symbol keys and Unicode text need independent comparisons. |
| 6.1.6 | Number and BigInt, integer precision, NaN and signed zero | NE1–2 and JS execution cover the integer boundary and zero. PHS has an exact int64 domain for the tested values. |
| 7.1.1 | Object-to-primitive conversion and user hook | The Node execution observed one invocation of Symbol.toPrimitive in an addition. A similar-looking PHS arithmetic operation does not imply a corresponding user hook. Compare explicit application conversion when the need is a domain rule. |
| 7.1.2 | Truth conversion | JS treats the nonempty string “0” as true. The native PHS condition returned false for that string and true for “00”. Prefer an explicit emptiness or string equality check when that specific policy matters. |
| 7.1.3–7.1.13 | Conversion among numeric kinds, string, object and property key | N1 and D1 cover checked narrowing and exact boxed extraction. Mixed Number and BigInt addition threw TypeError in Node. Key conversion is separate from the PHS exact-key hash case H1. |
| 7.2.9–7.2.11 | SameValue, SameValueZero and same-type comparison | Node showed Object.is records signed zero identity, and Map canonicalizes zeros while finding a NaN key. Neither corresponds to every use of PHS strict equality. |
| 7.2.12–7.2.14 | Ordering, loose equality and strict equality | Node accepted numeric coercion for “0” == 0, rejected strict equality of those values, and observed that NaN !== NaN. NE2 covers a specific PHS numeric promotion and exact-kind comparison. |

[ECMAScript abstract operations](https://262.ecma-international.org/16.0/#sec-abstract-operations), [PHS evaluation and truthiness](../../expression_evaluation.md).

## ECMAScript expressions and calls ledger

| Clause | Author-visible behavior | Audit disposition |
|---|---|---|
| 13.1–13.2 | This, literals, arrays with elisions, object literals, template expressions and regexp literals | A02/A04/A06/A11/A20. L1–3 cover basic text. Tagged expressions have a magenta comparison. LX9 covers a regex literal and selected early errors. The object spread ledger verifies copied keys, getter effects and failure. The array ledger verifies elision, traversal and length mutation. The arrow receiver ledger covers lexical capture and value binding. |
| 13.3.2–13.3.8 | Member reads, `new`, call receivers, `super` and spread arguments | A06/A07/A12–A13. A22a–b checks bounded PHS vector unpacking. JS call-site receiver rules differ from stored PHS callback behavior. Super-property and constructor paths need separate dispositions. |
| 13.3.9–13.3.10 | Optional chains and dynamic import | A09/A17. OP1 checks skipped argument evaluation for PHS and JS. Dynamic import entails module loading and asynchronous completion. [Import-call evaluation and attributes](#ecmascript-import-call-evaluation-and-attributes). |
| 13.4–13.7 | Updates, unary delete/void/typeof, await and exponentiation | A05/A09/A16. S1 checks direct await. Operand type guards, deletion side effects and numeric exponentiation still need specific cases. |
| 13.8–13.13 | Arithmetic, shifts, comparisons, equality, bitwise operators and short-circuiting | A05. E1–2 and NE1–2 cover sequencing and equality. BW1–3 cover fixed-width PHS shifts and precedence. Additional relational coercion cases remain open. |
| 13.14–13.16 | Conditional, assignment and comma expressions, including destructuring and logical compound assignments | A03/A05/A09/A10. OP2 tests one coalescing assignment. B2–3 compare positional destructuring. The destructuring ledger verifies writable assignment targets. The comma-expression ledger distinguishes sequencing, call separators, and loop updates. |

[ECMAScript expressions](https://262.ecma-international.org/16.0/#sec-ecmascript-language-expressions).

## ECMAScript modules and suspension ledger

| Clause | Feature | Audit disposition |
|---|---|---|
| 16.1 | Script instantiation and shared globals | A01/A03. PHS V1 separates explicit global storage from entry-body locals. The lexical binding ledger verifies global names and object properties through classic script evaluation. |
| 16.2.1, 16.2.3 | Static module linkage, named/default imports and exports, indirect reexports | A17. PHS M1 verifies an import alias and recovery after a source rename. JS additionally publishes a set of exports that clients can import. NI4 verifies alias visibility and NI5 verifies the forwarding façade after rejecting an explicit re-export spelling. |
| 9.1.1.5, 10.4.6 | Read-only import binding tracking an exported variable, and module namespace object | A03/A17/A20. Node observed the live value after updating it in the exporter and rejected assignment through the import. Dynamic import observed the same exported object identity. PHS import aliases refer to declaration identities, and the compared PHS global slice defers direct writes. |
| 16.2.1.6 | Module cycles, asynchronous evaluation and top-level await | A16/A17. Node waited for a provider's top-level await before running the importing module. PHS S1 verifies top-level await in an explicit program entry. NI4 and RC3 distinguish reciprocal function linkage from cyclic value initialization. A suspended dependency module is a separate requirement. |
| 13.3.10, 16.2.1 | Dynamic import, host resolution, module namespace completion | A16/A17. Node dynamically imported the already evaluated module and saw the current exported value. The PHS project source inventory is known during preparation. |
| 15.5–15.7, 27.1–27.6 | Generator, promise, async function and async generator protocols | A11/A16. G2 and SG1 verify synchronous PHS yield. S1 verifies direct await. A Node async generator with await ran its finally after a for-await break. PHS generators defer async waiting and exception regions. |
| 27.2.1.3, 27.2.2.2 | Thenable lookup and deferred hook invocation | The magenta thenable case verifies synchronous getter lookup, asynchronous invocation of the hook and rejection when the getter throws. PHS direct await requires an async declaration and does not adopt an arbitrary value. |
| 27.2.2.1, 27.7.5 | Await continuation and promise reaction | Node verified continuation after the caller for both fulfillment and rejection in the thenable probe. S1 verifies direct PHS await without specifying an ECMAScript job queue. |
| 9.5, 27.2.1.9 | Job scheduling and host rejection notification | Further job interleavings remain open. The notification hook connects to host policy and needs a host-specific disposition separate from language promise rejection. |

[ECMAScript module semantics](https://262.ecma-international.org/16.0/#sec-modules), [Control abstraction objects](https://262.ecma-international.org/16.0/#sec-control-abstraction-objects), [PHS module and namespace contract](../../namespaces_v0_2.md), [PHS generator limits](../../generators_v0_2.md).

## ECMAScript lexical forms and collection representation

| Clause | Feature | Audit disposition |
|---|---|---|
| 12.1–12.2 | Unicode source and whitespace classification | A02. LX3 distinguishes source identifier admission. Remaining Unicode whitespace classes require separate checks. |
| 12.3 | Line terminators in source text | LX8 verifies line breaks in returns and calls. CRLF before an explicit terminator was also accepted. The Unicode token ledger verifies U+2028 and U+2029 at restricted productions and inside a string. |
| 12.4 | Line and block comments | LX2 verifies the PHS token boundary and compares termination. LX10 verifies the multiline comment's effect on a restricted throw production. |
| 12.5 | Hashbang | LX8 compares accepted first-line spelling and rejected mid-file placement in Node. PHS consumes the mid-file text as a hash comment. Interpreter launch by the host is outside the parser check. |
| 12.6–12.7 | Identifier and keyword tokens | LX3 and LX5 cover normalized spellings and selected keyword positions. The Unicode token ledger verifies escaped binding identity and keyword restrictions. |
| 12.10 | Automatic semicolon insertion and restricted productions | LX8 verifies the return and call cases. PHS requires the statement terminator in the tested echo form. The cases below verify three other restricted productions. |
| 12.4, 12.10, 14.14 | Throw after a multiline comment | LX10. Node rejected the throw when the intervening block comment contained a newline. PHP and PHS preserved the exception. |
| 12.10, 13.4 | Postfix update split by a newline | Node interpreted `x` followed by a newline and `++y;` as separate statements. Branch-local PHS kept a split `$x` and `++;` together as a postfix statement. With the extra operand `$y` instead of the terminator, PHS expected a semicolon. |
| 12.10, 14.8–14.9 | Break or continue target on another line | The Node nested-loop check observed an unlabeled inner break after a newline before the outer label. PHS kept an explicit numeric level across the newline and exited both loops. Continue follows the corresponding ECMA restriction and is reference-based here. |
| 12.8–12.9.4 | Lexical reserved words, numeric and string literal families | A02/A04. LX1, LX5 and LX7 cover selected keywords, prefixes, separators, exponent notation and suffix rejection. L1–4 cover text and interpolation. Legacy octal literals and escapes are checked in the annex ledger below. |
| 12.9.5, 13.2.7 | Slash token context and regex literal early errors | LX9 verifies slash as division, valid regex literal admission in Node and early errors for malformed patterns and duplicate flags. PHS rejects the literal form even for a valid pattern. |
| 22.2 | Regex pattern matching and result protocols | The regular-expression ledger tracks grammar, state and observable matching behavior. Standalone matching helpers and method catalogs remain in the helpers pass. |
| 12.9.6, 13.2.8.3 | Raw and cooked template segments | Node observed a literal backslash-n in the raw segment and a newline in the cooked segment. L1 and L4 cover PHS interpolation. The PHS registered-provider protocol takes source bytes and capture offsets instead of paired string segments. |
| 13.2.8.1 | Malformed template escape handling | Node accepted the tested malformed escape at a tagged site, with an undefined cooked segment and retained raw text. The same escape without a tag failed source parsing. Ordinary PHS literals have their own escape rules; the tag/backtick spelling is rejected. |
| 13.2.8.4 | Frozen template objects and identity per literal site | Node verified reuse across evaluations of one site and a distinct object at a second identical-looking site. PHS exposes an opaque build-time site hint to a provider, a different guarantee from runtime object identity. |
| 10.4.2, 13.2.4, 23.1 | Array index definition, length mutation, holes and spread | A11. CV1 verifies PHS dense vector bounds. Node observed a JS sparse hole as absent to membership and readable as undefined. Spreading retained the index count. |
| 10.4.5, 23.2, 25.1–25.3 | Integer-indexed objects, typed arrays, buffers and views | A11/A19. Node observed uint8 normalization of 257 to 1 and ignored a write beyond the view. PHS N1 and CV1 check different range and bounds policies. The buffer-state ledger below covers checked resize, view recovery, byte order, detach and shared growth. Shared synchronization is addressed separately. |
| 24 | Key normalization, iteration, set uniqueness and weak collection semantics | A11/A14. H1–2 and the coercion ledger cover exact keys, iteration and Map key equality. Object-key identity is verified below. Removal timing remains deliberately unasserted under the ECMAScript processing model. |

[ECMAScript lexical grammar](https://262.ecma-international.org/16.0/#sec-ecmascript-language-lexical-grammar), [Array objects](https://262.ecma-international.org/16.0/#sec-array-exotic-objects), [Typed arrays](https://262.ecma-international.org/16.0/#sec-typedarray-objects).


## ECMAScript accessor and descriptor ledger

| Clause | Feature | Evidence and PHS comparison |
|---|---|---|
| 10.1.8 | Getter lookup and inherited receiver | Node inherited a getter that used the child's base value. The read executed the getter. PHS P3 verifies an explicit typed computation using a method call. |
| 10.1.9 and 13.15 | Inherited getter-only write | The ordinary setter operation returned false. Non-strict assignment made no change, and strict assignment threw. Neither ran the getter nor created an own field. PHP's virtual getter-only property also rejected assignment. |
| 10.1.6–10.1.10 | Own definition versus assignment and deletion | Explicitly defining an own property on the child shadowed even a nonconfigurable inherited accessor. Redefining or deleting the accessor on its declaring object failed. |
| 10.1.9.2 | Inherited setter receiver | A setter defined on the prototype was called with the child as its receiver. Its write created state on the child. PHS owner-only field writes and typed methods express access through declared members. |

[ECMAScript ordinary object internal methods](https://262.ecma-international.org/16.0/#sec-ordinary-object-internal-methods-and-internal-slots), [Executed comparisons](cases.md#computed-reads-and-write-admission).


## ECMAScript shared-memory operations

| Clause | Feature | Disposition |
|---|---|---|
| 25.2 and 29 | SharedArrayBuffer backing storage across agents | CT3 ran two Node workers over the same backing slot. Construction and transport of workers use the Node host API. PHS CT2 verifies exclusive segment admission over a different storage policy. |
| 25.4 | Atomic read-modify-write and load | CT3 verifies fetch-and-add and final load. A separate probe verified compare-exchange returning the prior value on success and on mismatch. |
| 25.4 | Atomic width and index admission | Node observed Uint8 wraparound on atomic add, rejected Float32Array and rejected an out-of-range index. A Uint8 view was valid for add but rejected by wait. Other integer and BigInt widths remain reference-based. |
| 25.4 | Synchronous wait results | A nonmatching value returned `not-equal`. A matching value and zero timeout returned `timed-out`. Blocking in browser agents remains a host-specific issue. |
| 25.4 | Asynchronous wait results | Node observed both immediate values and promises. A nonzero timeout completed an enqueued wait with `timed-out`. |
| 25.4 | Notifications and condition rechecks | Two waits registered in order. Each notification with count one selected one waiter. A separate wakeup succeeded without writing a new value to the slot. |
| 25.4 and 29 | Shared-memory ordering | The tested operations provide observed atomic results. The reference specifies memory ordering and permitted observations across agents. These remain reference-based except for the explicit shared counter and wait cases. |
| 29 | Non-atomic shared-memory observations | Mixed atomic and non-atomic accesses, races and allowed executions remain reference-based here. The test makes no claim about reordering or torn values. |

[ECMAScript structured data](https://262.ecma-international.org/16.0/#sec-structured-data), [ECMAScript memory model](https://262.ecma-international.org/16.0/#sec-memory-model).


## PHP lazy objects

| Feature | Disposition |
|---|---|
| Ghost allocation and nominal identity | PHP 8.5.7 created a lazy ghost recognizable as its declared class without running its initializer. The branch-local PHS reflection construction spelling was rejected. See the unscored design. |
| Ordinary state access and shared aliases | PHP's first property read initialized through either alias, and both observed the result. The PHS probe used a method with explicit owner state and left it visible at the call site. |
| Failure and retry | PHP left the ghost marked uninitialized after the callback threw and retried on the next observation. An authored PHS method used an explicit ready bit and set it only on success. |
| Proxy substitution and identity | PHP returned a distinct backing object after first state access. The proxy kept its own identity, and a write through it was visible on both the backing object and a prior proxy alias. |
| Invalid backing object and retry | PHP raised `TypeError` when the factory returned an incompatible class, kept the proxy uninitialized, and accepted a valid backing object on retry. |
| Property-specific bypass | A reflected raw write seeded the ghost's integer field without triggering initialization. Accessing that field left the initializer untouched. Accessing the other field ran it and preserved the seeded value. |
| Default serialization | Serializing the tested uninitialized ghost ran its initializer and included the initialized value. |
| Skipping initialization during serialization | With `SKIP_INITIALIZATION_ON_SERIALIZE`, serialization included the preseeded field without running initialization. The ghost stayed lazy. |
| Virtual hook without backing-state access | Reading a constant-valued virtual getter left the ghost lazy. The hook did not touch initialized or uninitialized object storage. The PHS property-access cases cover authored access policy independently of engine-managed laziness. |
| Raw read and property discovery | `ReflectionProperty::getRawValue()` ran the initializer for a still-lazy stored property, even after a different property had been seeded. `ReflectionObject::getProperties()` also initialized a separate ghost. |
| Property presence and removal | Both `isset` and `unset` triggered initialization on fresh ghosts. After `unset`, the property no longer tested as set. |
| Inspecting current property storage | Casting a ghost to an array before initialization returned just the preseeded field and left the object lazy. This was an observation of current storage. |
| Bypassing every stored property | Marking both stored properties non-lazy left no lazy state to initialize. The ghost exposed the default value and the callback count stayed unchanged despite a virtual getter on the class. |
| Proxy cloning | Cloning forced lazy proxy initialization. The clone hook incremented the cloned backing value to 43. The original backing value stayed 42 after mutation through the cloned proxy. |
| Rollback scope | A throwing ghost initializer set a field to 10 and incremented an external count. It saw the restored default 42 on retry, while the external count preserved the first attempt. The existing PHS explicit-ready method gives the owner control of retry. It does not imply automatic rollback of field writes. |
| Ghost destruction depends on initialization | Releasing a fresh ghost did not call its destructor or initialize it. Reading the same property on a second ghost initialized it, and releasing that ghost called the destructor once with the initialized value 42. |
| Reset preserves the identity seen by aliases | Resetting an ordinary object to a lazy ghost called the destructor with the old value 7. A preexisting alias kept strict identity and observed the lazy state. Reading through that alias initialized the object to 42, and final release called the destructor again with 42. |
| Reset suppression and the proxy backing object | Resetting an ordinary object to a proxy with `SKIP_DESTRUCTOR` suppressed cleanup of its old state. After the proxy initialized, resetting it to a ghost with the same flag detached its sole backing instance and ran that instance's destructor. |
| Initialized proxy with an externally retained backing object | Explicit initialization returned the real instance, distinct from the proxy. Releasing the proxy left the real instance alive. Releasing the final backing alias ran its destructor once. PHS U4 provides a comparable last-owner release control without proxy forwarding. |
| Reset of an already-lazy object | Resetting a ghost before it initialized raised `ReflectionException` and left the original initializer available to a later property read. Separate PHP 8.5.7 controls caught ordinary Error for a reset during initialization and for a reset during by-reference property iteration. The first initializer then finished and returned 42. The second object retained its previous value 7. |
| Reset scope across inherited and final storage | Resetting a child instance as a ghost through reflection of its base left the child-only field at its prior value 13. Reading that field preserved laziness. Reading the base field ran the new initializer and returned 42. A final class’s initialized readonly field also retained 13 across ghost reset and reading it did not initialize the other field. PHS's authored destructor contract governs cleanup at lifetime end, with no reset demonstrated in the existing design comparison. |
| Serialization hook can trigger initialization despite the skip flag | With `SKIP_INITIALIZATION_ON_SERIALIZE`, a ghost's `__serialize()` read its stored integer and triggered initialization. The serialized value was 42. The earlier seeded-field example had no state-reading hook. |
| Debug hook can trigger initialization | `var_dump()` called `__debugInfo()`. Its read of the stored integer triggered initialization and the ghost was initialized after the dump. |
| Protocol iteration without observing stored state | A ghost implementing `IteratorAggregate` yielded a fixed key and value from `getIterator()` and remained lazy. The protocol implementation did not access the stored property. |
| Initializer capture release after success | The ghost's callback was the sole strong owner of a captured object after the local was unset. A weak observer saw it before the first property read and saw it disappear after initialization returned 42. |

[PHP lazy object lifecycle](https://www.php.net/manual/en/language.oop5.lazy-objects.php), [PHP ghost construction](https://www.php.net/manual/en/reflectionclass.newlazyghost.php), [PHP proxy construction](https://www.php.net/manual/en/reflectionclass.newlazyproxy.php), [Executed cases](cases.md#lazy-proxy-identity-and-initialization-bypass), [Reset to ghost](https://www.php.net/manual/en/reflectionclass.resetaslazyghost.php), [Reset to proxy](https://www.php.net/manual/en/reflectionclass.resetaslazyproxy.php), [PHS destructor contract](../../destructors_v0_2.md).


## PHP release-sensitive call syntax

| Feature | Disposition |
|---|---|
| Pipe operator | Executed in PHP 8.5.7. The magenta comparison verifies left-to-right callable stages and equivalent explicit sequencing in PHS. |
| Partial application placeholders | Outside the 8.5 baseline. PHP's manual assigns the syntax to 8.6, and the installed 8.5 parser rejected it. A typed PHS closure can explicitly capture a supplied argument. |
| First-class callable and static closure expressions in constant contexts | RC5 verifies static block closures and first-class callables in PHP 8.5 constants, a callable-valued attribute argument, static arrow rejection and the PHS callable constant boundary. |
| Casts in constant contexts | PHP 8.5.7 admitted casts in a global constant, typed class constant, property default and parameter default. A cast around an ordinary call still failed constant-expression admission. RC6 records the tested PHS rejection and Rust control. [Execution evidence](cases.md#casts-in-constant-expressions). |
| Unused-result diagnostic and intentional discard | PHP 8.5.7 warned at runtime for `#[NoDiscard]` with a bare call, accepted `(void)` and assignment without that warning, and preserved the attribute through trait composition. Marking only the interface method did not warn. [MP7 evidence](cases.md#declaring-that-a-call-result-should-be-used). |
| Clone with field modifications | R7 verifies the PHP 8.5 clone hook runs before overrides and compares readonly copy construction in PHS. PHP 8.5.7 also verified override visibility, ordered partial effects and numeric-key handling. [Override controls](cases.md#php-clone-overrides-visibility-and-partial-effects). |
| Attributes on non-class constants | PHP 8.5.7 emitted a deprecation diagnostic on a direct read and a dynamic read of an attributed global constant. Reflection enumerated the attribute. An attribute on one declaration containing two constants failed compilation. |
| Static setter visibility | Owner writes and global reads succeeded. External and descendant writes failed for a private setter. PHS rejects a private setter on a static field. ST5 verifies an explicit reader over private static storage. |
| Override on properties | PHP 8.5.7 admitted the marked child property with a same-name parent property. Renaming only the parent caused a diagnostic at the child. PHS rejected the tested marker on a property. |
| Final promoted property | PHP 8.5.7 initialized a final field from a promoted constructor parameter and rejected a child redeclaration. IC8 verifies that separate PHS declarations preserve the required argument and reject inherited field redeclaration. [Property controls](cases.md#php-property-declaration-controls). |
| Delayed target validation | Applying `NoDiscard` to a constant normally failed compilation. With `DelayedTargetValidation`, the constant loaded and reflection could enumerate the marker. Instantiating that marker raised the target error. The delay did not suppress the separate check that an `Override` method has a matching parent. [Attribute controls](cases.md#php-global-constant-attributes-and-delayed-validation). |

[PHP 8.5 release](https://www.php.net/releases/8.5/en.php), [PHP partial application](https://www.php.net/manual/en/functions.partial-application.php).

## ECMAScript weak-reference ledger

| Clause | Feature | Audit disposition |
|---|---|---|
| 7.2.6 | Weak target admission | Node accepted an object and a fresh symbol and rejected a registered symbol and a number. The PHS ownership probe uses a typed shared record. |
| 9.10–9.11, 26.1 | Weak reference observation and kept-alive interval | Node returned the original value after the local was cleared and GC was requested in the same synchronous script. The spec keeps a newly referenced or successfully dereferenced target alive until the kept-alive set is cleared. PHS U2 expired on the final owner release in the probe. |
| 24.3–24.4 | Weak collections | Node verified that two equal-looking objects are distinct WeakMap keys. Weak collection membership is identity-based and the key set is not enumerable through the collection interface. WeakSet uses the same weak target admission rule. |
| 26.2.3.2–26.2.3.3 | Held values and unregister tokens | Node rejected registration where the held value was the target itself. Unregistering the token succeeded once and then reported no matching registration. |
| 9.12–9.13, 26.2 | Scheduling and delivery of finalization | The specification permits cleanup to be delayed or omitted. The audit makes no assertion about eventual collection or callback delivery. PHS Y1 checks deterministic cleanup on the tested scope exit. |

[ECMAScript target admission](https://262.ecma-international.org/16.0/#sec-canbeheldweakly), [Weak collections](https://262.ecma-international.org/16.0/#sec-weakmap-objects), [Weak references and finalization](https://262.ecma-international.org/16.0/#sec-weakref-objects), [Execution notes](cases.md#weak-observation-and-finalization-in-javascript).

## PHP method and property variance

| Feature | Evidence and PHS comparison |
|---|---|
| Parameter contravariance and return covariance | J5 and J6 compare both directions on methods. The branch also ran a covariant interface result and a contravariant interface input through interface-typed callers. |
| Covariant get-only requirement | PHP 8.5.7 accepted a stored `Token` property for an interface requiring a getter returning `Node`. PHS rejected the interface property declaration. A covariant method result passed. |
| Contravariant set-only requirement | PHP accepted a stored `Node` property for an interface requiring a setter accepting `Token`. PHS expressed the write as a method and accepted the wider implementation input. |
| Invariant read-write requirement | PHP rejected narrowing the stored property type when the interface required both reading and writing. Consumers of the interface can supply any value of the declared type. PHS can state separate method signatures for the read and write operation. |

[PHP variance](https://www.php.net/manual/en/language.oop5.variance.php), [Execution notes](cases.md#one-way-property-contracts).

## PHP called-class behavior

| Feature | Evidence and PHS comparison |
|---|---|
| Forwarding and explicit reset | ST3 compares `self::`, `static::` and an explicit base class name. Both compilers printed `221` for direct, forwarded and reset calls. |
| Called-class construction | A shared factory with `new static()` used the child's constructor in both languages. Adding a required child parameter made the PHS demanded factory fail during preparation. PHP raised `ArgumentCountError` when the stale factory call ran. |
| Runtime class inside an instance method | PHP selected the subclass static method for `static::tag()` in an inherited instance method. PHS requires a called type in a static method for this form. |

[PHP late static bindings](https://www.php.net/manual/en/language.oop5.late-static-bindings.php), [Called-class probes](cases.md#forwarding-the-called-class).

## ECMAScript legacy syntax and annexes

Node v22.23.1 ran the same source in a non-strict CommonJS script, a CommonJS script prefixed with `"use strict"`, and an ES module. The PHS comparisons used the checkout launcher.

| Clause | Feature | Disposition |
|---|---|---|
| A, C, E, F | Grammar summary, strict-mode summary and edition change notes | Informative cross-checks. Use each owning normative clause to assign admission and behavior. |
| 12.9.3 | Legacy leading-zero octal | Node printed 8 for `010` only in the non-strict script. PHS printed 10 for `010` and 8 for `0o10`, consistent with LX1. |
| 12.9.4 | Legacy octal string escape | Node decoded `"\141"` as `a` only in the non-strict script. PHS diagnosed an unsupported double-quoted string escape. |
| B.1.1 | HTML-style comments | `<!--` and a line-leading `-->` acted as comments in both tested scripts and failed in the module. PHS rejected the opener at the first token. |
| B.1.2 | Legacy regular-expression grammar | `/\q/` matched `q` in all three modes. `/\q/u` failed in all modes. This boundary follows the regex flag, independently of script strictness. PHS rejects authored regex literals in LX9. Other legacy regex grammar branches remain open. |
| B.2 | Legacy methods on built-ins | Standalone library methods belong to the helpers pass. Legacy regex syntax remains in the preceding language row. |
| B.3.1 and B.3.3 | Labelled function and function as a bare if body | Both parsed and exposed a callable name in the tested non-strict script. Both failed under strict script and module parsing. The PHS block-function test below verifies a related declaration boundary. |
| B.3.2 | Block-function alternate binding | A function inside a true if block was callable outside the block in the non-strict script. The name was absent outside the block in the strict script and module. PHS rejected the nested function declaration. |
| B.3.4 | Variable in a catch block sharing the catch name | A simple catch binding allowed a same-name `var` in all three Node modes. The corresponding destructured binding rejected it. The outer `var` remained undefined in the simple case. |
| B.3.5 | Initializer in a for-in head | `for (var key = "start" in {}) {}` printed `start` in the non-strict script and was rejected in the strict script and module. PHS trials here cover literals and block functions. |
| B.3.6–B.3.8, D | Legacy host slots, opt-in hooks and host layering | HTML legacy objects and the host's scheduling and private-element checks are host-dependent. The annex-specific behavior was reference-traced. Ordinary job and private-element semantics remain linked to the module and object ledgers. |
| 13.2.5 | Prototype selection in an object initializer | The literal name `__proto__` selected a prototype in every mode. A computed key of that spelling created an own property instead. Duplicate literal prototype setters failed parsing. This initializer rule is in the main grammar. Prototype selection is outside the project comparison scope. |

[ECMAScript 2025 Annex B](https://262.ecma-international.org/16.0/#sec-additional-ecmascript-features-for-web-browsers), [ECMAScript literals](https://262.ecma-international.org/16.0/#sec-literals), [Object initializer](https://262.ecma-international.org/16.0/#sec-object-initializer).

## PHP reference binding and detachment

| Feature | Evidence and PHS comparison |
|---|---|
| Passing and returning a writable reference | O1 verifies explicit alias binding from a returned PHS reference. O2 and O3 record origin constraints that differ from PHP reference containers. |
| Array copy with reference entries | PHP 8.5.7 copied an array and retained the reference container for the aliased entry. The branch rejected a reference element in a vector literal. Copying a PHS vector of shared handles retained object identity through a different representation. |
| Detaching a name with unset | PHP detached an array entry or local binding without destroying the other aliases. The branch rejected `unset` on a native local alias. |
| Rebinding and lifetime | A second PHS `=&` declaration of the same local was rejected as a duplicate. WT1 checks lexical writable-traversal lifetime and the corresponding lingering PHP foreach alias. |
| Typed property reached through a reference | PHP refused a string written through an alias to an integer property. PHS's reference binder checks exact storage type and permission at the source call or declaration. |
| Multiple typed properties in one reference set | PHP 8.5.7 joined an `int or string` field with an `int or float` field at integer 7. A write of 42 reached both. Writing digit text failed with `TypeError` and both properties retained 42 because the allowed representations disagreed. PHS O1 binds one eligible slot with its declared type. |
| Removing a typed source changes the remaining write rules | Unsetting the float-or-integer property allowed the surviving alias to store the digit text as a string. Removing the other property then allowed an array through the alias. This is PHP reference-set membership, distinct from PHS lifetime and permission checks on one origin. |
| Nullable and required uninitialized properties | Binding a reference initialized a nullable property to null. The same operation on an uninitialized non-nullable integer property raised `Error`. PHS IC5 checks a required field along normal constructor exits. |
| Alias returned by magic access | After explicitly unsetting a declared integer property, PHP's reference-returning getter lent a separate untyped slot. The alias could write text. A new read through the declared integer property then failed its type check. Attempting to take a reference to the never-initialized integer property raised `Error` before the getter ran. |
| By-value parameter with a nested reference | A copied array parameter containing a reference to a caller's scalar still updated the scalar when the callee incremented that entry. PHS's by-value collection contract specifies independent container storage. The existing native vector probe rejected reference elements. |
| Rebinding a reference parameter | PHP 8.5.7 rebound the local parameter name to another caller slot. The original slot stayed 7 and writing through the parameter changed the second slot to 42. The corresponding PHS rebinding spelling reported a duplicate parameter name. |
| Passing a reference-returning call directly | PHP forwarded the returned alias to a second writable parameter and incremented the original from 7 to 8. PHS required stable named storage at the second call. Binding the returned alias to a named local first ran and also produced 8 in both entry modes. [O6 execution](cases.md#passing-a-returned-reference-through-a-named-alias). |
| Copy versus alias on a returned reference | Ordinary PHP assignment copied the value returned from a static local. Explicit reference assignment retained the alias, changing the stored value without changing the prior copy. PHS O1 exercises the explicit alias in the caller's slot case. The attempted PHP-style static local declaration failed in the PHS control. |
| Implicit creation of referenced storage | In PHP, an empty by-reference function created an absent array entry and an undefined variable, both initialized to null. The PHS writable call with an undeclared name failed before execution. |
| Function-local rebinding after a global import | PHP `global` bound a local name to the global slot. Rebinding that local name to another global only redirected writes inside the function. The original global stayed 7. PHS globals and reference origin checks have separate declaration and storage rules. |
| Rebinding through the global table | Binding one named `$GLOBALS` entry to another made a later write through the first global visible through the second. This changed the global binding itself. The PHS control did not demonstrate an equivalent runtime global binding table. |

[PHP passing a reference](https://www.php.net/manual/en/language.references.pass.php), [PHP returning a reference](https://www.php.net/manual/en/language.references.return.php), [PHP typed-property RFC](https://wiki.php.net/rfc/typed_properties_v2#references), [PHP reference behavior](https://www.php.net/manual/en/language.references.whatdo.php), [PHP unsetting references](https://www.php.net/manual/en/language.references.unset.php), [PHS reference safety](../../native_reference_safety.md), [Execution notes](cases.md#php-reference-containers-in-copied-arrays).

## ECMAScript buffer-state ledger

| Clause | Feature | Audit disposition |
|---|---|---|
| 25.1.6.6 | Resize and maximum byte length | Node v22.23.1 shrank and grew a bounded resizable buffer. A resize beyond the maximum threw. The newly restored byte positions read zero. |
| 10.4.5, 23.2 | Fixed and length-tracking views | The tracking view shrank with the buffer. The fixed view became out of bounds, returned undefined for indexed reads and rejected a bulk write. It became usable again after regrowth. PHS CV1 checks its dense index behavior separately. |
| 25.1.6.8–25.1.6.9 | Transfer out of a buffer | The executed fixed-length transfer preserved the remaining data and detached the source. Its existing DataView retained the same buffer identity, and reading the view's byte length failed. The ordinary resizable transfer variant is reference-based. |
| 25.2.4 | Growable shared backing | Growth of a growable shared buffer updated a length-tracking view. Shrink was rejected. Cross-agent memory ordering is addressed in the shared-memory ledger. |
| 25.3 | DataView offsets and byte order | Node observed reversed significance when the same byte pair was read with the opposite endianness. PHS byte-width and native representation cases remain separate from this buffer-view API. |
| 23.2 and 25.1 | Snapshot versus aliasing | PHS verified that a copied vector remained separate while a second shared owner handle saw the updated field. ECMAScript's tested views shared backing storage and observed resize through their respective bounds rules. |

[ECMAScript view bounds](https://262.ecma-international.org/16.0/#sec-isarraybufferviewoutofbounds), [Array buffers](https://262.ecma-international.org/16.0/#sec-arraybuffer-objects), [Shared buffers](https://262.ecma-international.org/16.0/#sec-sharedarraybuffer-objects), [Execution notes](cases.md#resizable-buffers-and-live-views).

## ECMAScript regular-expression ledger

| Clause | Feature | Evidence and disposition |
|---|---|---|
| 12.9.5, 22.2.1 | Literal admission and grammar errors | LX9 verifies a source-time grammar boundary. A named capture literal failed as PHS source, while the same characters in a PHS string were accepted as text. |
| 22.2.1–22.2.2 | Captures, named groups and backreferences | Node observed a present named group, an absent optional group and a successful named backreference. The `d` flag exposed spans, with an absent span for the unmatched group. |
| 22.2.1–22.2.2 | Assertions and pattern choice | A lookbehind observed the previous character. The tested greedy and lazy repetitions returned different lengths. The [assertion and repetition ledger](#ecmascript-regex-assertion-and-repetition-interactions) records separate controls for nesting, captures and repetition. |
| 22.2.1–22.2.2 | Flag-sensitive anchors and dot | The tested `m` mode recognized a line start after a newline, and `s` allowed dot to consume a newline. Without the respective flags those matches failed. |
| 22.2.1–22.2.2 | Unicode pattern modes and set operations | A one-dot anchored pattern matched an astral code point only in the Unicode-aware probe. Node verified a Unicode property escape, an intersection in `v` mode, Unicode case folding for the Kelvin sign, and rejection of combined `u` and `v`. |
| 22.2.7 | Indexed match state | Global matching searched from `lastIndex`, advanced on success, and reset on failure. Sticky matching required a match at `lastIndex`. Match result offsets were UTF-16 code-unit indices, including under the indices flag. |
| 22.2.6.9, 22.2.7.2–3 | Empty matches and cursor ownership | The [cursor ledger](#ecmascript-regex-flags-and-match-cursors) distinguishes direct execution, global enumeration, Unicode advancement, sticky stopping and byte offsets. |
| Annex B.1.2 | Legacy escapes and pattern grammar | A legacy identity escape matched its character. The decimal-like escape `\8` was accepted without Unicode mode and rejected with `u`. The [legacy regex ledger](#ecmascript-legacy-regex-grammar) verifies additional Annex B grammar branches. The standalone regexp method catalog belongs to the API pass. |

[ECMAScript regular-expression objects](https://262.ecma-international.org/16.0/#sec-regexp-regular-expression-objects), [Execution notes](cases.md#regexp-pattern-grammar-and-match-state).

## PHP scalar strictness at file boundaries

| Feature | Evidence and PHS comparison |
|---|---|
| Caller-controlled scalar argument admission | A PHP 8.5.7 caller without `strict_types` passed digit text to an integer parameter, regardless of the provider's directive. A strict caller rejected that input with `TypeError`. D4 verifies PHS source rejection of a direct textual argument. |
| Provider-controlled scalar return checks | Returning digit text from an integer function succeeded in a coercive provider and failed in a strict provider. The caller was unchanged. |
| Integer-to-float exception | PHP accepted an integer at a floating parameter even with strict mode enabled. PHS also accepted the tested integer argument to a floating parameter, and its distinct floating-to-integer call control truncated the positive fractional value. |

[PHP type declarations and strict typing](https://www.php.net/manual/en/language.types.declarations.php#language.types.declarations.strict), [Execution notes](cases.md#numeric-text-at-a-typed-call-boundary).

## ECMAScript line-terminator restrictions

The JavaScript examples ran on Node v22.23.1. The PHS return, increment and throw comparisons ran together through the branch-local launcher. LX8 already scores return and call continuation.

| Restricted boundary | Evidence and PHS disposition |
|---|---|
| Return operand through a comment | A block comment containing a line break between `return` and `42` yielded `undefined` in JavaScript. PHS returned 42 with the same comment placement. |
| Throw operand | Splitting `throw` from `new Error("x")` produced a JavaScript syntax error. PHS accepted the split before `new Exception("x")` and reached the catch body. |
| Postfix update | With initial values 1 and 7, JavaScript interpreted `a` followed on the next line by `++b` as two statements, leaving 1 and 8. PHS bound `$a` followed on the next line by `++;` to the same postfix expression, leaving 2 and 7. [LX11](report.md#statement-boundaries) compares the equivalent JavaScript compound assignment. |
| Label operand | A line break between `break` and the outer loop's label took the unlabeled branch in JavaScript. A split `continue` used the inner loop and produced 24 in the trace, while `continue outer` kept together produced 2. PHS accepted a newline before the numeric operand in `continue 2;` and produced 2. A label-specific PHS equivalent remains unverified. |
| Yield operand and delegation | The tested JavaScript generator yielded `undefined` when `yield` and its operand were separated. The reference also restricts placement of the delegation star. PHS SG1 verifies keyed emission, while SG2 covers the tested delegation boundary. |
| Arrow delimiter | JavaScript rejected a line break between the parameter and `=>`. PHS arrow closures require their own callable syntax. A PHS closure with an explicit result type accepted the split and returned 7. |
| Async method prefix | The tested JavaScript class interpreted a newline after `async` as separating a field from an ordinary method. PHS async methods have explicit declaration syntax. Split-modifier admission remains unverified here. |
| Async arrow with a bare parameter | With a local named `async` holding 7, splitting after `async` bound the destination to 7 and left an ordinary arrow as a separate expression statement. PHS's typed arrow starts with `fn`. |
| Async arrow with parenthesized parameters | Splitting after `async` before the opening parenthesis, or between the closing parenthesis and arrow, was rejected in Node. The PHS `fn(): int` control accepted a newline before `=>` and returned 7. |
| Async free-function prefix | Splitting between `async` and `function` separated an ordinary expression from a synchronous function declaration. The branch-local PHS split preserved the async function and its awaited result 42. |
| Async generator declaration and method prefix | The split before `function*` produced a synchronous generator declaration after a separate expression. A split before the generator star in a class separated a field from a synchronous generator method. Both generators yielded 42 synchronously. PHS SG5 records the rejected combined async generator declaration. |
| Delegation star and delegated operand | Node rejected a newline between `yield` and the star. A newline after the star still delegated and produced 42. PHS SG2 already covers the delegation gap, while a split before a plain PHS yield operand produced 8. |

[ECMAScript restricted productions](https://262.ecma-international.org/16.0/#sec-syntactic-grammar), [Automatic semicolon insertion](https://262.ecma-international.org/16.0/#sec-automatic-semicolon-insertion), [LX8 and generator cases](report.md).

## PHP object cleanup

These dispositions distinguish loss of the last owner, cycle collection and script shutdown. Y1–Y5 cover nested scope exit, explicit destructor calls, construction failure, escaping exceptions and access.

| PHP feature | PHS disposition |
|---|---|
| Last reference and shutdown | PHP releases ordinary acyclic objects on last-reference loss. The manual leaves shutdown destructor order unspecified. PHS lifetime follows storage representation, and the destructor contract leaves static order across unrelated units unspecified. |
| Base destructor selection | PHP inherits the base destructor when the child lacks its own. A child with its own destructor can explicitly call the base. PHP 8.5 ran a child destructor without invoking the parent automatically. PHS specifies automatic base-subobject cleanup after child cleanup. The branch emitted the child-only destructor control. An authored base destructor stopped lowering at the child record in standalone, default project, explicit IR C++ and resident project checks. The specified base cleanup order remains contract-based. [Focused controls](cases.md#authored-base-destructor-lowering). |
| Object resurrection | A PHP 8.5 destructor stored its own receiver globally. The program read the rescued object's class and later released it. The destructor ran once. PHS's destructor contract preserves the ordinary restrictions on copying or escaping the receiver. Destructor-driven rescue remains unverified in a PHS execution probe. |
| Explicit destructor invocation | PHP permits a public destructor to be invoked as a method. PHS Y2 verified rejection of explicit invocation, leaving cleanup to the owning lifetime. |
| Constructor failure and destination preservation | Y3 covers the completed-resource and unchanged-destination outcomes. PHS's contract omits the incomplete object's destructor body and cleans up members whose construction completed. |
| Exceptions during cleanup | PHP can propagate an exception during ordinary destruction, as exercised in Y4. Its manual describes a fatal error for an exception at script termination. PHS's automatic destructor boundary is nonthrowing. |
| Cycle collection during a fiber | PHP 8.4 and later can run cycle-collected destructors in a dedicated fiber while collection originates inside a fiber. The PHS destructor and ownership contracts specify cleanup for inline, unique and shared ownership. This specialized scheduling comparison is reference-based. |

[PHP constructors and destructors](https://www.php.net/manual/en/language.oop5.decon.php), [PHS destructor contract](../../destructors_v0_2.md), [PHS inheritance contract](../../inheritance_v0_2.md), [Cleanup comparisons](report.md).

## ECMAScript promise jobs and await ordering

Node v22.23.1 ran the traces below. They exercise promise reactions and `await`, without timers or host-specific scheduling APIs. The PHS trace used `./scpp -` and direct calls.

| Scheduling boundary | Evidence and PHS disposition |
|---|---|
| Promise executor versus reactions | A constructor executor appended `executor` before synchronous code appended `sync`. The registered reactions ran afterward. PHS S1 starts a typed child through a direct await. In the added control, parent and child printed `before,child,after,42`. |
| Pending registrations versus an already-queued reaction | Two reactions registered on a pending promise ran in their registration order after the earlier reaction queued on an already resolved promise. Trace prefix: `executor,sync,settled,pending-1,pending-2`. |
| Await on a fulfilled promise | The continuation ran after the previously queued reactions. It still ran before the reaction appended by `settled` because that handler added the later reaction during its own job. Trace suffix: `pending-1,pending-2,await,late`. PHS S2 verifies the restriction on holding a pending task as a first-class local. |
| Thenable getter versus invocation | The getter ran synchronously. Its returned function ran in a later job. Trace prefix: `get,sync,invoke`. The existing magenta example covers this object-protocol behavior, which is outside the PHS direct-call contract. |
| Resolving during thenable adoption | Resolving to 42 from the hook queued the dependent reaction after an already queued peer. Trace included `invoke,peer,value=42`. A later exception in the same hook did not override the resolution. |
| Failing thenable lookup | A getter that threw resulted in a rejected promise. The registered rejection handler observed the getter's error as `reject=getter`. The PHS EX1–EX3 cases cover source exception dispatch and entry-boundary failures separately. |
| Promise job ordering versus host checkpoints | ECMAScript specifies ordering for jobs enqueued through its promise hook. Integration with an embedding's event loop and timer queues is host behavior. The executed probes cover only the promise job order described above. |
| Unhandled rejection reporting | ECMAScript provides the host hook for rejection and later handling. The separate Node control distinguishes a rejection handled during promise jobs from a host report observed before a later callback. It also checks which promise is reported after forwarding. [Rejection checkpoints](cases.md#promise-rejection-tracking-and-node-checkpoints). PHS exception propagation for an awaited typed call is tracked under A15–A16. |

[ECMAScript jobs](https://262.ecma-international.org/16.0/#sec-jobs), [Promise jobs](https://262.ecma-international.org/16.0/#sec-promise-jobs), [Rejection tracking](https://262.ecma-international.org/16.0/#sec-host-promise-rejection-tracker), [PHS async contract](../../async_await.md), [Suspension and exception comparisons](report.md).

## ECMAScript regex set grammar and early errors

These rows extend LX9's authored-literal boundary. The checks parsed each alternative as a literal in its own function body on Node v22.23.1. PHS LX9 rejected an authored slash-delimited regex and accepted corresponding quoted source as ordinary text.

| ECMAScript clause | Evidence and disposition |
|---|---|
| Unicode set subtraction | A `v` class subtracting `[A-Z]` from the ASCII property matched lowercase `a`. The grammar has separate set union, intersection and subtraction branches. |
| String alternatives inside a set | A `v` literal with `\q{ab\|cd}` matched the two-character input `ab`. The class grammar can describe more than one code point per member. |
| Complement of string members | A negated class containing `\q{ab}` failed at parse time. The grammar's early error depends on whether the set can contain strings. |
| Combining set operators | `/[a&&b--c]/v` failed at parse time. Nested classes provide the grammar's explicit grouping boundary. |
| Mutually exclusive Unicode flags | `/x/uv` failed at parse time. The two Unicode modes select different pattern grammar parameters. |
| Duplicate named groups | ECMAScript 2025 permits duplicate names in disjoint alternatives when both groups cannot participate under its static rule. The installed Node rejected both the disjoint and same-path probes. The disjoint form remains specification-only for this baseline. |
| Scoped modifiers | ECMAScript 2025 includes modifier groups for `i`, `m` and `s`. Node 22.23.1 rejected the tested `(?i:a)` literal. Node 24.0.0 accepted scoped modifiers and rejected a suite of invalid modifier groups. [Modifier controls](cases.md#scoped-regex-modifiers-by-node-release). |
| Legacy octal escape | The non-Unicode `\141` control matched `a`. The `u` literal with the same escape failed to parse. |
| Legacy quantified lookahead | The non-Unicode `/(?=a)?a/` matched `a`. The `u` form failed at parse time. This is separate from the semantics of an ordinary lookahead. |

[ECMAScript pattern grammar and early errors](https://262.ecma-international.org/16.0/#sec-patterns), [Legacy pattern grammar](https://262.ecma-international.org/16.0/#sec-regular-expressions-patterns), [PHS authored-literal comparison](report.md#regular-expression-literals).

## PHP magic member dispatch

The PHP 8.5 runtime probe exercised inaccessible and absent member paths. PHS controls used the branch-local launcher.

| PHP hook | Evidence and PHS disposition |
|---|---|
| `__get` | PHP read a private property from outside through the hook, which returned 42. The PHS `__get` method returned 42 when called explicitly. Reading the private property directly failed access checking and an absent field failed resolution. |
| `__isset` and coalescing | PHP called the presence hook for both an inaccessible field and a missing field. Coalescing on the missing field used the fallback. In the separate `empty` control, a present zero called both the presence hook and getter. After removal only the presence hook ran. Both calls returned true. PHS rejected `isset` on a missing declared field even with an authored getter method. |
| `__set` | A chained PHP assignment returned the supplied value 41, while the hook stored 42. A subsequent read invoked the getter and returned 42. Branch-local PHS ran an explicit call to `__set` and diagnosed direct assignment to the missing field. |
| `__unset` | PHP forwarded removal to the hook, which cleared the backing entry for zero. Branch-local PHS ran a direct call to `__unset` and diagnosed `unset` on the missing field. |
| `__call` | PHP passed the unresolved method name and preserved the named key `units` in the argument array. PHS accepted an ordinary explicit call to a method named `__call`, then rejected an authored call to the missing method. |
| `__callStatic` | PHP forwarded the unresolved static name and numeric argument position. A separate call preserved both the spelling `MiXeD` and the named argument key `answer`. Branch-local PHS ran an explicit call to `__callStatic` and diagnosed the unresolved static method. |
| `__invoke` | PHP exposes invocation through an object. The PHS historical-gap check compared explicit callable construction with the rejected nominal invocation spelling. |
| Other object protocol hooks | L4 covers authored string conversion. The PHP manual also defines serialization, restoration and debug hooks. Those remain distinct from the tested member dispatch, with host serialization and debug APIs deferred to the helper pass where applicable. |

[PHP member overloading](https://www.php.net/manual/en/language.oop5.overloading.php), [PHP magic methods](https://www.php.net/manual/en/language.oop5.magic.php), [PHS historical gap reconciliation](php-gap-reconciliation.md), [PHS comparisons](report.md).

## ECMAScript destructuring defaults, keys and rest

Node v22.23.1 and the checkout-local PHS launcher ran the focused probes. The cases distinguish default evaluation, property lookup and iterator consumption.

| ECMAScript feature | PHS disposition |
|---|---|
| Defaults for undefined | A missing or undefined extracted value selects the initializer. The Node probe received 42 for undefined and kept `null` and 0 without evaluating their defaults. PHS rejected the tested positional binding initializer. |
| Computed property key | The Node key callback ran once before the associated default. Branch-local PHS accepted a string literal key in `["key" => $a] = $slots;`, but rejected a call in the same position with a literal-key diagnostic. |
| Repeated key and missing key | PHS bound two locals from the same existing key and printed `42,42`. An absent key failed with `hash_missing_key`. JavaScript property extraction of an absent key can yield undefined, which admits a default. |
| Object rest copy | The Node control retained an own enumerable symbol key and omitted an inherited property and a nonenumerable own property. PHS covered explicit named-key selection in this probe. A computed rest-object operation was outside it. |
| Iterator elision | A Node array pattern skipped binding the second value but advanced the iterator to get the third. PHS rejected the empty positional slot in `[$a,,$c]`. |
| Iterator close after a prefix | A Node generator destructured with `[first]` ran its finally immediately after producing the first value. PHS B2 reads a positional aggregate. G3 separately verifies release of an abandoned temporary cursor. |
| Array rest | A Node pattern `[head, ...tail]` collected the remaining two values and completed the generator. PHS rejected the tested spread target in a positional binding. |
| Nested patterns | JavaScript's binding grammar permits nested array and object patterns. The tested PHS nested positional spelling `[[$a]]` was rejected. Sequential decomposition can retain explicit intermediate types. |
| Writable assignment target and abrupt cleanup | A JavaScript writable pattern assigned 42 to its first local, evaluated the second target’s key before requesting the second item, and invoked the setter. The setter threw and the iterator closed before the catch. PHS rejected a field as a target in the tested flat pattern. |
| Assignment target before extracted accessor | A JavaScript object pattern evaluated its target key, ran the source getter and then wrote through its target setter. The tested PHS keyed pattern selects a source key for a local binder. |
| Short RHS with earlier writes | A JavaScript two-local assignment from a one-item array stored 42 in the first local and undefined in the second. PHS wrote the first local, failed on the second indexed read, and finally observed the previous second value. B4’s explicit arity guard preserves both previous destinations on a length mismatch. |
| Assignment expression result | JavaScript returned the original RHS array by identity after assigning its two elements into fields. PHS rejected the tested destructuring pattern in an echo operand. |


[ECMAScript binding initialization](https://262.ecma-international.org/16.0/#sec-runtime-semantics-bindinginitialization), [ECMAScript destructuring assignment](https://262.ecma-international.org/16.0/#sec-destructuring-assignment), [PHS binding comparisons](report.md).

## ECMAScript private elements and class initialization

Node v22.23.1 ran the class and receiver probes below. Branch-local PHS ran a base private field read through an inherited base method and rejected the tested JavaScript-style static block.

| ECMAScript feature | PHS disposition |
|---|---|
| Lexical private names | The base and derived classes each declared `#tag`. Their own methods read 7 and 42 from the same instance. The PHS control read its declared base private field as 7 through the base method. |
| Brand test inside a declaring scope | The base's `#tag in value` recognized a real derived instance. A prototype-only lookalike passed `instanceof Base` but failed the brand test. PHS K2 uses nominal refinement. This row exercises a separate JS runtime private element test. |
| Missing brand on read | A base method directly reading the lookalike's private field threw TypeError. In PHS the class contract determines whether the authored member access may prepare. |
| Proxy receiver | The tested proxy around the real derived instance lacked the private element. The brand test returned false and direct private access threw TypeError. |
| Non-object brand operand | Passing null to the Node brand test threw TypeError. PHS OP1 separately verifies optional receiver presence and skipped argument evaluation. |
| Instance element timing | The Node trace after entering the child constructor was `before-super,base-field,base-body,child-field,child-body`. PHS IC1–IC5 cover field initialization and construction checks. |
| Static elements and block order | A public static field initializer traced before the static block, which read its value. PHS rejected `class Model { static { ... } }` at the block opener. ST1–ST3 cover other static behavior. |
| Static and instance ownership of private names | JavaScript class evaluation installs class-specific private names and instance elements. PHS access and owner-written storage are specified through field visibility and explicit constructors, as tested in P1–P4 and IC1–IC5. |
| Private static receiver selection | `Child.direct()` returned 42 when the inherited method read `Base.#tag`. An inherited method using `this.#tag` threw on Child, and the brand test accepted Base alone. PHS inherited the method reading `self::$tag`, which returned 42 from either qualifier. An external read failed private access checking. |
| Partially installed private fields after a throw | The first initializer leaked the receiver and installed its field. The next initializer threw. The leaked receiver passed the first brand test, failed the second, and retained the first value 42. The PHS constructor cases verify typed initialization rather than a runtime private field brand. |
| Private declaration and deletion restrictions | Node rejected the same private name declared on both a static and instance field in one class, and rejected deleting a private field. PHS rejected the tested external private-field unset at access checking. |


[ECMAScript class definitions](https://262.ecma-international.org/16.0/#sec-class-definitions), [Private element lookup](https://262.ecma-international.org/16.0/#sec-privateelementfind), [PHS comparison report](report.md).

## PHP asymmetric setter visibility and inheritance

PHP 8.5 and branch-local PHS ran independent class controls. P1 and P4 cover ordinary owner writes and inherited reads.

| PHP guarantee | PHS disposition |
|---|---|
| Public read and private write | Both languages support `public private(set)` for the tested instance field. PHS reports an external write at preparation. |
| Public read and protected write | PHP admitted `public protected(set)` and the derived class wrote 42. The tested PHS declaration failed parsing. A PHS protected method on the declaring class wrote through its public private-set field for a derived caller and rejected the same method call from outside. |
| Redeclaring a private-set field | PHP treats the private-set property as final. Both compilers rejected a child redeclaration in the probe, with PHP naming finality and PHS naming inherited field redeclaration. |
| Redeclaring an ordinary public field | PHP admitted the public redeclaration and used the child initializer. PHS rejected both the plain and private-set redeclarations. PHS's observed inherited-field restriction therefore applies beyond private setters. |
| Asymmetric static property | PHP 8.5 allowed an owner method to increment `public private(set) static int $x` and an external read returned 42. PHS rejected the static declaration with `private(set) requires an instance field`. |
| Writable reference escape through a caller | An external call trying to pass a private-set field by mutable reference failed in both cases. PHP raised an indirect-modification error when executing the call. PHS diagnosed the field at preparation. |
| Setter visibility on a property hook | PHP's setter hook and restricted-setter visibility describe distinct parts of a property declaration. PHS P3 verifies an explicit computed read method and the historical reconciliation records the rejected property hook spelling. |

[PHP visibility manual](https://www.php.net/manual/en/language.oop5.visibility.php#language.oop5.visibility-properties-asymmetric), [PHS inheritance](../../inheritance_v0_2.md), [PHS property comparisons](report.md).

## ECMAScript shared memory ordering

These dispositions distinguish ECMAScript guarantees from observations in Node.js 22.23.1. The PHS controls are CT1–CT3 and the unscored shared-word waiting design.

| ECMAScript rule | PHS disposition |
|---|---|
| Agent-local order | Actions in one agent retain its evaluation order. PHS E1–E2 exercise ordered effects and short-circuiting within one evaluation. |
| Host synchronization | A host can supply synchronization edges for its own events. The Node worker and message API used by the control is a host facility. PHS CT1 instead grants writes to disjoint segments through the native parallel boundary. |
| Matched atomic write and read | A sequentially consistent read that reads from a sequentially consistent write of the same byte range is synchronized with that write. PHS CT3 records the absent tested authored atomic-counter form. |
| Partial overlap and access width | Two operations on overlapping ranges of different widths do not gain that same-range synchronization guarantee from a reads-from edge alone. PHS CT1 concerns overlapping segment grants. Raw byte-range synchronization is outside that probe. |
| Happens-before and publication | Program order and synchronization compose transitively. A writer can store a payload before publishing an atomic flag. The Node control wrote a payload of 42, published the flag, then observed both from the reader. PHS CT1 exposes completed disjoint writes at the parallel call boundary in the tested case. |
| Initialization ordering | Initialization events precede accesses to overlapping ranges under the memory model. PHS V2 checks initialization along authored control-flow paths. That check does not exercise shared byte storage. |
| Coherence and tearing | A shared read is subject to coherence constraints. Where the specification marks a read tear-free, same-range tear-free writes cannot be mixed into that read from multiple sources. CT1 supplies no alternate-width byte view of the written segments. |
| Sequentially consistent read-modify-write | Atomic addition updates a cell indivisibly and returns its old value. The Node control exercised the same cell in two agents and observed a final count of 2. PHS CT3 scores the corresponding authoring operation. |
| Waiter identity | Waits and notifications use the backing data block and byte offset. The Node control observed one pending wait fulfilled as ok after a notification on the corresponding worker view. This is the existing magenta design. |
| Immediate wait outcomes | The async wait can report a mismatched value immediately. A zero timeout with the expected value also completes immediately with a timeout result, as observed in the Node control. PHS S4 concerns a suspended finalizer and supplies no shared-word wait outcome. |
| Formal execution machinery | Chosen byte sources and the sequential consistency order constrain executions. They are internal specification machinery. The author-facing dispositions are coherence, possible tearing and ordering above. A single observed worker execution cannot establish the set of permitted executions. |

[ECMAScript memory model](https://tc39.es/ecma262/multipage/memory-model.html#sec-memory-model), [Atomics](https://tc39.es/ecma262/multipage/structured-data.html#sec-atomics-object), [PHS scored case index](case-index.md), [Unscored language designs](report.md).

## ECMAScript legacy regex grammar

The Node.js 22.23.1 controls compiled each pattern in legacy mode and in both Unicode modes. The PHS comparison uses the executed LX9 source admission control and the documented PCRE2 pattern-string boundary. It makes no claim that PCRE2 accepts these Annex B spellings with JavaScript semantics.

| Annex B grammar branch | Observed behavior and PHS disposition |
|---|---|
| Octal escape | `\141` matched `a` with neither Unicode flag. Both Unicode modes rejected it. LX9 separates acceptance of a PHS string from validation of its contents as a regular expression. |
| Non-octal decimal escape | With no corresponding capture, `\8` matched the digit as text in legacy mode. Both Unicode modes rejected it. This is a repeat of the earlier decimal-like escape control with both flags checked. |
| Quantified lookahead | `^(?=a)?b$` matched `b` in legacy mode and was rejected in both Unicode modes. Quantifying a lookbehind was rejected in all three modes. PHS routes regex assertions through the pattern engine. |
| Extended literal braces and invalid repetition | `a{word}` matched brace text in legacy mode and failed to compile in Unicode modes. A recognized repetition with reversed bounds, `a{3,2}`, failed in all modes tested. The choice between a literal token and a quantifier is a regex grammar decision. |
| Range with a character-class escape endpoint | `[\d-a]` matched a hyphen in legacy mode and failed in both Unicode modes. A descending range with singleton endpoints, `[z-a]`, was rejected in all modes. PHS regex validation applies the selected engine's own range rules. |
| Control-digit escape inside a class | `[\c1]` matched U+0011 in legacy mode. Both Unicode modes rejected the pattern. This is a regex escape rule independent of how PHS string escapes supply bytes to an engine. |
| Invalid control escape outside a class | `\c1` matched the literal backslash, letter and digit in legacy mode. Both Unicode modes rejected it. An explicit literal string or explicit regex quoting can state a text search without relying on this legacy interpretation. |
| Named capture grammar changes escape interpretation | Without a named capture, legacy `\k<x>` matched the literal text `k<x>`. Adding a named capture `y` caused the missing reference to `x` to fail. Defining and referencing `x` matched `aa`. This is a whole-pattern source rule rather than a PHS string parse. |

[ECMAScript Annex B regex grammar](https://tc39.es/ecma262/multipage/additional-ecmascript-features-for-web-browsers.html#sec-regular-expressions-patterns), [PHS regex contract](../../regex_module.md), [PHS source literal case](report.md).

## ECMAScript async iterator requests and cleanup

The controls ran on Node.js 22.23.1 without timers. The PHS comparison uses the direct-await and synchronous generator contracts. An attempted `async function rows(): Iterator<int>` with await and yield failed on the branch with `Unpublished async result: cursor:func:rows`.

| Scheduling boundary | Evidence and PHS disposition |
|---|---|
| Lazy async generator entry | Constructing the iterator produced no trace. The first request began the body and reached its pending await. PHS G2 verifies lazy synchronous traversal, and S1 verifies direct async calls separately. |
| Queued request order | Two advances separated by a return request were submitted while the generator awaited a gate. After release, the first advance produced 7, the return produced 42 with completion, and the final advance reported completion with undefined. PHS has no demonstrated async cursor request queue. |
| Value adoption at yield and return | The async generator yielded a fulfilled promise, and its consumer received the integer. The queued return also accepted a promise and exposed its fulfilled integer. PHS await consumes a direct task-producing call and SG1's synchronous iterator supplies typed values. |
| Suspended cleanup on queued return | The Node trace was `entered,first,cleanup-start,cleanup-end,return,after`. The return bypassed the code after the yield and waited for the finalizer's await before publication. PHS S4 verifies the analogous cleanup timing for a single pending return from a direct async call. |
| Async iteration over a synchronous source | `for await` over a synchronous array containing a fulfilled promise delivered its value, 42. The sync-to-async wrapper is specification machinery. The author-facing feature is the adapted traversal. PHS SG5 uses an explicit typed owner and serialized direct awaits. The combined cursor-and-await probe failed. |
| Rejected promise from an unfinished synchronous iterator | The 2025 specification closes the synchronous iterator on the applicable rejection path. In Node.js 22.23.1 the rejected yielded promise reached the consumer's catch, and the synchronous generator's finalizer ran only after explicit return. Record the runtime and reference outcomes separately. PHS S5 concerns failure propagation across direct async cleanup. |

[ECMAScript 2025 async generators](https://262.ecma-international.org/16.0/#sec-asyncgenerator-objects), [ECMAScript 2025 async-from-sync continuation](https://262.ecma-international.org/16.0/#sec-asyncfromsynciteratorcontinuation), [PHS async contract](../../async_await.md), [PHS scored case index](case-index.md).

## ECMAScript regex assertion and repetition interactions

Node.js 22.23.1 ran the ECMAScript controls. The separate PHP 8.5.7 control used its PCRE2 10.42 engine. The PHS controls below ran separately on an isolated source export of the active branch revision. The default local build had regex disabled. The isolated build enabled regex with the default CMake preset and linked the focused project with system PCRE2 10.42.

| Pattern interaction | Evidence and PHS disposition |
|---|---|
| Lookahead capture and later backreference | On `aa`, `^(?=(a+))a\1$` missed. The later backreference could not force the lookahead to retry with a shorter capture. Using lazy `a+?` inside the assertion matched. The PHP and PHS controls agreed. |
| Negative lookahead and an unset capture | On `b`, `^(?!(a))b\1$` matched in Node with group 1 absent. The undefined backreference consumed no input. PHP and PHS returned no match for the same pattern and input. |
| Clearing captures on repeat | On `abb`, `^(?:(a)?b){2}$` matched in both runtimes. Node returned group 1 as absent after the second iteration. Both PHP and PHS retained `a` from the first iteration. |
| Backward capture inside lookbehind | On `abc`, the end-anchored lookbehind `(?<=([ab]+)([bc]+))$` returned an empty full match and captures `a` and `bc`. The PHP and PHS engines rejected this variable-length pattern. |
| Nested assertions with different directions | The pattern `(?=(?<=a)b)b` selected `b` in `ab` in all three runtimes. The inner lookbehind checked the prior character without consuming the outer match. |
| Non-consuming repetition | `(a*)*` returned an empty full match on `b`. Node left the capture absent. PHP and PHS returned an empty captured string. This is observable independently from the internal matcher continuation that prevents unbounded empty repetitions. |
| Scoped modifiers | ECMAScript 2025 defines scoped `i`, `m` and `s` modifiers with checks for repeated or conflicting flags. Node 22.23.1 rejected the tested `^a(?i:b)c$` pattern. Node 24.0.0, PHP and PHS matched `aBc`. Node 24.0.0 also verified nested flag removal and the difference between group scope and an inherited Unicode flag. [Modifier controls](cases.md#scoped-regex-modifiers-by-node-release). |

The PHS check used `preg_match` with `PREG_UNMATCHED_AS_NULL` and a typed nullable capture vector. Indexed traversal emitted and ran. A `foreach` over the same capture vector failed at `ast_foreach_statement` during project lowering. The indexed version kept absent captures distinct from present empty strings. A regex-free empty-vector reduction reproduced the lowering failure in a function and at entry. [IX3 evidence](cases.md#visiting-nullable-vector-elements).

[ECMAScript 2025 regular expression objects](https://262.ecma-international.org/16.0/#sec-regexp-regular-expression-objects), [PHS regex contract](../../regex_module.md), [PHS literal admission case](report.md#regular-expression-literals).

## PHP exception chains and finalizer exits

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher. The OpenM3 X4 comparison concerns separate diagnostic text.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Explicit previous throwable | Passing the third argument to the PHP exception constructor made `getPrevious()` return the exact original object. The PHS core constructor rejected that arity, and the PHP getter spelling was unknown. |
| Replacement in a catch | Throwing a fresh replacement directly from a catch left PHP's previous-exception slot null. Explicit chaining can retain the caught object. PHS X4 stores the two messages in an authored exception descendant. |
| Replacement in a finally | With one failure pending from the try, a different object thrown from finally escaped to the outer PHP handler. Its previous-exception link was the pending object. The PHS outer handler observed the replacement message. The PHS exception contract supplies no automatic cause chain. |
| Existing chain on the replacement | The PHP replacement retained its explicit previous exception. That previous exception then linked to the older pending write error. This verified a three-object chain by identity in the tested ordering. The report records the behavior as a magenta design. |
| Return overriding a pending exception | Returning 42 from PHP finally suppressed the pending exception. PHS rejected the corresponding return at preparation with `Return cannot leave a finally block`. The PHS X1 and X2 cases cover cleanup of a pending return and replacement by a finalizer exception. |

[PHP previous throwable](https://www.php.net/manual/en/exception.getprevious.php), [PHS exception contract](../../exceptions_v0_2.md), [OpenM3 rollback comparison](cases.md#preserving-both-write-and-rollback-diagnostics).

## ECMAScript error retention and resource cleanup

The cause, aggregation and ordinary finalizer checks ran on Node v22.23.1. Node 24.0.0 ran the resource-management controls against the living TC39 specification. The local experimental flag accepted block-scoped `using` syntax in the tested command, but the disposer did not run on the throwing path and the original body error escaped.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Omitted versus explicit cause | `new Error("rollback")` had no own `cause` property. Passing `{cause: undefined}` created one. The PHS constructor accepts a message and the PHS contract supplies no cause slot. |
| Inherited cause | An inherited options getter supplied the original error by identity. The resulting own `cause` property was nonenumerable. |
| Aggregation | `new AggregateError([write, rollback], "failed", {cause: trigger})` retains ordered entries and an independent cause. Reordering the input array after construction left the aggregate order intact. PHS X4 uses named fields for the two diagnostic roles. |
| Ordinary finalizer throw | A new error thrown from `finally` replaced the pending error and acquired no automatic cause property. PHS X2 likewise observes the finalizer error. |
| Disposal order | Node 24.0.0 visited registered resources in reverse order even when the first disposer it called threw. |
| Nested disposal failures | With a throwing body and two throwing disposers, Node 24.0.0 put the last disposer failure in the outer `error` field. The outer `suppressed` field holds the previous pair of disposer and body failures. PHS X4 preserves the diagnostic roles through an authored exception. |
| Failed resource registration | Registering an object with no disposer failed with `TypeError`. The disposer of the prior resource still ran and its failure retained the registration error. |
| Lookup at registration | The disposal method getter ran when the resource was bound. Changing the method during the body did not change the function called at scope exit. A null resource did not require a method. |
| Async and sync disposal in one scope | An `await using` binding used the synchronous fallback before the earlier async resource's disposer. The async disposer completed before the surrounding async call resolved. |
| Per-iteration cleanup before iterator closing | Breaking out of `for (using entry of entries())` ran the current item's disposer before the generator's closing `finally`. [Executed resource controls](cases.md#javascript-lexical-disposal-and-failure-order). |

[ECMAScript cause installation](https://262.ecma-international.org/16.0/#sec-installerrorcause), [ECMAScript AggregateError](https://262.ecma-international.org/16.0/#sec-aggregate-error-objects), [TC39 disposal algorithm](https://tc39.es/ecma262/multipage/abstract-operations.html#sec-disposeresources), [PHS exception contract](../../exceptions_v0_2.md), [OpenM3 rollback comparison](cases.md#preserving-both-write-and-rollback-diagnostics).

## PHP namespace import resolution

PHP controls ran on 8.5.7. PHS controls used the branch-local compiler's multi-source `program` command, which reached C++ emission for the accepted variants. The provider declared a class and function both named `Billing\Rate`, plus a separate integer constant. An independent root source declared `root_rate`.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Plain import of a shared qualified name | PHP's `use Billing\Rate as Unit` resolved `new Unit()` to the class, and `Unit()` failed at runtime. PHS emitted a construction of the class and a call to the function from the same import. |
| Identical repeated function import | PHP rejected repeating the same target and alias in one namespace body. PHS emitted the program, consistent with the namespace contract's idempotence rule. |
| Namespace alias as a qualified prefix | PHP resolved `B\Rate()` through `use Billing as B`. PHS rejected the import because the namespace itself was not an importable declaration. |
| Missing unused import | PHP still ran the entry code and printed 42. PHS diagnosed the missing function at the import, even without a call to the alias. |
| Import position | A PHP call before the textual `use function` failed to resolve the alias. The corresponding PHS entry emitted the provider call, consistent with namespace-body-wide visibility. |
| Mixed import group | PHP's group with a type, function and constant printed 427. PHS rejected the mixed group at the function marker. The NI1 probe verifies separate imports and a homogeneous function group. |
| Unqualified global fallback | With no local symbol or import, PHP called the user-defined root function. PHS reported `Unknown function: root_rate`. NI3 verifies explicit rooted access. |

[PHP import rules](https://www.php.net/manual/en/language.namespaces.importing.php), [PHP name resolution](https://www.php.net/manual/en/language.namespaces.rules.php), [PHS namespace contract](../../namespaces_v0_2.md#imports), [Earlier PHS import evidence](cases.md#multifile-imports).

## ECMAScript star export resolution

Node v22.23.1 ran the module variants as native ECMAScript modules. One provider exported a mutable `value`, a default and a uniquely named constant. A second provider exported a distinct `value` with the same initial value and its own unique constant.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Distinct bindings across stars | A façade with `export *` from both providers could be imported as a namespace. It exposed both unique constants and omitted the ambiguous `value`. A named import of `value` failed with a linking `SyntaxError` before the consumer body ran. PHS reports distinct same-key namespace declarations during preparation, as the compiler publication workflow shows. |
| Shared binding across stars | A direct star path and an indirect path to the exact same provider binding resolved successfully. The exported value tracked the provider's update from 7 to 42. A PHS import alias refers to its declaration but does not publish a second path for downstream importers. |
| Explicit resolution before stars | An explicit `export { value } from "./a.mjs"` selected the first provider through a façade that also inherited the ambiguous star name. The selected binding remained live. PHS NI5 declares a forwarding function with its own signature to select a provider explicitly. |
| Default export boundary | The star-only façade omitted the provider's default export. Explicitly exporting the provider's namespace retained access to its `default` property. |
| Namespace export identity | `export * as provider from "./a.mjs"` exposed the same namespace object as the direct namespace import. PHS imports have no corresponding module namespace value. |
| Cyclic star paths | Two façade files re-exported each other, with one also forwarding the concrete provider. A reachable binding resolved through the cycle and tracked updates. Importing an absent name failed during linkage. PHS NI4 verifies reciprocal named declarations and imports without a transitive star graph. |

[ECMAScript source module export resolution](https://262.ecma-international.org/16.0/#sec-source-text-module-records-resolveexport), [Module namespace construction](https://262.ecma-international.org/16.0/#sec-getmodulenamespace), [PHS namespace contract](../../namespaces_v0_2.md), [Compiler publication workflow](workflows.md#compiler-symbol-publication).

## ECMAScript switch selectors and case scope

The JavaScript cases ran on Node v22.23.1. The PHS controls ran through the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Selector search across default | With default between two effectful selectors, the second match printed `SABb`: subject, both selectors, then the second body. A complete miss printed `SABdb`: both selectors ran before default and its fallthrough. PHS likewise chooses the default only on a miss, with labels prepared before execution. |
| Fallthrough skips selector evaluation | Hitting the first case printed `SAadb`. The later body ran without evaluating its selector. PHS case fallthrough likewise proceeds directly to the next body. |
| Strict selector comparison | The string `"2"` missed numeric selector `2` and took default. PHS requires label types compatible with its exact constant-dispatch domain during preparation. |
| Failure during selector search | A throwing selector after default prevented both bodies from running and propagated the original error. PHS rejected a call in a case label. A named predicate in an ordered boolean match is an explicit way to run comparable work during selection. |
| Duplicate selector values | Two numeric cases labeled `1` were accepted by Node. The first matching body returned 7. PHS rejects duplicate label values, including an alternate spelling through a named constant. |
| Shared lexical environment | A label referencing a later case-local declaration hit the temporal dead zone. Duplicate `let` declarations in different clauses failed as a syntax error. A fallthrough from an initialized declaration could read it in the next clause. PHS scopes each case independently. The same typed local name in two PHS cases printed `742` for their successive values. |

[ECMAScript switch evaluation](https://262.ecma-international.org/16.0/#sec-switch-statement), [PHS statement switch contract](../../match_v0_2.md#statement-selection-with-switch), [PHS switch audit](phs-reference-index.md#statement-switch-preparation-and-ordered-exits).

## PHP switch and match selection

The PHP controls ran on 8.5.7. The PHS controls ran through the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Coercing switch and identity match | PHP `switch ('7')` selected numeric `case 7`. PHP `match ('7')` selected the string arm after testing a numeric arm. PHS rejected the mixed-type switch label with `Switch label type must equal subject type`. |
| Effectful match selectors | With default written first, a grouped PHP arm ran its two selectors in order and evaluated only the selected result. The trace was `ABR`, and the result was 42. A PHS constant label cannot call a function. Its ordered boolean match can spell the calls as boolean tests. |
| Switch search before default | With default before an effectful nonmatching selector, PHP evaluated the selector, entered default, then fell through to the next body. The trace was `BDT`, including only one evaluation of the selector. PHS also falls through after the default on a miss, with labels prepared before execution. |
| Repeated match values | PHP accepted two arms with literal label `7` and selected the first. PHS rejects duplicate labels, including equivalent named constants. |
| Match miss and fallback | A default-free PHP match selected a present arm and raised a catchable `UnhandledMatchError` on a miss. PHS rejected the default-free form during preparation. C6b records the consequence for checking an extended enum, and the PHS match contract permits an authored throwing default. |
| Continue across switch | PHP emitted a warning for plain `continue` and continued execution after the switch body. `continue 2` advanced the loop. PHS plain `continue` advanced the enclosing loop and printed only iteration 1. Adding depth 2 with only one enclosing loop failed with `Exit depth exceeds enclosing eligible targets`. |

[PHP switch](https://www.php.net/manual/en/control-structures.switch.php), [PHP match](https://www.php.net/manual/en/control-structures.match.php), [PHP continue](https://www.php.net/manual/en/control-structures.continue.php), [PHS match and switch contract](../../match_v0_2.md), [PHS switch controls](phs-reference-index.md#statement-switch-preparation-and-ordered-exits).

## ECMAScript synchronous iterator closing

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Consumer break and return | Both transfers called the iterator's `return` method exactly once after the first value. The function-return variant preserved the returned value 42 when the close succeeded. |
| Ordinary exhaustion and next failure | An immediately exhausted iterator and an iterator whose `next` threw both skipped lookup of `return`. The latter propagated the exact advance error object. |
| Lookup and receiver | A getter for `return` ran when closing was required, and the callable it supplied received the original iterator as its receiver. PHS custom iterator SG3 verifies a typed `next` contract and cursor copying. |
| Close failure after break | A throwing `return` getter or method replaced the pending break completion with its thrown object. A method returning a primitive caused `TypeError`. |
| Close failure after body throw | The body error retained its identity when the getter threw, the method threw, or the method returned a primitive. The close lookup and any reachable call still ran. This ordering differs from the fallible PHS finally operation in X2, where the finalizer throw replaces the pending exception. |
| Generator resumption after break | JavaScript `for … of` ran the generator's finally on break and a later `next` reported completion. PHS retained a named cursor across a first traversal's break. A second traversal resumed it and the combined output was `78`. The attempted PHS generator body containing try and finally was rejected by the yield-slice check. |

[ECMAScript IteratorClose](https://262.ecma-international.org/16.0/#sec-iteratorclose), [ECMAScript for-in and for-of statements](https://262.ecma-international.org/16.0/#sec-for-in-and-for-of-statements), [PHS generator contract](../../generators_v0_2.md), [PHS exception and finalizer contract](../../exceptions_v0_2.md).

## PHP delegated generator control

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Forwarding a sent value | Sending 41 to the outer generator resumed its delegate at the suspended yield. The delegate computed 42, then the outer generator yielded that result under a separate summary key. PHS rejected the tested yield expression that attempted to bind a received value. |
| Separate terminal result | After the summary yield, the outer PHP generator returned 42 and `getReturn()` reported it. PHS rejected `return 42` inside the iterator producer with `Void function cannot return a value`. SG4 scores the bidirectional and terminal-result operation. |
| Injecting an exception | Throwing a `LogicException` at the outer PHP generator reached the delegate's catch, which yielded the exception message at a recovery key before returning its final value. The PHS producer slice excludes authored try regions around a yield. |
| Advance failure | An exception thrown by the delegate after its first yield propagated through the outer generator by identity. This is separate from sending an exception into the suspended delegate. |
| Non-generator delegate | The PHP array delegate yielded its entry. Sending 42 advanced it and its completion produced null as the value of the delegation expression. The tested PHS `yield from` failed to parse. |
| Repeated keys across delegates | An outer yield and a delegated entry both used key zero. Traversal observed both in order. Collecting into a PHP array with keys retained only the second. PHS SG1 verifies keyed traversal on a single producer and SG2 records the delegation gap. |

[PHP generator syntax and delegation](https://www.php.net/manual/en/language.generators.syntax.php), [PHP generator delegation RFC](https://wiki.php.net/rfc/generator-delegation), [PHS generator contract](../../generators_v0_2.md), [PHS generator comparisons](report.md).

## ECMAScript optional chain effects and grouping

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Decimal lookahead | Node interpreted `true?.42:7` as a conditional with decimal arm `0.42`. Omitting the colon and second arm failed parsing. With `?.[42]`, a present object returned its indexed property and null returned undefined. PHS accepted the compact decimal conditional as well. Its nullsafe member token is `?->`. [ECMAScript punctuators](https://262.ecma-international.org/16.0/#sec-punctuators). |
| Optional private selection | A class method reading `receiver?.#value` returned 42 for an instance with that private member, returned undefined for null, and raised TypeError for an unrelated object. The PHS `?Token` control used a public method to read its private field, and a direct private read from outside the class failed preparation even when the caller supplied null. |
| Private deletion | Node rejected `delete receiver?.#value` inside the declaring class. The PHS attempted `unset($token?->value)` failed operand parsing even for a public field. |
| Contiguous chain and missing intermediate | An absent root in `root?.nested.m(arg())` skipped the rest of the chain. A present root with absent `nested` raised `TypeError` before evaluating the argument. A second optional hop skipped the call. PHS nullable receiver chains likewise require a separate guard at a potentially absent intermediate. |
| Grouped result and ordinary call | `(root?.m)(arg())` evaluated the argument and failed when the root was null. The PHS `($router?->op)(argument())` control likewise printed its argument marker before an uncaught empty-call failure. |
| Optional call and non-callable value | A missing JavaScript callable skipped the argument. A present integer callable candidate evaluated the argument and then raised `TypeError`. PHS OP5 uses an exact callable field type, copies the selected value and tests its empty state. The PHS probe's argument ran only for the installed callback. |
| Optional member call retains receiver | Both `owner.m?.(arg())` and `(owner?.m)(arg())` preserved `this` on a present owner in the tested JavaScript forms. PHS OP7 verifies a nullsafe method invocation with receiver selection before argument evaluation. |
| Optional deletion | `delete root?.[key()]` returned true on null without calling the key function. With an object, the key ran once and the own property was removed. PHS nullable receivers address declared members and permit explicitly guarded mutation through a method. |
| Early errors | Node rejected optional-chain assignment, a constructor directly using an optional chain and an optional-chain tagged template. PHS rejected assignment to a nullsafe field with `Cannot write through the nullsafe operator (?->)`. |

[ECMAScript optional chains](https://262.ecma-international.org/16.0/#sec-optional-chains), [ECMAScript optional chaining design](https://github.com/tc39/proposal-optional-chaining), [PHS nullsafe contract](../../conditional_expression_matrix.md#php-nullsafe-access), [PHS nullable receiver chains](cases.md#nullable-receiver-chains).

## PHP nullsafe evaluation and admission

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| One guarded hop and ordinary suffix | PHP skipped `->read(42)` when the initial nullsafe receiver was absent. On a present root with an absent leaf, the ordinary call raised an error. A second nullsafe marker skipped that call. The PHS nullable-chain evidence observes the corresponding present-root boundary as `ownership_empty_access`. |
| Computed index after a member | PHP skipped the effectful index after an absent receiver and evaluated it once for a present map, retaining entry zero. The PHS typed hash control with a coalescing fallback printed `42,K0` for the same two receiver states. |
| Inner chain in an argument | A present PHP receiver called its method with null as the result of a separate nullsafe argument chain. The inner chain's short circuit completed the argument evaluation without skipping the already-selected outer call. PHS resolves method arguments under the selected receiver's ordinary typed call rules. |
| Unknown member on absent receiver | PHP skipped the unknown method call on a null receiver. PHS rejected the equivalent statically typed nullable receiver with `Unknown method Root::unknown` before execution. |
| Error raised by a selected method | PHP and PHS each skipped a potentially throwing call on null. On a present receiver, the authored exception propagated to the caller's handler. |
| Write context | PHP rejected direct assignment and unset through a nullsafe member. PHS OP7 verifies its write restrictions and the typed void setter form. |
| Binding or returning an alias | PHP rejected both a local reference binding to a nullsafe member and returning one from a by-reference function. PHS rejected the local alias because the operand was not a named slot. Its reference-return control had a valid writable origin parameter but failed when the return expression selected a nullsafe field instead. |
| Passing to a reference parameter | PHP raised a catchable call error before entering the callee on a present receiver. PHS rejected the nullable receiver's nullsafe result during preparation with `Reference argument requires stable variable storage: a named local or parameter`. |
| Explicit staging creates an independent value | Reading through the nullsafe chain into a separate local and passing that local by reference admitted the call in both languages. The callee changed the staged integer to 42, and the original receiver property still held 7. PHS explicitly typed the staging local as nullable integer. |

[PHP nullsafe methods and properties](https://www.php.net/manual/en/language.oop5.basic.php#language.oop5.basic.nullsafe), [PHP nullsafe RFC](https://wiki.php.net/rfc/nullsafe_operator), [PHS nullsafe contract](../../conditional_expression_matrix.md#php-nullsafe-access), [PHS nullable receiver chains](cases.md#nullable-receiver-chains).

## ECMAScript logical assignment and retained targets

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Presence versus truth | On a stored zero, `??=` returned zero and skipped fallback. `\|\|=` took the fallback, while `&&=` took its assignment arm only after the value became truthy. PHS nullable `??=` preserved zero and evaluated the fallback once after clearing the local. The attempted `\|\|=` and `&&=` spellings failed to parse. |
| Computed target and accessors | In Node the key and getter ran once before deciding whether to assign. On a hit of the assignment branch, the RHS ran before one setter call. The traces were `KG` for the preserved zero and `KGRS` for replacement. PHS saves the computed key for its typed hash operation and checks presence before storing. |
| Selected object survives rebinding | JavaScript `owner.x ??= (owner = replacement, 42)` wrote to the original object and left the replacement's existing field unchanged. PHS nullable instance-field assignment likewise retains the selected owner. Its typed local hash assignment is a separate rule that writes to the current hash using the saved key. |
| Failure during fallback | A JavaScript fallback that marked an effect and threw left the old property value intact. PHS conditional assignment also preserves already-run fallback effects and skips the final store on failure. |
| Value and immutable binding | The JavaScript expression returned the retained or assigned value. For a const zero, `&&=` returned zero without writing, while `\|\|=` attempted a write and failed. PHS rejected embedding `??=` in an echo expression because its surface is statement-only. |
| Callable name inference | After assigning an anonymous function with `callback ??= function () {}`, JavaScript exposed `callback` as its name. PHS callable field and local cases rely on an explicit callable signature, and this probe makes no claim about PHS callable name reflection. |
| Rebinding the receiver and a primitive key in one fallback | Node retained the original receiver and primitive key. It stored 42 at the original object's first key, while the replacement's existing first value remained 9. PHS saves the selected key, with receiver identity depending on local-hash versus owner-field assignment. |
| Effectful object-to-key conversion | Node 22.23.1 and 24.0.0 both converted the object key during the read and again before the write. A fallback changed the coercion result, so the read used first and the write used second. The ECMAScript 2025 algorithm predicts one conversion because GetValue updates the retained reference record before PutValue reuses it. The tested V8 versions diverged from that prediction. The follow-up below distinguishes this divergence from the verified null-base order. |
| Proxy write rejection and presence dispatch | The proxy trace used get and set without a has trap. When set returned false, strict module execution threw TypeError after the fallback effect. |
| Private-name brand check | A private field could be lazily filled and preserve its value on the next call. Attempting the same operation on a receiver lacking the private brand threw before evaluating the fallback. |

[ECMAScript assignment operators](https://262.ecma-international.org/16.0/#sec-assignment-operators), [ECMAScript GetValue](https://262.ecma-international.org/16.0/#sec-getvalue), [PHS conditional assignment contract](../../conditional_expression_matrix.md#v02-conditional-nullable-local-assignment--2026-11-18), [PHS conditional assignment targets](phs-reference-index.md#conditional-assignment-target-dispositions).

### Reference prediction and V8 key conversion

ECMAScript 2025 evaluates the left reference once. For an assignment form that reads it, GetValue converts a non-property-key referenced name and updates the record. The assignment then uses that record for PutValue. The resulting prediction is a read and write at the same converted key. Plain assignment does not perform that read, so its key conversion can occur during PutValue after the right operand.

Node 22.23.1 with V8 12.4.254.21 and Node 24.0.0 with V8 13.6.233.8 each converted the object key twice on the write path of compound addition and the three logical assignments. The probe logged `first,R,second` and wrote to second. Node 24 repeated the result with JIT disabled. Plain assignment logged `R,second`, consistent with the reference ordering. A null base threw before key conversion in both builds. It ran the right operand for plain assignment and skipped it for the forms that read first. This establishes a divergence on successful read-then-write paths in the two tested versions. The audit uses primitive keys in its scored ECMAScript comparisons.

[ECMAScript assignment evaluation](https://262.ecma-international.org/16.0/#sec-assignment-operators), [GetValue](https://262.ecma-international.org/16.0/#sec-getvalue), [PutValue](https://262.ecma-international.org/16.0/#sec-putvalue).

## PHP coalescing assignment write-back

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher and an integer-valued typed hash.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Bare key variable changes in fallback | For an empty array, PHP probed `$h[$key]` with `$key = "first"`, then stored at `"second"` after the fallback changed the key. PHS changed the key variable to `"second"` and stored at the saved `"first"` key. |
| Computed key changes an independent variable | Both ran the key-producing function once and stored at its returned key `"first"`, despite the fallback changing the independent key variable. |
| Fallback replaces the destination array | Both kept the new collection, overwrote its `"first"` entry with 42 and preserved its `"keep"` entry at 9. |
| Fallback writes and throws | Both preserved the unrelated `"keep"` write performed by the fallback. The target key remained absent and the authored catch received the fallback error. |
| Getter and setter effects | On a PHP overloaded property with a present zero, `??=` invoked `__isset` and `__get`, skipped the setter, and returned zero. The PHS typed hash path uses presence checking and avoids a store on a hit. It has no matching user-defined hook in this probe. |
| Expression value | PHP assigned the result of `($h[$key] ??= rekey($key))` to a separate local and obtained 42. The corresponding PHS operator is a statement. |
| Array parameter and alias receiver | A by-value parameter could initialize its local array while leaving the caller empty. A local alias to a mutable reference parameter initialized the caller's slot and reused it on a second invocation. PHS rejects the indexed coalescing store on either parameter and through the tested alias of the reference parameter. |
| ArrayAccess present zero and present null | The zero trace ran offsetExists and offsetGet, skipped fallback and setter, and returned zero. The null trace ran both reads, the fallback and offsetSet, then returned 42. |
| ArrayAccess missing or hidden value | A missing key and a physically stored zero hidden by offsetExists both skipped offsetGet, ran fallback and offsetSet, and returned 42. |
| ArrayAccess failure before setter | A throwing fallback on a miss left the backing array empty. The presence hook ran and the setter did not. |

[PHP coalescing assignment RFC](https://wiki.php.net/rfc/null_coalesce_equal_operator), [PHP assignment operators](https://www.php.net/manual/en/language.operators.assignment.php), [PHP ArrayAccess](https://www.php.net/manual/en/class.arrayaccess.php), [PHS receiver admission](phs-reference-index.md#indexed-coalescing-assignment-receiver-admission), [PHS conditional assignment contract](../../conditional_expression_matrix.md#v02-conditional-nullable-local-assignment--2026-11-18), [PHS assignment target dispositions](phs-reference-index.md#conditional-assignment-target-dispositions).

## PHP property hook writes and backing storage

The PHP controls ran on 8.5.7 with strict types. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Declared default versus constructor write | A backed property whose declaration initialized it to 7 began with zero hook invocations. Passing a value to the constructor invoked the hook once through ordinary assignment. The PHS control initializes its owner-written field explicitly through a typed method when a constructor argument is supplied. |
| Accessor input and backing type | PHP accepted string `"21"` through an authored `int\|string` set parameter and stored integer 21 in the declared integer field. The PHS control accepted an integer through `revise(int $size)`. It used a separate typed reader for the computed double. |
| Validation failure and retained effects | Reflection `setValue` invoked the same PHP hook as ordinary assignment. A rejected negative write left the old size intact, while the hook's earlier write counter advanced. The PHS explicit method threw on a negative input and printed `negative,21,42` for the diagnostic, retained size and computed double. |
| Raw backed write | Reflection `setRawValue` stored negative two without invoking the hook. A nonnumeric string still failed the backing field's integer type check. The audit's PHS constructor and setter comparison covers authored writes. MP2 records the disabled general attribute-reflection entry. |
| Virtual getter | The PHP computed property read twice the current backed value. Attempting to use `setRawValue` on this getter-only property failed with `Error` and a read-only property diagnostic. The PHS parser rejected a property hook block at the opening brace. |

[PHP property hooks](https://www.php.net/manual/en/language.oop5.property-hooks.php), [PHP raw reflection write](https://www.php.net/manual/en/reflectionproperty.setrawvalue.php), [PHS instance fields and methods](../../instance_methods_v0_2.md), [PHS property comparisons](report.md).

## ECMAScript super lookup and receiver selection

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Parent getter with child receiver | A child getter returned −1. A separate child method using `super.amount` skipped that getter and read 42 through the parent getter with the child as receiver. The PHS ancestor-dispatch probe verifies a lexical parent method call on the current instance. |
| Parent setter and storage destination | Assigning `super.amount = 42` ran the parent's setter and wrote the receiver's backing field. It added no own `amount` property. The attempted PHS `parent::$value` was treated as a static access and rejected for an instance field. |
| Rebound receiver with fixed lookup origin | Detaching the child method and calling it on `{balance: 7}` still selected the original ancestor getter and read 7 from the supplied receiver. PHS member calls bind a declared receiver contract. Its retained-receiver case uses an explicit typed closure. |
| Captured receiver through a nested arrow | An arrow returned by a child method called `super.read()` using the captured child receiver. Applying the arrow with a different receiver argument still read the child's 42. |
| Prototype mutation and explicit receiver | Replacing the child prototype's parent changed the getter selected by the preexisting child's `super` read. Reflective get and set also accepted a receiver distinct from the descriptor owner, and both reached that receiver's state. PHS virtual and ancestor dispatch use prepared declarations. |

[ECMAScript super semantics](https://262.ecma-international.org/16.0/#sec-super-keyword), [ECMAScript ordinary object internal methods](https://262.ecma-international.org/16.0/#sec-ordinary-object-internal-methods-and-internal-slots), [PHS ancestor dispatch probe](probes/ancestor-dispatch.phs), [PHS retained receiver evidence](cases.md#callbacks-with-a-retained-receiver).

## PHP trait adaptation and inherited storage

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Selecting one collision winner | PHP `Left::pick insteadof Right` selected the method returning 7. PHS J2 records the same-name contribution conflict. |
| Alias of the excluded body | PHP also retained `Right::pick as private backup`. The owner could call it and get 42, while external access failed. The PHS trait probe verified an owner-private alias of a single contributed method body. |
| Consuming class precedence | A method authored on the PHP consuming class returned 42 in place of its contributed trait method. The tested PHS owner declaration also returned 42 when it supplied the same method name. |
| Consumer-selected finality | PHP's `pick as final` blocked a later subclass override. The consuming class could still supply its own method. PHS rejected the tested modifier with `Expected private in trait alias`. Its ordinary final override is verified separately in J3. |
| Reusing static trait storage in a subclass | PHP shared the field between the base and a subclass inheriting it, but a second subclass using the same trait directly kept independent storage. The observed values were `7,7,42`. PHS accepted the original static contribution and rejected direct reuse in the subclass with `Inherited property redeclaration: value`. |

[PHP trait composition](https://www.php.net/manual/en/language.oop5.traits.php), [PHS trait composition contract](../../inheritance_v0_2.md#trait-composition), [PHS compiled trait probe](probes/traits.phs).

## ECMAScript class field initialization phases

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2022 boundary | Evidence and PHS disposition |
|---|---|
| Computed names versus initializer timing | The static and instance computed-name expressions ran during class evaluation, before the static field initializer and following block. The instance initializer ran once per construction. PHS fields use declared names, with effectful instance initialization written in the constructor. |
| Instance initializer effects | Two JavaScript instances each evaluated the initializer that produced 42. A PHS call in a field initializer failed with `Field initializer requires a literal or enum case`. Putting the same call in the constructor printed `AA42,42` for two constructions. |
| Later public and private fields | A public field initializer reading a later public field received undefined in the tested class. An initializer reading a later private field raised TypeError. PHS IC7 documents the different behavior of reading a default-initialized scalar before an intended constructor assignment. |
| Static initialization failure | A throwing static block propagated the original error object and skipped the later static initializer. The earlier PHS control rejected JavaScript-style static block syntax. |
| Field definition versus setter call | A derived JavaScript field defined its own value even though a base class had a setter with that name. The setter count stayed zero. PHS field declaration and owner-written method admission use the nominal class contracts. |
| Field separator before a computed name | Omitting the semicolon before the next computed field in the tested static initializer let the bracket expression continue the preceding initializer across the newline. Node raised TypeError in that initializer. Adding the terminator produced the separate fields and the expected trace. |

[ECMAScript class definitions](https://262.ecma-international.org/16.0/#sec-class-definitions), [ECMAScript automatic semicolon insertion](https://262.ecma-international.org/16.0/#sec-automatic-semicolon-insertion), [PHS instance initialization](../../instance_methods_v0_2.md), [PHS constructor-order case](cases.md#storage-order-in-an-initialization-accessor).

## ECMAScript spread arguments and rest binding

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2015 boundary | Evidence and PHS disposition |
|---|---|
| Interleaving ordinary and spread arguments | A JavaScript call evaluated a leading argument, iterated two spread values, evaluated a trailing argument and invoked the function. The trace was `ABCDF` and the received values were `[1,2,3,4]`. PHS admitted a final typed vector expansion with trace `ABF6` and rejected a later explicit argument with `Unpacked vector must be the final argument`. |
| Abrupt iterator advance | The JavaScript spread yielded one item and then threw. The earlier argument effect remained, the trailing argument and callee were skipped, and the original error propagated. The PHS final-vector form evaluates its collection expression before invocation and does not use this open iteration protocol. |
| Iterable versus array-like | A string containing a supplementary character contributed one string item through JavaScript iteration. A plain object with an indexed property and length failed without an iterator. The verified PHS unpacking boundary is a typed vector. |
| Rest storage and referenced objects | Pushing an item into the callee's JavaScript rest array left the caller's array length unchanged. Mutating a shared object from a rest entry changed the same object seen by the caller. PHS A22a checks local pack edits, and its shared handles retain their separate identity rules. |
| Optional call skips spread | With the callable null, JavaScript optional invocation skipped creation and traversal of the spread operand. PHS OP5 verifies that an explicit stored-callback emptiness check skips the argument expression before invocation. |

[ECMAScript argument list evaluation](https://262.ecma-international.org/16.0/#sec-runtime-semantics-argumentlistevaluation), [ECMAScript optional chains](https://262.ecma-international.org/16.0/#sec-optional-chains), [PHS variadic comparisons](report.md).

## PHP argument unpacking and keyed binding

The PHP controls ran on 8.5.7 with strict types. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Integer keys and string labels | Integer keys 4 and 9 supplied the first two positional arguments in traversal order. String keys supplied their named parameters out of declaration order. Both PHP calls then supplied an explicit named third argument and returned 123. |
| Invalid order and duplicate binding | A positional item after a named item in the unpacked PHP array raised an error. A later explicit named argument duplicating an unpacked name also raised an error. PHS name binding and tail expansion are governed by its declared fixed arguments and vector boundary. |
| Named tail entries | An unmatched PHP label reached the variadic array with its string key intact. `func_num_args()` excluded that named tail entry in the tested call. PHS accepted an explicit named fixed input with a final typed vector and printed 42. A string-keyed hash at the same expansion site failed with `Unpacked argument requires vector<int64>`. |
| Traversable delegate | Unpacking a PHP generator treated its integer key as positional and its string key as a parameter name, then accepted the final named argument. The PHS unpacking controls exercise vectors. |
| Writable unpacked array | A PHP variadic taking references incremented both elements of the supplied array in place. PHS A22d describes the published read and write limits of typed reference packs, including rejection of the tested indexed and traversal mutations. |

[PHP function parameters and arguments](https://www.php.net/manual/en/functions.arguments.php), [PHP named arguments design](https://wiki.php.net/rfc/named_params), [PHS variadic comparisons](report.md).

## ECMAScript default parameter evaluation

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2015 boundary | Evidence and PHS disposition |
|---|---|
| Omission and explicit values | JavaScript used 42 for omission and explicit undefined, and kept explicit null and zero. PHS with `?int $value = 42` also used the default on omission and passed explicit null and zero through to the body. |
| Dependencies between parameters | A JavaScript default read an earlier bound parameter and returned 42. A read of a later parameter raised ReferenceError. PHS rejected the tested parameter reference with `Parameter defaults require literals`. |
| Scope visible to a default closure | A JavaScript arrow created in the parameter initializer captured an outer binding of 42 even though the body declared the same name with value 7. PHS can express capture in an explicit closure. The tested function-call and parameter-reference forms are rejected as defaults. |
| Fresh collection storage | Two JavaScript calls with a default array each saw an initially empty array. The branch-local PHS control declared `vector<int> $items = []` and appended once per call. Two omitted calls each returned 1. |
| Effectful construction | A PHS parameter declared `Rate $rate = new Rate()` constructed once per omitted call. Two calls printed `D42D42`. The separate cross-file edit exercised changing the default implementation and skipping it for explicit arguments. |
| Abrupt default evaluation | A throwing JavaScript default skipped the following default and body. A throwing PHS constructor default printed `D` once before the enclosing catch printed `C`. The later default and body markers were skipped. A free function call in a PHS scalar default was rejected with `Parameter defaults require literals`. |
| Argument storage | Changing the defaulted JavaScript parameter left the supplied value in `arguments[0]` intact. PHS exposes fixed parameters and typed variadics through their declared bindings. |
| Body strict directive | Node rejected a body-level strict directive on the tested function with a non-simple parameter list. PHS has no corresponding JavaScript strict-directive rule. |

[ECMAScript function instantiation](https://262.ecma-international.org/16.0/#sec-functiondeclarationinstantiation), [ECMAScript function definitions](https://262.ecma-international.org/16.0/#sec-function-definitions), [PHS call comparisons](report.md), [Cross-file default edit](workflows.md#edit-to-add-a-defaulted-provider-input).


## PHP included file scope, results and once state

The PHP controls ran on 8.5.7 using local temporary files. The PHS controls used the branch-local launcher and existing callable-file project evidence.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Caller scope and result | Including a file through a computed path inside a PHP function let that file increment the function’s local from 40 to 41 and return 41. Ordinary require ran it again and returned 42. A typed PHS file body instead publishes parameters and a result. The standalone compiler rejected the tested dynamic include spelling. |
| Once after an ordinary include | After the successful PHP include, `include_once` on the same path returned true without executing the body again. The later ordinary require still executed it. PHS FB2 tracks its selected callable-file once policy. |
| Missing file | PHP include of the absent local file issued warnings and returned false. Require issued a warning and raised a catchable Error. A PHS literal require of an unselected file failed before execution with `Missing selected file body`. |
| Exception before the file body finishes | The PHP body incremented an attempt counter and threw. After the caller caught the exception, a second `require_once` returned true and did not rerun the file. The PHS FB2 control retried a failed body and skipped later calls after success. |

[PHP include](https://www.php.net/manual/en/function.include.php), [PHP require](https://www.php.net/manual/en/function.require.php), [PHP require_once](https://www.php.net/manual/en/function.require-once.php), [PHS callable-file contract](../../compiler_frontends.md#php-file-bodies), [PHS execution evidence](cases.md#callable-file-bodies).


## PHP function-local static state

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Persistent local and dynamic initializer | A static local used an effectful initializer. It ran on the first attempt, threw, then ran again on the next call. Successful calls returned 41 and 42, with no third initialization. PHS rejected the function-local static declaration. A private class static slot initialized to 40 returned 41 and 42 through its owner method. FB2 verifies retry for a separate callable-file initialization boundary. |
| Inherited method shares static local | Calling the inherited method through base, child and base produced 1, 2 and 3. PHS class-static evidence verifies base and child access to the same inherited declared field. |
| Closure instances and aliases | A closure factory made two callbacks with independent static locals. Calling the first, its alias and the second returned 1, 2 and 1. PHS closure captures and explicit owners carry separate state with their own lifetime rules. |
| Unset releases the local binding | Unsetting the statically bound local after an increment did not reset the stored slot. The next call returned 2. PHS NR1 and NR2 define the separate reset behavior for supported nullable storage and non-owning aliases. |

[PHP static local scope](https://www.php.net/manual/en/language.variables.scope.php#language.variables.scope.static), [PHS static data](report.md#static-data-qualified-by-a-value), [PHS retryable initialization](report.md#retryable-one-time-initialization).


## PHP dynamic variable names and global table access

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Computed local declaration and read | PHP assigned through a runtime string containing `count` and read 42 through the ordinary local name. PHS rejected `$$name`. Its explicit `hash<int,string>` control set and read the selected key, preserving the typed integer payload. |
| Grouping a computed name and indexed read | PHP `${$a[0]}[0]` used the first element of `$a` as the variable name and then indexed the selected value, returning 42. A PHS computed field or collection key is handled by its receiver contract. The audited local binding syntax has a separate name boundary. |
| Computed global binding and missing slot | PHP `global $$name` updated a selected global to 42. Declaring a previously missing global inside a function created a present null slot. PHS uses file-level typed declarations and rejected the tested lookup through `$GLOBALS`. |
| Snapshot of global values | Copying PHP `$GLOBALS` to an ordinary local array and assigning its scalar key left the original global unchanged. The separate reference-binding ledger covers explicit aliased globals. PHS collection copies and shared handles have distinct identity rules. |

[PHP variable variables](https://www.php.net/manual/en/language.variables.variable.php), [PHP global table](https://www.php.net/manual/en/reserved.variables.globals.php), [PHS entry bindings](../../compiler_entry_v0_2.md), [PHS key presence comparisons](report.md#missing-keys-and-present-null-entries).


## PHP constant declaration and namespace lookup

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher and two-source project mode.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Root fallback and later runtime declaration | A PHP namespaced function initially read the root constant. After defining the namespaced constant dynamically, that same previously executed read site still returned 7 on PHP 8.5.7. A fresh read site returned 42 and explicit root qualification still returned 7. A PHS namespaced consumer reported an unknown unqualified constant when only the root declaration existed. Explicit root qualification emitted C++. |
| Computed constant names | PHP `define` and `constant` wrote and read the fully qualified name assembled at runtime. PHS rejected the tested `define` call. RC3 and NI3 cover declarative constant identity and prepared imports. |
| Typed class constants | A PHP typed class constant initialized with `6 * 7` returned 42, as did the equivalent PHS declaration and access. PHP separately rejected a string initializer for a typed integer constant and rejected overriding a final constant. Those two controls establish PHP declaration behavior. |
| Missing names | PHP caught an Error when reading an undefined constant at runtime. The branch-local PHS project reported the unresolved constant at the referring source before execution. |

[PHP constant syntax](https://www.php.net/manual/en/language.constants.syntax.php), [PHP namespace fallback](https://www.php.net/manual/en/language.namespaces.fallback.php), [PHP class constants](https://www.php.net/manual/en/language.oop5.constants.php), [PHS namespace and constant contract](../../namespaces_v0_2.md), [PHS constant comparisons](report.md#constant-evaluation).


## PHP labeled jumps, alternate suites and directives

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Jump out of protected work | PHP jumped out of a loop in a protected region and ran its finally clause before the target, printing `cleanup,done`. PHS rejected the tested goto syntax. A PHS structured break and finally reached the same two successive effects in the reduced case. |
| Invalid jump targets | PHP rejected jumping into a foreach body, crossing a function boundary to an outer label, and leaving a finally through goto. PHS LF1–2 cover structured loop transfer and cleanup, including the tested restriction on leaving finally. |
| Alternate suites | PHP ran a colon-delimited if containing a colon-delimited foreach and printed 42. The branch-local PHS compiler rejected the tested colon form. Its control used a braced body. |
| Scoped ticks directive | PHP's tested ticks block called a registered observer twice for two assignments. The PHS compiler rejected the tested `declare(ticks=1)` spelling. The PHP scalar strictness ledger treats the distinct file-level strict-types directive. |

[PHP goto](https://www.php.net/manual/en/control-structures.goto.php), [PHP alternative syntax](https://www.php.net/manual/en/control-structures.alternative-syntax.php), [PHP declare](https://www.php.net/manual/en/control-structures.declare.php), [PHS loop cleanup comparisons](report.md#loop-transfer-cleanup).


## PHP conditional and nested declaration publication

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Forward reference to an unconditional declaration | A PHP call before the definition’s source location returned 7. PHS likewise admitted a forward call to an unconditional source function and returned 42. The compiler workflow traces declaration collection before body preparation. |
| Conditional function and class publication | A PHP branch-defined function was absent before the branch ran and callable afterward. A class in a false branch was absent. The PHS branch-local compiler rejected the nested function declaration. NI6 verifies provider selection in the project inventory. |
| Scope and lifetime of a nested named function | PHP published the inner function only after invoking the outer function. The inner function was then callable outside the outer function, and its body did not capture the outer local. PHS rejected the nested named declaration. An explicitly captured PHS arrow callable ran and returned 42. |
| Revisiting a declaration path | PHP stopped with a redeclaration diagnostic when the outer function executed the same inner declaration again. The active PHS compiler workflow diagnoses competing declarations at preparation and preserves prior successful artifacts during an incremental edit. |

[PHP user-defined functions](https://www.php.net/manual/en/functions.user-defined.php), [PHP classes](https://www.php.net/manual/en/language.oop5.basic.php), [Compiler publication verification](workflows.md#compiler-verification-by-workflow-stage), [PHS provider selection](report.md#file-local-imports-of-types-functions-and-constants).


## ECMAScript lexical binding and loop capture

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2015 boundary | Evidence and PHS disposition |
|---|---|
| Temporal dead zone | A JavaScript read via `typeof` of a later block-local variable raised ReferenceError. The same operator on an undeclared name returned undefined. PHS rejected a read before the tested declaration during preparation. |
| Global lexical name versus object property | In consecutive classic scripts evaluated in one Node VM context, the later script could read the earlier `let` and `const` variables by name. They were absent as global-object properties. The global `var` was an object property. Another script redeclaring the lexical name raised SyntaxError. PHS V1 uses declared file-level storage for a typed value readable from a function. |
| Per-iteration capture | JavaScript `for (let i ...)` produced closures reading 0, 1 and 2. Closures over an outer loop variable all read its final value 3. PHS's tested arrow closure saved the integer from its final creation and later returned 2. This tests PHS value capture, while F2 covers explicit local reference capture. |
| Per-item binding and block shadowing | The JavaScript `for (const value of ...)` closures retained 0, 7 and 42 separately. A PHS inner typed declaration shadowed the outer local for its block and printed `42,7` across the block boundary. |

[ECMAScript global declaration instantiation](https://262.ecma-international.org/16.0/#sec-globaldeclarationinstantiation), [ECMAScript per-iteration environments](https://262.ecma-international.org/16.0/#sec-createperiterationenvironment), [PHS entry bindings](../../compiler_entry_v0_2.md), [PHS captures](report.md).


## ECMAScript comma expressions and value extraction

The JavaScript cases ran as an ECMAScript module on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Effects and final value | The JavaScript left operand executed its getter even though only the right value, 42, became the result. A throwing left operand skipped the right effect. PHS rejected the tested parenthesized comma expression in a local initializer. Separate statements can express the ordinary effect sequence. |
| Method receiver | JavaScript `o.read()` and `(o.read)()` preserved the receiver and returned 7. Calling `(0,o.read)()` extracted the function value and its strict-mode receiver was undefined. PHS MB1–2 cover explicit receiver capture and the tested instance callable syntax boundary. |
| Separator versus one argument | JavaScript distinguished `count(7,42)` from `count((7,42))`, yielding argument counts two and one. PHS `echo` admitted separate operands and wrote both values after their corresponding effects. |
| Loop update list | JavaScript sequenced the updates `x++, y+=7` in the loop header and printed 2 and 14. The analogous PHS update list produced the same result. This PHS admission is specific to the tested loop header. |

[ECMAScript comma operator](https://262.ecma-international.org/16.0/#sec-comma-operator), [PHS evaluation contract](../../expression_evaluation.md), [PHS receiver capture comparisons](report.md#callbacks-with-a-retained-receiver).


## ECMAScript object spread and property creation

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2018 boundary | Evidence and PHS disposition |
|---|---|
| Copied properties and shallow identity | The JavaScript spread copied an enumerable own string key and symbol key. It omitted the nonenumerable own key and class method. The copied symbol value shared the original nested object. The PHS typed record control copied its integer fields and preserved the original when editing the copy. |
| Getter order and override | The JavaScript source expression ran first, then its getter, then the subsequent explicit value. That explicit value replaced the copied property. PHS rejected keyed record spread with `Expected property name`. The PHS record assignment and update ran as separate operations. |
| Sources without object fields and abrupt completion | The JavaScript spread ignored null and undefined and copied the tested string's indexed characters. A getter failure skipped the later property expression and left the outer assignment target unchanged. The PHS record construction path binds its declared fields and has no spread in the tested form. |
| Data property creation | A JavaScript object literal spread replaced an own setter with a data property without invoking it. A separate `Object.assign` control invoked the target setter once. PHS property assignment and hooks have separate admission from construction. |

[ECMAScript CopyDataProperties](https://262.ecma-international.org/16.0/#sec-copydataproperties), [ECMAScript object initializer](https://262.ecma-international.org/16.0/#sec-object-initializer), [PHS record comparisons](report.md#records-and-native-representation), [PHS member access comparisons](report.md#computed-property-names).


## ECMAScript array elision and length behavior

The JavaScript cases ran as an ECMAScript module on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Hole versus present undefined | The JavaScript literal had length four. Index zero and index one both read undefined, but only index one was an own key. PHS rejected the tested elision in a vector initializer. |
| Traversal and copy | JavaScript `map` called its callback only for the two present indices and retained the holes in its result. Spreading the same array made all four indices present, with undefined values for the holes. PHS CV3 uses a typed dense traversal and explicit output vector. |
| Deletion and indexed extension | JavaScript deleted index zero without shifting the next entry, then wrote index four and extended length to five. Shrinking length to one deleted the higher entries. PHS rejected the tested indexed unset. Its out-of-range write failed and finally observed the same vector length, one. |
| Constrained length update | In JavaScript, shrinking past a nonconfigurable index threw, while the higher configurable index had already been removed and the length became one. A separate write beyond a nonwritable length threw and left the new index absent. PHS CV1 checks the dense indexed operation and separates growth from indexed assignment. |

[ECMAScript array initializer](https://262.ecma-international.org/16.0/#sec-array-initializer), [ECMAScript array length update](https://262.ecma-international.org/16.0/#sec-arraysetlength), [ECMAScript array mapping](https://262.ecma-international.org/16.0/#sec-array.prototype.map), [PHS dense indexing comparisons](report.md#literal-bases-and-dense-index-boundaries).


## ECMAScript arrow receiver and surrounding bindings

The JavaScript cases ran as an ECMAScript module on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2015 boundary | Evidence and PHS disposition |
|---|---|
| Lexical receiver and arguments | A JavaScript arrow returned from an instance method retained both its receiver and the method’s argument zero. Calling the arrow with a different receiver and argument still returned `[42, 0]`. The regular nested function used the explicit call receiver and returned 7. |
| Owned callable boundary | The tested PHS method returning an arrow over `$this` failed with `Owned callable cannot erase a borrowed environment`. The PHS free function taking a typed shared `Reader` and capturing it by value returned an owned callable that produced 42. MB1 scores the retained receiver operation. |
| Instance arrow field and construction | Two JavaScript instances each initialized their own arrow field. Calling the first field with the second receiver returned the first value, and the two callable objects had different identities. Constructing through an arrow threw TypeError. PHS callable field tests use explicit signatures and construction is a separate nominal operation. |
| Concise value versus labeled block | A parenthesized JavaScript object literal was returned by the arrow, while the corresponding braced body parsed the name as a label and returned undefined. PHS tests distinguish typed concise arrow results from ordinary function bodies. |

[ECMAScript arrow functions](https://262.ecma-international.org/16.0/#sec-arrow-function-definitions), [PHS retained receiver comparisons](report.md#callbacks-with-a-retained-receiver).


## ECMAScript BigInt operations and conversion

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ES2020 boundary | Evidence and PHS disposition |
|---|---|
| Width and literal admission | JavaScript incremented the signed 64-bit maximum as a BigInt and produced 9223372036854775808 exactly. PHS rejected the tested BigInt suffix. A runtime signed-overflow control printed the minimum integer on this toolchain, an observation outside the guaranteed signed arithmetic domain. |
| Quotient, remainder and invalid operands | JavaScript BigInt and PHS integer operators both returned negative two and negative one for the quotient and remainder of negative seven by three. JavaScript raised RangeError for a zero divisor and a negative BigInt exponent, and TypeError for mixed Number addition. |
| Shifts | JavaScript BigInt accepted a negative left shift count, producing zero for the tested `1n << -2n`. Unsigned right shift raised TypeError. The PHS tested negative count failed with `shift_count_out_of_range`. |
| Conversion and equality | JavaScript parsed the decimal string 9007199254740993 exactly as BigInt. Converting the already rounded Number produced 9007199254740992. Loose equality equated BigInt 42 with Number 42 and the integer string, while strict equality kept the number kinds distinct. The decimal-point string did not compare equal. PHS NE1 checks adjacent exact integers within int64. |
| Map key identity across numeric kinds | JavaScript Map stored Number one and BigInt one as separate keys and returned their separate values. PHS exact typed keys and shared-object keys have their own case evidence. |

[ECMAScript BigInt type](https://262.ecma-international.org/16.0/#sec-ecmascript-language-types-bigint-type), [ECMAScript loose equality](https://262.ecma-international.org/16.0/#sec-islooselyequal), [PHS scalar contract](../../compiler_scalars_v0_2.md), [PHS numeric identity comparison](report.md#numeric-identity-and-promotion).


## ECMAScript numeric equality at lookup boundaries

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| NaN in scalar tests and lookup | JavaScript strict equality rejected NaN against itself. `Object.is` and array `includes` recognized it, while `indexOf` returned negative one. A PHS NaN formed by subtracting an infinity from itself failed the tested strict self-comparison. Dividing floating zero by zero reached the separate checked division diagnostic. |
| Signed zero | JavaScript strict equality, includes and indexOf treated negative zero as matching zero. Object.is distinguished the signs. The PHS tested strict equality compared both floating zeros as equal. |
| Hole lookup | On a list containing a hole and no explicit undefined, JavaScript includes found undefined and indexOf returned negative one. The two operations have distinct hole handling as well as equality rules. PHS reports dense indexing and explicit nullable payloads through their separate contracts. |
| Keyed collections and property keys | JavaScript Map stored a single entry for both zero signs and one for both NaN keys, retaining the later values. Iteration exposed the zero key as positive zero. Ordinary computed property names converted Number one, BigInt one and the string one to the same text key. PHS rejected the tested float-keyed hash specialization. |

[ECMAScript SameValueZero](https://262.ecma-international.org/16.0/#sec-samevaluezero), [ECMAScript indexOf](https://262.ecma-international.org/16.0/#sec-array.prototype.indexof), [ECMAScript includes](https://262.ecma-international.org/16.0/#sec-array.prototype.includes), [PHS scalar contract](../../compiler_scalars_v0_2.md), [PHS numeric equality cases](report.md#numeric-identity-and-promotion).


## ECMAScript Unicode separators and escaped names

The JavaScript cases ran on Node v22.23.1. The PHS controls used the branch-local launcher.

| ECMAScript boundary | Evidence and PHS disposition |
|---|---|
| Unicode line terminators | U+2028 and U+2029 ended the JavaScript return before the following 42 and caused a syntax error between an arrow parameter list and its arrow. Both characters were admitted inside the tested JavaScript string. PHS rejected both separators between source tokens and preserved U+2028 in the tested quoted literal. |
| Escaped binding identity | JavaScript `let \u0061 = 42` bound the name read by `a`. Declaring both spellings in one lexical scope raised SyntaxError. PHS rejected the tested escaped sigil name. |
| Escaped keyword in distinct positions | JavaScript rejected the escaped spelling of `class` as a lexical binding, but admitted it as an object property name and returned 42 through the ordinary property access. PHS LX5 tracks its separate variable, declaration and member-name contexts. |

[ECMAScript line terminators](https://262.ecma-international.org/16.0/#sec-line-terminators), [ECMAScript identifier names](https://262.ecma-international.org/16.0/#sec-identifier-names), [PHS lexical comparisons](report.md#keywords-in-name-positions).


## PHP enum case identity and construction

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Case identity and alias | A PHP class constant alias compared identical to the referenced zero-valued case. The bound case’s value property rejected an attempted write. PHS EB2 checks nominal comparison and the backed-case probe verifies explicit name and value projection. |
| Backed value lookup | PHP `tryFrom(7)` returned null and `from(7)` raised ValueError for the absent integer. A weak-mode numeric string selected the integer-backed case. Strict mode rejected the string. PHS rejected the tested `Status::from` spelling and its `enum_from_value` control diagnosed the invalid integer. |
| Constant backing expressions | PHP evaluated `OFFSET + 2` to integer 42 and accepted a constant alias to that case. PHS rejected the backing expression and demands a literal. |
| Duplicate detection and entry mode | PHP 8.5.7 listed both cases through `cases()` when their backing expressions both decoded to 42. Direct case access and either backing lookup produced a catchable duplicate-value Error. PHS diagnosed the same value collision during preparation. |
| Weak lookup of floats and booleans | PHP 8.5.7 accepted exact float 42.0 and truncated 42.5 with a deprecation diagnostic. The same runtime accepted false and true for cases backed by 0 and 1 in weak mode. That Boolean observation differs from the manual's other-types summary. Strict mode rejected the tested floats, Boolean and numeric string. PHS rejected the numeric string at its integer lookup boundary. |
| Writable alias to a case value | PHP rejected taking a reference to the readonly case value. PHS exposes `enum_value` as a value projection. |
| Authored name of an enum lookup method | PHP rejected a backed enum declaring its own `tryFrom` because the builtin already owns that name. PHS admitted an ordinary authored static `tryFrom` and invoked it explicitly. |
| Declaration order and introspection | PHP `cases()` returned zero then ready in declaration order. The audited PHS compiler rejected the tested `Status::cases()` call. |
| Methods and stored fields | PHP called a method contributed through a trait on an enum implementing an interface. The direct PHS enum method ran and returned ready. Both languages rejected the tested ordinary stored property declaration on an enum. This PHS control covers the authored method and property boundary. |

[PHP backed enums](https://www.php.net/manual/en/language.enumerations.backed.php), [PHP enum methods](https://www.php.net/manual/en/language.enumerations.methods.php), [PHP enum listing](https://www.php.net/manual/en/language.enumerations.listing.php), [PHS backed enum comparisons](report.md#decoding-backed-enum-values).


## PHP cloning and shared member storage

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Distinct outer object and shared child | Cloning a PHP box retained its child identity. Mutating through the clone changed the original box’s child. Copying a PHS data struct likewise preserved the shared child while updating a copied scalar field left the original scalar unchanged. |
| Clone hook before explicit override | PHP `clone($original, ['id' => 42])` ran the hook while the copied ID was still 1, then assigned 42 to the clone. The PHS record copy and explicit field write ran as separate operations. The audited launcher rejected the tested PHP clone expression. |
| Explicit deeper copy | A PHP clone hook explicitly cloned the child. After mutation the old and new children held 7 and 42. The PHS shared-child control used ordinary value copying of the parent record. |
| Reference container shared after clone | A PHP property bound to an external scalar reference remained aliased in the clone. Writing 42 through the clone produced 42 in the original property and the external slot. PHS reference admission and shared-object identity have separate checks. |
| Override visibility | A global call could override a `public(set) readonly` field. It could not override a default-set-visibility readonly field or a `private(set)` field. A method of the declaring class overrode both restricted fields. |
| Partial effects on override failure | The clone hook exposed the new object in a static slot. A successful public override followed by a forbidden private-set write left the first override visible on that object. Reversing the override order left the public value unchanged. The clone expression threw in both orders. |
| Override key and value admission | A string incompatible with the integer property raised `TypeError`. A numeric key created a dynamic property readable as `$copy->{'42'}` in the tested PHP 8.5.7 patch. The named override also applied. [Override controls](cases.md#php-clone-overrides-visibility-and-partial-effects). |

R13 ran the same two-field copy and edit in PHS, PHP 8.5.7, and Swift 6.2.3. All three preserved the original ID, modified the copied ID, and verified that both records still referred to the same mutable child. [Scored comparison](report.md#records-and-native-representation).

[PHP object cloning](https://www.php.net/manual/en/language.oop5.cloning.php), [PHS record comparisons](report.md#records-and-native-representation), [PHS writable views](report.md#returning-writable-views).


## PHP anonymous class declaration identity

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Inline interface implementation | A PHP factory constructed an anonymous class with a private typed constructor input, implemented an interface, and used a trait to supply its reader. The two instances returned 42 and 7. PHS rejected the tested inline class spelling. A named final implementation and a typed interface-returning factory produced the same values. |
| Declaration identity across evaluation | Two PHP instances from the same anonymous declaration shared their class identity and remained distinct objects. An instance from a separate declaration had a different class identity. PHS names the concrete declaration in its tested factory while exposing an interface to callers. |
| Static state per declaration | The two PHP instances from the same declaration observed one static construction count of two. PHS ST1–ST4 cover static storage on named classes and contributed traits. |
| Boundary for serialization | PHP rejected serializing the tested anonymous instance before producing a serialized record. The PHS comparison concerns typed construction and invocation. Serialization protocol and helper coverage remain separate. |

[PHP anonymous classes](https://www.php.net/manual/en/language.oop5.anonymous.php), [PHS nominal contracts](report.md#joining-object-contracts), [PHS static storage comparisons](report.md#static-data-qualified-by-a-value).


## PHP object iteration and receiver visibility

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Default field traversal and scope | PHP foreach from outside a class visited its public field. Traversal from an owner method visited the public, protected and private fields. PHS rejected foreach on the tested ordinary class with an identical public field. |
| Writable default traversal | In PHP, an external foreach using a reference binder updated the visible field to 42. The typed PHS writable traversal cases cover explicit collection slots. Ordinary instance fields are governed by declared member access. |
| Iterator factory versus visible fields | PHP `IteratorAggregate` used a generator to yield a chosen key and value instead of enumerating the public field. A second traversal requested a new iterator after the first broke. PHS used an explicit `Iterator<int>` stateful record whose `next` supplied 42 and then ended. Traversing the same record again yielded no further value. |

[PHP object iteration](https://www.php.net/manual/en/language.oop5.iterations.php), [PHP IteratorAggregate](https://www.php.net/manual/en/class.iteratoraggregate.php), [PHS traversal contract](../../collection_traversal.md), [PHS writable traversal](report.md#writable-traversal-and-alias-lifetime).


## PHP nominal object comparison and identity

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Field comparison versus owner identity | PHP loose comparison accepted two instances of the same class whose private mixed field held integer 42 and text `"42"`. Strict comparison rejected their identity and accepted an alias to the same instance. PHS loose comparison distinguished the two constructed class instances in the control and strict comparison accepted the alias. |
| Class and nested value | PHP loose equality rejected a derived instance compared with a base instance even though the corresponding field matched. Separate holders containing the two equal PHP base objects compared equal. PHS shared equality uses the related-owner boundary. A direct equality expression between two equal PHS data records was rejected in the tested command. |
| Ordering | PHP’s spaceship operator returned negative one for the same-class pair with private field values 7 and 42. The branch-local PHS compiler rejected that operator for the tested shared owners. Explicit scalar comparison remains available on an accessible field or through an authored method. |

[PHP object comparison](https://www.php.net/manual/en/language.oop5.object-comparison.php), [PHS boxed and numeric comparison](report.md#numeric-identity-and-promotion), [PHS shared identity comparison](report.md#missing-keys-and-present-null-entries).


## PHP autoload demand, failure and retry

The PHP controls ran on 8.5.7 using local temporary files. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Name spelling without loading | A PHP import alias's `::class` value was the qualified target name. A subsequent `class_exists(name, false)` returned false. Neither step invoked the registered autoloaders. PHS NI1 verifies aliases bound to declared types through project preparation. |
| Ordered loading and exception | The first PHP loader saw the qualified name and threw. The second loader was skipped. Catching the error and retrying construction called both loaders, let the second publish the selected class, and returned 42. The audited PHS compiler rejected the attempted runtime loader registration call. |
| Reuse and unresolved type | A second successful PHP construction returned 42 without invoking the loaders again. PHS construction with the missing qualified type failed before execution. The branch project model selects the sources that can publish declarations. |

[PHP autoloading](https://www.php.net/manual/en/language.oop5.autoload.php), [PHP class_exists](https://www.php.net/manual/en/function.class-exists.php), [PHS namespace contract](../../namespaces_v0_2.md), [PHS import and source selection](report.md#file-local-imports-of-types-functions-and-constants).


## PHP callable receiver and scope rebinding

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Temporary receiver | PHP called a closure bound to an owner holding 7, called it temporarily on a second receiver holding 42, then called it again on the original. The trace was `7,42,7`. The branch-local PHS callable type rejected the tested member `call()` spelling. |
| Scope change and private access | PHP bound an ordinary closure to the second receiver and to its declaring class scope. The closure read the private value 42. A PHS closure declared outside that owner was rejected for directly reading a private field. Capturing the receiver and calling its public method returned 42. |
| Arrow receiver and invalid bindings | A PHP arrow using `$this` also observed the temporary receiver selected by `Closure::call`. Binding an instance to a static closure or binding a method closure to an unrelated object reported invalid bindings and returned null in the tested version. PHS MB1 verifies explicit owned capture of a typed receiver. |

[PHP Closure::bindTo](https://www.php.net/manual/en/closure.bindto.php), [PHP Closure::call](https://www.php.net/manual/en/closure.call.php), [PHS retained receiver comparisons](report.md#callbacks-with-a-retained-receiver).


## PHP readonly field initialization and lifecycle

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher. The Swift inheritance control used Swift 6.2.3 in Swift 6 mode.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Uninitialized readonly field | PHP admitted a class with a readonly integer and no initializer. Reading it before initialization raised Error. The owner could unset the still-uninitialized field. PHS rejected the tested declaration without a default or constructor. |
| Descendant initialization | A PHP child constructor initialized its inherited readonly field to 42. A PHS child called its parent’s constructor explicitly, which initialized its field to 42. Swift likewise ran a child that called the base initializer and rejected the attempted later assignment to the inherited let property. |
| Modification after initialization | PHP rejected unsetting the initialized readonly property even through the owner’s method. PHS rejected the tested post-construction owner assignment at preparation. |
| Reinitialization in clone | PHP permitted its clone hook to initialize the copied readonly field again, leaving the original at 7 and the clone at 42. PHS R7 constructs a separate record with an explicitly chosen value. Its tested clone expression was rejected. |

[PHP readonly properties](https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties), [Swift initialization](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/initialization/), [PHS required field rules](../../type_use_modifiers.md), [PHS constructor comparisons](report.md#constructor-parameters-bound-to-fields).


## PHP serialization hooks and instance restoration

The PHP controls ran on 8.5.7 using values produced by the same test. The PHS controls used the branch-local launcher. The comparison covers hook dispatch and object initialization.

| PHP boundary | Evidence and PHS disposition |
|---|---|
| Modern hook precedence | An object declaring both modern and legacy hooks ran `__serialize` and `__unserialize`. The two legacy hook markers were absent. PHS admitted an ordinary authored method named `__serialize` and ran it when explicitly called, while the tested `serialize($m)` call was unresolved. |
| Restoring private state | The PHP round trip ran the constructor once for the original object. Restoration then ran the custom hook and set the fresh object's private integer from its payload, leaving the original at 41 and the restored instance at 42. A typed PHS factory explicitly constructed the restored owner and also produced 42. |
| Legacy hooks | A PHP class with only `__sleep` and `__wakeup` printed both markers in that order. The wakeup method changed the restored value to 42. PHS uses the tested explicit factory for the typed initialization path. |

[PHP magic serialization methods](https://www.php.net/manual/en/language.oop5.magic.php#object.serialize), [PHP object serialization](https://www.php.net/manual/en/language.oop5.serialization.php), [PHS construction comparisons](report.md#constructor-parameters-bound-to-fields).

## ECMAScript regex flags and match cursors

Node v22.23.1 ran the literal controls. PHP 8.5.7 ran the empty-match enumeration comparison. The PHS column gives the offset disposition from the existing PHS contract. These rows cover observable semantics reached through a literal and its matching protocol.

| Flag interaction | Observed behavior and PHS disposition |
|---|---|
| Empty result under direct global execution | Two consecutive calls to `/(?=)/dgu.exec("😀x")` both returned index 0 and left `lastIndex` at 0. A hand-written loop needs its own progress rule. The PHS span operation counts an empty full match as a hit and leaves the next offset to the caller. |
| Empty result under global enumeration | `"😀x".matchAll(/(?=)/dg)` yielded zero-length spans at 0, 1, 2 and 3. Replacing `dg` with `dgu` or `dgv` skipped the interior offset and yielded 0, 2 and 3. The span indices still count UTF-16 code units. PHP's byte offsets for the same empty pattern were 0–5 without UTF mode and 0, 4 and 5 with it. The PHS regex contract also uses byte offsets. |
| Enumeration snapshots the starting cursor | Set `lastIndex = 1` on `/x/dg`, create a match iterator for `"xx"`, then set the original cursor to 0. Iteration yielded only index 1 and left the original cursor at 0. The PHS contract exposes the starting offset as a call argument. |
| Combined global and sticky flags | `"xx x".matchAll(/x/dgy)` yielded 0 and 1, then stopped at the space. The match at index 3 was outside the contiguous run. The original regex cursor stayed at 0. The PHS contract provides engine pattern anchoring and explicit byte offsets as separate choices. |
| Indices without a stateful flag | `/x/d` with `lastIndex = 99` still matched span `[0, 1]` on `"xx"` and left the property at 99. The indices flag alone controls result shape. PHS exposes offsets in typed capture records selected at the call site. |
| Seeded cursor inside a surrogate pair | On `"😀x"`, Node with `/./duy` and `lastIndex = 1` returned span `[0, 2]` and advanced to 2. This observation concerns a manually chosen index inside a UTF-16 pair. The PHS contract specifies byte offsets. An interior UTF-8 start was not exercised in this control. |

[ECMAScript builtin execution](https://262.ecma-international.org/16.0/#sec-regexpbuiltinexec), [Global enumeration](https://262.ecma-international.org/16.0/#sec-regexp.prototype-@@matchall), [String index advancement](https://262.ecma-international.org/16.0/#sec-advancestringindex), [PHS pattern and offset contract](../../regex_module.md).

## ECMAScript import-call evaluation and attributes

Node v22.23.1 ran the import controls against local data URLs. The branch-local PHS launcher diagnosed `$module = import("model.phs");` as `Unknown function: import`. The PHS project source list and namespace imports supply declarations during preparation.

| Import-call boundary | Evidence and PHS disposition |
|---|---|
| Argument evaluation and synchronous failure | A throwing options expression was caught immediately around `import(specifier, options())`. No import promise was returned. PHS source selection occurs before execution. |
| Specifier coercion and attribute access | The observed trace was options expression, specifier conversion, `with` getter, promise returned, rejection handled. The getter threw, and the promise carried that error. PHS namespace aliases identify declarations without executing a runtime specifier expression. |
| Attribute shape and host support | Node required the JSON type attribute for the JSON data URL. A numeric type value and an extra unsupported string key each caused rejection. An enumerable symbol key with a numeric value was ignored, and the valid JSON import produced 42. The property filtering and string-value validation come from ECMA-262. JSON handling and key support are Node host behavior. |
| Successful completion and namespace identity | Importing the same JSON URL with equivalent supported attributes produced the same namespace identity, including when one attribute object also had an ignored symbol key. The PHS example produces a prepared declaration reference through a lexical alias. |

[ECMAScript import calls](https://262.ecma-international.org/16.0/#sec-import-calls), [PHS namespaces](../../namespaces_v0_2.md), [PHS file-local imports](report.md#file-local-imports-of-types-functions-and-constants).

## ECMAScript Unicode regex folding and set operations

Node 22.23.1 ran the anchored pattern controls. PHS rejected the tested JavaScript-style literal and exposes PCRE2 pattern strings through its regex module. These rows concern the ECMAScript grammar and matching rules. They establish no equivalence with PCRE2 pattern semantics.

| Flag interaction | Executed disposition |
|---|---|
| Negated property escape under case folding | The anchored `\P{Lowercase_Letter}` matched both `a` and `A` with `iu`. With `iv` it matched neither letter and still matched digit zero. In Unicode-sets mode the property set and character universe participate in folding before the complement. |
| Negating the enclosing class | The anchored `[^\p{Lowercase_Letter}]` matched zero and rejected both letters under both flag combinations. The Unicode-mode class inversion occurs at the character matcher, so the two negation spellings differ in this control. |
| Intersection and subtraction use folded sets | Under `iv`, `[A&&a]` matched `A`, and `[A--a]` rejected it. The two operands contribute the same folded character in this example. |
| Word membership and boundaries | The anchored `\b\w\b` matched the Kelvin sign and long s with both `iu` and `iv`, and rejected those characters with `i` alone. The letter é was rejected in all three modes. |
| String sets and simple folding | The anchored `[\q{ss}]` under `iv` matched `ss` and rejected the single character ß. This control distinguishes per-code-point simple case folding from an expansion of one character to multiple characters. |

[ECMAScript regex compilation](https://262.ecma-international.org/16.0/#sec-pattern-semantics), [ECMAScript character complement](https://262.ecma-international.org/16.0/#sec-charactercomplement), [PHS regex contract](../../regex_module.md).

## PHP destructuring keys, source errors and references

The PHP controls ran on 8.5.7. The PHS controls used the branch-local launcher.

| Destructuring boundary | Evidence and PHS comparison |
|---|---|
| Computed keys and assignment result | PHP evaluated the key functions in written order and returned a value strictly equal to the original array from the assignment expression. PHS limits flat destructuring to statements with literal keys. |
| Missing key with default warning behavior | A warning handler that returned normally let PHP write null for the missing key and continue to the later present zero. The PHS typed-hash control stopped at the missing key. |
| Missing key when recovery throws | A PHP warning handler threw `ErrorException`. The caller caught it and observed 42, 8 and 9 in the three destinations, preserving only the first write. The PHS finally block observed the same values, and the bound-check failure propagated out of the source program as `hash_missing_key`. |
| Scalar and null RHS | PHP 8.5.7 wrote null to both targets when given null, quietly. An integer RHS produced one warning per target while also assigning nulls. The PHS flat pattern requires an indexed collection. |
| Skips and reference targets | PHP accepted `[, &$tail] = $pair`, and writing through the alias changed the source's second entry to 99. The PHS reference-target control failed parsing. Its separate skipped-position control also failed parsing. |

[PHP list semantics](https://www.php.net/manual/en/function.list.php), [PHS flat destructuring contract](../../array_semantics.md#php-flat-destructuring-assignment), [PHS failure observables](phs-reference-index.md#flat-destructuring-conversion-and-publication-order).

## ECMAScript await and asynchronous return boundaries

Node 22.23.1 ran the controls against the ordinary await and async-function resolution rules.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| A synchronous caller after an async provider edit | The same direct call returned a number with the synchronous provider and an object fulfilling to 42 with the async provider. ECMAScript imposed no await requirement at that site. PHS S7 diagnoses the stale direct call during preparation. |
| Await applied to a plain result | A caller awaited a function returning the ordinary integer 42. The trace was `before,sync-read,caller,value=42`. The async body continued in a later job even for the plain value. PHS S7 diagnoses awaiting an ordinary function. |
| Returning a rejected promise from a protected region | With `return fail()` inside try, the outer promise adopted the rejection, and the caller caught the original error object. Changing to `return await fail()` let the inner catch handle that same object and return 42. The PHS direct-call contract requires consuming the task before returning its typed value. |

[ECMAScript await](https://262.ecma-international.org/16.0/#await), [Async migration evidence](workflows.md#edit-make-a-module-metadata-read-suspend).

## PHP fiber lifetime and forced cleanup

PHP 8.5.7 ran these controls. The branch-local PHS current comparison is direct cooperative await and lexical cleanup.

| Fiber boundary | Executed disposition and PHS comparison |
|---|---|
| Last reference to a suspended fiber | Clearing the last owner of a suspended Fiber ran its finally immediately. The ordinary statements after suspension were skipped. The outer trace was `paused,cleanup,released`. PHS S2 rejects a retained task local, so the tested source has no corresponding task ownership operation. |
| Suspension during forced closure | A nested suspension attempted from finally during forced closure raised `FiberError` with `Cannot suspend in a force-closed fiber`. PHS S4 verifies an ordinary pending return crossing suspended finally. That control covers a different exit mode. |
| Suspension from a destructor in a live fiber | The object's destructor suspended, returned control to the caller, resumed, and let the enclosing Fiber return 42. The manual dates destructor fiber switching to PHP 8.4. The branch-local PHS nested `Fiber::suspend()` control was unresolved. |
| Observation and transitions | `getReturn()` before startup raised `FiberError`, the current fiber reported running from inside its body, a successful terminal return supplied 42, and a resume after termination raised `FiberError`. PHS directly awaited a typed result and has no tested retained handle for observing those states. |

[PHP fibers](https://www.php.net/manual/en/language.fibers.php), [PHP Fiber return state](https://www.php.net/manual/en/fiber.getreturn.php), [PHP Fiber RFC](https://wiki.php.net/rfc/fibers), [PHS suspension and cleanup](report.md#awaiting-work).

## PHP numeric literal radices and range

PHP 8.5.7 ran with 64-bit integers. The PHS controls used the branch-local launcher.

| Literal boundary | Executed disposition and PHS comparison |
|---|---|
| Leading-zero decimal shape | PHP interpreted `010` as octal 8 and rejected integer `08`. PHS interpreted both as decimal. Adding a decimal point in `08.0` admitted the floating spelling in both languages. |
| Uppercase explicit radix marker | Both accepted `0O052` and `0X2A` as 42. PHP also accepted `0B101010`. PHS rejected that binary control. |
| Digit separators within a token | PHP accepted `0x2_A`, `1_0.2_5` and `1e1_0`. It rejected separator positions immediately following the hexadecimal prefix or immediately preceding the exponent marker. PHS rejected the tested separator forms. |
| Integer magnitude outside the signed range | PHP parsed `0x8000000000000000` as a float, including when preceded by minus. PHS rejected that unsigned magnitude in isolation and accepted the immediate signed hexadecimal minimum as an exact integer. |
| Floating exponent range | PHP parsed `1e9999` as infinity and `1e-9999` as floating zero. The branch rejected the overflow spelling and accepted the underflow control with output zero. |

[PHP integer grammar](https://www.php.net/manual/en/language.types.integer.php), [PHP numeric separator RFC](https://wiki.php.net/rfc/numeric_literal_separator), [PHS literal comparisons](report.md#literal-bases-and-dense-index-boundaries).

## ECMAScript Number and BigInt literal admission

Node 22.23.1 evaluated the cases in strict code. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| BigInt suffix and radix forms | JavaScript accepted `0n`, `0x2an`, `0B101010n` and `4_2n`. It rejected leading-zero decimal BigInt forms `00n` and `01n`, and rejected applying the suffix to fraction or exponent spellings. PHS rejected both the decimal and hexadecimal BigInt controls. |
| Separator position | JavaScript rejected separators immediately after the hexadecimal prefix and immediately before `n`. It accepted an internal exponent separator in `1e1_0`. PHS rejected the tested separator spellings. |
| Adjacency to the next token | In Node, `3in {}` was a syntax error while `3 in {}` evaluated to false. The numeric-token boundary requires separation from an immediately following identifier-start character. PHS LX2 independently checks source token separation. |
| Leading-zero decimal shape in strict code | Both `08` and `08.0` failed the strict JavaScript control. PHS read both as decimal values. The separate Annex B table records legacy leading-zero integer and escape behavior. |
| Extreme exponents and signed zero | JavaScript Number admitted positive infinity from `1e9999` and zero from `1e-9999`. PHS rejected the overflow spelling and accepted the underflow control. JavaScript Number preserved negative zero under unary minus, while negating BigInt zero produced the same BigInt zero. |

[ECMAScript numeric literals](https://262.ecma-international.org/16.0/#sec-literals-numeric-literals), [PHS lexical comparisons](report.md#literal-bases-and-dense-index-boundaries).

## PHP numbered exit operands

PHP 8.5.7 and the branch-local PHS launcher ran these controls. The switch-target comparison appears in the [selection ledger](#php-switch-and-match-selection).

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Parenthesized literal | PHP admitted `break (2);` and exited both loops. PHS required the depth directly after the keyword. |
| Explicit radix | PHP admitted hexadecimal, binary and explicit octal spellings of two and exited both loops. PHS rejected all three spellings as exit operands. |
| Leading zero | Ten nested one-iteration loops exposed the difference. PHP interpreted `break 010;` as level eight and printed `8,9,10,`. PHS interpreted it as level ten and printed `10,`. |
| Nonpositive or noninteger operand | Both rejected zero, negative one and a floating literal as depths. |
| Computed depth | Both rejected `break $depth;` and `break 1 + 1;` even with the value fixed at two. |
| Excess depth | Both rejected `continue 3;` in two enclosing loops. |

[PHP break](https://www.php.net/manual/en/control-structures.break.php), [PHP integer literals](https://www.php.net/manual/en/language.types.integer.php#language.types.integer.syntax), [PHS exit comparison](report.md#selection-and-loop-exits).

## ECMAScript label sets and named transfers

Node 22.23.1 ran the controls as ES modules. The PHS controls used the branch-local launcher.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| A breakable block and a same-named binding | A labelled plain block shared its label spelling with a constant and used that constant to decide whether to break. Execution reached the continuation and printed 42. The direct PHS block-label probe failed at the label. An explicit early return in a typed PHS function verified both outcomes. |
| Duplicate active labels | Repeating an enclosing label inside a nested statement was an early error. |
| Reuse after label scope ends | Two sequential blocks reused the same label and both breaks resolved to their respective blocks. |
| Several labels on one loop | A loop prefixed by two labels accepted continue through one name and break through the other. The trace printed 42. PHS numbered transfers select a destination by depth. |
| Iteration requirement for continue | A labelled block containing a loop was a valid labelled break target, but targeting that block with continue from the loop was an early error. |
| Function boundary and unresolved target | A closure could not break to an otherwise enclosing label. A break to a missing label in the same scope also failed. |
| Lexical declaration as a labelled item | Labelling a const declaration directly failed parsing. |

[ECMAScript label sets](https://262.ecma-international.org/16.0/#sec-labels), [ECMAScript labelled statements](https://262.ecma-international.org/16.0/#sec-labelled-statements), [PHS selection and loop exits](report.md#selection-and-loop-exits).

## PHP nested array foreach mutation

PHP 8.5.7 ran the same single-row shape using nested arrays.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Value and reference traversal | Editing the inner array through a by-value binder left the source value at 42. Editing it through a reference binder wrote 7 to the source slot and left the originally copied row at 42. PHS reproduced both outcomes with value traversal and explicit whole-slot replacement. |
| Last reference after traversal | Writing through the PHP reference binder after foreach changed the last stored row to 8. The fresh PHS writable binder was out of scope at the corresponding read after the loop. |

[PHP foreach references](https://www.php.net/manual/en/control-structures.foreach.php), [PHS nested hash controls](phs-reference-index.md#nested-hash-writable-traversal).

## ECMAScript typed array window storage

Node 22.23.1 ran the controls in module mode with built-in Uint8Array instances.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Shared binary window | The subarray of indices 1 through 2 shared the source buffer, had byte offset 1 and used local index 0 for its first byte. Writing to that position changed source index 1. |
| Detached binary window | A slice of the same range had a different buffer and byte offset zero. Later source mutation and slice mutation were independent. PHS CV2 verifies an explicit copied window. |
| Relative and reversed bounds | A subarray starting at −2 yielded the last two values. An end before the start yielded an empty view. PHS CV7 reports a separate explicit bounds policy for its replacement helper. |

[ECMAScript typed array methods](https://262.ecma-international.org/16.0/#sec-properties-of-the-%typedarray%.prototype-object), [PHS slice comparisons](report.md#literal-bases-and-dense-index-boundaries).

## ECMAScript typed array indexed properties and conversions

Node 22.23.1 ran the controls in module mode. The clauses below separate author-visible integer-indexed behavior from the internal witness-record machinery that implements it.

| Clause | Executed disposition and PHS comparison |
|---|---|
| 7.1.21 and 10.4.5.16 · Canonical numeric strings | String keys such as `"-0"`, `"-1"`, `"NaN"` and `"Infinity"` were invalid element indices and did not become own properties. The noncanonical spellings `"00"` and `"1.0"` became ordinary own properties. PHS reports separate typed index and key domains. |
| 10.4.5.1, 10.4.5.3 and 10.4.5.7 · Descriptor and deletion | A live integer index reported writable, enumerable and configurable flags as true. Deletion returned false, as did attempts to install an accessor or disable writability or configurability. |
| 10.4.5.3, 10.4.5.6 and 10.4.5.18 · Out-of-bounds assignment and definition | Setting an invalid index with an object value ran its conversion hook, returned true and stored nothing. Defining the invalid index returned false without running the hook. PHS CV1 diagnoses the tested dense out-of-bounds write. |
| 7.1 numeric conversions and 23.2 · Number and BigInt element types | Uint8Array wrapped integer inputs, truncated fractions and mapped infinity and NaN to zero. Uint8ClampedArray clamped out-of-range numbers and rounded 2.5 to 2 and 3.5 to 4. BigInt64Array rejected a Number input and wrapped 2 raised to the BigInt power 63 to the signed minimum. PHS N1 and its narrowing controls compare checked destination types. |
| 23.2.3.30 · Open versus bounded subarray on resizable storage | With a length-tracking Uint16Array source, a subarray with omitted end grew from length 2 to 5 after resizing the buffer. A subarray with an explicit end kept length 1. |

[ECMAScript integer-indexed objects](https://262.ecma-international.org/16.0/#sec-integer-indexed-exotic-objects), [Typed array windows](#ecmascript-typed-array-window-storage), [Buffer state ledger](#ecmascript-buffer-state-ledger), [PHS dense index comparisons](report.md#literal-bases-and-dense-index-boundaries).

## PHP foreach under source edits

PHP 8.5.7 and the branch-local PHS launcher ran matching array and typed-vector controls. Every edit happened once, on the first body visit. The starting values were 0, 7 and 42.

| Edit | PHP value and reference binding | PHS value and writable binding |
|---|---|---|
| Append 9 | The value traversal printed 0, 7 and 42. The reference traversal also visited 9. Both sources ended at length four. | Value traversal printed 0, 7 and 42 and ended with source length four. Preparation rejected the append in writable traversal. |
| Replace with a shorter nonempty collection | Value traversal printed 0, 7 and 42. Reference traversal printed 0 followed by both replacement elements, 8 and 10. | Value traversal printed 0 and 10. Its next advance used the current positional cursor in the replacement. Preparation rejected the replacement in writable traversal. |
| Replace with an empty collection | Value traversal printed 0, 7 and 42. Reference traversal ended after 0. | Value traversal ended after 0. Preparation rejected the replacement in writable traversal. |
| Overwrite the next existing position | Value traversal printed the original second element, 7. Reference traversal printed its replacement, 8. | Both traversal modes printed 8 at the second visit. The indexed vector write kept the existing length and storage relationship. |

[PHP foreach documentation](https://www.php.net/manual/en/control-structures.foreach.php), [Implemented PHP foreach RFC](https://wiki.php.net/rfc/php7_foreach), [PHS traversal extent contract](../../collection_traversal.md#protocol), [PHS writable traversal contract](../../collection_traversal.md#php-writable-vector-and-hash-foreach).

## ECMAScript Map live traversal and entry identity

Node 22.23.1 ran the mutation controls through both a Map entry iterator and `forEach`. The PHS tests used branch-local typed hashes.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Replace a future value and append a new key | The live Map visit sequence was a=0, b=8, c=9. PHS visited the replacement b=8 and excluded c under its captured extent. H2's capped JavaScript example reproduces this append-only case. |
| Remove an unvisited key before appending | Map skipped the removed b and visited the new c. A visit cap equal to the original size still admits c here. PHS skipped the deleted slot and excluded the new slot beyond the initial extent. |
| Reinsert an already visited key | Map visited a=0, b=42 and then a=9. PHS visited a=0 and b=42 and exposed the new a=9 only in a subsequent lookup. |
| Clear the source and append on the same traversal | The live Map cursor continued to the appended c. The tested PHS hash visit sequence ended after a=0, even though the hash then contained c. |
| Exhausted iterator | A Map iterator that had already reported completion stayed complete after a new key was inserted. |
| Entry pair copying and object identity | Assigning a different key into a returned entry array left the Map key intact. Mutating the object reached through the entry's value was visible through the Map lookup. |

[ECMAScript Map forEach](https://262.ecma-international.org/16.0/#sec-map.prototype.foreach), [Map iterator creation](https://262.ecma-international.org/16.0/#sec-createmapiterator), [PHS bounded traversal](../../collection_traversal.md#protocol), [Append-only comparison](report.md#ordered-tables).

## PHP indexed arithmetic writeback timing

PHP 8.5.7 ran the controls against arrays and an ArrayAccess implementation. The reference manual describes compound assignment forms. The detailed timing below is an execution observation for this release.

| Boundary | Executed disposition and PHS comparison |
|---|---|
| Computed index and late value read | The PHP index function ran before the RHS. The RHS wrote 100 to the selected slot and returned 35. PHP then read the updated value and stored 135. PHS CW4 saved the original 7 and stored 42. |
| Bare index variable rebound by the right operand | The RHS changed the key from zero to one. The PHP result was `[100,44]`, using the new key and its current value 9. The computed-key PHP control reused the previously computed zero. PHS saves the concrete key before RHS evaluation. |
| Removed slot before the arithmetic read | A PHP RHS cleared the array. The operation emitted an undefined-key warning and appended 35 at index zero. The corresponding typed PHS vector path retained the empty vector after a checked writeback failure. |
| ArrayAccess dispatch and result | The PHP subscript trace was key, right operand, getter, setter. It did not use the presence hook, and the expression returned the stored 135. |

[PHP assignment operators](https://www.php.net/manual/en/language.operators.assignment.php), [PHP ArrayAccess](https://www.php.net/manual/en/class.arrayaccess.php), [PHS old-value comparison](cases.md#compound-update-with-an-intervening-write), [PHS removed-slot control](python-reference-index.md#subscription-writeback-after-a-right-hand-side-edit).
