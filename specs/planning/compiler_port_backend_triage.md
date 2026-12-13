# Compiler-port backend triage

Doc Status: planning

Retested on WSL with Simple C++ `v0.2/develop-php` at
`a44da191093ead705050377e12652148d495962e`. The pull was already up
to date. This revision includes both `09e9ffcd5` and `ccf25dc07`.
The original probe baseline was `d5112c8c3`. Audit sources came from
the sibling `simple_cpp_03` checkout at `bb239d310`.

## Backend inventory

Pass means exit zero and exact saved or stated output. “Preparation”
and “lowering” identify the first failure in the compiler. Each
direct probe and control ran independently through both emitters.

| Item | IR → C++ | IR → LLVM | Control and disposition |
| --- | --- | --- | --- |
| CP-B01 | Clang cannot find `application_hash::find` on the owner-identity table. | Emission stops at an unhandled string match case. | `hash_contains` prints `1:0`. Staged identity traversal prints `7:-1`, the direct probe's expected result. The indexed read inside an `isset` guard still fails lowering. **Ready.** |
| CP-B02 | Preparation rejects `$index[key] ?? null` and reports no published optional lookup for `hash_find`. | Same. | The original inventory's alias, membership guard and indexed read reproduce the exact saved report for present and absent entries. **Confirm nullable result admission and owner-valued `hash_find` publication.** |
| CP-B03 | Preparation rejects `isset` on the hash property. | Same. | The original coalescing control and a local alias with `isset` both match the saved disk report, including the duplicate physical-source diagnostics. **Ready.** |
| CP-B04 | Preparation rejects the fresh `take` output in the RHS of `\|\|`. | Same. | Separate guards print `1:0:0` for offset zero, nonzero offset and absence. **Ready.** |
| CP-B05 | Pass. | Pass. | A variable-key insert and replacement on a mixed local and a mixed property match the staged literal's exact JSON `{"first":4,"last":2,"added":3}`. The former direct source was described in prose. These reductions can close the reported shape. |
| CP-B06 | Exit 1, stderr `carrier_no_value` before JSON output. | Same. | The existing boxed-local staging matches all three saved JSON lines, distinguishing null, empty string and nonempty text. **Ready.** |
| CP-B07 | Omitted only, omitted plus explicit, inherited omitted, and explicit-only all pass. | Omitted plus explicit fails IR verification on duplicate `scpp_vector_string_drop`. Omitted only and inherited omitted fail native compilation on the vector-size assertion. | Explicit-only passes on both. C++ prints `0` per call. **Ready.** |
| CP-B08 | Null-first fails preparation. Object-first prints `1:1`. | Same. | The object-first return preserves identity and absence. Limit the initial repair to the explicit nullable object result. **Ready.** |
| CP-B09 | Both reset spellings print `1:1`. | `unset` emits and verifies but fails to link on `scpp_nullable_vector_string_init`. Explicit null prints `1:1`. | The retained source vector stays length one. **Ready.** |
| CP-B10 | Direct payload-enum result fails shared lowering at the match expression. | Same. | Staged scalar matches and branch returns print `[sample]`, `[]`, and `-`. **Ready.** |
| CP-B11 | C++ virtual thunk calls the managed-result function without its result slot. | Prints `managed payload`. | Word-only virtual control prints `42` on both. **Ready.** |
| CP-B12 | Overwrite assigns into the live record. Removal destroys it immediately. | Same. | **Resolved as expected behavior.** See the [comparison below](#cp-b12--occupied-entry-assignment). |
| CP-B13 | Mixed vector/null arms fail preparation at the null arm. | Same. | Explicit branch prints `CV:2:two` then `C:absent`. Two already typed carrier arms print `C:2:two` then `C:absent`. **Ready for an explicitly typed destination.** |
| CP-B14 | Direct return and return of an already typed nullable-vector local both fail callable lowering. | Same. | Output-reference workaround prints `CV:2:two` then `C:absent`. **Trace result publication, caller storage and cleanup before batching.** |
| CP-B15 | Pass. | Generated bindings fail native compilation because the nullable integer and string types are unavailable in that translation unit. | Direct C++ and both staged controls print `I0:-1`, `I1:0`, `I0:[null]`, and `I2:[]`. **Ready for admitted kinds.** |
| CP-B16 | Direct boxed argument fails shared lowering at the argument call. | Same. | The guarded typed control prints `I0:null`, `I1:false`, `I2:true`, and `I3:wrong kind`. **Ready for null, false and true.** |

The saved CP-B02 and CP-B03 files contain workarounds. The direct
retests restore the expressions described in the audit. CP-B02 replaces
the membership guard and read with either `return $index["func:main"] ?? null;`
or `return hash_find($index, "func:main");`. CP-B03 substitutes
`isset($this->physical[$resolved])` for the coalescing check, preserving the
full disk fixture. Its comparison uses sentinel value 1 for every stored
entry. A focused repair fixture should also store zero and check simple
membership. CP-B06 replaces the staged value in the saved JSON literal
with the nullable string itself.

Boxed wrong-kind catchability stays open. The direct integer/string
probe on C++ prints `I0:` and exits 1 with `boxed_scalar_kind` before
the catch. LLVM stops at the CP-B15 generated-binding error. The
explicit kind-guard control catches and reports all four rows on
both. That control demonstrates the workaround and does not settle
the source failure contract.

## Repair queue

**First batch, three backend repairs with executable controls.**

1. **CP-B09.** Route nullable string-vector reset through the existing
   null-write lifecycle, or publish the matching native init if the
   common reset requires it. Run the original `unset` and null forms
   with the same retained-length oracle. Add a repeated reset to catch
   a double drop or a failure to leave the slot reusable.
2. **CP-B07.** Use the same vector storage and declaration ownership
   for the omitted default and the explicit empty argument. Verify an
   omitted-only function call, both calls in one unit, and inherited
   omission against explicitly passing an empty vector, with LLVM IR
   verification before native compilation.
3. **CP-B11.** Make the C++ thunk's pointer signature and forwarding
   agree with the published result-slot convention. Compare the
   virtual call with a nonvirtual control returning the same
   managed payload, and keep the word-only virtual control.

**Ready after that.** CP-B01 can use the existing application-table
probe and its identity key, using the traversal control and a counted
fallback. CP-B15 can bring the runtime adapter's declared header
dependencies into LLVM bindings. CP-B16 can reuse the admitted-kind
adapter path with the staged null/Boolean oracle. CP-B06 can preserve
absence while constructing a boxed field, comparing the original
projection with its boxed-local control. CP-B10 can write the
selected payload-enum arm into the existing result destination, using
the staged return as the oracle.

The remaining ready cases reach shared preparation. CP-B03 can use
the existing provider presence capability for a field receiver and
check once-only receiver and key evaluation. CP-B04 can carry the
existing take-success fact onto the reachable short-circuit RHS,
then compare with explicit guards, including the skipped RHS.
CP-B08 and CP-B13 can apply the written nullable result contract
before selecting arms, with reversed arms, staged controls and
condition/producer traces. Keep these changes bounded to the
explicitly typed cases.

**Investigate separately.** CP-B02 needs the scope of the owner-valued
optional lookup publication settled. CP-B05 has no reproduced failure
in the tested shapes. The CP-B12 comparison and CP-B14 repair are recorded
below.

## Reproduction

Copy each documented probe directory into writable scratch space
before running it. Manifest loading writes a source inventory beside
the copied manifest. See the audit's `differential-runner.md` and
`run-differentials.sh` for fixture names, saved outputs and commands.
The retest used `compiler/tools/lowered_ir.php` in independent
`cpp` and `llvm` runs with `XDEBUG_MODE=off`, PHP 8.5.7, and
`opt-18 -passes=verify -disable-output` for emitted LLVM modules.
Clang 18.1.3 used C++23 with libc++, the workspace's public runtime
headers and existing archives. LLVM helper objects were compiled once
for the retest. The JSON and filesystem fixtures linked their
respective runtime module archives.

## Repair results on the development checkout

Implemented the 12 ready items on top of `a44da1910`. The table
above retains the baseline failures. Original and staged probes were
rerun in writable scratch directories on WSL with the same compiler
toolchain. The direct and control forms below passed on IR → C++
and IR → LLVM, including verification of the emitted LLVM modules.

| Item | Repair and regression |
| --- | --- |
| CP-B09 | Published LLVM's missing nullable string-vector initializer. Verified `unset`, explicit null, repeated reset, reuse and retained length in `nullable_vector`. |
| CP-B07 | Reused explicit string-vector argument storage for an omitted empty default. Verified omitted-only, explicit-only, combined calls and inherited omission. `inherited_cleanup` covers the combined and inherited cases. |
| CP-B11 | Carried the result slot through the C++ virtual slot, thunk and call. Verified the managed enum payload against a nonvirtual call in `dispatch` and reran the word-only virtual control. |
| CP-B01 | Used the retained identity key and existing application-table probe for the scalar hit/miss result. `owner_hash` compares a hit with staged membership and checks one fallback call on a distinct-key miss. |
| CP-B15 | Published the boxed argument and nullable result headers from the conversion recipe. `scalar_carrier_calls` checks null, zero, empty text and once-only argument evaluation. |
| CP-B16 | Used the same boxed argument conversion with the Boolean carrier result layout. `scalar_carrier_calls` compares null, false and true with typed arguments. |
| CP-B06 | Preserved an absent nullable string as a null member in a keyed boxed literal. The JSON probe matches the staged projection byte for byte. `boxed_key_coalesce` also covers empty text and embedded NUL. |
| CP-B10 | Wrote the selected payload-enum arm into the initialized result slot. Verified the staged scalar-match control and added nonempty, empty and payload-free cases in `payload_enum`. |
| CP-B03 | Used the published indexed-presence capability on a hash field. The disk snapshot matches the staged control. `hash_prices` checks stored zero, a missing key and single receiver/key evaluation. |
| CP-B04 | Limited the take-success proof to the reachable short-circuit RHS and joined the two paths afterwards. `error_take` compares staged and direct guards with offset zero, nonzero and absent, and exercises both logical operators. |
| CP-B08 | Used the declared nullable object result for a leading null arm in a payload match. Both arm orders preserve identity and absence in `payload_enum`. |
| CP-B13 | Prepared both ternary arms against the typed nullable-vector destination. `nullable_vector` compares both arm orders with a staged branch and counts condition and producer calls. |

The 12 focused native and neighboring CTests passed. The three
focused incremental checks for preparation, keyed initialization
and member methods also passed. The PHP style check on changed
files reported the same eight findings as the base revision.

Boxed wrong-kind catchability remains open. With the adapter now
available on LLVM, the direct integer/string and Boolean probes
terminate with status 1 and `boxed_scalar_kind` on both backends.
The guarded staged controls still catch and report the rejected
inputs.

The applied patch adds 87 and removes 19 lines in compiler sources.
The regression patch adds 174 and removes 2 test lines. The report
is a new planning note. For example, omitted string vectors now
take the explicit operand path in
[`default_operand`](../../compiler/05_backend/lowering/calls.php).

```php
if ($kind === 'vector_string') return $this->string_vector_operand($default, true);
```

The [take proof](../../compiler/04_analyze/prepare/prepare.php)
is installed only on the edge that evaluates the right operand.

```php
if ($proof !== null && $positive === ($condition->operator === binary_operator::logical_and)) {
	$this->take_ready[$proof] = true;
}
```

## CP-B14 · Published result storage

The callable signature publishes both the concrete output name and the
native storage definition when ordinary native value operations handle
the result. The body, calls that need their own result slot, and saved
returns through `finally` use that publication. The existing native
storage capability admits nullable vectors and nullable hashes here.
Nullable application records use their already-published record layout
and presence guard.

The original direct and output-reference probes both print
`CV:2:two` and `C:absent` using IR → C++ and IR → LLVM. The
[cross-file fixture](../../compiler/tests/fixtures/lowered_ir/published_collection_returns)
also distinguishes an absent vector from a present empty vector, verifies
copy independence for `?vector<string>`, `?hash<int,string>` and
`?Box<string>`, and preserves a saved result when the finalizer clears the
source. When the finalizer throws, the caller retains its previous value
and LeakSanitizer reports no leaked result on either backend. The generic
record uses its supported condition form for the absence check.

The [publication test](../../compiler/tests/lowered_ir_publication.php)
checks that the caller uses the same published signatures while all
three provider bodies remain unloaded. It emits the caller through both
targets after releasing the preparation context. No parser or preparation
changes were needed for this slice.

The compiler patch adds 51 lines and removes 22. Test sources and
registration add 123 lines and remove five. For example, named function
bodies start from the storage selected during publication.

```php
$this->native_return_storage = $this->function->signature->native_result_storage;
```

## CP-B12 · Occupied-entry assignment

Resolved as expected behavior. Assignment to an occupied key updates the
live inline record memberwise. Removal ends that record's lifetime
immediately. A subsequent insert starts a new entry lifetime.
[Destructor contract](../destructors_v0_2.md#ownership-and-ordering) ·
[Hash storage implementation](../../runtime/src/hash/hash_storage.hpp#L99)

IR → C++ and IR → LLVM produced the same exact traces on WSL at
`5c552d30d`. `E` marks the destructor of the enclosing record and `L`
marks the destructor of its nested record. The original value has text
`a` and the incoming value has text `b`.

```text
inline setup:|assign:|local exit:E(b)L(b)|incoming exit:E(b)L(b)
overwrite setup:E(a)L(a)|overwrite:E()L()E(b)L(b)|table exit:E(b)L(b)|incoming then original exit:E(b)L(b)E(a)L(a)
reinsert setup:E(a)L(a)|remove:E(a)L(a)|insert:E()L()E(b)L(b)|table exit:E(b)L(b)|incoming then original exit:E(b)L(b)E(a)L(a)
```

The `E()L()E(b)L(b)` pairs during overwrite and insertion come from
incoming staging in that revision. The follow-up gives internal hash copies
member cleanup without authored guards. Native wrappers arm authored cleanup
when the record enters table storage. An occupied-key overwrite still assigns
the current entry.

The [hash staging fixture](../../compiler/tests/fixtures/lowered_ir/hash_staging/main.phs)
compares a named local and `make_row()`, then checks failure in an indexed
write and after staging the first value of a replacement table. Both
backends produce this trace:

```text
named:|call:R2;|failed rhs:R5;row failed;|remove:R2;|scope:R1;|failed write:key;H3;P3;key failed;|remove old:H4;|scope:H4;
```

`R2` at the call is the source result. The second `R2` is the surviving
entry after the failed indexed write. In the failed replacement, `H3` is
the named source and `P3` is the pointee released on unwind. Its weak handle
expires before the handler returns. The existing entry still emits `H4`
when explicitly removed.

All 17 focused WSL checks passed, including the existing duplicate-key,
record traversal, and nullable-record collection probes. LeakSanitizer
also passed the new failure fixture through both backends.
