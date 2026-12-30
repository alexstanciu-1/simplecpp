# Runtime 2 scalar and capture regex qualification

Doc Status: planning

The Wide regex slice verifies `regex_test` as `result<bool>` and
`regex_find_span` as `result<int>` through a disposable installed launcher.
The project explicitly requests the installed regex module and selects the
general names. No default activation is involved. The next installed slice
adds both arities of the general `regex_match` as
`result_or_false<vector<string>>` and both arities of `regex_match_named` as
`result_or_false<hash<string,string>>`. The repeated slice adds both
arities of `regex_match_all` as `result_or_false<vector<vector<string>>>`
and both arities of `regex_match_all_named` as
`result_or_false<vector<hash<string,string>>>`. The General
`regex_match_all_pattern_order` row reuses the numbered matrix carrier for
columns.

The Simple C++ provider owns delimiter pairing, escape and modifier parsing,
offset validation and checked result publication. A hit commits the
exclusive end byte. A miss returns −1 and preserves it. A failure retains the
preview distinction between invalid pattern, invalid offset and engine
failure. The LLVM bridge uses the verified `pcre2_*_8` entry points with
explicit byte lengths, borrowed canonical strings and one PCRE2 match pair.
It releases the match data and compiled pattern on all their exit paths.
A zero PCRE2 return still counts as a hit when named or positional captures
exceed that output pair.

For `regex_match`, the bridge uses match data sized from the compiled pattern
and copies only the reported offset pairs. The authored provider normalizes
negative offsets, forms owned strings from the subject, and publishes the
managed vector. A miss remains distinct from false and from a successful
empty full match. An interior unset pair becomes an empty string. Trailing
unmatched groups are omitted according to the reported capture count.

The named path snapshots the independently validated PCRE2-8 name table as
well as the offset pairs before the engine handles are released. Authored
Simple C++ writes decimal keys first and then the names in PCRE2 table order.
It includes empty values for unmatched names, including those beyond the last
numbered capture. A duplicate retains its original position and the value of
the last table entry, even when that entry is unmatched. The ordinary archive
result uses the exact canonical hash identity and pins the same selected
collections generation as its vector counterpart.

The repeated slice compiles the pattern once per authored call. Private LLVM
bindings open and close the two handles and copy each checked offset snapshot.
The authored loop owns the zero-length retry, UTF continuation-byte skipping,
row assembly, and decision to return false after an engine error. Its
`finally` closes the handles on success, failure and exception unwinding.
The ordinary archive carrier admits the exact standard nested string vector
and resolves every application in the consuming collections generation.
The named variant takes the same offset snapshots and reads the validated
name table once on the first hit. It shares the authored repeat progression
and named-row assembly. The ordinary named matrix requires both the vector
and hash bindings from the selected collections provider. The pattern-order
variant extends its column inventory when a later match observes a higher
group, fills earlier cells with empty strings, and appends empty cells where a
later match lacks a capture. It builds no columns for a miss and discards the
whole draft on an engine error.

The PHP slice publishes the three-, four-, and five-argument `preg_match`
forms with an exact writable `vector<string>` and `result_or_false<int>`.
It validates flags before touching the destination, computes into an authored
draft, and commits the row once. A hit returns one, including an empty full
match. A miss returns zero with an empty vector. A regex failure returns the
false alternative and clears the vector. The provider reports unsupported
flags through a scoped diagnostic with the preview text. That diagnostic
bypasses a language `Exception` catch and runs `finally`, as the preview
`ValueError` does. Only the trusted provider's three exact endpoints use the
writable canonical vector slot.

The two-argument PHP `preg_match` uses the checked scalar search
without creating a capture row. It returns one for a hit including an
empty full match, zero for a miss, and the false alternative for a
pattern or engine error.

The named PHP `preg_match` variants select the exact writable
`hash<string,string>` from the declared output local under the same PHP name
and arities. They reuse the validated named snapshot. Authored row assembly
visits group numbers in order, inserts each name immediately before its
decimal key, and retains the last participating duplicate value, including
an empty participating capture. Aliases beyond the reported capture extent
are omitted. The same miss, clearing, and pre-mutation flag rules hold. The
ordinary archive pins the selected hash provider.

PHP single match also accepts writable `vector<?string>` and
`hash<?string,string>` with `PREG_UNMATCHED_AS_NULL`. These rows share the
qualified nullable text cell and its collection provider with typed callbacks.
The checked capture count includes trailing groups, and the short match
snapshot distinguishes an absent capture from a participating empty string.
Named rows keep the same insertion order and last-participating alias rule.
A miss or failure clears the destination. A flag mismatch raises before
regex evaluation or destination mutation.

With `PREG_OFFSET_CAPTURE`, single match accepts writable
`vector<regex_offset_capture>` and `hash<regex_offset_capture,string>`.
These outputs reuse the checked offset record and the selected canonical
collection generation. Each participating group carries its absolute
subject byte offset. Interior unmatched groups carry empty text and −1,
and trailing unmatched groups are omitted. The authored collector reuses
the checked single-match snapshot and stages a complete row before
publishing it. A match miss or regex error clears the output. Allocation
failure while acquiring the snapshot or building the row preserves the
previous destination and retires staged owners and PCRE2 handles.

With both capture modifiers, single match accepts writable
`vector<regex_nullable_offset_capture>` and
`hash<regex_nullable_offset_capture,string>`. The existing readonly record
carries null text and −1 for absent captures, including trailing groups.
A participating empty group carries present empty text at its absolute
subject byte offset. Named aliases preserve capture order and the last
participating value. The checked nullable snapshot and staged row preserve
the old output on flag validation or allocation failure.

The numbered PHP `preg_match_all` forms take an exact writable
`vector<vector<string>>` and return a falseable hit count. Flags zero and
`PREG_PATTERN_ORDER` include all declared columns, including empty columns on
a miss. `PREG_SET_ORDER` uses the ordinary numbered rows. The collector
shares match progression and construction with General rows and columns. It
gets the declared width from the validated PCRE2 capture-count query before
searching. Invalid flags preserve the output and use the same scoped
diagnostic as single match. An engine error discards the draft, clears the
output and returns false. The ordinary archive pins the vector provider for
both levels of the writable output.

With `PREG_OFFSET_CAPTURE`, numbered match-all uses
`vector<vector<regex_offset_capture>>` for set order or pattern order.
Named set order uses `vector<hash<regex_offset_capture,string>>` and
named pattern order uses `hash<vector<regex_offset_capture>,string>`.
Rows trim trailing unmatched groups. Columns include every declared
group, with empty text and −1 for absent captures. A miss in pattern
order preserves the inventory of empty declared columns. PHP names
precede their decimal group keys, retaining the last participating
value in a row and selecting the rightmost declared column in pattern
order. A later regex error clears the output. Allocation failure while
staging a result preserves the previous destination and releases the
partially built collections and engine handles.

The two nullable match-all profiles use those same numbered matrices,
named rows and named columns with either `?string` under
`PREG_UNMATCHED_AS_NULL` or `regex_nullable_offset_capture` with both
capture modifiers. Rows include all declared groups through the trailing
unmatched captures. Null cells remain distinct from participating empty
text. In the offset record, a null capture has offset −1 and a participating
capture carries its absolute byte position. Named row aliases preserve the
last participating value, and named column aliases select the rightmost
declared group. Both profiles validate the exact modifier and order before
replacing the output, and retire incomplete collections on allocation
failure.

The fixed PHP helpers `preg_match_all_set_order` and
`preg_match_all_pattern_order` select the typed capture modifiers from
the exact writable destination. Their numbered and named shapes cover
plain, nullable, offset, and nullable-offset cells. Each authored wrapper
selects its order and modifiers before using the corresponding
previously checked collector. The fourth argument selects a starting
byte offset, with negative values measured from the end. Each wrapper preserves the collector's
staged publication, misses, and regex-failure clearing.

Named PHP `preg_match_all` selects `vector<hash<string,string>>` for set
order and `hash<vector<string>,string>` for pattern order. Set order shares
the single-match PHP row assembly and keeps the last participating duplicate.
Pattern order includes every declared decimal column and name alias even on a
miss. A duplicate alias selects the rightmost declared column while keeping
its first insertion position. A flag that disagrees with the destination
shape reports the corresponding preview diagnostic before matching or
mutation. Both shapes use a fresh authored draft and clear the caller's
destination on regex failure. Their archives require both vector and hash
bindings from the consuming collections generation.

The General and PHP quote aliases share the authored byte-wise escape
rules. They escape the preview punctuation set and the first delimiter
byte, including a zero byte, and retain every other source byte. The JIT
aliases return the current process's capability. The bridge checks PCRE2's
JIT configuration, then compiles and JITs a minimal pattern before freeing
it. A private atomic state publishes the first probe's result to subsequent
callers. The versioned optional facts qualify the query prototypes and
selectors independently of the base target ABI.

The General `regex_split` and PHP `preg_split` aliases share an authored
falseable string-vector split. It validates the limit, then the capture flags,
before compiling the pattern. It reuses the repeat bridge's UTF and zero-width
progression. A limit of one validates the pattern and skips matching. Only
emitted ordinary fields count toward a positive limit. Captured delimiters
can add cells beyond that limit, and the zero and minus-one limits allow
unlimited fields. The provider keeps binary bytes and discards partially
collected fields on a regex failure.

The PHP `preg_split_offsets` profile shares that splitter and retains each
ordinary field's start byte and each delimiter capture's reported start byte.
It accepts the redundant offset-capture bit. A participating empty capture
keeps its actual offset, and an interior unset capture has empty text at
minus one. The ordinary falseable result carries a standard
`vector<regex_offset_capture>` using the pinned collections generation. The
producer declares the readonly nominal record and the archive publishes the
existing managed inline projection with ordered `text:string` and
`byte_offset:int64` fields. Runtime 2 validates this exact projection before
binding the ordinary vector carrier. The existing managed Element handles
the 32-byte, 8-byte-aligned cell and retires staged cells when matching fails.
The preview publishes this spelling on the PHP surface.

General `regex_grep` returns the selected whole strings in a packed vector.
PHP `preg_grep` accepts the canonical string vector and keeps its selected
original integer indices in insertion order. The exact falseable integer-keyed
hash uses the same canonical managed collection carrier convention as the
string-keyed hash. Both compile a pattern once and use a private PCRE2-8
match-status call without copying capture offsets. A miss returns a successful
empty collection. A later engine failure drops the accumulated collection and
closes both PCRE2 handles before returning false. The PHP bare literal and
boxed profiles still require the mixed overload.

General `regex_filter` returns the rewritten survivors as a packed string
vector. PHP `preg_filter` selects from the typed vector, integer-keyed hash or
string-keyed hash subject. The corresponding falseable hash keeps the original
keys and encounter order. The authored provider shares the repeated matching
loop, including anchored retry and UTF advancement after an empty match. It
expands positional replacement references and retains rows when a replacement
occurred, including identity and empty-output replacements. Limit validation
precedes resetting the optional fifth writable count. The limit applies per
subject. On a matching failure, the count includes completed replacements
through the failed row. The provider retires its partial output and PCRE2
handles before returning false. These rows use a single string pattern and a
single string replacement with the selected canonical collections generation.

The PHP scalar `preg_filter` returns the existing ordinary nullable text
carrier. A miss returns null, and a replacement that deletes the entire
subject returns a present empty string. The authored provider reports distinct
non-root errors for an invalid pattern and a matching failure. The archive
return is staged until success, so a failed assignment preserves the previous
value. Nullable text export admission is limited to this provider's five
verified scalar filter entry points.

General `regex_replace` returns a falseable string. PHP `preg_replace` accepts
a string, string vector or either canonical string hash for a single string
pattern and replacement. It preserves keys and keeps misses in encounter
order. Simple replacement and filter share capture expansion and PCRE2 handle
cleanup. Scalar calls count replacements as they complete, while collection
calls accumulate each row's count before handing off that row. A failed
collection return retires completed rows and preserves the prior destination.

The installed PHP rewrite rows also accept ordered patterns from a canonical
string vector or either canonical string hash. Replacements can be one string
or an independently ordered canonical collection. Hash inputs provide values
in iteration order, and only the paired prefix of a replacement collection
participates. Arguments retain their source evaluation order before the
archive readers prepare these ordered values. The same typed subject and
result carriers deliver scalar, vector and keyed results.

The authored provider compiles each pattern on first use and retains its
PCRE2 handles across rows. Every row receives the full limit for every rule.
A later invalid pattern or match error preserves the count through the
failed rule and drops the staged result. Filter retains an entry when any
replacement occurred, including when a later rule restores its original text.
An empty subject collection still validates the patterns.

The installed single-pattern callback rows borrow an exact owned
`function<string(vector<string>)>` through the selected collections
generation. They use the existing synchronous callable entry and tagged call
result. General `regex_replace_callback` has the scalar text profile. PHP
`preg_replace_callback` also accepts typed vectors and integer- or
string-keyed hashes of subjects, with plain numbered rows and zero flags.
PHP also accepts the exact `function<string(hash<string,string>)>` signature
when the named callback package is selected. It uses the same callable
layout and tagged delivery. Its string-keyed row inserts group zero, then
each name before its decimal group key. A repeated name keeps its insertion
position and receives the last participating value. A fresh owned row
contains the full match and groups through the last participating capture.
Callback text is inserted literally.

The callback package also admits the exact `vector<?string>` and
`hash<?string,string>` input signatures. They require
`PREG_UNMATCHED_AS_NULL`, include every declared group, and preserve the
difference between an unmatched group and a participating empty capture.
The ordinary archive signature uses the existing nullable text Element and
the same synchronous callable layout. The selected package supplies that
permission and flag constant.

PHP also admits exact `function<string(vector<regex_offset_capture>)>` and
`function<string(hash<regex_offset_capture,string>)>` signatures with
`PREG_OFFSET_CAPTURE`. Both reuse the split row's validated
readonly Element and selected collections generation. Offsets are absolute
bytes in the subject, including UTF input and zero-length matches. An
unmatched interior capture contains empty text and offset −1. A participating
empty capture contains its byte position, and trailing unmatched groups are
omitted. Named rows keep each alias before its first decimal group key, and
a repeated alias keeps the last participating capture and its byte offset.
Both rows apply to scalar, vector and keyed subject types.

The ordered pattern profile selects the same eight typed PHP callback rows.
A vector travels through the ordinary archive directly. The selected
standard hash readers preserve integer- and string-keyed pattern value order.
Each subject runs all patterns before the next subject, with its own limit
for every pattern. One retained preparation per pattern position supplies
the current capture names and widths. The provider publishes the total
through a later regex failure or throwing callback and drops staged output.

PHP `preg_replace_callback_array` admits a standard string-keyed hash of
one exact typed capture callback. The selected collection generation owns
the hash and the callback's capture row. Each table element uses the existing
retained callable slot and synchronous entry. The provider snapshots the
pattern and callable pairs, runs each pattern across every subject before
the next pattern, and applies the full limit independently to each pair.
Success publishes the aggregate invocation count. Failure preserves the
prior destination and leaves the caller's count slot as the last callback
left it.

Inline typed PHP callbacks also admit by-value snapshots of canonical
integer, Boolean and text values when preparation selects a synchronous
regex archive entry. The same proof applies to inline typed table entries.
The source unit owns the environment and its tagged entry, and the archive
borrows the existing callable handle. Text captures retain their value at
the callback argument's written position.

Explicit typed locals can initialize and replace the same qualified owners.
A source free function can return either a concrete closure with that
signature or an existing owner. The owner preserves its immutable capture
values across copies, rebinding, and return into another source unit.
A throwing `finally` retires the staged callable result and leaves an
existing assignment destination available. Ordinary foreign archives continue to use their existing parameter and
result admission rules.

The provider visits subjects in encounter order and snapshots the input
collection before invoking user code. The running invocation count stays
private until return or a throwing callback. False returns and throwing
invocations publish the preview count, and a failed call retires staged
output and PCRE2 handles. The focused archive profile admits named function
references and capture-free typed callable values through the existing
synchronous capability.

The publisher checks the target C headers, modifier values, linked engine
version and match-pair behavior. The C probe runs only at installation time.
Ordinary module publication seals the authored and PCRE2-8 archives,
canonical value ABI and typed exports separately. The application links
the two archives without re-reading provider sources. The focused launcher
check verifies hit, miss, zero-length match, binary pattern and subject,
UTF failure, aliased offset and end, and recovery after an engine archive is
damaged. The same operations were checked independently against the existing
preview scalar implementation and managed types. The numbered fixture
agrees with the independent native preview `match_row` implementation on
these capture cases and byte offsets. An independent native preview witness
also agrees on named keys, their order, and all values in the named cases.
Installed controls reject incompatible name-table metadata, a private bridge
call from the application and a mismatched collections generation. The loader
still accepts the earlier scalar, numbered and named single-match, both
row-oriented repeated packages, pattern-order packages and the single-match
and numbered match-all PHP packages, plus the named single-match package, at their original pins. The repeated fixtures
agree with the matching native preview operations, including an engine error
after an earlier hit, ordered name aliases, duplicates, and the difference
between a miss and an empty match.

The packed-history SDK publishes PHP single `preg_match` with an exact
writable `mixed` destination across its three-, four-, and five-argument
forms. Its ordinary archive uses the existing boxed reference and
falseable integer result. This profile preserves the preview's unflagged
numbered keys followed by PCRE2 name-table aliases. With capture
modifiers, names precede their decimal group keys and duplicate names
keep their last participating capture. Offsets and absent captures use
packed pairs and null cells according to the flags. The provider stages
the complete box before assignment, clears on a miss or regex error,
and preserves the prior box on flag validation failure. The publisher
selects this profile only for the packed-history SDK.

The next packed-history generation also publishes all four PHP
`preg_match_all` arities, including the two-argument status-only
form. Plain pattern-order columns follow the preview's first-seen
numeric and alias order, including multiple cells per hit for duplicate
aliases. Pattern order with capture modifiers includes every declared
group and a duplicate alias selects its rightmost column. Set order
uses the corresponding single-row rules. The boxed result is staged
before assignment and cleared on an engine error. A pattern-order miss
has declared empty columns when capture modifiers are set.

The two-argument status path now also publishes on stock. It counts with
the common repeated matcher and never builds capture rows or resolves group
names. Installed Debug and Release match native for zero hits, empty-match
retry and UTF advancement, embedded NUL, invalid patterns and UTF, and a
late engine failure after a hit. The stock package now selects
`990f31c175ff891a3f85022981b1743b19be68289355952900b742f611fc6d20`.
The earlier stock package still loads at
`65c9b47354272ac92406ab60b049955829fa4855e6dfd543d4dadffe33db29eb`.
The boxed capture replay passed at
`87ba9209b5bab351cf6e761c87bf85d5b8b5218118e17427ff15cf907cad85ab`.

On the packed-history SDK, single-pattern PHP `preg_replace_callback`
also accepts an exact by-value `mixed` capture row for the four supported
text and typed collection subject forms. An unannotated inline callback
selects this row. All four capture modifier settings use names before
their numbered groups and keep the last participating duplicate capture.
The existing synchronous callable header passes the canonical box as
a caller-owned snapshot. Regex failure discards staged output and
publishes the invocation total. A throwing callback contributes to the
total and its exception propagates with the prior destination intact.

The packed-history ordered-pattern and callback-table profiles use this
same boxed callable snapshot. Ordered vector and keyed patterns visit
all rules for each subject row and publish the invocation total through
regex failure or exception. A callback table applies each pattern over
the whole current subject before moving to the next pattern. It delivers
the total only after the last pass succeeds. Both profiles validate limits
and flags before invoking callbacks and stage output through the final
pattern. A boxed table uses string pattern keys and a bare empty table
or an unannotated first inline callback selects the boxed row.

The packed-history SDK supplies `result_or_false<mixed>` for checked
boxed PHP grep and filter, including ordered filter rules.

General `regex_replace_callback_array` uses the existing checked
scalar table archive entry. The source route accepts a string-keyed
`function<string(vector<string>)>` table, a string subject and an
optional per-rule limit. The provider keeps the PHP count slot private
and uses plain numbered captures. This route also works with earlier
verified regex table archives. Contextual and declared PHP callback
table literals reuse the existing owned by-value capture preparation.

General `regex_replace_callback` accepts an inferred lexical renderer
when its prepared signature and by-value captures match the installed
owned callback. It copies the lexical snapshots into the same owned
header at the argument's evaluated position. Direct calls still use
the lexical binding. Rebinding the original variables does not change
captured strings, integers or booleans. A throwing renderer leaves the
caller's previous destination intact. Borrowed environments remain
outside the owned argument contract.

The focused `runtime_2/qualification/regex/lexical_callback/check.py`
uses ordinary installed Debug and Release clients. It matches the preview
C++ and LLVM traces, including embedded NULs, on the packed regex pin
`f563e932a0da25817c12352bcad97671a5ca6a4becbf559f38f3a370814bb1d4`
and the stock regex pin
`1ad10198d43408a67e368e88b9d46b658022f9bae4989e285a42f875a93ab7f1`.
A direct mixed-row closure can borrow one writable integer local using
the existing lexical address argument. The callee writes the original
slot, including writes that precede an exception. Boxed row mutations
remain private, and a thrown result preserves the caller's previous
string. The same borrowed closure is still denied at an owned callable
boundary.

The focused `runtime_2/qualification/regex/lexical_callback/check_direct.py`
compares the unchanged regex module's four modes in installed Debug and
Release. The empty callable invocation prints `empty_owner` in Runtime 2
and `std::exception` in the preview. The direct borrow witness also
checks normal and exceptional outcomes and counts allocation cleanup.

A PHP method can return a qualified regex callable whose environment
captures a shared class or interface handle by value. Capturing a
nullable handle preserves its state, and a captured polymorphic view
preserves virtual dispatch to the retained receiver.
To capture its current instance, the method first obtains an owning
local with `$receiver Receiver = $this` and captures that local. The
existing callable environment retains the shared control until the
last callable copy retires. Direct `$this` use in an arrow and
explicit `use (&$local)` captures produce borrowed environments.
The native and installed preg argument gates reject both borrowed
forms, and the owned return gate rejects a borrowed receiver.

An ordinary source library can construct and invoke that callable
privately while publishing a checked string result and a writable
integer count. The detached archive keeps the selected regex
generation and owns its callback environment through failure or
success. The native and Runtime 2 ordinary publishers both reject
exporting the callable itself as a result.

## Remaining preview rows

| Area | Remaining work |
| --- | --- |
| Replacement | Direct invocation of a mixed-row lexical closure holding an integer reference capture. Installed `regex_replace_callback` already accepts a qualified by-value lexical renderer through its owned archive binding. |

On `0e3f38f0e`, installed synchronous regex callbacks gained weak class and
interface captures, including live, expired and throwing observations. On
`afd871cde`, direct calls of inferred packed mixed lambdas stage a by-value
box. The verified mixed callback signature can also own local mixed slots,
including inside a returned callable. Installed Debug and Release pass the
focused mutation, ownership and prior-destination cases.
[Boxed callback locals qualifier](../../runtime_2/qualification/regex/boxed_callback/locals_check.py)

On `67c6ee150`, the regex publisher uses the existing checked-in Unicode
14.0.0 pattern and license. The authored scan handles CRLF and pictographic
continuations and switches the entire input to byte units for malformed
UTF-8. ASCII without CRLF uses the same byte path. After UTF-8 validation,
the selected PCRE2 boundary reads one checked match offset without an
allocated offset snapshot. The installed stock and packed SDKs pass 28
focused inputs and the long pictographic join in both build modes. The
Unicode conformance corpus and performance measurements remain release
qualification work. The current provider compiles the pattern once per
scanned input that needs it.
[Grapheme qualifier](../../runtime_2/qualification/regex/graphemes/check.py)

The source-flavor matrix and the composed Wide replay are separate gates.
See the [preview contract](../regex_module.md) for all return forms.
