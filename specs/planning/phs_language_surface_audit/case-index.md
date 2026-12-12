# Scored case index

Doc Status: planning

Each score applies to the operation shown. Follow the section link for the PHS and comparator examples and their evidence. The report also includes the unscored design table.

| Case | Operation | Score | Report section |
|---|---|---:|---|
| A22a | Allow a typed empty or populated argument tail and edit its local copy | 95 | [Variable argument tails](report.md#variable-argument-tails) |
| A22b | Expand a sequence and append a separate argument in the same call | 0 | [Variable argument tails](report.md#variable-argument-tails) |
| A22c | Bind fixed inputs by name and supply a runtime vector tail | 95 | [Variable argument tails](report.md#variable-argument-tails) |
| A22d | Write back through each entry of a variadic tail | 0 | [Variable argument tails](report.md#variable-argument-tails) |
| AD1 | Invoke an ancestor implementation once and still dispatch separately to a derived hook | 100 | [Extending an inherited implementation](report.md#extending-an-inherited-implementation) |
| AD2 | Catch an override signature drift during compilation | 100 | [Extending an inherited implementation](report.md#extending-an-inherited-implementation) |
| B1 | Construct a fresh default instance on omission and retain an explicitly supplied instance | 100 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B2 | Bind two locals from a positional aggregate | 95 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B3 | Bind each pair inline in a traversal pattern | 0 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B4 | Require exactly two integer entries before binding them | 90 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B5 | Evaluate named inputs before constructing omitted dependencies | 95 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B6 | Preserve omission, explicit clear, and zero during a typed call | 85 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B7 | Reject a short sequence and bind its endpoints | 90 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B8 | Bind two required integer entries by key and preserve a present zero | 95 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B9 | Check both values of a dense input pair before replacing either typed local | 85 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B10 | Bind the endpoints and copy the middle of a dense integer sequence, rejecting inputs shorter than two | 85 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B11 | Test a named record field and bind a second field only on success | 90 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| B12 | Give omitted updates fresh default storage and write back when caller storage is supplied | 85 | [Defaults and binding patterns](report.md#defaults-and-binding-patterns) |
| BC1 | Copy a boxed table and isolate later changes to its entries | 95 | [Boxed container assignment](report.md#boxed-container-assignment) |
| BC2 | Share a boxed table across bindings and retain that table after one binding is replaced | 95 | [Boxed container assignment](report.md#boxed-container-assignment) |
| BC3 | Take a detached snapshot of a known field from a shared boxed table | 85 | [Boxed container assignment](report.md#boxed-container-assignment) |
| BW1 | Shift a negative signed integer right arithmetically | 100 | [Bitwise width and checked shifts](report.md#bitwise-width-and-checked-shifts) |
| BW2 | Reject a shift count outside the 64-bit operand width | 95 | [Bitwise width and checked shifts](report.md#bitwise-width-and-checked-shifts) |
| BW3 | Test a bit mask and catch a missing pair of parentheses | 95 | [Bitwise width and checked shifts](report.md#bitwise-width-and-checked-shifts) |
| C1 | Construct a parser and keep it for the next operation | 100 | [Local reasoning and contracts](report.md#local-reasoning-and-contracts) |
| C2 | Return an object through a replaceable reader contract | 100 | [Local reasoning and contracts](report.md#local-reasoning-and-contracts) |
| C3 | Return a result-column slot, including slot zero. Report an unknown alias on a miss. | 100 | [Lookup and absence](report.md#lookup-and-absence) |
| C5 | Count positive integers through a read-only parameter | 85 | [Borrowing and change safety](report.md#borrowing-and-change-safety) |
| C6a | Label both declared expression kinds | 85 | [Borrowing and change safety](report.md#borrowing-and-change-safety) |
| C6b | Require the compiler to reject an incomplete enum match after a new case is added | 0 | [Borrowing and change safety](report.md#borrowing-and-change-safety) |
| C6c | Label a recognized external tag and throw a recoverable diagnostic for an unknown tag | 85 | [Borrowing and change safety](report.md#borrowing-and-change-safety) |
| CC1 | Read a middle value once and skip the upper expression if the lower comparison fails | 95 | [Ordered range checks](report.md#ordered-range-checks) |
| CC2 | Express that operation using a direct comparison chain in a PHS condition | 0 | [Ordered range checks](report.md#ordered-range-checks) |
| CC3 | Reject an empty runtime interval before classifying a value | 95 | [Ordered range checks](report.md#ordered-range-checks) |
| CT1 | Run two jobs with exclusive write access to separate vector segments | 95 | [Parallel writes with explicit grants](report.md#parallel-writes-with-explicit-grants) |
| CT2 | Reject overlapping write grants before dispatching any worker | 95 | [Parallel writes with explicit grants](report.md#parallel-writes-with-explicit-grants) |
| CT3 | Atomically increment a shared counter and return each prior value | 0 | [Parallel writes with explicit grants](report.md#parallel-writes-with-explicit-grants) |
| CV1 | Catch an out-of-range read or write on a dense sequence | 95 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV2 | Copy a half-open sequence window and edit it independently | 80 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV3 | Filter and transform into a typed vector in traversal order | 90 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV4 | Build a typed sequence containing missing, empty and nonempty text values | 75 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV5 | Traverse authored integer samples and pass each to a typed consumer | 85 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV6 | Traverse typed token rows without a parallel count | 65 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV7 | Replace a contiguous token window with a different number of values | 70 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV8 | Finish scanning the original batch after publishing a replacement | 90 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| CV9 | Resolve an effectful key against a snapshot while mutating the source | 95 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| DA1 | Add domain lengths and preserve the nominal result type | 95 | [Domain arithmetic](report.md#domain-arithmetic) |
| EV4 | Increment a vector cell only after validating the indexed destination | 95 | [Invalid destinations and right-hand effects](report.md#invalid-destinations-and-right-hand-effects) |
| EV5 | Read at the old cursor position and advance once | 95 | [Invalid destinations and right-hand effects](report.md#invalid-destinations-and-right-hand-effects) |
| EV6 | Use the old scalar value even when computing a delta mutates its slot | 95 | [Invalid destinations and right-hand effects](report.md#invalid-destinations-and-right-hand-effects) |
| CW1 | Update one indexed slot, evaluating its key and the right operand once | 100 | [Compound update effects](report.md#compound-update-effects) |
| CW2 | Preserve a writable integer when division in its compound update fails | 95 | [Compound update effects](report.md#compound-update-effects) |
| CW3 | Preserve a completed right-operand effect when the selected write fails | 100 | [Compound update effects](report.md#compound-update-effects) |
| CW4 | Use the original indexed value despite an intervening write | 100 | [Compound update effects](report.md#compound-update-effects) |
| D1 | Accept an integer input, preserve zero, and reject a string of digits without coercion | 95 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| D2 | Retain the old scalar when a dynamic local changes kind | 95 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| D3 | Extract an exact floating payload from boxed input | 0 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| D4 | Require explicit decimal conversion at an integer call boundary | 100 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| D5 | Dispatch boxed decimal, null and numeric text without coercion | 100 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| D6 | Forward only exact boxed integers during traversal and preserve zero | 85 | [Exact values at dynamic boundaries](report.md#exact-values-at-dynamic-boundaries) |
| E1 | Run a second check only if the first succeeds | 100 | [Evaluation and value updates](report.md#evaluation-and-value-updates) |
| E2 | Run two effectful reads in order and add their results | 90 | [Evaluation and value updates](report.md#evaluation-and-value-updates) |
| E3 | Modify a vector copied from an existing vector and retain the original integers | 100 | [Evaluation and value updates](report.md#evaluation-and-value-updates) |
| E4 | Evaluate an effectful range midpoint once and skip the upper bound when the lower check fails | 95 | [Evaluation and value updates](report.md#evaluation-and-value-updates) |
| EB1 | Recover a typed enum case from exact backing text or report an invalid value | 95 | [Decoding backed enum values](report.md#decoding-backed-enum-values) |
| EB2 | Reject a comparison between cases of different enum types even when their backing bytes match | 100 | [Decoding backed enum values](report.md#decoding-backed-enum-values) |
| EB3 | Give an operator enum a byte backing and reject a case whose value exceeds it | 100 | [Decoding backed enum values](report.md#decoding-backed-enum-values) |
| EN1 | Read an empty argument and a separate argument containing a space | 95 | [Program arguments](report.md#program-arguments) |
| EN2 | Select one startup body and diagnose executable statements in a secondary source | 100 | [Program arguments](report.md#program-arguments) |
| EO1 | Print a first value immediately and skip remaining operands after a later failure | 100 | [Output ordering on failure](report.md#output-ordering-on-failure) |
| EO2 | Emit one interpolated value only after all its insertions succeed | 95 | [Output ordering on failure](report.md#output-ordering-on-failure) |
| ES1 | Add a required parameter in a provider and locate the stale imported call | 100 | [Editing a published signature](report.md#editing-a-published-signature) |
| ES2 | Add and revise a defaulted dependency while preserving named calls | 100 | [Editing a published signature](report.md#editing-a-published-signature) |
| ES3 | Keep a stored unary callable compatible after adding a defaulted target parameter | 0 | [Editing a published signature](report.md#editing-a-published-signature) |
| ES4 | Rename an implementation parameter while preserving the interface named call | 100 | [Editing a published signature](report.md#editing-a-published-signature) |
| EX1 | Rethrow the original failure even after the catch binding is reassigned | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX2 | Order specific and general handlers and diagnose shadowing | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX3 | Distinguish authored errors from failed runtime guards | 90 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX4 | Diagnose a callee propagating an error outside its declared failure type | 0 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX5 | Share recovery for two selected failure types and propagate an unrelated failure | 85 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX6 | Propagate the original failure from nested cleanup inside a handler after rebinding its local | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX7 | Run publication only after successful work and keep publication failure out of the work handler | 85 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX8 | Keep an existing local intact while binding an exception inside a handler | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX9 | Preserve a present zero and construct a failure only for an absent lookup | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX10 | Return the original shared object when present and construct a failure only on absence | 85 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| EX11 | Declare a rejecting helper and diagnose loss of the nonreturning signature | 100 | [Rethrow and replacement](report.md#rethrow-and-replacement) |
| F1 | Return a callable that adds a captured snapshot | 95 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| F2 | Let a callback observe a mutation while its local storage is live | 95 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| F3 | Pass a stored callback that updates two caller-owned slots | 95 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| F4 | Remove one of two equal-behaving callbacks from a registry | 80 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| F5 | Return two callbacks sharing one mutable state with independent factory calls | 85 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| F6 | Bind one computed argument and a selected callable for repeated later calls | 100 | [Callbacks and capture lifetime](report.md#callbacks-and-capture-lifetime) |
| FB1 | Invoke a separate file with typed parameters and consume its typed result | 95 | [Calling a source file body](report.md#calling-a-source-file-body) |
| FB2 | Retry failed initialization and skip the body and its arguments after success | 95 | [Retryable one-time initialization](report.md#retryable-one-time-initialization) |
| FE1 | Recognize an unordered floating value and avoid manufacturing a three-way order | 95 | [Nonfinite numbers and checked truncation](report.md#nonfinite-numbers-and-checked-truncation) |
| FE2 | Truncate an admitted finite float and reject infinity when converting to int | 95 | [Nonfinite numbers and checked truncation](report.md#nonfinite-numbers-and-checked-truncation) |
| FE3 | Preserve the sign of underflowed zero for reporting | 95 | [Nonfinite numbers and checked truncation](report.md#nonfinite-numbers-and-checked-truncation) |
| FX1 | Store a fixed-size byte sequence and reject a literal with the wrong element count | 100 | [Fixed-capacity values](report.md#fixed-capacity-values) |
| FX2 | Check access beyond a known fixed extent | 90 | [Fixed-capacity values](report.md#fixed-capacity-values) |
| FX3 | Reject an unchanged byte-array initializer after a computed extent changes | 100 | [Fixed-capacity values](report.md#fixed-capacity-values) |
| FX4 | Copy a fixed byte row from a matrix and edit it independently | 100 | [Fixed-capacity values](report.md#fixed-capacity-values) |
| G1 | Keep a caller readable while selecting a default or overriding the rate | 95 | [Call boundaries and lazy traversal](report.md#call-boundaries-and-lazy-traversal) |
| G2 | Consume one item without evaluating the rest of a producer | 95 | [Call boundaries and lazy traversal](report.md#call-boundaries-and-lazy-traversal) |
| G3 | Suspend, resume or abandon a producer with active resources | 95 | [Call boundaries and lazy traversal](report.md#call-boundaries-and-lazy-traversal) |
| G4 | Retain a shared input and release it when a lazy cursor is abandoned | 100 | [Call boundaries and lazy traversal](report.md#call-boundaries-and-lazy-traversal) |
| G5 | Stop later named arguments when an earlier typed conversion fails | 95 | [Call boundaries and lazy traversal](report.md#call-boundaries-and-lazy-traversal) |
| H1 | Preserve exact string keys while traversing in insertion order | 100 | [Ordered tables](report.md#ordered-tables) |
| H2 | See an update to a later entry while excluding a new append from the same walk | 95 | [Ordered tables](report.md#ordered-tables) |
| H3 | Preserve decimal identifier spellings at a boxed boundary | 75 | [Ordered tables](report.md#ordered-tables) |
| H4 | Defer reinserted entries while observing surviving entry edits | 100 | [Ordered tables](report.md#ordered-tables) |
| HK1 | Declare a typed string-keyed hash with nullable integer entries using the available build profiles | 0 | [Missing keys and present null entries](report.md#missing-keys-and-present-null-entries) |
| HK2 | Distinguish an absent key from a present null in a boxed table | 100 | [Missing keys and present null entries](report.md#missing-keys-and-present-null-entries) |
| HK3 | Keep a required named field and check values in an extensible keyed collection | 95 | [Missing keys and present null entries](report.md#missing-keys-and-present-null-entries) |
| HK4 | Use shared object identity as a typed key and copy the table independently | 100 | [Missing keys and present null entries](report.md#missing-keys-and-present-null-entries) |
| HK5 | Keep a typed signature table that distinguishes a missing symbol, ambiguity and a published string | 85 | [Missing keys and present null entries](report.md#missing-keys-and-present-null-entries) |
| IC1 | Initialize an already-declared owner-written field from a required constructor argument | 100 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC2 | Let a constructor-specific default override the field initializer | 95 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC3 | Add a required editable field and diagnose old named construction sites | 85 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC4 | Keep a constructed child reference fixed while permitting child updates | 100 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC5 | Require a shared child field on every normal constructor exit | 100 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC6 | Populate and clear an initially empty shared field in a struct | 85 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC7 | Diagnose a reordered constructor that reads a scalar dependency before its intended assignment | 0 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC8 | Initialize a public field from a required constructor argument and prevent descendant redeclaration | 95 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC9 | Diagnose a stale named call after renaming an inherited constructor binding | 100 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC10 | Reject an omitted required parent constructor argument | 95 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IC11 | Return a valid cursor or absence from checked construction | 90 | [Constructor parameters bound to fields](report.md#constructor-parameters-bound-to-fields) |
| IX1 | Read a typed cell and enforce a model invariant before writing it | 95 | [Indexed model access](report.md#indexed-model-access) |
| IX2 | Read a vector element from a nominal position through an exact integer offset | 95 | [Indexed model access](report.md#indexed-model-access) |
| IX3 | Visit typed nullable cells in order and distinguish a missing cell value from empty text | 80 | [Indexed model access](report.md#indexed-model-access) |
| DY1 | Update a runtime-selected counter in a dynamic record | 95 | [Computed property names](report.md#computed-property-names) |
| ID1 | Divide in the signed integer domain with truncation toward zero and a remainder with the dividend's sign | 95 | [Signed quotient and remainder](report.md#signed-quotient-and-remainder) |
| ID2 | Fail for a runtime zero divisor and for the signed minimum divided by −1 | 55 | [Signed quotient and remainder](report.md#signed-quotient-and-remainder) |
| ID3 | Keep byte addition at byte width and widen mixed addition | 100 | [Signed quotient and remainder](report.md#signed-quotient-and-remainder) |
| IP1 | Compute an exact integer power and detect a result beyond signed 64-bit range | 95 | [Checked integer power](report.md#checked-integer-power) |
| IP2 | Recover from a failed compound power update in a source catch | 0 | [Checked integer power](report.md#checked-integer-power) |
| J1 | Reuse an implementation for an interface and give its existing body a private local alias | 95 | [Composing implementations](report.md#composing-implementations) |
| J2 | Resolve a collision by selecting one of two same-name trait bodies at the use site | 0 | [Composing implementations](report.md#composing-implementations) |
| J3 | Dispatch through a base type and prevent another override | 100 | [Composing implementations](report.md#composing-implementations) |
| J4 | Add a typed operation for an unchanged model declaration | 95 | [Composing implementations](report.md#composing-implementations) |
| J5 | Return a more specific shared subtype from an override | 100 | [Composing implementations](report.md#composing-implementations) |
| J6 | Widen a shared input while preserving base-typed calls | 100 | [Composing implementations](report.md#composing-implementations) |
| J7 | Change a policy observed by existing instances | 85 | [Composing implementations](report.md#composing-implementations) |
| J8 | Preserve shared trait origin across two use paths and reject distinct bodies | 100 | [Composing implementations](report.md#composing-implementations) |
| J9 | Preserve declaration-site imports in a contributed trait body across a cross-file edit | 100 | [Composing implementations](report.md#composing-implementations) |
| J10 | Declare a writable property override and diagnose a parent property rename | 0 | [Composing implementations](report.md#composing-implementations) |
| J11 | Keep independent private state when a base and child choose the same field name | 100 | [Composing implementations](report.md#composing-implementations) |
| K1 | Choose a value using ordered conditions | 95 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K2 | Use a subtype-only member after a successful type test | 100 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K3 | Exit two nested loops in one statement | 85 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K4 | Bind a variant payload and test a guard | 85 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K5 | Reuse a subtype test and deliver the refined value across a helper boundary | 95 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K6 | Run a typed guard only when a nullable lookup returns a value | 80 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K7 | Reject a missing failure exit before extracting a required integer from a nullable slot | 0 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K8 | Leave a recovery scan with an index or absence | 85 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| K9 | Check a uniform integer selection before converting its result to a float | 100 | [Selection and loop exits](report.md#selection-and-loop-exits) |
| L1 | Interpolate a name and a count while retaining a literal dollar sign | 95 | [Text literals and interpolation](report.md#text-literals-and-interpolation) |
| L2 | Represent three logical parts as exact bytes, UTF-8 é, NUL and Z | 90 | [Text literals and interpolation](report.md#text-literals-and-interpolation) |
| L3 | Write literal text over two source lines | 95 | [Text literals and interpolation](report.md#text-literals-and-interpolation) |
| L4 | Opt a nominal model into string output, interpolation and casts | 100 | [Text literals and interpolation](report.md#text-literals-and-interpolation) |
| LF1 | Complete cleanup before either continuing or breaking from a protected loop body | 100 | [Loop transfer cleanup](report.md#loop-transfer-cleanup) |
| LF2 | Run two cleanup handlers before a numbered loop transfer | 95 | [Loop transfer cleanup](report.md#loop-transfer-cleanup) |
| LX1 | Write hexadecimal and explicit octal constants while interpreting an unprefixed number as decimal | 95 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| LX2 | Insert an ordinary inline comment between tokens without joining them | 100 | [Comments and token boundaries](report.md#comments-and-token-boundaries) |
| LX3 | Declare a non-ASCII local and refer to it in canonically equivalent spelling | 0 | [Unicode identifiers](report.md#unicode-identifiers) |
| LX4 | Embed a pattern with backslashes and a quoted word | 90 | [Backslash-heavy text](report.md#backslash-heavy-text) |
| LX5 | Keep a field named class and read it through a typed receiver | 0 | [Keywords in name positions](report.md#keywords-in-name-positions) |
| LX6 | State a nested collection element type without whitespace-dependent parsing | 100 | [Nested type delimiters](report.md#nested-type-delimiters) |
| LX7 | Declare a fixed bit mask and a large decimal limit | 80 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| LX13 | Declare the signed 64-bit minimum as an exact typed constant | 100 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| LX8 | Keep a return expression attached across a line break | 100 | [Statement boundaries](report.md#statement-boundaries) |
| LX9 | Validate an authored regex literal before execution | 0 | [Regular-expression literals](report.md#regular-expression-literals) |
| LX10 | Keep the thrown expression attached across a multiline comment | 100 | [Statement boundaries](report.md#statement-boundaries) |
| LX11 | Preserve a counter update across a line break before the operator | 100 | [Statement boundaries](report.md#statement-boundaries) |
| LX12 | Keep a valid source file executable when a UTF-8 editor adds a leading BOM | 0 | [Source file framing](report.md#source-file-framing) |
| M1 | Import a function under a local name and keep callers stable when its exported name changes | 95 | [Composing source files](report.md#composing-source-files) |
| MB1 | Return a callable that keeps a receiver alive after the creating scope exits | 95 | [Callbacks with a retained receiver](report.md#callbacks-with-a-retained-receiver) |
| MB2 | Bind an instance method directly with first-class callable syntax | 0 | [Callbacks with a retained receiver](report.md#callbacks-with-a-retained-receiver) |
| MB3 | Return a shared record through an owned callable field | 95 | [Callbacks with a retained receiver](report.md#callbacks-with-a-retained-receiver) |
| MB4 | Store and invoke a callback that accepts a base object and returns a child through a narrower-input view | 0 | [Callbacks with a retained receiver](report.md#callbacks-with-a-retained-receiver) |
| MB5 | Store ordered completion actions and invoke them with a typed transaction outcome | 75 | [Callbacks with a retained receiver](report.md#callbacks-with-a-retained-receiver) |
| ML1 | Match full byte-string labels including embedded NUL | 100 | [Fallthrough and nullable selection](report.md#fallthrough-and-nullable-selection) |
| MP1 | Select an authored model property for generation with its declared identity | 90 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP2 | Enumerate arbitrary authored property attributes through the public generated reflection path | 0 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP3 | Enforce field attribute argument types in ordinary compilation | 0 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP4 | Detect a renamed field at selector generation and recover | 95 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP5 | Pass a checked field projection to a typed consumer at runtime | 85 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP6 | Reject a generated body that returns the wrong type before it can replace published output | 100 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP7 | Warn when a declared function result is discarded unintentionally | 0 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| MP8 | Keep a compatibility constant readable and diagnose uses of the old name | 0 | [Derived declarations and attributes](report.md#derived-declarations-and-attributes) |
| N1 | Convert to an unsigned byte and fail outside its range | 95 | [Checked conversions and typed failure](report.md#checked-conversions-and-typed-failure) |
| N3 | Keep a wire octet distinct from an arithmetic byte at a typed call boundary | 85 | [Checked conversions and typed failure](report.md#checked-conversions-and-typed-failure) |
| N4 | Advance an eight-bit circular cursor and check a general integer adjustment | 75 | [Checked conversions and typed failure](report.md#checked-conversions-and-typed-failure) |
| N5 | Add an eight-bit field to a sixteen-bit field in the sixteen-bit domain | 85 | [Checked conversions and typed failure](report.md#checked-conversions-and-typed-failure) |
| N2 | Forward a structured failure through a numeric transformation and retain successful zero | 85 | [Checked conversions and typed failure](report.md#checked-conversions-and-typed-failure) |
| NF1 | Reject a decimal literal that would become infinity before any source effect | 100 | [Literal bases and dense index boundaries](report.md#literal-bases-and-dense-index-boundaries) |
| NB1 | Mutate a nested copied value while preserving the original graph | 95 | [Nested boxed writes](report.md#nested-boxed-writes) |
| NB2 | Share a nested mutable table across multiple owners | 90 | [Nested boxed writes](report.md#nested-boxed-writes) |
| NE1 | Compare adjacent large integers without converting them to floating point | 100 | [Numeric identity and promotion](report.md#numeric-identity-and-promotion) |
| NE2 | Choose between numeric promotion and exact kind equality | 90 | [Numeric identity and promotion](report.md#numeric-identity-and-promotion) |
| NI1 | Give imported types, constants and functions local names in one source file | 100 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI2 | Detect two function imports claiming the same file-local name and keep aliases out of a sibling source body | 100 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI3 | Call both a namespace-local function and a same-named root function | 100 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI4 | Resolve mutual source imports without re-exporting local aliases | 100 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI5 | Publish a stable façade function over an internal provider | 85 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI6 | Select a platform provider and its dependencies per build | 85 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NI7 | Diagnose a deleted import target before publication even when the import is unused | 100 | [File-local imports of types, functions and constants](report.md#file-local-imports-of-types-functions-and-constants) |
| NR1 | Clear the payload while preserving the original storage and the view through an alias | 95 | [Resetting a nullable slot](report.md#resetting-a-nullable-slot) |
| NR2 | Prevent reset through a non-owning native alias | 95 | [Resetting a nullable slot](report.md#resetting-a-nullable-slot) |
| NR3 | Publish read access to nullable fields with owner-only writes and reset | 100 | [Resetting a nullable slot](report.md#resetting-a-nullable-slot) |
| O1 | Return the caller's slot so it can opt into mutation through an alias | 95 | [Returning writable views](report.md#returning-writable-views) |
| O2 | Prevent returning a reference to a temporary local | 100 | [Returning writable views](report.md#returning-writable-views) |
| O3 | Accept two writable parameters of the return type and return one under a lifetime contract | 0 | [Returning writable views](report.md#returning-writable-views) |
| O4 | Reuse an erased selector and borrow each call’s input independently | 95 | [Returning writable views](report.md#returning-writable-views) |
| O5 | Give a typed callback a call-scoped read-only view of a computed value | 90 | [Returning writable views](report.md#returning-writable-views) |
| O6 | Pass a returned writable view to a second operation that updates the original slot | 90 | [Returning writable views](report.md#returning-writable-views) |
| O7 | Complete cleanup before returning a writable alias to the original slot | 90 | [Returning writable views](report.md#returning-writable-views) |
| O8 | Return a caller-owned writable slot through an instance method on a temporary helper | 0 | [Returning writable views](report.md#returning-writable-views) |
| O9 | Return a caller's typed vector slot as a writable alias so an update changes the original | 0 | [Returning writable views](report.md#returning-writable-views) |
| OP1 | Call through an optional receiver and skip argument effects on absence | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP2 | Initialize a missing typed hash slot while preserving a present zero | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP3 | Fill a missing cell after a fallback replaces the parent row | 95 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP4 | Follow two nullable receivers and preserve a returned zero | 95 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP5 | Guard an optional stored callback and clear it safely | 85 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP6 | Guard an optional name before assigning a required field | 85 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP7 | Write through an optional receiver and skip the value expression on absence | 95 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP8 | Fill a missing or null typed hash entry while preserving empty text and evaluating the key once | 80 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP9 | Report whether an optional void update completed without changing the setter signature | 85 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP10 | Initialize the originally selected key when the fallback changes the key variable | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP11 | Guard a call that updates a separate owner’s field and returns a value | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP12 | Lazily default a typed hash entry and publish a mutator result | 80 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP13 | Skip lookup and arguments for an absent router, and keep the selected callback if its slot changes | 95 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP14 | Choose the first present boolean from two lazy sources, with a recoverable failure if both are absent | 85 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP15 | Lazily initialize a field on the selected owner even if the fallback replaces the receiver variable | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| OP16 | Invoke an optional enum case and keep it selected across argument mutation | 100 | [Lazy presence checks](report.md#lazy-presence-checks) |
| P1 | Publish current state for readers and let the owner advance it repeatedly | 100 | [State owned by a record](report.md#state-owned-by-a-record) |
| P2 | Publish an integer history and let callers edit a detached copy | 95 | [State owned by a record](report.md#state-owned-by-a-record) |
| P3 | Expose a read-only derived measurement that reflects source updates | 95 | [State owned by a record](report.md#state-owned-by-a-record) |
| P4 | Limit inherited phase reads to descendants and writes to the declaring class | 100 | [State owned by a record](report.md#state-owned-by-a-record) |
| P5 | Let descendants update an inherited field while external callers only read it | 95 | [State owned by a record](report.md#state-owned-by-a-record) |
| PA1 | Keep an omitted owned address, clear a supplied null, or save a supplied address | 85 | [Explicit clear in an OpenM3 save](report.md#explicit-clear-in-an-openm3-save) |
| PA2 | Pass an explicit owned-address action and prevent callers from constructing a replacement without an address | 85 | [Explicit clear in an OpenM3 save](report.md#explicit-clear-in-an-openm3-save) |
| PA3 | Dispatch a typed address action and pass a required address directly to the replacement writer | 80 | [Explicit clear in an OpenM3 save](report.md#explicit-clear-in-an-openm3-save) |
| PY1 | Test whether a typed hash contains a key whose value could be zero | 95 | [Membership and normal loop completion](report.md#membership-and-normal-loop-completion) |
| PY2 | Search a collection and give the caller a different result on exhaustion | 95 | [Membership and normal loop completion](report.md#membership-and-normal-loop-completion) |
| Q1 | Accept two expression subclasses and use the remaining arm after an early return | 95 | [Joining object contracts](report.md#joining-object-contracts) |
| Q2 | Require the same object to satisfy a class and an interface, and prove that at the caller | 95 | [Joining object contracts](report.md#joining-object-contracts) |
| Q3 | Require two independent interfaces on one existing object | 0 | [Joining object contracts](report.md#joining-object-contracts) |
| Q4 | Return one of two implementations behind a typed API | 100 | [Joining object contracts](report.md#joining-object-contracts) |
| Q5 | Pass an unmodified external implementation through a checked reader API | 85 | [Joining object contracts](report.md#joining-object-contracts) |
| Q6 | Return either a clear instruction or a set instruction with an integer | 95 | [Joining object contracts](report.md#joining-object-contracts) |
| Q7 | Give an imported final type a local interface without wrapping it | 0 | [Joining object contracts](report.md#joining-object-contracts) |
| Q8 | Protect a subtype vector from writes through a base vector parameter | 100 | [Joining object contracts](report.md#joining-object-contracts) |
| Q9 | Keep interface-specific names and defaults on a shared implementation | 100 | [Joining object contracts](report.md#joining-object-contracts) |
| R1 | Model a nominal record with independent value copies | 95 | [Records and native representation](report.md#records-and-native-representation) |
| R2 | Ask the current compiler for the field offset on its target | 0 | [Records and native representation](report.md#records-and-native-representation) |
| R4 | Return a hit flag and index while preserving zero as a valid position | 90 | [Fixed-shape results](report.md#fixed-shape-results) |
| R5 | Call a typed source function from a same-toolchain native consumer | 90 | [Records and native representation](report.md#records-and-native-representation) |
| R6 | Give a native client a retainable opaque owner | 95 | [Records and native representation](report.md#records-and-native-representation) |
| R7 | Make a modified immutable value and preserve the original | 85 | [Records and native representation](report.md#records-and-native-representation) |
| R8 | Publish an inline fixed-byte field to a native layout consumer | 0 | [Records and native representation](report.md#records-and-native-representation) |
| R9 | Accept an existing native statement handle as a typed constructor or instance-method parameter | 0 | [Records and native representation](report.md#records-and-native-representation) |
| R10 | Return a cached native statement handle through an explicitly typed method | 0 | [Records and native representation](report.md#records-and-native-representation) |
| R11 | Check a failed prepare and reuse a successful typed statement in the same scope | 95 | [Records and native representation](report.md#records-and-native-representation) |
| R12 | Store native statement handles directly as the typed values of a SQL-keyed hash | 0 | [Records and native representation](report.md#records-and-native-representation) |
| R13 | Copy a record’s own values while keeping its child shared | 100 | [Records and native representation](report.md#records-and-native-representation) |
| R3 | Declare overlapping payload storage with a compiler-checked active member | 0 | [Records and native representation](report.md#records-and-native-representation) |
| RC1 | Derive a constant from another constant and use it as a dispatch label | 100 | [Constant evaluation](report.md#constant-evaluation) |
| RC2 | Reuse an authored function to compute the constant during compilation | 0 | [Constant evaluation](report.md#constant-evaluation) |
| RC3 | Resolve cross-file constant dependencies and reject a cycle | 100 | [Constant evaluation](report.md#constant-evaluation) |
| RC4 | State a general boolean invariant checked at compile time | 0 | [Constant evaluation](report.md#constant-evaluation) |
| RC5 | Publish a callable value as a constant | 0 | [Constant evaluation](report.md#constant-evaluation) |
| RC6 | Derive a named integer constant by converting a fractional constant | 0 | [Constant evaluation](report.md#constant-evaluation) |
| RC7 | Select a subclass-specific integer policy through an existing base-typed caller | 85 | [Constant evaluation](report.md#constant-evaluation) |
| RC8 | Reject an overflowing intermediate in a signed 64-bit constant before any source effect | 100 | [Constant evaluation](report.md#constant-evaluation) |
| S1 | Suspend a child, then await its typed result | 95 | [Awaiting work](report.md#awaiting-work) |
| S2 | Retain the pending call as a first-class local and await it later | 0 | [Awaiting work](report.md#awaiting-work) |
| S3 | Cancel a started task and await its cleanup | 0 | [Awaiting work](report.md#awaiting-work) |
| S4 | Preserve a computed return value while cleanup suspends and resumes | 100 | [Awaiting work](report.md#awaiting-work) |
| S5 | Propagate the original failure after a suspended catch reassigns its binding | 100 | [Awaiting work](report.md#awaiting-work) |
| S6 | Reject a registry update from a nonisolated caller when the required actor hop is missing | 0 | [Awaiting work](report.md#awaiting-work) |
| S7 | Detect both stale call forms when a typed provider starts or stops suspending | 100 | [Awaiting work](report.md#awaiting-work) |
| S8 | Hold a checked writable borrow of a caller slot across suspension | 0 | [Awaiting work](report.md#awaiting-work) |
| S9 | Retain the selected method receiver while an awaited argument replaces it | 100 | [Awaiting work](report.md#awaiting-work) |
| SC1 | Dispatch once on a nullable integer, distinguish absent from present zero, and retain ordered fallthrough | 95 | [Fallthrough and nullable selection](report.md#fallthrough-and-nullable-selection) |
| SC2 | Share a switch tail while keeping state initialized on direct entry | 95 | [Fallthrough and nullable selection](report.md#fallthrough-and-nullable-selection) |
| SC3 | Reject a read of a local declared only in an adjacent switch case | 100 | [Fallthrough and nullable selection](report.md#fallthrough-and-nullable-selection) |
| SG1 | Produce typed key/value pairs lazily in an explicit order | 95 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG2 | Delegate from within one producer to another producer while retaining one external traversal | 0 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG3 | Publish and copy a typed custom cursor | 95 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG4 | Send a value into a suspended producer and recover a terminal result | 0 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG5 | Pull items on demand with an await between items and stop without requesting another | 80 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG6 | Pass a suspended generated cursor through a typed function and continue from the same position | 0 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG7 | Distinguish a temporary cursor gap, item zero and permanent completion | 85 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SG8 | Propagate a catchable failure from a resumed cursor, release its captured owner, and stay closed | 85 | [Keyed producers and delegation](report.md#keyed-producers-and-delegation) |
| SR1 | Return either a successful boolean false or a failure sentinel, and preserve the prior output on failure | 95 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR2 | Express a successful absent integer separately from a structured failure with a nested result | 0 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR3 | Distinguish an integer payload from either of two boolean sentinels | 80 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR4 | Invalidate fresh payload proof when its result status changes | 100 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR5 | Traverse successful results and retain payload and termination status | 95 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR8 | Return checked zero or a fallback from protected work and run cleanup in both cases | 90 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR6 | Match successful result payloads, use a fallback for a stored error and propagate a thrown error | 100 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR7 | Forward a failure with its stage context and publish only after both typed operations succeed | 85 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| SR9 | Return successful false or structured failure data across a file boundary | 85 | [Sentinels and successful false values](report.md#sentinels-and-successful-false-values) |
| ST1 | Evaluate an effectful qualifier before an argument and call the method declared on the qualifier's static type | 90 | [Static methods qualified by a value](report.md#static-methods-qualified-by-a-value) |
| ST2 | Observe an effectful qualifier before writing inherited static storage or reading a class constant | 90 | [Static data qualified by a value](report.md#static-data-qualified-by-a-value) |
| ST3 | Forward the originally called class or reset it explicitly | 95 | [Static data qualified by a value](report.md#static-data-qualified-by-a-value) |
| ST4 | Keep static trait storage independent across consumers and inherited within one owner | 95 | [Static data qualified by a value](report.md#static-data-qualified-by-a-value) |
| ST5 | Publish a type-wide counter with owner-only writes | 85 | [Static data qualified by a value](report.md#static-data-qualified-by-a-value) |
| ST6 | Keep base and child static state independent with private counters | 90 | [Static data qualified by a value](report.md#static-data-qualified-by-a-value) |
| SW1 | Return either of two unrelated implementing classes behind a single reader interface | 100 | [Selecting an implementation at runtime](report.md#selecting-an-implementation-at-runtime) |
| SW2 | Select one unrelated implementation lazily in an interface-typed expression | 85 | [Selecting an implementation at runtime](report.md#selecting-an-implementation-at-runtime) |
| SW3 | Infer the already-present base or interface type of related conditional arms | 0 | [Selecting an implementation at runtime](report.md#selecting-an-implementation-at-runtime) |
| SW4 | Pass an already-erased refined interface to its declared parent consumer | 100 | [Selecting an implementation at runtime](report.md#selecting-an-implementation-at-runtime) |
| SW5 | Lazily default an unpublished interface slot and preserve the installed object's identity | 85 | [Selecting an implementation at runtime](report.md#selecting-an-implementation-at-runtime) |
| T1 | Read the first element of either of two typed sequence families with a checked return type | 45 | [Reusing type information](report.md#reusing-type-information) |
| T2 | Declare the input element type and output type as the same author-defined type parameter in one free function | 0 | [Reusing type information](report.md#reusing-type-information) |
| T3 | Name exactly the scalar alternatives integer and string in a function signature | 0 | [Reusing type information](report.md#reusing-type-information) |
| T4 | Name a nested collection specialization without introducing a wrapper | 0 | [Reusing type information](report.md#reusing-type-information) |
| T5 | Publish one function name with type-directed implementations | 0 | [Reusing type information](report.md#reusing-type-information) |
| T6 | Wrap an arbitrary callable while preserving its full signature | 0 | [Reusing type information](report.md#reusing-type-information) |
| TR1 | Declare a typed consumer before its model and reject a missing model before execution | 100 | [Forward type references](report.md#forward-type-references) |
| U1 | Transfer a unique handle between named slots without copying it | 95 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U2 | Observe an object without retaining it and detect when its last owner is cleared | 95 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U3 | Move a uniquely owned child out of an aggregate and empty its field | 0 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U4 | Observe weak expiry after the last callback owner is released | 95 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U5 | Hide expired weak values and reclaim stale slots | 95 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U6 | Cache typed facts by weak object identity and release expired entries | 95 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U7 | Declare a move-only authored inline record with copyable fields | 0 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U8 | Transfer one of two resource owners to the caller and release the unselected resource | 85 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U9 | Transfer a uniquely owned derived payload into a base-typed owner | 0 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| U10 | Widen an existing typed weak observation while preserving identity and expiry | 0 | [Moving and observing owners](report.md#moving-and-observing-owners) |
| V1 | Publish typed configuration storage that functions can read while ordinary entry locals stay private | 95 | [Binding across function boundaries](report.md#binding-across-function-boundaries) |
| V2 | Reject a local read when a branch might leave it uninitialized | 100 | [Binding across function boundaries](report.md#binding-across-function-boundaries) |
| V3 | Choose a value in either branch and return it through one typed binding | 85 | [Binding across function boundaries](report.md#binding-across-function-boundaries) |
| V4 | Prove later initialization of a required nominal local before use | 0 | [Binding across function boundaries](report.md#binding-across-function-boundaries) |
| W1 | Accept an optional alias, retain slot zero and preserve a separate nullable cell | 70 | [Optional projected columns](report.md#optional-projected-columns) |
| W2 | Read a declaration through an interface, return absence and diagnose ambiguity | 85 | [Recovering a declaration through a stable symbol slot](report.md#recovering-a-declaration-through-a-stable-symbol-slot) |
| W3 | Read the same required alias after a projection reorders its columns | 100 | [Optional projected columns](report.md#optional-projected-columns) |
| W4 | Preserve SQL-null and zero states while diagnosing an unexpected boxed integer-slot payload | 90 | [Optional projected columns](report.md#optional-projected-columns) |
| W5 | Reject a case-folded projection alias collision before publishing a plan | 100 | [Optional projected columns](report.md#optional-projected-columns) |
| W6 | Preserve authored alias case and recover a consumer after a case-only rename | 95 | [Optional projected columns](report.md#optional-projected-columns) |
| W7 | Diagnose a stale typed reader after a projection changes kind at the same alias and slot | 95 | [Optional projected columns](report.md#optional-projected-columns) |
| W8 | Preserve null and empty text while rejecting nontext payloads at a text slot | 95 | [Optional projected columns](report.md#optional-projected-columns) |
| WB1 | Pass a declared scalar field to a synchronous helper for checked writeback | 95 | [Whole-field writeback](report.md#whole-field-writeback) |
| WB2 | Preserve the selected field during synchronous writeback after owner replacement | 95 | [Whole-field writeback](report.md#whole-field-writeback) |
| WB3 | Require disjoint writable storage at a two-parameter call boundary | 0 | [Whole-field writeback](report.md#whole-field-writeback) |
| WT1 | Mutate each visited element and release the borrow when the traversal ends | 100 | [Writable traversal and alias lifetime](report.md#writable-traversal-and-alias-lifetime) |
| WT2 | Reject a structural mutation while an element is borrowed by the loop | 100 | [Writable traversal and alias lifetime](report.md#writable-traversal-and-alias-lifetime) |
| WT3 | Update a nested field through a writable traversal binder | 85 | [Writable traversal and alias lifetime](report.md#writable-traversal-and-alias-lifetime) |
| X1 | Run cleanup when a protected operation returns or throws | 100 | [Cleanup across exits](report.md#cleanup-across-exits) |
| X2 | Tell the caller about cleanup failure even if work already produced a value | 95 | [Cleanup across exits](report.md#cleanup-across-exits) |
| X3 | Run rollback after a completion action fails and propagate the original write failure | 100 | [Cleanup across exits](report.md#cleanup-across-exits) |
| X4 | Report separate write and rollback diagnostics when both operations fail | 90 | [Cleanup across exits](report.md#cleanup-across-exits) |
| X5 | Deliver all completion actions, clear the queue, and propagate the first typed observer failure | 80 | [Cleanup across exits](report.md#cleanup-across-exits) |
| Y1 | Release nested value resources in reverse scope order on early return | 95 | [Automatic destruction](report.md#automatic-destruction) |
| Y2 | Prevent accidental explicit invocation of the automatic destructor body | 100 | [Automatic destruction](report.md#automatic-destruction) |
| Y3 | Release completed resources on failed construction and preserve the destination | 100 | [Automatic destruction](report.md#automatic-destruction) |
| Y4 | Propagate a catchable error from an automatic destructor | 0 | [Automatic destruction](report.md#automatic-destruction) |
| Y5 | Confine inline construction to scopes with destructor access | 95 | [Automatic destruction](report.md#automatic-destruction) |
| Y6 | Run separate child and base cleanup bodies in child-to-base order | 0 | [Automatic destruction](report.md#automatic-destruction) |
| Y7 | Use a typed instance method on a resource owner with automatic cleanup | 0 | [Automatic destruction](report.md#automatic-destruction) |
