# Runtime 2 mysqli ID-slice execution

Doc Status: planning

The opt-in mysqli publisher installs the PHP
`mysqli_stmt::execute_id_slice(ids, offset, count, types, ...values)` role.
A named `vector<int>` local or parameter supplies the leading placeholders.
The scalar tail uses the preview order and exact int, float, string and
literal null domain. The `i`, `d`, `s` and `b` codes still describe
only the tail. NULL is legal with any valid code.

Preparation resolves the canonical integer vector in the current SDK.
LLVM 2 keeps the original statement when a later argument replaces its
binding. It evaluates offset, count, format and scalar values in source
order, preserving earlier text values. The synchronous bridge takes a
canonical ID span only after those effects. A temporary checked
scalar-tail table uses counted string views. The table and bridge are
compiler-owned, and the same ordinary opaque archive marker verifies the
bridge's exact signature. Raw bridge names are unavailable through the
catalog and detached archive imports.

The authored statement releases unread rows before validating the range,
arity and format. The range check subtracts the offset only after
establishing its bounds. A range may be empty at the end of the vector.
Connector/C receives one complete bind descriptor set per execution,
with a zero-placeholder fast path. Statement-side validation errors
preserve the previous connection diagnostic. Connector failures and
successful retries use the existing statement and connection status
updates. This synchronous path leaves the retained `bind_param` slots
installed for later ordinary execute.

## Focused WSL evidence

Base `e54aabe4ed627c74a99c99948f8d3a01d0be81f0`. Library generation
`f4372eec5ff08351bae89ccb134acd7afe616ff2d6c37e341d9ef2da70445dd2`,
archive `e525456f2fb3eec51284ffe39a2bbecc517a524fe18882495057dca2d32baf17`.
The
[installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses normal activation from a relocated SDK and a disposable MariaDB
Unix socket with networking disabled. It compares native preview against
installed Debug and Release, including binary data, a non-null empty
string, all four NULL codes, zero placeholders, final-position empty
ranges, signed limits, exact range/format/arity failures and retry,
duplicate-key diagnostics, and typed cursors after the vector is
cleared. It also checks a receiver rebind during argument evaluation
and verifies that a later ordinary execute still reads its retained slots.

Native runs the frozen ID-slice fixture. The installed
fixture uses typed extraction locals for the existing nominal cast
parser gap. The source diagnostics reject vector literals, temporaries,
wrong element types, and tails outside the published scalar domain. The older retained-slot
pin still executes its original client and denies the new method.

Packed boxed `db_execute`, mixed retained slots, and typed batch objects
remain separate.
