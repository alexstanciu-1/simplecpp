# Direct scalar lowering without a preparation pass

Doc Status: supporting

Step 1 removes unnecessary sequencing wrappers inside the C++ backend. Source
semantics, preparation algorithms, AST fields and dependency watches are unchanged.
The owning evaluation contract remains [expression evaluation](../../specs/expression_evaluation.md).

## Bounded safety proof

The emitter computes a temporary `reorderable` result alongside each expression's
C++ text in its existing recursive traversal. It is an output parameter, not an
AST fact or retained cache, and requires no second walk or callee-body inspection.
The emitter uses this conservative fact to select compact spellings. The generated mixed and dynamic handlers pass stable locals, parameters and literals
directly to each admitted boxed binary helper. These helpers read boxed and string
operands by reference and check payload kinds at runtime. Calls and other effectful
expressions retain their operand snapshots.

- Generated `cpp_trivial_value()` classifies native scalar copies as nonthrowing,
  nonallocating and free of user callbacks. Strings and unknown types default false.
- Literal and ordinary scalar-name reads inherit this property. The current source
  language has no volatile/atomic reads or concurrent unsynchronized global writes.
- A binary subtree is safe only if both children are safe and the generated
  `cpp_binary_reorderable()` admits its lowering strategy. Current primitive native
  comparisons and int64 `+ - *` qualify. Checked division/remainder may throw. The generated scalar value-helper query admits divide, remainder, shift and power. Each prepared conversion stays on its argument, including scalar widening. Native argument order applies. The result remains potentially throwing in the enclosing expression.
- Source calls always return false, even if their arguments permit direct spelling.
  No assumption is made about the callee's effects or exceptions.
- A single reference parameter binds directly to a named local or parameter of the exact
  type. Preparation checks writable storage. For a sole by-value parameter, the
  emitter applies the prepared conversion to the supplied argument or declaration
  default directly in the call. C++ initializes the parameter, including copying
  an lvalue string. Calls with multiple arguments can omit temporaries when all
  arguments are safe, trivial by-value values with identity conversions.
  A free function with only by-value parameters also accepts a single
  order-sensitive argument surrounded by scalar literals. The destination must
  be trivial and each surrounding literal must have a nonthrowing prepared
  scalar conversion. Defaults use their declaration conversion. A plain storage
  read still needs sequencing beside a call that could change that storage.
  In an ordered by-value free call, inert scalar literals and defaults stay
  inline in any position. After the earlier order-sensitive arguments have
  been captured, the last order-sensitive scalar can initialize its parameter
  directly, even when literal defaults follow it.
  Expressions involving records or handles keep their full-expression boundary:
  a temporary owner can expire before the callee observes a weak handle.

Free functions and type-qualified static methods share the same argument
lowering because neither evaluates an instance receiver. In these calls,
preparation guarantees that each reference
argument names exact, stable storage. Passing that name directly preserves
aliasing even if a sibling changes the stored value. Earlier by-value reads
still capture their values when required. An argument involving a temporary
owner retains its destruction boundary on the ordered reference-call path.

Inline construction and shared allocation factories use the same ordered argument
selection. A scalar literal with a proven conversion stays inline. Earlier effectful
values are evaluated and converted before the final scalar is passed. On this
ordered path, an argument involving a temporary record or owner keeps its
statement boundary. Shared allocation starts inside the factory after argument
evaluation succeeds.

An instance method on stable inline storage receives that record place directly.
A shared receiver retains its allocation and binds the checked payload or inline
field. A temporary inline receiver binds the returned record once to a local
`auto&&`, extending its lifetime through the method body. After receiver setup,
all three forms use the same capture selection for explicit arguments.

Runtime calls use their published exact parameter types and generated reference
modes to select captures. Writable references pass their prepared, exact local
or parameter directly. Binding that storage does not read its value. A returned string can feed
a const-reference parameter directly when only its evaluation is observable.
When another argument can mutate a borrowed local, the ordered call captures
its value before evaluating that argument. Nonthrowing by-value scalar literals
stay inline at every position, including an overload-selecting first argument
with its exact native cast. After earlier captures, the last order-sensitive operand can initialize a
by-value scalar parameter or bind a returned string to a published const-reference
parameter. Trailing inert scalar literals and writable references keep their call
positions and do not require an extra snapshot. The string survives through adapter
return. Both forms retain the capture when nested record or handle temporaries
may need to expire before adapter entry.

The generator derives the type-specific direct-spelling rules from validated
operation plans. Its [compiler renderer](../../tools/api_generator/php/render_compiler.php)
owns the generated inventory version. A checked operation can use direct operands
and still report a potentially throwing result to its parent.

Native integer addition can directly combine an ordinary local with a
scalar-returning free-function call on either side. The operands use identity
conversions at the addition boundary. Each call parameter must take a trivial
scalar by value, and each explicit or default argument must be a scalar literal
or a plain scalar storage read. Prepared parameter conversions still run, including
checked narrowing. This permission applies to the addition itself; the result
can still throw or have effects when used in an ordered parent.

Generated native operations decide whether equal C++ operand spellings need snapshots.
Safe arithmetic sums compose directly even when both subtrees spell the same sum.
Comparisons retain protection against Clang's `-Wtautological-compare`, and XOR
keeps equal operands separated because literals such as `2LL ^ 2LL` trigger
`-Wxor-used-as-pow`. Direct boolean binary conditions
omit their expression's outer grouping pair because the condition statement already
supplies it; generated boolean identity truthiness adds no redundant pair. Warning
flags remain unchanged, including `-Werror`.

## Examples and boundary

```cpp
// Ordinary scalar reads have no intervening observable effects.
subtotal = subtotal + index;
// The original expression tree remains grouped; no reassociation.
subtotal = (price * 162LL) + quantity;
```

`value + change(value)` keeps its ordered snapshots. Likewise `(1 / 0) + later()`
currently evaluates the failing division first. Eager-order tests permit either sibling to start. An integer literal beside a checked subtree can feed a native single-use operator directly. Distinct boolean locals can feed eager xor as a grouped inequality. A string argument
is copied before a subsequent reference argument can mutate its source.

Sequencing wrappers stay in expression positions where the current lowering
uses them, including loop tests and conditional arms. The
[eager operand order contract](../../specs/expression_evaluation.md)
leaves eager binary operand order to the native C++ implementation. Lazy
operators keep their short-circuit behavior.

## Proofs

After building `scpp_compiler_publication` with the default LP64 publication, run
`ctest --test-dir build/clang -R '^compiler_lowering_catalog$' --output-on-failure`
from the repository root. It lowers each PHP example in the catalog through
IR → C++ and checks that every source unit and the process entry are published.
The C++ excerpts preserve the legacy emitter's output. [Lowering catalog](php_lowering_catalog.md)

`tests/direct_lowering.php` checks direct scalar operations and identity/default
arguments, conservative throwing operations, AST/preparation purity and retained
string move handling. Its native runner covers all three flavors, value and string
snapshot semantics, calls, loops, conversion failure ordering and competing failure
ordering. Existing arithmetic/comparison proofs retain all-flavor incremental
signature-change/recovery tests. The capability benchmark repeats retained-session
no-op/body-edit/signature-error/recovery checks for all three workload sizes.

No compiler preparation structures were added or changed. The emitter consumes backend queries during the existing expression walk. Timing/size comparisons belong to the capability sample report.


A scalar field on a local application owner may be compared directly with a
plain same-typed local when both conversions are identity and the native scalar
comparison is supported. The field access still occurs once. The result remains
ordered with respect to a sibling that may mutate the owner or throw. The native
namespace fixture exercises a mutating right operand and two throwing operands.
