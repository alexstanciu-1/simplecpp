# Compiler-port collection predicates

Doc Status: planning

## CP-H01 · Any matching value

Audited the compiler at `fb18bdfa0` on `v0.2/develop-php`. The branch
matched the remote. The baseline had 16 production `array_any` calls
across 12 files. Each used the value only. Two sites nested the scan and
one captured local state.

| Production use | Implication for the port |
| --- | --- |
| [Selector path guard](../../compiler/host/selector.php#L58) | Scan strings for a prefix. A membership helper tests equality. The direct typed `foreach` with an early break preserves the prefix condition. |
| [Project expression blocks](../../compiler/compiler/project.php#L47) and [pipe generation](../../compiler/01_prepare_inputs/pipe_provider.php#L352) | Scan objects for a subtype. Pipe generation scans a file inventory and then each file's blocks. Typed value traversal can retain both early exits without materializing either result set. |
| [Generic arguments in two scopes](../../compiler/03_parse/structures/functions.php#L968) | Scan type descriptors for the generic placeholder. Both checks can use the same predicate. |
| [Structural initialization](../../compiler/04_analyze/prepare/prepare.php#L3975) | Scan named fields for inaccessible visibility. A keyed receiver needs value traversal. |
| [Exception field layouts](../../compiler/05_backend/lowering/errors.php#L121) | Scan field kind strings for unsupported storage. The existing scalar membership helper can test a supported-kind set inside the predicate. The outer early exit needs a loop or predicate scan. |
| [Managed payload layout](../../compiler/05_backend/lowering/declarations.php#L743) | Nested scan over enum cases and their payloads. Both levels can short-circuit. |
| [Callback snapshots](../../compiler/05_backend/lowering/function.php#L179) | Scan callback signatures for an input mode. Only the inner equality check fits scalar membership. |
| [Optional table support](../../compiler/05_backend/emit_cpp/unit.php#L183) and [global owner support](../../compiler/05_backend/emit_cpp/unit.php#L527) | Scan values in keyed inventories for a flag and a stored kind. Keys can stay in the original collections. |
| [Suspending arguments](../../compiler/05_backend/lowering/calls.php#L57) | Scan construction arguments via a recursive method predicate. An explicit loop can call the current receiver directly. |
| [Decoder field support](../../compiler/05_backend/emit_cpp/record_decoder.php#L85) and [decoder readiness](../../compiler/05_backend/emit_cpp/program.php#L39) | Scan ordered fields for a missing reader or unpublished dependency. The readiness predicate captures the published-layout set. A loop can use that surrounding state directly. |

### Executed PHS controls

The direct PHP builtin spelling `array_any` failed name resolution
through both PHS backend entry points. The existing `sequence_filter`
visited `0`, `2`, and `-1` and propagated the final predicate's exception,
even though the middle element satisfied the predicate. `in_array`
found the full string `"--future"` and did not match its prefix `"--"`.
Both results were identical across IR → C++ and IR → LLVM.

This authored generic function runs on both backends for integer
vectors with named synchronous callbacks:

```php
function any<T>(const vector<T> &$items, callback<bool,T> $test): bool
    where T: Copyable {
    foreach ($items as $item) {
        if ($test($item)) return true;
    }
    return false;
}
```

With a predicate that echoes its input, returns whether it is positive
and throws on negative values, the exact trace is
`02Y|00N|N|0-1predicate failed|`. The four vectors exercise early
success, a complete scan with no match, empty input, and exception
propagation. A typed `hash<Entry,string>` using the same loop and
`callback<bool,Entry>` printed `02Y|N` with an insertion-order hit
followed by an empty table. The `vector<string>` specialization
fails when the compiler publishes `callback<bool,string>`.
An explicit loop over the same paths printed
`[model.phs][--future]Y|` through both backends.

### Implemented decision

The active compiler uses explicit loops at the audited sites. The
loops visit values in traversal order and stop at the first match.
Decoder readiness still selects each ordered batch before publishing
any of its members. Pipe detection uses the same scan for initial
discovery and resident reuse.

The first compiler port pass can use those same loops with the
published collection types. The executable
[PHS fixture](../../compiler/tests/fixtures/lowered_ir/typed_predicate_scans/main.phs)
checks a string prefix and a throwing predicate on IR → C++ and
IR → LLVM. Its exact trace confirms the first match skips later
values, missing and empty inputs return false, and a failure on a
visited value reaches the caller.

## CP-H02 · Every value matches

Verified on WSL at `e95a23820`. Both production uses of `array_all`
have working PHS equivalents or coverage through the actual preparation
path on IR → C++ and IR → LLVM.

| Production use | Evidence on both backends |
| --- | --- |
| [Provider capture validation](../../compiler/01_prepare_inputs/provider_records.php#L459) | The PHS bundle-reader reduction matched the current PHP production reader for all 16 output lines. It accepted empty captures and the inclusive bounds, and rejected non-list captures, negative values, values above the upper bound, and booleans. |
| [Restricted union payloads](../../compiler/types/struct.php#L448) | The existing native test accepted a nested scalar record and a fixed array. Two focused probes with a string in a nested field or in an inherited field rejected with `Restricted union payload requires trivial storage` before emission. |

The direct PHS form `array_all($offsets, valid_offset(...))` fails name
resolution on both backends. The authored scan works:

```php
function all_valid_offsets(const vector<int> &$offsets): bool {
    foreach ($offsets as $offset) {
        if ($offset < 0 || $offset > 4294967295) return false;
    }
    return true;
}
```

An instrumented version produced
`0;4294967295;Y|Y|0;-1;N|4294967296;N|0;77;visited failure`.
It checked left-to-right traversal, true on empty input, early
failure before an unvisited throw, and propagation of a visited throw.
The original named integer callback control also matched `02Y|0N|N|Y`.

Both production sites now use explicit loops. The provider checks the
list shape before scanning offsets. Union preparation checks the base
first and returns at the first nontrivial field. The provider replay,
typed scans, native union test, nested and inherited rejection probes,
and disk and resident provider reuse checks all passed after the change.

## CP-H03 · Stable comparator ordering

Verified on WSL at `c1d5d76a5`. The two
[scope publication paths](../../compiler/compiler/symbols.php) order
declarations by source path and token position. They keep separate
registrations even when their symbol keys match. The
[scope inventory](../../compiler/03_parse/collect/scope.php#L55) uses
`uasort` to retain the object-ID keys. The tested PHS port keeps the
identity lookup in a hash and orders the inventory in a vector.

Both PHS backends matched the current PHP scope oracle byte for byte
for eight lines. The nine-row case kept the registration order within
each tied rank in both ascending and descending order. The three-row
case also checked duplicate registration, snapshot isolation, the
first published head and the existing duplicate link. The adjacent
source implementation visitor matched its PHP oracle on both
backends. A direct PHS `uasort` on a typed hash still failed name
resolution.

The tested source form takes a typed comparator:

```php
$collection->order(fn(Declaration $a, Declaration $b): int =>
    $a->rank <=> $b->rank);
```

In the bottom-up merge, choosing the left run when
`$compare($left, $right) <= 0` preserves ties even across runs.
Empty and single-element inventories did not invoke the comparator.
On a throw after the first merge pass, both backends kept the original
pending sequence and a retry published the expected head. In the
separate PHP oracle a throw on the third comparison left the pending
array partially reordered with all identity keys still present. The
production scope comparators inspect prepared declarations.

The [PHS scope inventory](../../compiler-scpp/03_parse/collect/scope.phs#L34)
now owns this merge. The
[regression](../../compiler/tests/fixtures/lowered_ir/scope_inventory_order/main.phs)
compiles that class against minimal declaration and scope types on both
backends. It checks ties across runs, unchanged entry identity and
order after a comparator throws, retry, and zero comparisons for
inventories of size zero and one.

## CP-H04 · Typed key ordering

Verified on WSL at `76353bd9f`. The PHS port probes below matched
fresh outputs from the production PHP oracles on IR → C++ and
IR → LLVM.

| Production use | Ordering needed |
| --- | --- |
| [Module availability](../../compiler/types/availability.php#L15) | Set equality and membership only. The typed hash matched all 290 observations with a cardinality and membership check. |
| [Cursor constructor operands](../../compiler/05_backend/emit_cpp/generators.php#L372) and cursor word calls | Evaluate and stage the operands in source order. Visit the staged slots in ascending integer order when assembling the call. The constructor and word emitter replays matched their generated C++ text and serials. |
| [C++ bundle assembly](../../compiler/05_backend/cpp_bundle_assembly.php#L32) | Sort path keys bytewise, then look up each original body. Both modes matched the unit order, generated filenames and exact output bytes. Manifest and input snapshots use the same string order. |

Direct PHS `ksort` on both integer- and string-keyed hashes failed as
an unknown function. A separate typed key-vector probe preserved the
key/value associations and the original hash traversal. Ordered
integer keys included negative numbers, both signed extrema and
adjacent keys near the maximum. String keys included `02`, `10`,
`2`, the empty key, an embedded NUL, and UTF-8 bytes. The two
backends matched the PHP ordering oracle. The minimum integer in
the probe was written as `(-9223372036854775807 - 1)`.

The [compiler-local PHS helper](../../compiler-scpp/compiler/sorted_keys.phs)
sorts key vectors independently of table storage:

```php
$keys vector<string> = [];
foreach ($bodies as $path => $body) { $keys[] = $path; }
foreach (sorted_string_keys($keys) as $path) {
    emit_unit($path, $bodies[$path]);
}
```

`sorted_integer_keys` and `sorted_string_keys` share a merge sort.
The comparator uses signed arithmetic order or bytewise `strcmp`
according to the entry point. The
[regression](../../compiler/tests/fixtures/lowered_ir/sorted_key_vectors/main.phs)
compiles the helper on both backends and checks both sorted lookups
and subsequent traversal of the original hashes.

## CP-H05 · Fill string keys with flags

Verified on WSL at `c86fd0f46`. The module-selection replay matched
290 observations from the current PHP constructor and queries on both
IR → C++ and IR → LLVM. A separate probe ran the actual PHS constructor
and membership method with nominal registry stand-ins and without the
legacy PHP file preamble. Empty, duplicate and unusual names matched
the expected membership results.

The direct PHS `array_fill_keys` call remains unknown on both
backends. A typed fill loop matched PHP for true and false fills,
first-occurrence order, duplicate keys, value replacement and empty
input, including empty, numeric-looking, embedded-NUL and UTF-8 keys.
The comparison prints key bytes. PHP normalizes `"0"` to an integer
array key while `hash<bool,string>` retains the string key type.

```php
$flags hash<bool,string> = [];
foreach ($names as $name) {
    $flags[$name] = $fill;
}
```

Module selection, native model requests and prior bundle outputs
already have vectors of names to fill. Generic parameter parsing
uses the same boolean map shape, including initial false entries.
Manifest and bundle input protection can combine normalization and
insertion in the same loop. The other production shapes use integer
layout indices or empty work lists, with their own initialization
rules. The layout construction replay matched all 29 current PHP
oracle lines on both backends, including precedence for the reserved
union tag.

The [compiler-local helper](../../compiler-scpp/compiler/string_flags.phs)
now fills an ordered flag table from a string vector.
[Module selection](../../compiler-scpp/types/availability.phs)
uses it to initialize the membership table. The
[regression](../../compiler/tests/fixtures/lowered_ir/string_flags/main.phs)
compiles the same helper on both backends and covers first insertion
order across duplicates, false and true fills, updating a flag without
moving it, and an empty input. Module-selection membership was also
verified on both backends after switching the constructor to the helper.

## CP-H06 · Dense value extraction

Verified on WSL at `92db976a0`. The PHS port probes matched fresh
outputs from the following production PHP oracles on IR → C++ and
IR → LLVM.

| Production use | Observed contract |
| --- | --- |
| [Arrow captures](../../compiler/03_parse/collect/collect.php#L295) | Seven output lines matched, including first-use order, ordinals, repeated reads and interpolation offsets. The port appends values from the capture hash. |
| [File declaration inventory](../../compiler/03_parse/structures/source.php#L344) | Sixteen output lines matched. The port filters and appends in one pass, retaining declaration identity and source order. |
| [Carrier headers](../../compiler/types/carrier.php#L46) | Five output lines matched. The port appends each distinct header on its first occurrence. Deduplication and dense indexing are distinct requirements. |

A typed sparse integer probe matched PHP for ordered predicate calls,
duplicate selected values, dense indices, empty input, an all-rejected
input, and unchanged source count. A shared-object probe kept both
aliases to the same declaration. A reduction of
[pending provider requests](../../compiler/01_prepare_inputs/pipe_provider.php#L311)
omitted null entries while preserving request order and identity.

```php
$pending vector<Pending_Site> = [];
foreach ($sites as $site) {
    if ($site !== null) { $pending[] = $site; }
}
```

Direct `array_values` remains unknown on both backends. With
`general_api` enabled, `sequence_map` still rejects a typed hash as
input. Authored generic projections with both `hash<V,K>` and
`hash<V,string>` fail specialization. Keep the typed loops for now.
The selective cases can append during filtering or deduplication
without building a temporary hash. A shared projection would be
worth revisiting when generic hash traversal is available and a
second caller needs the same unconditional value projection.

The PHS port now uses typed loops in arrow capture extraction,
file declaration projections, carrier output headers, and provider
generation batching. Both backends ran the ported method bodies with
typed AST, header and provider fixtures. The checks covered dense
indices, original declaration and capture identity, first-occurrence
header order, and ordered requests for both grouped and per-site
companions. The provider fixture substitutes for the process exchange.
Companion updates write the completed inner hash back to its outer
slot, preserving any previously collected bodies.

## CP-H07 · Generated file paths

Verified on WSL at `0212b9b23`. A typed suffix-scan probe matched the
current PHP [bundle selectors](../../compiler/05_backend/cpp_support/structures.php#L116)
on IR → C++ and IR → LLVM. It kept the file table's insertion order,
returned dense indices, matched suffixes case-sensitively, skipped
`.cpp.old`, and returned empty vectors for empty input and no match.
Replacing a file body kept its position. Removing and reinserting a
file moved it to the end of the corresponding list.

Both [PHS selectors](../../compiler-scpp/05_backend/cpp_support/structures.phs#L110)
now call one private method on `cpp_program_output` that appends
paths matching the requested suffix. A fixture with the actual method
bodies and a minimal file-table constructor matched the PHP output
byte for byte on both backends. The loop emits paired hash traversal
and materializes the unused body.

## CP-H08 · Combined filesystem stamp

Verified on WSL at `dc2068fcf`. The project input scan and capture
replay matched all 16 lines from the current PHP oracle on IR → C++
and IR → LLVM. The bundle reuse slice matched all eight admission
decisions, including changed artifact bytes and a missing manifest.
The encompassing bundle fixture requires `preg_match`, which is
unavailable in this local publication. The reuse slice needs only
JSON and filesystem.

On both backends, the checked read accepted normal and zero-byte
files and rejected size-only and mtime-only mismatches and a final
symlink. Both stamp queries failed for missing paths, dangling
symlinks and embedded NULs. They followed a symlink to a valid file.
Replacing a file between the two calls produced an old mtime of
`1111111100` paired with the new size of `6`. The checked read rejected
that pair and accepted the replacement's own pair `1222222200:6`.

The [filesystem module](../filesystem_module.md) now publishes
`fs_file_stamp(path): result<file_stamp>`. Its two fields come from
one OS call. A native link-wrapper probe counted one `stat` for a
valid or missing path and zero for a path containing NUL.

The active PHP [input scanner](../../compiler/01_prepare_inputs/changes.php#L246)
and [bundle artifact checks](../../compiler/05_backend/cpp_support/bundle.php#L258)
share the equivalent PHP one-stat operation. Their existing scan and
bundle oracles produced identical output after the change. The PHS
input capture uses the new runtime operation, as do the port's
artifact reuse predicate and staged-artifact stamp collector. These
PHS bundle operations were tested in isolation because the mirror's
full reuse and publication entry points are still stubs.

Both backends accepted the stamp from a regular file and an empty
file. They rejected a saved stamp after replacing the file and
accepted a fresh stamp. The default lowered IR runtime module fixture
now covers this behavior.

## CP-H09 · JSON publication formatting

Verified on WSL at `5c66ea0a2`. The PHS formatting probe matched
PHP's pretty manifest bytes on IR → C++ and IR → LLVM for a nested
bundle record, slash escaping, lowercase escapes, a supplementary
Unicode character, a control byte, and the final newline. Both
backends rejected a second argument to the current `json_encode`.
The native writer preserves explicit JSON object and array shape,
but its compact output uses raw Unicode and unescaped slashes.

The current native and PHP writers differ on finite float wire
spelling. The PHP oracle used `serialize_precision=-1`.

| Input | PHP | Both PHS backends |
| --- | --- | --- |
| `0.1` | `0.1` | `0.10000000000000001` |
| `1e20` | `1.0e+20` | `1e+20` |
| `-0.0` | `-0` | `-0` |
| `5e-324` | `5.0e-324` | `4.9406564584124654e-324` |

The [bundle writer](../../compiler/05_backend/cpp_support/bundle.php)
and [source inventory writer](../../compiler/01_prepare_inputs/manifest.php#L432)
use PHP pretty output with default escaping and append one newline.
`json_encode_publication(mixed)` now uses a dedicated mode on the
existing native writer. The module regression compares PHP bytes
for nested bundle layout, member order, explicit object/list shape,
escaping, exponent thresholds, signed zero and subnormals on both
backends. Invalid UTF-8 in keys and values and nonfinite floats use
the checked error channel. A native differential also matched PHP
on 10,082 finite binary64 inputs, including adjacent values around
powers of ten. The caller supplies the final newline.

## CP-H10 · Exact binary64 inspection

Verified on WSL at `7f9af6ff6`. The PHS inspection replay matched
all ten lines from the current PHP oracle on IR → C++ and IR → LLVM.
The replay's bit strings are fixture inputs. The direct PHS
`pack("E", 1.25)` probe still fails name resolution.

A separate native observer checked the emitted functions at
`-O2`. Both backends carried signed zero, signed underflow to zero,
the smallest and largest subnormal, the smallest normal, and the
largest finite value as the exact words produced by PHP. An
identity function also carried twelve supplied patterns verbatim,
including infinities and NaN payloads.

The existing [private host binding](../../compiler/examples/retained_frontend/socket/bindings.php)
`host_cpp_binary64(float64)` accepted actual PHS float arguments on
both backends. It matched the inspection spelling for 1.25,
negative zero, and the subnormal/normal boundary.

The [PHS global inspection row](../../compiler-scpp/host/compilation.phs)
now passes the prepared floating fact to that binding. The binding
translates the [formatter's](../../compiler/06_native/binary64_literal.cpp#L70)
`nonfinite` domain error into the existing inspection diagnostic
`Nonfinite floating constant has no admitted source literal`.

A WSL probe compiled the PHS inspection and writer bodies on both
backends with prepared-fact stand-ins for the surrounding compiler
types. Both executables matched PHP inspection byte for byte across
12 rows and two diagnostics. The cases included both signed zeros,
positive and negative smallest subnormals, the largest subnormal,
the smallest normal, an ordinary finite float, and rejection of
infinity and NaN.

If porting the
[IR emitter's bit extraction](../../compiler/05_backend/lowering/expressions.php#L12)
later requires a raw word, that consumer can use a separate exact
binary64-to-word operation.

## CP-H11 · Integer quotients in the compiler port

The [PHS record field emitter](../../compiler-scpp/05_backend/cpp_support/record_fields.phs)
uses integer `(field_count + 63) / 64` for the decoder's seen-field
mask. It borrows both fragment lists and emits the lookup and dispatch
fragments in order.

On WSL at `8831d5c14` plus this change, the actual PHS method matched the
[PHP emitter](../../compiler/05_backend/cpp_support/record_fields.php)
byte for byte at 0, 1, 63, 64, 65, 127, 128 and 129 lookup fragments
on IR → C++ and IR → LLVM. The corresponding word counts were
0, 1, 1, 1, 2, 2, 2 and 3. The empty case uses an empty mask and emits
no word array.

The other active compiler `intdiv` uses have the following porting
requirements.

| Use | PHS equivalent |
| --- | --- |
| Selector slots and restricted-union layout | Integer division with positive word widths and member alignments. |
| Fixed-array payload check | Keep the division before multiplication to preserve the overflow guard. Element storage width is positive. |
| Parser exit-depth saturation | Keep the threshold and saturation branch. The quotient uses a positive divisor of 10. |
| Process wait timeout | Keep the positive remaining-time check and the split into seconds and microseconds. Both divisors are positive constants. |
| File stamp conversion | Keep the negative-remainder adjustment that turns truncation into floor for dates before the epoch. |
| Integer constant evaluation | Keep both AST diagnostics before arithmetic. They catch a zero divisor and `INT64_MIN / -1`, so only a representable quotient reaches integer division. |

These call sites have no need for a general quotient helper.
The [source arithmetic contract](../numeric_module.md#integer-arithmetic-and-comparison)
already specifies truncation toward zero.

## CP-H12 · Three-digit octal byte escapes

On WSL at `a42b7d9b3`, both backends matched PHP's
`sprintf('\\%03o', $code)` for all 256 byte values with this PHS spelling:

```php
function octal_byte_escape(byte $value): string {
    $code = (int)$value;
    return "\\" . chr(48 + ($code >> 6)) . chr(48 + (($code >> 3) & 7)) . chr(48 + ($code & 7));
}
```

The existing string probe also matched 274 observations from the
[PHP string emitter](../../compiler/05_backend/cpp_support/strings.php),
including NUL before octal digits, trigraphs, and UTF-8 bytes. Clang
accepted compile-time size and byte checks for the emitted literals
from both backends. Direct PHS `sprintf` still reports an unknown function.

The compiler has three users of the exact escape spelling. The
[string literal emitter](../../compiler/05_backend/cpp_support/strings.php),
[C++ unit emitter](../../compiler/05_backend/emit_cpp/unit.php),
and [boxed exports](../../compiler/05_backend/native/box_export.php)
each choose different bytes to leave unescaped. The PHS port shares
`octal_byte_escape(byte)` and keeps each emitter's original policy.

The WSL implementation probe ran the actual PHS string emitter and
the two private literal methods in test shells on IR → C++ and
IR → LLVM. On each backend, all 256 formatter outputs matched PHP
and each of the three literal methods matched the current PHP code
on 276 inputs. These included each single byte, all bytes in one
string, NUL followed by digits, trigraphs, and UTF-8. Clang
compiled size and byte assertions for each emitted literal.

## CP-H13 · Private frontend directory mode

On WSL at `e8e0be759`, the existing private `host_directory()` binding
created `.scpp` with mode `0700` under inherited masks `0000`, `0022`,
and `0077` on IR → C++ and IR → LLVM. A second call succeeded. Both
executables rejected a pre-existing regular file, symlink, and
`0755` directory and left the entries intact.

The [public filesystem API](../filesystem_module.md) still rejects a
second argument to `fs_mkdir`. The path-only call created a directory
with mode `0777` under mask `0000` on both backends.

The [native server binding](../../compiler/examples/retained_frontend/socket/host.cpp)
sets the daemon's process mask to `0077` and validates the existing
directory's owner and permissions. The [PHP frontend
directory method](../../compiler/host/frontend_service.php#L315)
requests `0700` under the inherited mask and separately checks service
paths for symlinks. The PHP probe produced mode `0000` under mask
`0700`, consistent with the OS applying the mask.

The [private client binding](../../compiler/examples/retained_frontend/socket/host.cpp)
now requests `0700` at creation under the inherited mask. The native
client calls this binding before launching the daemon. The server
continues to call `host_directory()`, which sets mask `0077` before
using the same creation and validation logic. The PHS directory method
also uses the client binding and checks each service path for symlinks.

On WSL, both backends passed a probe of the PHS directory method with
inherited masks `0000`, `0022`, `0077`, and `0200`. The latter
produced mode `0500` on creation. A subsequent directory creation
confirmed that the client retained its mask and the server selected
`0077`. Both backends rejected symlinks at the directory, socket, lock,
and log paths. A separate socket check exercised actual
`host_exchange()` launches under the first three masks. The detached
daemon responded and used mode `0700` for its marker directory, while
the caller's marker reflected its original mask.

## CP-H14 · Executable-file observation

The [native executable lookup](../../compiler/examples/retained_frontend/socket/ninja.phs#L19)
already combines `fs_is_file` with `host_executable`. On WSL at
`2186e8d8c`, the production lookup function passed ten cases on both
IR → C++ and IR → LLVM. These covered ordered PATH, missing and empty
PATH, executable and nonexecutable files, directories, a dangling
symlink, and explicit paths. A selected symlink and a `..` component
kept their spelling. A marker confirmed the query never ran a
candidate. The existing functions cover this item.

## CP-H17 · File identity observation

The [qualification snapshot](../../compiler/examples/retained_frontend/socket/qualification.phs#L15)
uses the compiler-private `host_stat_tuple` binding. On both backends
the tuple matched the OS observation for device, inode, size, and
nanosecond mtime and ctime. Both followed symlinks and returned null
for an absent path, a dangling link, and a path below a regular file.
Snapshot comparison missed when any one of the five saved fields was
changed. Real chmod, write, and removal operations also invalidated
the saved snapshot. The existing binding covers this item.

## CP-H15 · Managed process wait

`process_wait` leaves the existing handle open for output collection.
An unlimited wait observes exit without reaping, then uses the
existing process poll path to clean up the group and reap the leader.
For a finite timeout the runtime sleeps between polls and reuses the
existing monotonic deadline. The native driver uses the new wait
in its completion path.

The focused PHS probe passed on IR → C++ and IR → LLVM for a normal
exit, timeout, explicit stop, repeated wait, invalidated aliases,
separate binary captures, and descendant cleanup after normal and
timed exits. The driver completion path preserved binary stdout,
stderr, and the child's exit code on both backends. The broader
lowered IR process fixture passed on C++. Its LLVM path reports
`Unhandled match case of type string` with the original fixture too.
The separate `compiler_process_native` test also reaches an existing
assignment-lowering failure with its original fixture. The process
header check passed.

## CP-H16 · Locale-aware POSIX quoting

The [private shell quoting adapter](../../compiler/examples/retained_frontend/socket/qualification_host.cpp)
uses the environment's `LC_CTYPE` for one operation, falls back to
`C` if that locale is unavailable, and restores the thread's locale.
It rejects NUL and skips malformed bytes. Ninja dollar escaping is
applied by the PHS callers after shell quoting.

On WSL, IR → C++ and IR → LLVM each matched PHP on 1,291 inputs
under each of `C` and `C.UTF-8`, including all individual bytes,
valid UTF-8, and malformed sequences. Selected arguments also
produced the same bytes in a real POSIX shell. Both the native
frontend and PHS build command writers doubled the expected
Ninja dollars.
