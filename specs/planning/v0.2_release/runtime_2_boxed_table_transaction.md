# Private Runtime 2 boxed table transaction

Doc Status: planning

The private `--profile=private-boxed-table-v1` compiler publication composes the
inline scalar profile on coordinator pin `79bbd411d131f7da8d47c2a6669b4bce619aa62a`.
The scalar composition is `b949a0c39` and replays original scalar commits
`dbfbac43e`, `eb812a458` and `84ea5bc75` from their `cbba4ed10` base. The
[key-zero comparison](runtime_2_boxed_table_ownership.md) supplied the shared
owner precedent.

The provisional installed provider handles empty PHP-flavor literals, integer
keys from zero through 2147483647, simple writes through a named slot, reads,
named physical-order foreach, binding clean, and in-place clear. Scalar values
use the existing tagged representation. A nested same-family table holds one
strong reference. The existing target v3 owner control holds a stable table
descriptor with row pointer, live length and capacity. The ordered row buffer
is private to generated code. Binding copies and cross-unit delivery retain a
table value. Restoring a binding to null releases its value. This experiment
uses linear lookup and geometric growth.

Mixed mutation detaches only on a shared control. A staged table-valued RHS
retains a prewrite snapshot before evaluating the key. Inserting a mixed table
into itself therefore holds the prewrite table, while the actual write creates a
new table. A dynamic update changes the contents of the shared table control.
Its growth allocates a replacement row buffer, transfers each old row unchanged,
then commits the buffer before retiring the old row storage. Mixed detachment
acquires both control and row storage before retaining any row. If the second
allocation fails, it frees the unpublished control and the ordinary unwind
drops the staged RHS. If the first allocation fails, unwind drops the staged
RHS directly. Overwrite retains the new slot before dropping the previous
value. All successful mutations have an allocation-free commit phase.

The installed launcher and native preview printed identical bytes from the
same two-unit source.

`19|21|11;21;19;19|68;21|21|11;7:21,2147483647:11,12;`

Both runs exited zero with empty stderr. The installed ELF depends only on
libc. The witness covered mixed detachment by reference, dynamic alias writes
by value, cross-unit mixed return, prewrite mixed self-insertion, keyed order,
and dynamic clear followed by a write through another alias.

The existing [allocation counter](../../../runtime_2/qualification/rollback.py)
recompiled the actual installed LLVM units and denied every request. Three
two-unit witnesses used a nested same-family value as the staged RHS. Mixed
shared overwrite and insertion each made six successful requests. Denying
either of the last two requests preserved both original tables, and a retry
within `finally` delivered child value 22. Dynamic shared growth made five
requests. Denying the fifth preserved both aliases, and the same retry wrote
through both aliases. In every denial, the ordinary Runtime 2
`allocation_failed` diagnostic remained pending after `finally`. All 17
denials ended with zero outstanding blocks. The same 17 cases passed under
AddressSanitizer and UndefinedBehaviorSanitizer with counted liveness and
WSL leak scanning disabled.

The profile remains a private bounded witness. String keys and string values,
tuple and nonempty literal initialization, nested writes, append, keyed
presence, container rendering, generic element transport, and dynamic strong
cycle reclamation need their own qualification. The existing bare default
catalog denies boxed types. The scalar-only opt-in continues to deny indexed
and literal table operations. The staged process invokes ordinary LLVM 2
application lowering with no alternate C++ application backend.

## Ordinary library archive publication

The explicitly selected table catalog also admits ordinary synchronous free
function archives with `mixed` and `dynamic` value inputs and returned values,
and with writable `mixed` arguments. The ordinary-v2 interface encodes the
canonical family and passing mode. LLVM 2 uses the same caller-owned snapshot
or original writable slot as an ordinary source call, and a fresh result
slot with tagged delivery. It retains and retires values through the existing
table lifecycle. A dynamic value argument keeps its shared identity.

The digest-verified interface requires `boxed-table-archive-v1`. The loader
accepts those signatures only in the selected table catalog. A correctly
hashed interface with the service removed and a missing archive both fail
loading. The existing public launcher builds and consumes detached archives
without the provider source. Bare and scalar-only catalog selection is
unchanged.

The focused launcher probe covers scalar results, cross-package table results,
mixed detachment through a writable argument, shared writes through a
by-value dynamic argument and same-family nested reads. It counts every
allocation across the app and the provider. Mixed acquires two blocks before
detaching, and dynamic acquires one before relocating its rows. Denial
preserves the prior returned value, insertion order and all existing aliases.
Run `python3 runtime_2/qualification/boxed_archive.py "$stage" --sanitize`
with a fresh Runtime 2 stage. That runner creates all three catalog variants.

This archive work leaves string keys and owned strings, tuples, nonempty
literals, append, multi-level writes, keyed presence and removal, container
rendering, cross-family conversions, boxed generic/Element contracts,
boxed fields and result carriers, and dynamic cycle reclamation outside this
publication. Archive signatures also leave readonly boxed borrows, writable
dynamic references, generic exports and new void exports outside this
slice. The broader preview box surface and default selection remain open.
