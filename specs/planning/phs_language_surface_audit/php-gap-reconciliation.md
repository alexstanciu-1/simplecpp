# PHP historical gap reconciliation

Doc Status: planning

Each earlier capability row has a disposition and an owning audit action. “Historical” marks a case still awaiting a current probe. A diagnosis of one spelling describes the tested path. [Earlier audit](../php_missing_language_capabilities.md), [Current report](report.md).

The [PHP 8.5 object spelling controls](script-reference-index.md#php-legacy-object-spellings-on-the-85-baseline) distinguish syntax still accepted on the baseline from removed behavior.

| Capability | Action | Current evidence |
|---|---|---|
| [Left-biased keyed union](../php_missing_language_capabilities.md#L21) | A11, A14 | Ran through lowering and failed at runtime with boxed_scalar_kind. |
| [Unpacking arrays into literals](../php_missing_language_capabilities.md#L22) | A11, A14 | Current vector literal spread rejected. |
| [Collection destructuring in foreach](../php_missing_language_capabilities.md#L23) | A11, A14 | B3 · rejected direct loop pattern. B2 covers separate destructuring. |
| [Reference-valued array entries](../php_missing_language_capabilities.md#L24) | A11, A14 | Current reference-valued literal rejected at the marker. |
| [Borrow a property or indexed slot for a call](../php_missing_language_capabilities.md#L25) | A12, A14 | Current scalar whole-field reference wrote back. Bare vector element rejected with named-storage diagnostic. |
| [Object handles inside a heterogeneous PHP array](../php_missing_language_capabilities.md#L26) | A11, A14 | Current heterogeneous mixed literal rejected when boxing the object. |
| [Loose and strict comparison of boxed PHP arrays](../php_missing_language_capabilities.md#L27) | A11, A14 | Both loose and strict boxed keyed comparisons rejected. |
| [Scalar union in an authored signature](../php_missing_language_capabilities.md#L35) | A08, A12, A13 | T3 · current direct scalar signature rejected. |
| [Intersection of independent interfaces](../php_missing_language_capabilities.md#L36) | A08, A12, A13 | Independent interfaces rejected. Q2 supports a class and one interface. |
| [Persistent function-local storage](../php_missing_language_capabilities.md#L37) | A08, A12, A13 | Current static-local syntax rejected. |
| [Unpack string keys as named arguments](../php_missing_language_capabilities.md#L38) | A08, A12, A13 | Current keyed expansion rejected with trailing-vector and variadic-target restriction. |
| [Construct a fresh default object on omission](../php_missing_language_capabilities.md#L39) | A08, A12, A13 | B1 · supported and executed with independent mutable objects. |
| [Conditionally declare a named function](../php_missing_language_capabilities.md#L40) | A08, A12, A13 | Current conditional nested declaration rejected. |
| [Variadic parameters by writable reference](../php_missing_language_capabilities.md#L41) | A08, A12, A13 | Mutation of a reference-styled pack rejected as read-only. |
| [Variadic collection of unmatched named arguments](../php_missing_language_capabilities.md#L42) | A08, A12, A13 | Unmatched named argument rejected. The integer positional tail remains supported. |
| [Escaping by-reference closure capture](../php_missing_language_capabilities.md#L43) | A08, A12, A13 | F2 · current escaping borrowed environment rejected. |
| [Shallow object cloning](../php_missing_language_capabilities.md#L51) | A06, A07, A18, A20 | Current clone form rejected at the expression. |
| [Anonymous class expressions](../php_missing_language_capabilities.md#L52) | A06, A07, A18, A20 | Current anonymous-class construction rejected. |
| [Property access hooks](../php_missing_language_capabilities.md#L53) | A06, A07, A18, A20 | Current property-hook form rejected. |
| [Computed property selection on nominal objects](../php_missing_language_capabilities.md#L54) | A06, A07, A18, A20 | Braced computed read on a nominal object rejected. The diagnostic requires a dynamic receiver. |
| [Computed method dispatch](../php_missing_language_capabilities.md#L55) | A06, A07, A18, A20 | Braced computed method call rejected. |
| [Choosing between conflicting trait methods](../php_missing_language_capabilities.md#L56) | A06, A07, A18, A20 | J2 · current conflicting contribution rejected. |
| [User-defined declaration attributes](../php_missing_language_capabilities.md#L57) | A18 | MP2 · syntax, internal binding and public consumption distinguishable. Public reflection is disabled. |
| [Object value equality across distinct instances](../php_missing_language_capabilities.md#L58) | A06, A07, A18, A20 | Two distinct equal-property instances compared unequal in the native probe. |
| [Invoke an instance through a user-defined call operator](../php_missing_language_capabilities.md#L59) | A06, A07, A18, A20 | Invoking an instance was rejected even with a declared __invoke method. |
| [Object properties created at runtime](../php_missing_language_capabilities.md#L60) | A06, A07, A18, A20 | Current fixed-record undeclared field rejected. |
| [Magic fallback for unknown properties and methods](../php_missing_language_capabilities.md#L61) | A06, A07, A18, A20 | Both undeclared property and method access produced resolution errors despite declared magic methods. |
| [Different read and write visibility](../php_missing_language_capabilities.md#L62) | A06, A07, A18, A20 | P1–2 · current private setter supported. |
| [Use enum cases through an application interface](../php_missing_language_capabilities.md#L63) | A06, A07, A18, A20 | Application interface conformance on an enum rejected at the implements token. |
| [Jump to a named label](../php_missing_language_capabilities.md#L71) | A10, A15 | Current label and goto form rejected. [Executed PHP jump and cleanup controls](script-reference-index.md#php-labeled-jumps-alternate-suites-and-directives). |
| [A throw expression in a function argument](../php_missing_language_capabilities.md#L72) | A10, A15 | Conditional and arrow-body throw expressions rejected. Throw as the coalescing fallback or match default inside a call argument compiled, preserved present zero, and was caught on the absent path. [Context matrix](cases.md#throw-expression-contexts). |
| [Catch several exception classes in one binding](../php_missing_language_capabilities.md#L73) | A10, A15 | EX5 · A catch binding with two exception types was rejected. Two typed arms forwarding to one helper ran and preserved unrelated propagation. |
| [Expression-local diagnostic suppression](../php_missing_language_capabilities.md#L74) | A10, A15 | Current suppression token rejected. |
| [Delegated yields](../php_missing_language_capabilities.md#L82) | A16 | SG2 · direct delegation and nested cursor rejected. |
| [Receive a value at a suspended yield](../php_missing_language_capabilities.md#L83) | A16 | SG suspension ledger · sent value form rejected. |
| [Return a terminal generator value](../php_missing_language_capabilities.md#L84) | A16 | SG suspension ledger · terminal value rejected. |
| [Suspend within exception cleanup regions](../php_missing_language_capabilities.md#L85) | A16 | SG suspension ledger · protected suspension rejected. |
| [Generator instance methods](../php_missing_language_capabilities.md#L86) | A16 | SG suspension ledger · instance generator rejected. |
| [Suspend a nested ordinary call stack](../php_missing_language_capabilities.md#L87) | A16 | SG suspension ledger · Fiber static call rejected. |
| [Variable variables](../php_missing_language_capabilities.md#L95) | A03 | Current runtime variable-name syntax rejected. |
| [Call a named function from a runtime string](../php_missing_language_capabilities.md#L96) | A12, A18 | Current string invocation rejected. Typed callable invocation is available. |
| [Instantiate a class selected by runtime name](../php_missing_language_capabilities.md#L97) | A06, A18 | Current runtime class-name construction rejected. |
| [Load code from a runtime-selected path](../php_missing_language_capabilities.md#L98) | A17 | Current runtime include rejected with module inventory guidance. |
| [Evaluate generated source text](../php_missing_language_capabilities.md#L99) | A18 | Current eval call rejected as unknown. |
| [Interleave program statements with literal page markup](../php_missing_language_capabilities.md#L100) | A01, A02 | Current alternating tags and literal markup rejected. |
