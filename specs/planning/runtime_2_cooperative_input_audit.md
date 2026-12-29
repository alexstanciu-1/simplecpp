# Runtime 2 cooperative by-value input audit

Doc Status: planning

The WSL audit used joined compiler pin
`55ebbb7445f7e78ce35e7b86252895a4d0d315db` and the installed cooperative
profile. The mixed and dynamic controls additionally used the explicitly
packed boxed profile. Native references used the installed preview C++
catalog `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
and LLVM 1 catalog
`d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924`.
Each positive reference in the table reached a real 1 ms host wait and
returned the observed value with exit 0. Sources, reference executables
and the exact installed diagnostics are under
`/tmp/scpp-r2-optional-authored-vector.cIBkzBEW/cooperative-weak-55e/`.

| Native-positive input witness | Native outcome | First installed gate at the audited pin |
| --- | --- | --- |
| `weak<Captured>` | Live snapshot observes 3. Dropping the last strong owner in a later argument destroys the payload before resume and yields 0. | Cooperative parameter whitelist |
| `byte` | Present 251 survives the wait. | Cooperative parameter whitelist |
| `?int16` with the numeric module selected | Present zero reaches the present branch and returns 9. | Cooperative parameter whitelist |
| String-backed nominal enum | The captured case maps to counted text `test`, producing 7. | Cooperative parameter whitelist |
| Inline record with one signed word field | Field value 31 survives the wait. | General async parameter admission |
| Payload enum with one active signed word field | Active case payload 31 survives the wait. | General async parameter admission |
| `vector<int>` | Captured vector has two elements. | General async parameter admission for the installed nominal vector |
| `hash<string,int>` | Captured hash has two elements. | General async parameter admission for the installed nominal hash |
| `mixed` | Captured boxed integer projects 31. | General async parameter admission under packed boxed selection |
| `dynamic` | Captured boxed integer projects 31. | General async parameter admission under packed boxed selection |

The nullable class handle control `?Item` returned 31 through a positive
wait in both previews and the joined installed cooperative SDK. The
nullable enum, `result<int>` parameter, and `buffer<int>` probes were
denied in both native references. These observations apply to the exact
witnesses. The previously checked managed inline record containing text
also reached a native lowering denial. The scalar inline record witness
above has an independently verified native result.

The weak input candidate moves the existing guarded caller snapshot into
a private pointer field after the frame is allocated. The caller's
ordinary snapshot acquired a weak count before later operand effects.
Transfer clears that staging slot. Frame input and relay-local cleanup
clear their slot before releasing the weak count. The payload's strong
count remains governed by the ordinary reference and lock operations.
A later operand throw and frame allocation denial therefore retire the
still-caller-owned stage. Host wait failure walks the existing suspended
chain and retires its initialized weak storage. The existing cooperative
header and archive serve all of these paths.

## Owned integer vector

On the isolated branch from weak candidate `02d983880`, the installed
nominal `vector<int>` uses the ordinary by-value record snapshot
transport. The caller copies the initialized elements before evaluating a
later argument. Its existing guard owns the copy until the frame is
allocated. The maker then transfers the single compact i64 buffer at
offset zero into the private typed record slot and initializes the
caller stage to empty. The destroy entry uses the ordinary i64 buffer
drop. The relay uses the existing checked copy for its child, and
recomputes the address of the child's guarded staging buffer from its
own frame on resume and cancellation. The scheduler sees the same
header and archive.

`runtime_2/qualification/authored_scheduler/check_vector_inputs.py` runs
the same two-unit source in both preview backends and installed LLVM 2
Debug and Release. Sibling writes and rebinds preserve the original
two-element snapshot. The producer waits, reserves new storage, mutates
and appends, then waits again in its finalizer. A finalizer exception
preserves the prior result of 42. A later operand exception starts no
task and makes no wait. First and second host-wait denial preserve the
prior value and release all tracked allocations with either direct or
relayed capture. The allocator probe denies the caller snapshot, both
root frame allocations, relay child snapshot and frame allocation, and
resize in both routes. Each denial retains the correct caller vector and
prior result and leaves no live tracked allocations. Both installed
manifests select the existing scheduler archive
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`
and verify with no application native inputs or coroutine intrinsics.
The focused qualifier also rebuilds after a body edit and after a
rejected neighboring `vector<bool>` input.

The frame case is scoped to the verified nominal integer-vector input
and its same-typed local staging. General vector locals in tasks
without that input, other element types, borrowed collections and
other source carriers have separate admission gates.

## Byte input

Joined baseline `e9cf89af9` rejects `byte` at cooperative parameter
preparation. The corrected preparation admits owned by-value `byte` and
uses the existing normalized call word. The typed frame reserves a
word-aligned local slot for the existing byte stores and zero-extending
loads. Its capture, scheduler, and public ABI use the existing protocol.
Writable and readonly reference parameters still reject.

The cross-unit byte qualifier matched both pinned native previews and
installed LLVM 2 Debug and Release. It exercises zero, 128 and 255 through
both direct and relayed calls while a later operand reassigns the caller
slot. The producer waits in the body and again in `finally`. Fourteen
ordinary cases per mode cover success, replacement exceptions, and throws
before task creation. Twelve injected host-wait failures per installed mode
preserve the prior destination. LLVM verification checks the capture word,
byte storage operations, unsigned widening and absence of application C++
inputs. The existing float-input qualifier also passes both installed modes.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_byte_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## Nullable int16 input

Joined baseline `d49b3dcad` rejects `?int16` during cooperative parameter
preparation. The corrected preparation admits the verified owned by-value
carrier. Common lowering keeps the existing four-byte, two-aligned scalar
layout in both the capture and the frame local. The presence byte and signed
16-bit payload remain separate. The frame plan aligns subsequent slots to
their required boundaries and rounds the final allocation to frame alignment.
The ordinary call transport and the scheduler ABI are unchanged.

The cross-unit fixture matched both pinned native previews and installed
LLVM 2 Debug and Release. Fourteen ordinary cases per mode distinguish
absence, present zero and present -32768 through direct and relayed calls,
with a later operand rebinding the caller slot or throwing. The body and
`finally` each wait. Twelve injected host-wait failures per installed mode
preserve the prior destination. LLVM verification covers the compact capture
and local fields, signed extension, and application builds without C++.
The neighboring nullable `int` and owned `vector<int>` controls also pass
in both installed modes. Other narrow nullable input admissions remain open.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_nullable_int16_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## Flat scalar record input

Joined baseline `f5198a51b` rejects a by-value `Item` with one `int` field
at the general async parameter gate. The corrected preparation admits
ordinary flat inline structs whose fields have word storage and whose values
are copyable without active cleanup. Lowering uses the ordinary by-value
record argument and reserves the same typed layout for the capture and
its local storage. The scheduler sees the existing frame prefix and ABI.

The cross-unit witness combines integer, floating-point, and Boolean fields.
Both native previews and installed LLVM 2 Debug and Release match fourteen
ordinary cases through direct and relayed calls, including a sibling operand
mutating the original record before launch. The producer waits in the body
and `finally`. Twelve injected wait failures per installed mode preserve the
prior result. LLVM verification covers the typed record capture and the
absence of application native inputs. A managed-field edit fails preparation
while both warm executables continue to work. A valid scalar-field addition
changes the emitted layout and runs successfully. Restoring the original
source restores working Debug and Release applications. Managed and nested
records, unions, and payload enums have separate admission gates.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_record_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## Scalar payload enum input

Joined baseline `a4899556c` rejects owned `State` inputs at the general
async parameter gate. Preparation now admits tagged aggregates whose
prepared alternatives have only `int`, `float`, or `bool` payloads and no
active cleanup. The frame uses the same by-value tagged record layout as
an ordinary call. It stores the tag and initialized payload slots together
without a new scheduler representation.

The cross-unit fixture matches both native previews and installed LLVM 2
Debug and Release. Fourteen ordinary cases per mode cover the empty case,
a signed integer payload, and a two-field floating-point and Boolean case
through direct and relayed calls. A later operand replaces the caller's
case before launch. The producer waits in the body and in `finally` and
retains the original case. Twelve injected wait failures per installed mode
preserve the prior destination. LLVM verification checks the tagged record
capture and absence of C++ application inputs. A managed-case edit rejects
while both warm executables keep working. Adding an inactive scalar case
with another payload position changes emitted layout and runs successfully.
Restoring the original source rebuilds and runs in both modes. Managed
payloads remain open.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_payload_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## String-backed enum input

Joined baseline `463ddc4aa` rejects the string-backed enum at the
cooperative parameter gate. Preparation now admits a settled string-backed
nominal enum. The ordinary call word carries its ordinal. The task frame
reserves aligned local storage for the prepared ordinal width, and text
projection continues to use the published case bytes. Capturing the enum
requires no text owner or scheduler ABI change.

The cross-unit fixture matches both native previews and installed LLVM 2
Debug and Release for empty, counted NUL, and long backing strings.
Fourteen ordinary cases per mode cover direct and relayed calls, caller
rebinding during argument evaluation, waits in the body and in `finally`,
and replacement or prelaunch failures. Twelve injected wait failures per
installed mode preserve the prior destination. A duplicate case value edit
leaves both warm applications usable. Inserting 256 cases before the
observed cases widens local loads and stores from 8 to 16 bits and still
reproduces the same observations in both modes. Restoring the original
source restores both applications. The emitter verifies ordinary LLVM
input without application C++ or fallback.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_string_enum_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## Owned integer-keyed text hash

Joined baseline `e97ab17f2` rejects the installed `hash<string,int>`
application at the general async parameter gate. The corrected preparation
admits the verified nominal application through its ordinary by-value
snapshot. The typed frame plan validates the four compact buffer owners
and reuses their exact 64-byte layout. The snapshot stays caller-owned
until frame allocation succeeds. The frame retires its owners in reverse
field order, including their initialized text values. The same plan handles
vector capture and recomputes relay staging addresses after suspension.

The cross-unit fixture matches both native previews and installed LLVM 2
Debug and Release. Ten ordinary cases per mode cover direct and relayed
capture, later caller mutation and rebinding, prelaunch failure, frame-local
growth from two to 42 entries, and a suspending finalizer that may replace
the result. Counted NUL and present-empty text survive the initial snapshot.
Eight injected wait failures per installed mode preserve the prior
destination and leave zero counted live allocations. The direct and relayed
allocation sweeps exercise 24 and 30 denials per installed mode, including
root and child allocation, staged copies and hash growth. All end with zero
counted live allocations. The 17 direct and 23 relayed denials that reach
the caller's finalizer preserve the prior result and caller hash for that
phase. LLVM verification covers transfer after allocation, field reset and
retirement, and ordinary installed LLVM inputs without application C++.
The existing owned integer vector qualifier remains green in both modes.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_hash_inputs.py \
  "$installed_sdk" "$new_work_dir" --native "$preview_cpp" --native "$preview_llvm"
```

## Packed mixed and dynamic inputs

Joined baseline `dc0034aef` rejects both packed-box inputs in async
preparation. The corrected gate admits owned inputs and lexical locals when
the installed catalog selects the packed representation. The ordinary
boxed call snapshot retains its owner before any later operand can change
the source. Frame creation transfers that initialized slot only after
allocation succeeds and clears the staging slot. Frame destruction retires
the input with the ordinary boxed reset. Suspended local values follow
the existing lexical cleanup plan. The scheduler ABI is unchanged.

The cross-unit fixture matches both pinned native previews and installed
LLVM 2 Debug and Release. Ten cases per family and mode cover direct and
relayed calls, later argument mutation and rebinding, prelaunch failure,
owned counted text across two waits, and a finalizer replacing the result.
`mixed` retains the copied value and detaches on write. `dynamic` sees a
write through the original alias and publishes frame writes to the same
backing. Rebinding changes only that variable. Eight injected wait failures
per family and mode preserve the prior destination, including cases with a
committed shared write before the second wait.

| Packed input | Direct allocation denials | Relayed allocation denials | Prior-result traces per mode |
| --- | ---: | ---: | ---: |
| `mixed` | 19 | 20 | 25 |
| `dynamic` | 15 | 16 | 17 |

Every denial leaves zero tracked live allocations. The LLVM verifier checks
24-byte slot transfer after allocation, cleared staging, one input reset in
each destroy entry, and no application C++ input. Both readonly borrowed
inputs remain rejected. The integer-keyed text hash regression still passes.

```bash
python3 -B runtime_2/qualification/authored_scheduler/check_boxed_inputs.py \
  "$installed_sdk" "$new_work_dir" mixed --native "$preview_cpp" --native "$preview_llvm"
```

Use `dynamic` with the equivalent dynamic-typed source and native binaries
to replay the shared-alias cases.
