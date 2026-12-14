# Compiler capability audit checklist

Doc Status: planning

[Family matrices](matrices/README.md) · [Conformance baseline](baseline.md)

Use the area breakdown to enumerate applicable capabilities for each family.
Split a row when the contract or implementation takes a different path.
Apply the stage checklist to each capability row, including interactions
owned by another family.

## What to cover in each area

| Area | Capability groups to check |
|---|---|
| 1. Types | Canonical identity and aliases, literals and constants, value domain and representation, module and flavor availability, and participation in generic types. |
| 2. Operators | Arithmetic and unary signs, bitwise operations and shifts, equality and identity, ordering, logical operations and short-circuiting, coalescing and conditional selection, text and collection operations, and updates. Check fixity and precedence, operand eligibility, promotion, result type, evaluation order, failure, and write-back. |
| 3. Casts and conversions | Identity, widening, checked narrowing, rounding, parsing and formatting, wrapping and extraction, boxing and unboxing, and nominal conversions. Check direction and the contexts that grant it, including written casts, typed destinations, assignment, arguments and returns, operator promotion, and compound write-back. Compare constant evaluation and runtime conversion where both apply. |
| 4. Calls | Free functions, instance and static methods, constructors, callbacks, and runtime targets. Check target lookup and overload selection, generic arguments, defaults, receiver requirements, value/reference/move modes, argument order, result transport, and failure or suspension effects. |
| 5. Storage, access, and lifetime | Locals, parameters, globals, fields, indexed slots, and temporaries. Check initialization, reading, replacement, insertion, borrowing, copying, moving, reset, destruction, and cleanup. Include mutability, owner retention, view validity, and failure before publication. |
| 6. Control structures | Branching and selection, exhaustiveness and payload bindings, loops and traversal, writable iteration, transfer and exits, exceptions and cleanup, generators, async suspension, and joined workers. Check condition rules and the values or borrows that survive each transition. |
| 7. Declarations and binding | Name and scope rules, modules, imports and visibility, declaration publication and lookup, duplicates and unresolved names, type and member contracts, generics, inheritance, interfaces and source-language traits. Check dependency tracking and binding after edits and recovery. |

## Where to trace each capability

| Stage | What to verify |
|---|---|
| Metadata and generation | Locate the authoritative built-in rule and its generated consumers. Check which family, capability, or representation selects it, whether the same policy is authored twice, and whether an exception reflects a distinct contract. |
| Parsing | Check syntax and grammar in applicable flavors, the AST representation, and the intent retained for later stages. For implicit behavior, identify the source construct that triggers it. |
| Symbol collection and publication | Identify declarations, scopes, published symbols, and dependencies the capability relies on. Note whether it contributes declarations or uses declarations owned by another construct. Check affected visibility, duplicate handling, and incremental publication where applicable. |
| Semantic preparation | Identify where names and types resolve, admission and conversion rules run, and effects, lifetimes, or diagnostics are decided. Record the prepared facts passed to lowering. |
| Lowering | Check how prepared facts select representation and operations. Trace evaluation, lifetime and cleanup. Identify any repeated admission, conversion, or operation selection. |
| Emission | Check how each applicable backend emits the lowered operation, including native types, ABI, runtime helpers, and checks. Use executable evidence where the contract depends on emitted behavior. |

Record a finding and an evidence link for each applicable stage. When a stage
is indirect, name the enclosing construct or shared path. Mark a stage
inapplicable only with a reason. Keep unverified paths explicit. A closed
capability row accounts for every stage and links its permanent regression
coverage or names the work item responsible for adding it.

For example, an indexed integer compound retains the receiver, index, and
operator in the AST. Its target uses the enclosing scope and declarations.
Preparation resolves a writable element and settles the operation and
write-back conversion. Lowering snapshots the old value and stages the write.
C++ and LLVM emission must preserve the bounds or presence check, failure
behavior, and write ordering. The existing [indexed update intersection](cross_family_ledger.md#narrow-indexed-numeric-updates)
links runnable regression evidence for those behaviors.
