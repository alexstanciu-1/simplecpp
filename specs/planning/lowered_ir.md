# Two-stage backend and Lowered IR

Doc Status: planning

## Boundary

Prepare resolves source meaning. Lower turns each prepared body into inspectable typed operations and control flow. Emit translates that body to C++ or LLVM IR. Both emitters must be able to determine behavior from the lowered function, its referenced declarations and layouts, and the operation contracts. The previous callback-based middleware is reference material for this design.

| Resolved before emission | Available to emission |
|---|---|
| Name lookup, access, overloads, inheritance, interface selection | Symbol and field IDs, concrete aggregates, explicit receiver adjustments and dispatch slots |
| Template resolution and collection policy | Concrete types, descriptors and selected operations |
| Ownership, source survival, conversions and evaluation order | Typed values and places, acquisitions, transfers on success, releases, presence checks and failure edges |
| Source loops, foreach, short-circuiting, break, continue, returns and unwinding | Blocks, branches, typed calls, returns, lifetime ends and exception propagation |

Keep source locations and useful names for debugging. Use symbolic fields. The emitter chooses physical offsets, registers, SSA, private ABI and cleanup spelling within the specified semantics and external ABI. A C++ destructor may realize a lifetime end exactly once.

## Two acceptance cases

Illustrative dump for an integer price calculation. The multiplication operation must specify overflow and failure behavior according to the prepared arithmetic contract.

~~~text
total(quantity: i64, unitPrice: i64) -> i64
  amount = mul.i64 quantity, unitPrice
  return amount
~~~

Illustrative dump for by-value iteration over owning handles. Here begin and skip are nonthrowing, the calls borrow their argument, and cursor advancement can fail.

~~~text
visit(items: ref ItemsStorage) -> i64
entry:        cursor = ItemsCursor.begin(items); jump next
next:         produced = invoke next_owned(cursor, out item) unwind unwind_cursor
              branch produced -> body, done
body:         ignored = call skip(borrow item)
              branch ignored -> finish_item, inspect_item
inspect_item: invoke inspect(borrow item) success finish_item unwind unwind_item
finish_item:  drop item; jump next
done:         drop cursor; return 0
unwind_item:  drop item; jump unwind_cursor
unwind_cursor: drop cursor; resume_exception
~~~

Advance publishes one live item on success with a value. End leaves the output uninitialized. A throwing advance cleans its partial output. A body return ends the item lifetime before the cursor lifetime. The selected cursor contract defines mutation visibility. Validate behavior against [collection traversal](../collection_traversal.md) and [expression evaluation](../expression_evaluation.md).

## First implementation

Build, validate, dump and emit one function at a time. Use linear walks, compact instruction lists, canonical type and symbol references, and slots for addressable values. Record direct uses while lowering, distinguishing signature, layout, embedded constant and incorporated body. Emission can add target-specific dependencies. Iterating handles alone need not embed the payload layout. Defer incremental scheduling, parallel lowering and optimization. First gate is readable dumps and matching observable behavior on both targets, including cleanup on failure.

## Archive and develop follow-ups

The [December 7 experiment snapshot](https://github.com/alexstanciu-1/simplecpp/commit/d5cefaf2ff58b7b12ea2099935cc71f60562a4e5) preserves the historical implementations and fixtures.

- Primitive integer owners are a general language feature. Port the parser, canonical types, runtime metadata and current C++ support together. Use the archived integer-owner call fixture to verify shared replacement, weak expiration and explicit unique transfer.
- Review resident file detection independently. Develop's frontend reuse test accepts matching size and second-resolution mtime. The archived path also uses inode, ctime and conditional byte confirmation. Test same-size in-place edits and atomic replacement against cold compilation before selecting the shared fix.
- Develop checks MT safety during whole-program preparation. The archive adds persistent worker roots and caller retirement for repeated checks in the LLVM project driver. Carry this over when a resident path needs it and can exercise an unchanged caller after a worker edit.
- Selective preparation callbacks, middleware cache selection and fresh runtime entry points belong with their experimental consumers.
