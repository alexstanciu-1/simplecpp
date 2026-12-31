# Simple C++ runtime 2

Doc Status: supporting

This directory starts a new runtime. It has no compatibility requirement
with the layouts, symbols, package formats or build procedures of
`runtime/` or `runtime_next/`. Their implementations and tests are useful
references for language behavior.

## Code ownership

- Write runtime algorithms in Simple C++. Derive exported interfaces from
  prepared declarations. Use metadata for external ABI and intrinsic contracts.
- Adding C++ to this runtime requires explicit agreement between the project
  owner and implementer for each specific piece, including generated C++.
  No exceptions have been agreed for this runtime.
- Identify the origin of linked support code. Compiling a C++ helper to LLVM
  or storing it outside this folder does not make it an LLVM-authored primitive.

### Private generic helpers in installed modules

The fields and regex packages export separate integer-key and string-key
entry points. Their private hash helpers use `#[Specialize]` for these two
fixed table layouts. This keeps iteration, key ownership and writes in the
same representation as the corresponding exported entry. The packed-history
regex package makes the same choice for its boxed callback tables.

The two private helpers that construct nullable match-all columns have two
element layouts. A nullable string stores a text payload, while a nullable
offset capture also stores its match offset. Each helper builds and publishes
the nested vectors using the caller's concrete element lifetime. These
choices stay private to the package and add no generic exports.

## R2-2 synchronous failure transport

The internal build profile uses the ordinary module loader, preparation,
lowering, LLVM bundle and native object graph. The staged installation omits
the reference LLVM renderer and the C++ application emitter. Use an empty
destination outside the checkout.
The test requires Linux x86-64, PHP 8.5, Clang 18, GNU binutils, Ninja,
Python 3 and rsync.

```bash
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
cd "$stage"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
php8.5 publish_text.php
PHP=php8.5 python3 check.py verification --sanitize
```

For an ordinary module or scalar library, use a toolchain JSON file containing
`{"runtime_provider":"runtime_2","cxx":"clang","flags":["-O1"]}`.
The existing host field `cxx` selects the driver. This target only accepts
Clang in IR mode and links with system C startup.

```bash
php8.5 compiler/main.php build /path/to/module compiler/metadata/linux-x86_64.json \
  /path/to/generated /path/to/native /path/to/toolchain.json --ir-llvm
```

Publish only into the isolated installation. The compiler fundamentals and
the reference SDK use different generated catalogs. Ordinary library exports
are derived from prepared source. The tagged return package has its own target and
contract fingerprint. A module selects the standalone numeric declarations with
`"dependencies":{"runtime":{"modules":["numeric"]}}`. The same opt-in exposes
`stable_hash_string_u64(string):uint64` and its full-width unsigned word
transport for local values, synchronous authored calls and PHP `echo`. The
fingerprint uses the canonical text bytes and the dependency links no archive.

The Core and Wide installers compile the canonical text provider once into a
sectioned archive for ordinary `scpp build --release` applications. The
launcher selects it when lowering requires the provider and verifies its
generation and digest before linking. Release bundles retain the provider IR
for sanitizer and allocation-failure probes. Debug and SDKs without a Release
archive index compile that IR as part of the application build.

The pilot covers synchronous scalar functions, variables, ordinary direct
calls, branch and loop control, integer operations, selected binary64
operations, checked conversions, checked integral powers and integer output.
Static word globals use the existing lowered initial bits. Application-owned
string and nullable-string globals preserve the prepared literal bytes at
startup. The entry constructs long values before source execution and
retires the initialized slots after source cleanup. Both argument-count
spellings read the startup count,
including slot zero. With the canonical collection provider, the general
`cli_arguments()` operation copies the C startup slots into a fresh
`vector<string>`. It preserves raw argument bytes and leaves the destination
unchanged if acquisition fails. `env_get` and PHP `getenv` read the current
process environment. Each success owns a copy, and a present empty value is
distinct from the false sentinel. Authored synchronous functions can return
strings or the false sentinel and forward these results across source units.
A name with an embedded NUL fails before
lookup. Typed `ValueError` matching remains part of exception qualification.
Enum membership uses the full input word before narrowing. Synchronous guard failures
propagate through ordinary calls, including indirect shared returns, and run
the cleanup actions and finalizers selected by lowering. The managed pilot
supports thread-confined strong references, word fields and strong member
slots. An exact-root `Exception` thrown by authored code can be caught and
rethrown through the ordinary tagged cleanup path. Catch bindings retain
the original exception independently of the pending rethrow. Descendant
matching and general record delivery still require qualification.

For repeated focused checks keep a staged compiler and reuse its build
directories. Use a fresh verification directory for the integrated runner.
The optional sanitizer pass rebuilds individual emitted IR fixtures with
Clang ASan instrumentation and leak detection. The owned tag probes inject
a physical provider into the test IR only.

See the [physical contract](../specs/native_abi.md#runtime-2-synchronous-returns-r2-2)
and [R2-2 evidence](../specs/planning/v0.2_release/runtime_2_r22_results.md).

## R2-3 dense byte storage

The same runner exercises heap and inline byte owners, field and return
lifetimes, range access, failure injection and a scalar library that uses
private buffer storage. The standalone catalog contains no vector provider.
The owner layout comes from sequence_header. LLVM uses the target allocation
pair, memory intrinsics and a private comparison binding. No terminator or
growth policy is implicit. Checked intrinsic failures carry an owned
diagnostic across source units and installed archives.

See the [qualified subset](../specs/buffer_storage.md#runtime-2-dense-byte-qualification)
and [verification notes](../specs/planning/v0.2_release/runtime_2_r23_results.md).

## R2-4 canonical strings

Run the text publisher in the staged installation after catalog generation.
It compiles the private Simple C++ module into a checked LLVM package in
`compiler/generated`. Application builds use that package without reading the
provider source. A scalar-only application can still build without the package.
The digest detects damage, assuming a trusted compiler installation.

The supported surface includes string ownership, calls, fields, output,
length, checked byte reads, truth, comparisons, concatenation and append.
Additional checks cover byte writes, scalar formatting, decimal integer parsing,
substring operations, byte transforms, counted replacement and comparison
windows. General exceptions and result-bearing string operations still require
separate qualification. See the [switch rehearsal](qualification/README.md).

## Installed cooperative async

**v0.2 support is limited.** See the [verified limitations](#cooperative-async-limitations)
before relying on suspension inside a write, call argument or traversal.

Create an opt-in SDK in a new directory, then run an existing async application
with that SDK's launcher.

```bash
bash runtime_2/stage.sh "$stage" --cooperative-async
"$stage/scpp" run /absolute/path/to/application
```

The installer publishes the compiler catalog, canonical text, and the verified
authored scheduler before publishing the directory. A normal app manifest
with an entry and its source list can use supported `async`, `await`,
`async_wait`, and `async_sleep_ms` through that launcher. The installer
selects the scheduler for the SDK. There is no `runtime::async` submodule. Add
`--profile=private-boxed-string-keys-v2` after `--cooperative-async` to compose that
catalog in the same SDK. Use `--boxed-sdk --cooperative-async` to install the
packed-history catalog and its boxed modules with the scheduler. Builds link
the scheduler archive only when the lowered application requests it.

The [installed qualification](qualification/authored_scheduler/check_sdk.py)
uses unchanged managed fixtures. A permanent host wait failure cancels the
pending async frames and raises a checked error to the synchronous caller.
Its destination remains unchanged and normal catch and finally rules apply.
See the [wait behavior comparison](../specs/planning/runtime_2_installed_cooperative_archive.md).

### Cooperative async limitations

These cases describe the v0.2 Runtime 2 and LLVM 2 cooperative SDK in PHS.
The [language contract](../specs/async_await.md) defines evaluation and lifetime
rules for accepted programs. An internal compiler error below identifies a
compiler defect. It does not make the corresponding source operation invalid.

| Operation | Verified boundary |
|---|---|
| Awaited field assignment | Assigning an awaited string directly to `$order->customer->name` rejects for a `string` field. The same shared receiver with a nullable string field works. Saving the receiver before suspension and assigning the delivered local also works in this example. |
| Awaited argument | `add($total, await amount())` rejects when synchronous `add` takes the named total by reference. Passing a separately awaited amount worked for this local. |
| Indexed object field | Direct assignment of an awaited string to `$list->items[$id]->name` rejects for vector and hash receivers with either string or nullable string fields. The nullable vector case also rejects a literal write after suspension. Saving the vector element owner before awaiting worked for both field types. |
| Indexed compound update | `$cart->qty[0] += await adjust($cart)` rejects. A rewrite that reads the old value after suspension can produce a different answer if the producer mutates the cart. |
| Empty collection assignment | Assigning `[]` after suspension to a `vector<Customer>` or `hash<Customer,string>` field triggers an internal frame error. The tested synchronous reset helpers worked. |
| Traversal | Direct `foreach` over the customer collection field in an async function rejects. A local copy of that vector triggers an internal frame error, and a by-value async parameter of that type rejects even without a loop. A `vector<int>` parameter worked with suspension inside the loop. |
| Filesystem lock | Initializing `$ok bool = fs_lock_try($lock, $path);` before suspension triggers an internal frame error. An empty handle and a handle acquired in a synchronous helper both survived suspension. |

The examples use a shared `Customer` class. Their passing variants are controls,
not general rewrites. Preserve receiver selection, key evaluation, old values,
failure behavior and cleanup when splitting an expression.

Run the [focused diagnostic checks](qualification/authored_scheduler/check_diagnostics.py)
with a fresh cooperative stage and a new work directory.

```bash
php8.5 "$stage/publish_filesystem.php"
python3 runtime_2/qualification/authored_scheduler/check_diagnostics.py "$stage" "$work/diagnostics"
```

## Installed checked sparse cursors

The SDK installer publishes the checked integer-pair sparse provider. For a
source-only stage, publish it after publishing the compiler catalog.

```bash
php8.5 publish_sparse_cursor.php
```

Run the same publisher with `--archive` to select the detached form for the
same installed catalog entry. An archive client needs the selected package
generation. The publisher and provider source can be removed from its SDK.

An application opts in with
`"dependencies":{"runtime":{"modules":["sparse-cursor"]}}`. The normal
`scpp build` launcher verifies the installed provider generation. The source
form compiles the sealed PHS source in a separate unit. The archive form
links the prebuilt implementation and recreates its declaration header from
validated metadata. A PHS generator can traverse
`SparseProbe<int,int>` through a by-value parameter or a field pinned by a
captured shared receiver. The provider keeps the checked slot reads and both
traversal bounds. The build manifest pins the emitted provider unit.

Ordinary read-only PHS `foreach` can use the same provider across source
units. A value parameter traverses its own snapshot. A pinned shared field
or a whole-slot reference observes live slot changes within the original
extent. The loop delivers copied keys and values.

The provider receipt limits detached publication to `SparseProbe<int,int>`.
General sparse collections and managed element descriptors remain outside
this profile.

## Installed checked and numbered regex

With the staged compiler and canonical text published, use the local
PCRE2-8 development headers and static archive to publish the regex provider.

```bash
php8.5 publish_regex.php
```

An application requests `"dependencies":{"runtime":{"modules":["regex"]}}`
and uses the general API for `regex_test`, `regex_find_span` and `regex_match`. A successful
test returns a checked boolean. A successful span returns the start byte and
writes the exclusive end. A miss returns −1 and preserves the end. Invalid
patterns, invalid offsets and matching failures return the checked error
and preserve the end. Both operations accept length-delimited strings.

`regex_match` returns `result_or_false<vector<string>>` in the canonical
collection profile. A miss returns a successful empty vector. An empty
full match contributes one empty string at index zero. Interior unmatched
groups contribute empty strings and trailing unmatched groups are omitted.
The optional offset is a byte count and accepts negative offsets relative to
the end of the subject.

The authored Simple C++ archive owns delimiter parsing and result policy.
The LLVM boundary borrows the byte spans and owns the PCRE2 handles for one
search. The publication probe verifies the linked PCRE2-8 ABI and ships the
engine as a separately pinned static archive. Named and multi-match captures, PHP
`preg_*`, quoting, splitting, grep, substitutions and callbacks require
further qualification. See [the Regex qualification note](../specs/planning/runtime_2_checked_scalar_regex.md).

## Caller-executed vector segment

With the canonical collection provider, an unqualified `parallel` block
can run one inline job with one `read:` segment over a local `vector<int>`
and optional `value:` inputs of type `int`. A `parallel` block or `mt_join`
can also call one named worker from the same source program with a single
`read_segment<int>` parameter and an `int` return. Both forms evaluate their
written inputs in order before borrowing the vector. The grant takes explicit
offset and length operands. The job indexes or counts the borrowed segment
and runs on the caller. The ordinary tagged return carries job failure and
the successful result is published as a fresh `vector<int>`. Invalid grant bounds report
`Segment bounds` and invalid indexing inside the grant reports `Segment index`.

A fixed `parallel (workers: 1)` batch can also grant writable `vector<int>`
slots. Named jobs take one matching segment parameter. Inline jobs can
combine grants and integer values. After all written inputs are evaluated,
the caller checks every grant and rejects any nonempty overlap involving
a writer. Every admitted job finishes before caller cleanup. The caller
propagates the first failure in submission order or publishes all integer
results in that order. Completed writes remain visible through failure.

### Installed threaded workers

Select the authored worker archive when staging a Core or Wide SDK.

```bash
bash runtime_2/stage.sh "$CORE_SDK" --boxed-sdk --cooperative-async --threaded-workers
bash runtime_2/stage.sh "$WIDE_SDK" --boxed-sdk --wide --cooperative-async --threaded-workers
```

The worker flag is independent of the boxed, Wide and cooperative selections.
It publishes the archive before making the SDK directory available. With a
selected SDK, ordinary `scpp build` and `scpp run` admit the qualified
multi-job and repeated batches without an application module selection.
The compiler verifies the worker archive and its collection generation when
lowered output demands the worker service. A missing or damaged archive
fails that build before replacing its artifacts. The installer selection
adds no archive input to a worker-free build.

The installed worker requires the qualified Linux x86-64 glibc ABI.
The linked pthread create and join symbols require GLIBC_2.34. Sleep is
the default wait policy, and `SCPP_MT_WAIT=active` selects active wait.
An existing disposable installation can also be activated with
`php8.5 "$SDK/publish_worker_probe.php" --activate`. Builds from SDKs
without worker activation keep the caller-only behavior above.
[Joined segment contract](../specs/compiler_entry_v0_2.md#parallel-block-expressions)

## Installed JSON scalar encoding

After publishing canonical text in a disposable stage, install and check the
Runtime 2 JSON scalar encoder.

```bash
php8.5 publish_json.php
PHP=php8.5 python3 json_checks.py json-verification
```

A project requests `"dependencies":{"runtime":{"modules":["json"]}}` to
call PHP `json_encode(value): result<string>`. The trusted installation
catalog selects one checked Runtime 2 archive. The operation supports exact
`int`, `bool`, `float`, `string`, `?int`, `?bool`, `?float` and `?string` inputs. Text and nullable
operands can be temporaries and remain live through the synchronous read.
An absent nullable encodes as successful `"null"`; present values use their
scalar rule. JSON strings escape the required bytes and preserve all other
bytes. Float encoding uses classic general format with up to 17 significant
digits and reports NaN and infinity as owned checked errors. See the [ordinary JSON scalar contract](../specs/json_module.md#direct-typed-scalar-encoding).
Republish the archive when staging this compiler.


## Installed typed selector libraries

Use the built-in `scpp.selector` generator on an ordinary Runtime 2 source
library. It requires the installed `json` module, including scalar encoding,
the JSON document archive and the pull reader. The staged Wide SDK includes
these companions. For a disposable packed stage with JSON already installed,
run `php8.5 publish_json_document.php` and
`php8.5 publish_json_document.php --pull-reader` in the SDK directory.
The generator uses the installation's PHP compiler and the selected SDK
metadata. The producer uses the existing LLVM 2 toolchain.

An Invoice library can use this `module.json`:

```json
{
  "name": "installed_invoice",
  "kind": "library",
  "general_api": true,
  "sources": [],
  "dependencies": {"runtime": {"modules": ["json"]}},
  "generator": {
    "executable": "scpp.selector",
    "inputs": ["selector.json", "selection.phs", "model/module.json", "model/model.phs", "model/schema/children.phs"],
    "output_dir": "generated",
    "outputs": ["projection.phs", "plan.json"]
  }
}
```

The declared model manifest supplies `name`, `entry`, a literal PHS
`sources` list, and an optional `cpp_namespace`. Its files are authoring
inputs. Keep `sources: []` in the library manifest so the library compiles
only the generated projection. Use the existing selector syntax in
`selection.phs`. For example, the
[explicit Invoice selector](../compiler/examples/json_selector/invoice/selection.phs)
uses `InvoiceData::{Items.Description, Number, DeliveryNote.Text, CustomerName}`.

Choose the two ordinary export names and every reachable public type name
in `selector.json`. The empty key names the root. Each field path names its
readonly presence cell. An object or vector with object elements also
names its projected record.

```json
{
  "model": "model/module.json",
  "selector": "selection.phs",
  "decode": "typed_invoice_deep_projection",
  "encode": "encode_invoice_selected_wire",
  "names": {
    "": {"record": "InvoiceDeepProjection"},
    "Number": {"cell": "InvoiceDeepNumberCell"},
    "CustomerName": {"cell": "InvoiceDeepCustomerNameCell"},
    "DeliveryNote": {"record": "InvoiceDeepDeliveryNoteProjection", "cell": "InvoiceDeepDeliveryNoteCell"},
    "DeliveryNote.Text": {"cell": "InvoiceDeepNoteTextCell"},
    "Items": {"record": "InvoiceDeepItemProjection", "cell": "InvoiceDeepItemsCell"},
    "Items.Description": {"cell": "InvoiceDeepDescriptionCell"}
  }
}
```

Run `scpp build path/to/source-library` and use the emitted archive path in
the consuming application's ordinary dependencies.
For example, use
`"installed_invoice":{"path":"../detached-invoice"}` in `dependencies`
when the verified archive is at that location. The consumer can build
with only the detached archive and its SDK dependencies. It calls
`typed_invoice_deep_projection(const string&): result<InvoiceDeepProjection>`.
A selected field exposes `Seen` and its typed `Value`. Use `Seen` to
distinguish omission from a present zero, empty string, or empty sequence.
Use a nullable value test to distinguish null from a present child after
checking `Seen`. The checked text encoder accepts wire text and returns
selected JSON in declaration order. It decodes to the same typed
projection before encoding. The
[example client](qualification/selector_customer/installed_selector_consumer.phs)
also encodes and traverses the detached typed values, then appends retained
rows and cells to an application-owned batch.

The initial supported shapes cover Customer and shallow/deep Invoice:
canonical integer, Boolean and text leaves, nullable integer and text,
inline projected children, shallow or scalar/text nullable children,
and compact vectors of integers or v1 projected records. A compact vector
can also hold a v2 projected row with scalar, owned text, and nullable
integer presence cells. Its descriptor pins the exact child rows and
compact stride. Required selected fields follow model preparation.
The generator rejects unqualified shapes and undeclared inputs, checks the generated declarations
before publishing the generation and keeps both current outputs pinned.
Unchanged inputs reuse their generation. A selector edit can change the
archive pin while retained public names stay stable. Invalid generator
inputs preserve the previous generated tree and ordinary archive.
The final archive build runs after successful source generation.

The focused qualifier creates this layout from the repository model,
publishes and detaches the archive, and runs the example in both modes.
Use the native deep Invoice oracle and prepared plan described in the
[selector qualification record](../specs/planning/runtime_2_selector_nominal_publication.md#deep-invoice-selected-closure).

```bash
python3 -B runtime_2/qualification/selector_customer/installed_selector_check.py \
  "$relocated_sdk" "$new_work_dir" "$native_deep_oracle" "$native_deep_plan"
```


## Installed JSON documents and nodes

After publishing scalar JSON in a staged SDK, run
`php8.5 publish_json_document.php`. A project with `runtime::json`
can parse documents and use the general document and node operations.
The node keeps the parsed data alive after the document is replaced or
released. The checked parse updates its nullable diagnostic and leaves
an existing destination available when extraction fails. See the
[document contract](../specs/json_module.md#document-and-node-publication).


Run `php8.5 publish_json_document.php --pull-reader` to install the
standalone pull reader for the same `runtime::json` request. The
`json_pull_reader_create()` factory returns a shared cursor handle.
After a successful `start`, consume the selected value and finish with
`finish_document()`. Errors end the cursor. Generated
`Record::decode(reader)` supports flat data structs with text, Boolean
and signed integer fields or vectors of text and integers. A failed
direct decode unwinds through `finally` and reports the cursor diagnostic.
See the [reader contract](../specs/json_module.md#pull-reader-publication).


## Opt-in Linux filesystem

A disposable stage can publish the existing lexical names, general
`fs_get(path): result<string>`, PHP `file_get_contents(path): result_or_false<string>` and
general `fs_put(path, data): result<int>` with PHP's `file_put_contents(path, data): result_or_false<int>`
from the same verified archive. Publish canonical text first, then run
`php8.5 publish_filesystem.php` in the stage. The project requests the
existing `runtime::filesystem` module. PHP, JS and Python also require
`general_api` to call general names. Use `is_success` or `take` to distinguish a
successful empty file from ordinary failure. The publisher registers the
archive in the selected stage's catalog. The same archive provides
`fs_exists`, `fs_is_file`, `fs_is_dir` and `fs_is_link` with their PHP aliases.
The predicates borrow their paths and return booleans. On the qualified Linux
x86-64 glibc profile, the private boundary uses `fstatat` and keeps the status
buffer in the provider. The scalar `fs_size` and `fs_mtime` calls and PHP aliases
`filesize` and `filemtime` reuse this host lookup and return checked signed integers.
Size accepts regular targets. Modification time uses the signed whole-second
field and also accepts other successful lookups, including directories.
The staged rename, mkdir and rmdir roles publish their general and PHP names.
They delegate entry and directory handling to Linux libc. Mkdir requests 0777
and leaves initial permissions to the host umask and parent directory policy.
General `fs_remove` also accepts an empty directory. PHP `unlink` accepts
non-directory entries. Both preserve Linux symlink and trailing-slash behavior.
The staged `fs_realpath` and PHP `realpath` resolve existing paths to owned
canonical absolute text. An empty path resolves the current directory.
The private provider releases libc's temporary resolution on both copy outcomes.
A libc lookup failure is ordinary. A failed owned copy propagates
`allocation_failed` through cleanup.

The installed filesystem module also publishes `fs_pin_open`, `fs_pin_present`,
`fs_pin_read`, and `fs_pin_matches`. A successful empty pin represents a
missing path. Live pins retain one close-on-exec Linux descriptor across
copies and renames. Reads use positioned I/O from byte zero. Identity checks
compare the current directory entry without following a final symlink.
The filesystem archive also publishes `fs_lock_empty`, `fs_lock_try`,
`fs_lock_wait`, `fs_lock_release`, and `fs_lock_transfer`. The two
acquisition operations replace the supplied writable handle only after
the lock is acquired. Transfer preserves the acquisition while
retiring the old token for every alias.

Run `php8.5 publish_io.php` in the stage to install the file-stream module.
Select `io` in `dependencies.runtime.modules`. This publication covers
`io_open`, `io_close`, `io_write`, `io_tell`, `io_seek`, `io_rewind`,
`io_flush`, `io_eof`, `io_error`, `io_read`, and `io_read_line`. PHP names
include `fopen`, `fclose`,
`fwrite`, `fputs`, `ftell`, `fseek`, `rewind`, `fflush`, `feof`, `fread`,
`fgets`, and all five `fputcsv` arities. CSV uses the installed collections
profile and formats the complete row before issuing one ordinary stream write.
The archive publishes the opaque `file_stream` handle and preserves shared
close state and final release. `io_stdin`, `io_stdout`, and `io_stderr`
each return a fresh wrapper for the corresponding process stream. Explicitly
closing a writable wrapper flushes it. Dropping a wrapper leaves the process
stream available. Application source compiled with this I/O generation
shares buffered stdout between `echo` and explicit stream writes. An archive
built with `archive-stdout-v1` uses the final executable's stdout policy for
its echo operations. Older archives with inline descriptor writes need
republication to share that ordering. The Linux Unix endpoint roles use
retained `unix_listener` and `unix_connection` handles. They cover listening,
accepting, connecting, binary line reads, timeouts, complete writes and
idempotent closure. A listener removes only the socket entry it bound.

The same opt-in archive provides `fs_read_snapshot(path, expected_mtime, expected_size): result<string>`.
It checks one Linux descriptor against the path's identity and metadata, caps
the read at the requested size plus one, and delivers bytes after a successful
close. Supply signed whole-second mtime and byte size directly. See the
[filesystem contract](../specs/filesystem_module.md).
The archive also provides `fs_stage(directory): result<string>`. It reserves an
empty file exclusively with close-on-exec and returns its owned pathname after
close. The caller owns cleanup after result delivery.

To exercise initial module denial, publication, warm archive recovery, the
preview pathname oracle, the unchanged queue fixture and sanitizer rollback, run
the qualification instead of invoking the publisher separately.

```bash
repo="$PWD"
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
cd "$stage"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
php8.5 publish_text.php
python3 -B "$repo/runtime_2/qualification/filesystem_read/check.py" read-verification --sanitize
```

The packaged read uses the existing tagged text result and qualified Linux
libc signatures. The writer returns the exact byte count through the existing
tagged integer result after the complete write and close succeed. See the [planning note](../specs/planning/v0.2_release/runtime_2_filesystem_lexical.md#general-file-read)
for the current physical and source boundaries.

## Opt-in installed string fields

In a disposable stage with canonical text, run `php8.5 publish_fields.php`
to install PHP `explode`, vector and string-valued hash `implode`, and
`str_getcsv`, C++ `text.split` and `join`, and JS `text.split` and vector
`parts.join` under the launcher's canonical collection profile. The publisher preserves other selected stage
modules, including the optional filesystem archive. The unchanged PHP
queue-report exercises both archives through the launcher.

The [fields planning note](../specs/planning/v0.2_release/runtime_2_fields_publication.md)
records the staged qualification command and the remaining flavor and type
variants.

## R2-5 managed dense elements

The same installation and verification commands cover string buffers, including
heap and inline storage, both counter widths, field and return lifetimes,
injected acquisition failures, overlapping ranges and installed libraries.
See the [qualification boundary](../specs/buffer_storage.md#runtime-2-dense-managed-qualification).

For the optional matched benchmark only, prepare a separate reference
`scpp_bootstrap_strings` build with the string-element support described in
[RT-R3.2](../specs/planning/v0.2_release/rt_r32_results.md). Run
`python3 measure_managed.py STAGED_R2 REFERENCE_BOOTSTRAP_SDK NEW_OUTPUT`
from this directory on dev002, pinned to an available CPU. The measurement
driver builds independent executables. The reference SDK uses libc++.

## Thread-confined weak ownership

The versioned Runtime 2 control is 24 bytes with eight-byte alignment.
Application shared and weak slots each hold one control pointer. The control
holds 32-bit strong and weak counts, completion state and the finalizer.
One implicit weak hold survives through the last strong finalization.
Weak locking returns empty during construction and after final strong
release. A successful lock retains one strong hold on the original control.
Final strong release expires observers before running payload destruction.
Only final weak release frees the coallocated storage.

Constructor observers become lockable after the entire successful constructor
chain, including a class without a destructor. Failed construction releases
initialized fields and leaves escaped observers expired. The same versioned
header carries the built-in owned failure payload. Rebuild consumers and
republish the canonical text provider and sealed libraries together.

The qualification covers ordinary typed locals, fields and synchronous
function boundaries. Weak collection descriptors, weak hashes, unqualified
erased views and concurrent access need separate qualification.

## Synchronous named callables

A fixed-arity owned callable can use a named synchronous target with by-value
`int` or record-owner inputs and a `void`, `int` or record-owner result.
An instance field or class static can retain the target. An invocation retains
its selected target before arguments run. A later assignment affects
subsequent invocations. Shared inputs retain their original identity, unique
inputs consume their staged values, and weak results use the ordinary tagged
owner delivery. Closure literals, reference parameters and returns, and variadic
adapter transport need separate qualification.

Absent callables evaluate arguments, release completed temporaries and run
`finally` while bypassing source `catch (Exception)`. Runtime 2 reports
`empty_owner`. The frozen Linux preview oracle reports `std::exception` from
its libc++ `std::bad_function_call`. This stderr difference remains an Alpha
review item. The original `owner_formation` oracle records the preview output.

## Synchronous named callbacks

A fixed-arity `callback<Result, Inputs...>` parameter can borrow a named
synchronous function for the current call. The Runtime 2
`synchronous-named-callbacks` service covers by-value `int` and record-owner
inputs and `void`, `int` and record-owner results. Forwarding preserves the
function pointer. Invocation uses the same tagged delivery and owner transfer
as a direct call, including cleanup of arguments staged before a later
argument fails.

A named `callback<unique<T>&, unique<T>&>` also borrows one writable
unique owner slot and can return a reference to that same slot. The result
uses the ordinary tagged reference return and observes the caller's slot
on success. Other reference callback signatures, closure arguments and
variadic callbacks have separate qualification boundaries.

## Lexical owner closures

A capture-free local closure with fixed by-value `int` and owner inputs can
use the ordinary direct lexical entry when it has an owner input and returns
`int` or a shared owner. An omitted object default uses the ordinary argument
construction path after supplied arguments are evaluated. A failed
constructor releases earlier staged arguments before propagating the
failure. A capture-free local closure can also return a reference to its one
writable record-owner parameter. The prepared origin identifies the caller's
slot, and delivery uses the ordinary tagged reference return.

## Shared Integer conversions

A shared `Integer` function can widen its argument to `int` with
`(int)$x`. The bound descriptor retains the lowered domain minimum and
maximum after the common physical prefix. Its minimum selects sign or zero
extension. Equal-width domains retain their own bounds and share the same
byte-copy callbacks. Forwarding passes the existing descriptor pointer.

An explicit `(T)$word` from `int` checks both bounds before touching a
destination. A successful store uses the width of the retained destination,
including an addressable local held as a normalized word. A failure uses the
ordinary cleanup and finally edge, preserving the existing destination.

The standalone checks cover all seven Integer domains, cross-unit forwarding,
shared body counts and incremental recovery. Same-binder arithmetic still
needs unchecked truncation support in LLVM 2.

## Opt-in standard collections

The staged compiler includes the trusted source in
[collections/vector.phs](collections/vector.phs) and
[collections/hash.phs](collections/hash.phs). To include it in a Runtime 2
application, add the source package to the internal build configuration.

```json
{"runtime_provider":"runtime_2","runtime_sources":["collections"],"cxx":"clang","flags":["-O1"]}
```

```php
$v vector<string> = ["first"];
$v->resize(3, $v->at(0));
$v->remove(1);
echo $v->size();
```

The example prints 2. Source selection accepts a fixed package name. It cannot
grant application code access to repeated construction or catalog failures.
The compiler tracks the installed source in the ordinary build graph. The
opt-in profile also accepts `RuntimeVector<T>` and `RuntimeHash<V,K>` when
no application declaration owns that name. These spellings select the same
shared source methods as `vector<T>` and `hash<V,K>`. The canonical spellings
always select the configured provider. The package supports int, byte,
bool, float and string elements. It also composes qualified inline records,
exact strong handles and nested compact vectors. Copies own independent
dense storage and retain shared identity. Generic relays use the settled
owner projections and bounded scratch described in the
[R2-13 measurements](../specs/planning/v0.2_release/runtime_2_r213_results.md).

### Whole-owner reset

The Linux x86-64 Runtime 2 catalog separately qualifies `clean()` on authored
vectors and string-keyed hashes of composed text-bearing structs whose fields
are canonical strings or supported scalar values. Reset retires the old owner
and its live elements before installing the default empty owner. A writable
alias observes the reset and any refill. Independent snapshots preserve their
values and order. The vector's `clear()` method retains capacity and `clean()`
restores the default capacity of zero. Scalar reset retains its existing
catalog grants. Symbolic elements, nullable or nested owners, and non-string
hash keys do not gain reset permission from this record grant.

### Ordered maps

```php
$h hash<int,string>;
$h->put("first",7);
$h->put("second",8);
$h->replace("first",9);
echo $h->at("first"),$h->key_at(1);
```

This prints `9second`. The Simple C++ provider keeps keys and values in
insertion order. Use `has` to test presence and `remove` to erase a key.
Reinsertion appends. The private key hash is not a stable identifier.

```php
$items hash<int,int> = [4=>10];
$items[]=20;
foreach($items as &$value){$value++;}
echo $items[5]??0;
```

This prints `21`. Integer append scans live keys after evaluating the value.
Writable traversal permits updating the selected value and rejects structural
changes. A direct `??` on a non-optional value probes once and copies only a
hit. The fallback runs only for a missing key. Eligible maps can be stored in
vectors and other maps. See the [map checks](hash_checks.py) and
[R2-15 qualification](../specs/planning/v0.2_release/runtime_2_r215_results.md).

`hash_find` on an authored hash with string values returns an owned nullable
string. A found empty string is present. A missing key yields absence. If
acquiring a found value fails, the ordinary failure path preserves the
previous destination.

Run `python3 measure_hash.py hash_measurements` in the staged installation
on dev002 for checked integer and string map workloads.

Run `python3 check.py verification --sanitize` inside a disposable staged
installation. The suite temporarily edits the installed source to verify
invalidation and recovery. Run `python3 measure_vector.py measurements` there
afterward for the matched reserved append and read benchmark.

Use `python3 measure_vector.py factory_measurements --factories` in the
same installation for fresh and replacement factory results. Each timing
includes constructing a one-element vector and checking its element.

### Optional text and collection composition

The internal configuration accepts `"runtime_sources":["collections","fields"]`.
It adds [ordinary source functions](collections/fields.phs) for PHP separator-first
`explode`, two-argument `implode` with a string vector and single-record
`str_getcsv`. This keeps the text
dependency and these ordinary function definitions out of collection-only
clients. The extra source can raise catalogued failures. It has no private
buffer grant. The ordered pair is required. Automatic publication, overloaded
map joins, and the complete PHP surface remain separate work.

## Authored UTC datetime

The [UTC parser](datetime/utc.phs) is a private ordinary archive provider.
It uses canonical text and the tagged `result<int>` return. A focused
qualification runs it from source and again from a relocated archive.

```bash
repo="$PWD"
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
cd "$stage"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
php8.5 publish_text.php
python3 -B "$repo/runtime_2/qualification/datetime_utc/check.py" utc-verification
```

The private [UTC formatter](datetime/format.phs) uses the Linux
`gmtime_r` ABI for host calendar conversion and authored code for domain
checks and fixed ASCII output. The publisher checks the target C headers
before building the archive. It publishes the parser and formatter
together for explicit archive consumers.

```bash
php8.5 publish_datetime_utc.php "$PWD/datetime-archive"
python3 -B "$repo/runtime_2/qualification/datetime_utc/format_check.py" format-verification
```

On an existing stage, run `php8.5 publish_datetime_utc.php --activate` to
publish the verified datetime archive and add its optional catalog entry. An
application selects it with `"dependencies":{"runtime":{"modules":["datetime"]}}`.
Datetime selection also enables numeric types. The stage exposes
`dt_parse_iso_utc`, `dt_format_iso_utc`, `dt_format(format, timestamp)`,
`dt_format_now(format)`, and `dt_parse(text)` in C++ flavor. PHP, JavaScript and Python
flavors require `general_api`. The
[host-local formatter](../specs/datetime_module.md#host-local-behavior)
borrows the pattern and returns an owned string. Its separate archive member
uses the host's local calendar through a qualified `localtime_r` boundary.
The fixed UTC roles retain their independent archive members.

A separate member implements `dt_format_now`. It evaluates the pattern,
samples checked realtime once, and calls the existing local formatter.
The base datetime package supplies the operation. Failed host reads,
malformed samples, and failed local-calendar conversion use the existing
Runtime 2 exception path. The
[Alpha review note](../specs/planning/v0.2_release/runtime_2_datetime_format_now.md)
records the preview failure-transport differences.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/local_now_check.py" "$stage" "$work"
```

The catalog qualification starts with a fresh stage and exercises these
rules, fixed offsets and DST, diagnostic origin, archive recovery and
counted allocation rollback. Add `--sanitize` to instrument the allocation
probe with ASan and UBSan.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/catalog_check.py" catalog-verification
```

`dt_parse(text)` accepts YYYY-MM-DD, YYYY-MM-DD HH:MM:SS,
YYYY-MM-DDTHH:MM:SS and the fixed UTC Z form. Local dates use the host's
timezone and the host's DST normalization and overlap choice. The
parser returns a checked integer result. Run the focused stage
qualification with `--native` to compare the preview's parser source.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/local_parse_check.py" "$stage" "$work" --native
```

Datetime remains opt-in in the staged catalog.

## Staged datetime clocks

After activating UTC, run `php8.5 publish_datetime_clock.php --activate`.
Projects selecting `datetime` gain `dt_now`, `dt_now_ms`, and the three
`dt_monotonic_ms`, `dt_monotonic_us`, and `dt_monotonic_ns` operations.
The general names follow the UTC roles' flavor policy. PHP's `time()`
also binds to the same wall-seconds operation without a `general_api` grant.

The [private sampler](datetime/sample.phs) is compiled into the UTC,
clock, PHP date and strtotime archives. Each can be published independently.
The [publisher](datetime/sample.php) checks the selected clock function and
record against the target C headers. Only the sampler can call the native
service. A successful read commits both fields together, then Simple C++
checks nanoseconds before a caller uses the value. Each
operation samples once and checks conversion to the exact signed or
unsigned result width. It reports a host read error, invalid host sample
or duration overflow before publishing a value. An explicit archive path
is available for ordinary dependencies. The clock catalog qualification
starts with a fresh stage and exercises UTC coexistence and independent
archive recovery.

```bash
php8.5 publish_datetime_clock.php "$PWD/datetime-clock-archive"
python3 -B "$repo/runtime_2/qualification/datetime_utc/sample_check.py" "$stage"
python3 -B "$repo/runtime_2/qualification/datetime_utc/clock_check.py" clock-verification
python3 -B "$repo/runtime_2/qualification/datetime_utc/clock_catalog_check.py" clock-catalog-verification
```

The same activation adds `dt_sleep_ms(int): void`. Nonpositive inputs
return immediately. Positive inputs use relative monotonic waits in
chunks of at most one day and resume with the host's remainder after
EINTR. The host owns timer precision and interruption timing. A permanent
host error or invalid remainder raises `datetime host sleep failed`.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/sleep_check.py" sleep-verification
```

PHP also has the zero-argument `microtime(): string` spelling without a
`general_api` grant. One realtime sample supplies both signed epoch seconds
and the microsecond fraction. The output is `0.ffffff00 seconds`.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/microtime_check.py" microtime-verification
```

## Staged PHP date

After activating UTC, run `php8.5 publish_datetime_date.php --activate`.
Projects selecting `datetime` gain PHP `date(string, ?int = null): string`
without a `general_api` grant. A present timestamp, including zero and
negative values, selects that UTC instant. Omission or null samples the
realtime clock once.

Alpha retains the bundled timelib UTC calendar and weekday units and the
private calendar projection. The date publisher compiles all three as C to
LLVM IR. Authored code formats PHP tokens and preserves arbitrary bytes,
including NUL and the final unpaired escape. The date archive is independent
of the optional clock archive, and the calendar is linked only when a date
export is used.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/date_check.py" date-verification
```

## Staged PHP strtotime

After activating the base datetime archive, run
`php8.5 publish_datetime_strtotime.php --activate`. PHP-flavor projects
selecting `datetime` gain `strtotime(string $datetime, ?int $base_timestamp = null): result_or_false<int>`.
The PHP spelling is available without `general_api`. Omitted and null bases take one checked
realtime sample. A present base, including zero and negative values,
uses that instant.

The provider gives the existing bundled timelib parser the entire
byte range and the selected UTC base. It uses timelib's bundled named
zones and accepts warning-only normalization. Parser errors and
integer conversion failure produce ordinary false. The private
archive carries its timelib notice; the checked linker selects system
libm for its native math calls. A datetime program that never calls
this extension requires no libm dynamic dependency.

```bash
python3 -B "$repo/runtime_2/qualification/datetime_utc/strtotime_check.py" "$stage" "$work" --native
```

## Staged PHP process services

On Linux x86-64, run `php8.5 publish_process_peak_rss.php --activate` in a
staged installation with canonical text published. Projects explicitly
selecting `process` gain PHP
`memory_get_usage([bool]): int` and `memory_get_peak_usage([bool]): int`
without a `general_api` grant. The optional boolean is evaluated once and
either value selects the same observation. An unavailable measurement
returns zero.

Alpha retains the existing current RSS path. LLVM 2 calls libc
`__isoc99_fscanf` with the fixed format `%*s %lld` to read the resident-page
field from `/proc/self/statm`. The process publisher compiles the C ABI probe
to LLVM IR for inspection. A converted field remains usable after a later
stream error. The implementation converts pages to bytes using the sampled
page size and closes each acquired stream once. Peak RSS uses
`getrusage(RUSAGE_SELF)` and converts KiB to bytes.

The same selection exposes PHP `shell_exec(string): result_or_false<string>`.
It captures all stdout bytes and inherits stderr. A successful empty body
and output from a nonzero exit remain present values. An empty command or
embedded NUL throws before opening a pipe. Open, read or close failures
return false and leave the caller's prior destination in place. The authored
provider owns each pipe and releases it once, including when output
allocation fails.

With the general API selected, the process package exposes
`process_start(executable, args, input, timeout_ms[, cwd])` and the
`process_poll`, `process_wait`, `process_stop`, `process_result` and
`process_close` roles. Launch runs an absolute executable with literal
arguments and binary input. The Linux adapter uses unlinked files for
the three streams and a close-on-exec startup report. Child exit 127
remains distinct from launch failure. The shared handle observes its own
child, enforces the monotonic timeout and retires the process group before
reaping the leader. A completed `process_output` owns both streams, with
readonly exit status, signal and timeout/stop flags. Results survive closing
an alias. A failed operation preserves an initialized checked destination.

On the channel-capable generation, `new process_channel(executable, args, cwd)`
opens a persistent Linux duplex worker with inherited stderr. Its PHP methods
`renew(timeout_ms)`, `step(wire, sent)` and `close()` are also available as
general `process_channel_*` functions. Aliases share the deadline and worker.
Each step accepts a writable byte offset, returns available binary output and
may make write progress without returning bytes. Timeout, EOF and I/O errors
close the shared channel. Explicit close and final release retire the worker.
The fragment-capable generation adds `fragment_open`, `fragment_register`,
`fragment_parse` and `fragment_close` to that same general process selection.
Use the staged compiler's `compiler/host/fragment_worker.php` with PHP 8.5
and the [documented protocol](../specs/compiler_frontends.md#calling-the-fragment-frontend-from-simple-c).
Worker transport errors close all session aliases, preserve prior caller values
and include up to the last 4 KiB of captured stderr.

Earlier process archives remain selectable for their published roles.
Pass an absolute archive output directory instead of `--activate` to publish
a detached ordinary archive. Focused qualifiers are
`runtime_2/qualification/process_shell/check.py`,
`runtime_2/qualification/process_child/check.py`,
`runtime_2/qualification/process_channel/check.py` and
`runtime_2/qualification/process_fragment/check.py`.

## Staged mysqli connection and query

Run `php8.5 publish_mysqli.php --activate` in a relocated Runtime 2 SDK
with MariaDB Connector/C headers and `libmariadb.so.3` available.
A project selecting `mysqli` can construct connections in PHP and use
queries, charset selection, close, readonly diagnostics and row counts.
The general API also exposes checked `db_connect(...)` and the matching
`db_*` calls. Successful commands return true, failed queries return
false, and row queries return an owned buffered result, including a result
with zero rows. The [connection and query qualifier](qualification/mysqli/check.py)
uses a private local database.

The transaction-capable generation adds PHP `begin_transaction()`,
`commit()`, `rollback()` and `transaction_status()` and the matching
general `db_*` calls. The readonly `mysqli_transaction_state` reports
`autocommit`, `available` and `in_transaction` from the last usable server
status. Reading that value sends no command and preserves diagnostics.

The prepared-statement generation adds prepare, zero-argument execute, close
and scalar statement diagnostics. Aliases share a statement and become
closed when their connection closes. Executing again releases earlier
unread rows before the next execution. The prepared-result generation adds
`get_result()` and `db_statement_get_result`. Buffered row counts remain
available after statement re-execution and close.

The prepared typed-cursor generation adds immutable `mysqli_layout`, PHP
`mysqli_stmt::open_typed_cursor`, the typed cursor methods and readonly
diagnostics, and their general `db_*` equivalents. A successful advance
publishes one row. The cursor reserves its connection until EOF, explicit
close, or final release. Returned strings retain their counted bytes.

The direct typed-cursor generation adds PHP `mysqli::open_typed_cursor` and
the general `db_open_typed_cursor`. Direct reads stream one Connector/C
text-protocol row per advance. They validate complete numeric cells and
share the same getters, connection reservation, and counted string ownership.

The retained-slot generation adds PHP `mysqli_stmt::bind_param` for named
int, float, and string slots on a fresh, confined statement. Execute reads
the slots' current values. String bindings support `s` and `b`, including
empty values and embedded NULs. Mixed slots and packed `db_execute` are
still outstanding.

The ID-slice generation adds PHP `mysqli_stmt::execute_id_slice` with a
named `vector<int>`, a checked offset and count, and a scalar tail. It
borrows the current vector after operand evaluation and continues to
support prepared typed cursors after the caller releases the vector.

The batch-row generation adds `mysqli_batch`, its typed column methods,
`set_null` and `clear`, and `mysqli_stmt::execute_batch_row` with the
matching general aliases. Columns retain snapshots of the input vectors.
A selected row runs through ordinary prepared execution. The bulk
`execute_batch` role uses Connector/C array binding and restores scalar
mode before releasing its temporary bind arrays.

On an explicitly selected materialized v5 SDK, the mysqli publisher also
installs PHP `mysqli_result::fetch_row()` and `fetch_assoc()` and their
general names `db_fetch_row` and `db_fetch_assoc`. They return packed and
associative `dynamic` rows respectively, or boxed null at exhaustion.
Query and prepared results capture typed cells, column names and counted
value bytes before delivery. Aliases advance one shared position, and
fetched values survive connection and statement close. The
[packed](qualification/mysqli/boxed_row/check.py) and
[associative](qualification/mysqli/boxed_assoc/check.py) qualifiers compare
direct and prepared rows with the native preview.

## Public launcher proof

The Runtime 2 stage includes its own `scpp` launcher. Publish the compiler
catalog and canonical text before using it.

```bash
"$stage/scpp" check /path/to/module
"$stage/scpp" run /path/to/module
```

The installation entry selects the existing Runtime 2 build profile.
Commands and application manifests have the same arguments and authority
as the standard launcher. The staged launcher uses the compiler's
target facts and the existing sealed text provider. Ordinary applications
also receive the installed authored `vector` and `hash` providers under
their canonical names. Provider implementation symbols and internal
methods stay private. The staged launcher is separate from the checkout's
standard launcher.

## Installed boxed SDK candidate

Choose a new installation directory to publish the packed-history boxed catalog
and its staged module set together.

```bash
bash runtime_2/stage.sh "$sdk" --boxed-sdk
"$sdk/scpp" run /path/to/project
```

This selects the existing packed-history value ABI for ordinary `mixed` and
`dynamic` source operations. A plain PHP application uses those types through
the selected launcher. There is no `runtime::boxed` submodule. The installation
includes canonical text, JSON, the demand-loaded nominal JSON companion,
filesystem, and fields. Projects use their existing `runtime::json` and
`runtime::filesystem` manifest entries. The PHP `json_encode` operation uses
the `json` grant. General API names such as `json_decode_mixed` also use the
ordinary `general_api: true` manifest setting. Nominal decoding needs only the
`json` grant. Fields follow
the existing installed default grant. For ordinary archives, use the same
installation to build the provider and consume its detached package. Earlier
explicit boxed profiles retain their own ABI and publication commands.

Use `--boxed-sdk --wide` to stage the twelve-module Wide catalog with the
same boxed value ABI. The command also installs the document, pull reader and
datetime companions. Wide uses the host and development dependencies described
for the individual publishers. If any publisher fails, the new installation
directory is left absent. Applications keep their ordinary module grants and
select the installation by invoking its launcher. The optional
`--cooperative-async` installer argument can follow `--wide`. Given the
installed Wide SDK and a new work directory, the focused qualifier runs the
original module selection and its boxed consumer on a local display.

```bash
xvfb-run -a python3 -B runtime_2/qualification/wide_selection/check.py "$sdk" "$work"
```

See the [qualification and remaining preview rows](../specs/planning/runtime_2_boxed_sdk_installation.md).

## Opt-in boxed scalar profile

A staged compiler can publish separate `mixed` and `dynamic` bindings for inline
null, bool, int64 and binary64. Pass `--profile=inline-boxed-scalars-v1` to
`compiler/metadata/publish.php` in the stage, then publish canonical text.
The profile qualifies synchronous box transport, explicit int64 and string
casts, and its PHP output forms. See the [profile and focused checks](../specs/planning/runtime_2_inline_boxed_scalar_profile.md).

The separate `--profile=private-boxed-table-v1` selection also supports
ordinary Runtime 2 archives with synchronous `mixed` and `dynamic` value
parameters and results, including writable `mixed` parameters. Publish the
library using the staged `scpp build`, then use its package as an ordinary
project dependency. Consumers require the selected table catalog. The bare
and scalar-only catalogs reject a boxed archive signature. See the
[qualified operations and rollback witness](../specs/planning/v0.2_release/runtime_2_boxed_table_transaction.md#ordinary-library-archive-publication).

## Inline scalar cursors

The 16-byte Runtime 2 scalar cursor frame carries two 32-bit state indexes
and one 64-bit integer capture. It consumes the shared lowered plan for
`Iterator<int>` and `Iterator<byte>` producers with constant or captured
integer yields, byte output and protected scopes. Consumer advance checks
byte width before publishing output and uses the ordinary tagged failure return.
Borrow, move and returned-frame transfer preserve the cursor position.
Finalization drains activated scopes, including after a failing
finalizer. Abandonment uses the nonthrowing destruction boundary.

Additional captures, live local values, keyed and managed yields, broader resume
operations, and async execution still need separate qualification.

## Cooperative word frame qualification

The `cooperative-word-v1` profile admits the qualified private direct async
signatures. The separate word-frame qualification runner exercises the
native reference driver. The ordinary launcher needs an explicitly installed
scheduler archive to grant frame execution.

From the repository root, stage a fresh compiler and run the profile.

```bash
stage=$(mktemp -d)/standalone
bash runtime_2/stage.sh "$stage"
(
  cd "$stage"
  php8.5 compiler/metadata/publish.php "$PWD/compiler/generated" --profile=cooperative-word-v1
  php8.5 publish_text.php
)
python3 -B runtime_2/qualification/cooperative_words/check.py "$stage"
```

Pass `--default-stage PATH` for the additional default-catalog rejection
check. See the [private layout and driver review](../specs/planning/runtime_2_cooperative_word_frames.md#qualification-profile-review).

The [authored cooperative scheduler proof](../specs/planning/runtime_2_authored_word_scheduler.md)
uses this private word profile and a separate ordinary Runtime 2 archive.
It qualifies authored scheduling against the previous split word fixtures and
checks nested waits, bounded timer requests and the pending frame on permanent
host wait failure. Its initial frame adapter was transitional.

To exercise the unchanged eight-mode managed fixture through the ordinary
launcher, follow the [private staged scheduler installation](../specs/planning/runtime_2_installed_cooperative_archive.md).
It keeps the compiler grant and its verified archive explicitly selected.

## Installed GTK UI

On Linux x86-64, run `php8.5 publish_ui.php --activate` in the staged SDK with
canonical text and the GTK 3 development headers. The publisher uses
`pkg-config gtk+-3.0`. Set `SCPP_UI_INCLUDE_DIRS` to a colon-separated list
of header directories for an extracted SDK. Select `runtime::ui` with the
general API to use the published application, window and event roles. Window
operations and final release belong to the GTK thread.

## Installed Webview

Publish canonical text first, then run `php8.5 publish_ui.php --activate-webview`
in the staged SDK with GTK 3, WebKitGTK 4.1 and JSON-GLib development headers
and their versioned libraries installed. Projects select `runtime::webview`
to use the Webview and UI general operations. A project can list both modules
and still selects one desktop archive. A project selecting only `ui` uses the
separate GTK-only generation installed by `publish_ui.php --activate`.
Projects with archive dependencies pinned to that generation republish them
when selecting Webview. See the [desktop contract](../specs/database_desktop_modules.md).

## Installed FastCGI

On Linux x86-64, run `php8.5 publish_fcgi.php --activate` in the staged SDK
with canonical text published and the libfcgi development headers available.
Set `SCPP_FCGI_INCLUDE` to the header directory for an extracted development
package. Select `runtime::fcgi` with the general API to use the seven roles in
the [FastCGI contract](../specs/fastcgi_module.md). The installed launcher links
the verified archive with the system `libfcgi.so.0` only upon selection.

## Installed curl handles and options

Run the curl publisher with `--activate` in a staged Linux x86-64 SDK with
the canonical text archive. Applications select the `curl` module through
their usual runtime module list. General names follow the normal general API
selection. The package publishes `curl_handle` as an opaque value whose
copies share the same options, diagnostics and closed state.

Initialization samples `curl_global_init` once per process, retaining either
outcome. The URL overload accepts counted string bytes and rejects embedded
NUL. Close invalidates aliases. A repeated close yields a checked exception
for `curl_request_close(handle)` and false for `curl_close(handle)`.
The compatible six-row lifecycle archive remains selectable, providing these
close roles and `curl_request_init([url])` and `curl_init([url])`.

The cumulative archive adds the typed string, integer and bool forms of
`curl_request_setopt` and `curl_setopt` and the corresponding `errno` and
`error` queries. URL, custom request and user-agent values reject embedded
NUL. POSTFIELDS keeps all bytes, including an empty value. The scalar
options preserve preview validation of timeouts and SSL verification flags.
Successful updates clear the diagnostics. Failed validation preserves the
previous option and records the error on the shared handle. The supported
`CURLOPT_*` constants follow the published forms and values.

Both `setopt` surfaces accept `vector<string>` for `CURLOPT_HTTPHEADER`.
The provider copies the validated rows in order. An empty vector clears
the option. A failed replacement preserves the previous list. A transfer
stages a temporary libcurl list and releases it after easy-handle cleanup.

The cumulative archive also delivers `curl_request_exec(handle)` as a
checked `curl_response`. The response owns the body, received header lines,
effective URL and content type alongside the numeric transfer fields.
Snapshots survive handle closure and later transfers. A libcurl failure
updates the shared diagnostics. A failed transfer preserves the caller's
prior checked destination. The private libcurl capture releases the easy
handle before delivery. Authored code owns and releases the projected response
fields with the pinned string and vector providers.

PHP `curl_exec(handle)` uses the same transfer and cached response. Its
`result_or_false<string>` carries the owned body on success, including
an empty body, and false on a libcurl failure. Failed extraction preserves
the caller's previous string.

`curl_request_reset(handle)` returns `result<bool>`. PHP `curl_reset(handle)`
returns `bool`. Both reset options, cached response and diagnostics on the
shared live handle. Aliases observe the reset, while returned results retain
their bytes. PHP `curl_strerror(code)` reads the qualified libcurl message
and returns `Unknown error` outside the installed header's code range.

The verified archive selects the system `libcurl.so.4` through the same
fixed linker policy as the strtotime math library. When the SDK already uses
`private-boxed-materialized-proof-v1`, the same explicit curl publisher adds
`curl_request_getinfo(handle, selector)` and both `curl_getinfo` arities.
The general query returns `result<mixed>`. PHP returns a boxed integer or
string, the ordered table when the selector is omitted, or false on error.
The queries read the shared cached response. An invalid query clears the
cache and records its diagnostic for all aliases. The separate opt-in
`private-boxed-packed-history-proof-v1` SDK also admits the mixed PHP
`curl_setopt` overload. It dispatches boxed strings, integers, Booleans and
packed header lists through the typed setters. Use archives published for
the selected SDK's canonical value ABI.

Run the on-demand `runtime_2/qualification/curl/check.py` with the paths to
a fresh staged SDK and a new work directory. Its optional native executable
arguments replay the same fixtures through the native preview. Pass
`--prior-lifecycle` with the exact earlier archive directory to check its
lifecycle roles and its denial of the cumulative option names.

Use `runtime_2/qualification/curl/transfer/check.py` for the detached
transfer fixture, host failure and rollback checks. The default fixture
uses local files. Select `--loopback` to also exercise HTTP status,
redirects and binary request bodies on a local server.
The focused `runtime_2/qualification/curl/headers/check.py` compares header
order, replacement, clearing and allocation rollback with the native preview.
`runtime_2/qualification/curl/reset/check.py` compares checked reset, cache
invalidation and prior archive selection.
`runtime_2/qualification/curl/boxed_information/check.py` compares the v5
roles through the installed launcher and a detached ordinary archive.
`runtime_2/qualification/curl/boxed_options/check.py` compares the packed-history
profile's mixed dispatch and exercises the archive compatibility boundary.
