# Shared scratch storage and cleanup intervals

Doc Status: planning

Baseline d56e1bcff, v0.2 PHS, Runtime 2 and LLVM 2. Keep the 2,048-byte
shared scratch budget. This is a bound on shared element backing, not the
native stack, recursion, other locals or allocations owned by a collection.

* SG75–76 freeze the eight named and inline variants and trace prepared
  reservations, physical descriptors, guards and emitted backing.
* SG77–78 compare sequential, nested, retained, mutually exclusive and
  exceptional paths. A last read cannot retire a source owner.
* SG79–80 plan capacity by simultaneous private copies, using existing
  guarded acquisition and cleanup regions. Bound known layouts independently
  of binder substitution and keep concrete descriptor qualification.
* SG81–82 retain near-limit controls and distinguish capacity failures from
  internal accounting disagreements. No budget increase or new spill policy.
* SG83 compare modes, LLVM, lifetime traces and retained edits. Run focused
  local checks and reserve full and on-demand qualification for dev002.
### SG76 baseline measurements

A private Runtime 2 SDK traced preparation reservations, lowering allocation sites and LLVM 2 charges for the eight SG75 shared probes. The guard was bypassed **only in a diagnostic copy** to inspect the two otherwise unavailable bodies. All eight diagnostic bodies passed LLVM verification and produced the expected observations. The baseline outcomes below retain the original guard.

| Variant | Prepared places | Lowered element places in allocation order | Charged bytes | Element alloca bytes for int | Baseline |
|---|---:|---|---:|---:|---|
| inferred | 4 | s0 R, s1 R, s3 F, s4 V, s6 I | 2072 | 152 | frame rejection |
| typed | 4 | s0 R, s1 R, s3 F, s4 V, s6 I | 2072 | 152 | frame rejection |
| inline | 3 | s1 R, s2 R, s4 I | 2040 | 104 | pass |
| double_inline | 4 | s1 R, s2 R, s3 R, s5 I | 2040 | 144 | pass |
| direct_copy | 4 | s0 F, s1 V, s3 F, s4 V, s6 I | 120 | 120 | pass |
| no_echo | 4 | s0 R, s1 R, s3 F, s4 V | 2048 | 128 | pass |
| filename | 4 | s0 R, s1 R, s3 F, s4 V | 2048 | 128 | pass |
| direct_return | 4 | s0 R, s1 R, s3 F, s4 V | 2048 | 128 | pass |

R is a whole row supplied by `drow_0`. The LLVM physical descriptor for `Unit<int>` says 40 bytes at alignment 8. F is the 24-byte filename (`dtext`), V the 16-byte vector owner (`dfield_0_1`), and I the 8-byte integer read through `d0`. Each F, V or I occupies a fixed 24-byte alloca. Row allocas use the actual descriptor width. The charge per R is the prepared upper bound of 1000 bytes for named results, 1008 for inline and 672 for double inline. No scratch backing was reused. The table excludes ordinary scalar allocas and separate callee frames.

* In inferred and typed, preparation reserves one whole local via `acquire_row`, one whole argument via `projected_call` and two fields via `reserve_fields`. The remaining 2000 bytes of the 2048-byte budget are divided equally between the two whole rows. No fifth reservation covers the indexed word. Direct copy also misses that word, but only incurs fixed charges.
* Lowering creates s0 in `element_acquire` for the result of `id`. Its input s1 comes from `row_argument`, with individual field cleanup until the whole row is initialized. The call retires s1 on both exits. Only success activates s0, which stays live through the later echo and retires on normal and exceptional exits. Inline forms instead project the outer identity result directly for `change`. Direct copy initializes two independently guarded fields for the local.
* For the saved local, `acquire_fields` uses `copy_leaf` to acquire s3 then s4 from s0. Only s4 is passed to `change`. Failed acquisition drops only completed values. After the call both edges retire s4 then s3 before subsequent output. The scalar call destination s2 and saved word s5 each hold i64.
* The echo of `(int)$a->nodes[0]` reaches `output_word → element_word → element_acquire → place('element')` (baseline `elements.php` lines 725 and 494). The Integer early return leaves s6 without a forwarded storage entry. `RuntimeVector.at` receives index zero in s7, the original vector at p1 and inactive destination s6. Failure unwinds s0 without reading s6. Success widens s6 according to the width and signedness in d0 into s8. There is no owned cleanup for s6. The separate count call writes s9. The i64 places s7–s9 and the earlier scalar places are outside the element budget.

### SG77–80 decisions and measurements

The first failure was the final LLVM allocation check on s6. Two decisions
contributed. Preparation divided the remaining frame equally even for a
row with provable geometry. Widening a computed Integer also needed an
unreserved element place. The vector header is independent of X, so
Physical_Storage can already describe this row. record_projection caps
each such reservation at its aligned layout width. Concrete binding
still checks the stride and alignment, including downstream limits.
Unresolved layouts retain descriptor bounds. Preparation and lowering
now use the same word_address decision for widening.

| Shared probe | Prepared places after | Charged and allocated bytes after | Output |
|---|---:|---:|---|
| inferred, typed | 5 | 152 | A21\|32\|A21 |
| inline | 4 | 104 | A21\|32\|A21 |
| double inline | 5 | 144 | A21\|32\|A21 |
| direct copy | 5 | 120 | A21\|32\|A21 |
| no echo, direct return | 4 | 128 | 32\|A21 |
| filename | 4 | 128 | A\|32\|A21 |

The named case needs disjoint storage for the argument and result of
identity (80 bytes), then for the saved result and both call fields
(88 bytes), then for the saved result and the word read (64 bytes).
These overlap counts use the normalized 24-byte slots. The 88-byte
maximum is below the 152-byte static allocation. Reusing the inactive
result during construction would break rollback. No transfer based on
last read is assumed. The inline forms retain two or three distinct
40-byte construction destinations. Direct copy holds two pairs of
24-byte fields simultaneously. None of the eight needs a larger budget.

For split copies of named rows, shared_scratch charges the high-water
count per canonical layout. The existing sequence traversal records
lexical scope and statement marks. A direct word or void call releases
its temporary demand after all arguments. Named locals retain their
charge through the block. Each new high-water entry still requests
field providers and independent snapshots. Lowering registers copy_leaf
with the existing guard planner. It only accepts a descriptor copy with
an adjacent cleanup guard and no staging. A backing is busy for every
live guard through the call, exception edges and scope exit. LLVM
allocates the widest member of each group once, before the loop body.
There is no new traversal, early destructor, heap path or specialization.

| Observation | Before | After |
|---|---|---|
| Two small calls | 48 bytes | 24 bytes |
| Two calls with string and vector | 96 bytes | 48 bytes |
| 48 calls with string and vector | preparation rejected | 48 bytes |
| Sequential, branch, scoped locals or finally with buffer of 128 | provider rejected | 1,032 bytes |
| Two live buffers of 120 | 1,936 bytes | 1,936 bytes, independent values |
| Two live buffers of 128 | provider rejected | provider rejected |
| Two calls using one saved identity result and two reads | renderer rejected | 176 bytes |

The selected, match, short-circuit and loop cases each use one 1,032-byte
backing. The lazy tests observe the calls actually taken. Match uses the
supported predicate form with a literal true subject. Three successive
nested, scoped identity and scoped direct-copy operations each preserved
A21|32|A21. A single shared probe applied to int and uint16 printed
A21|32|A21|B21|32|B21. The latter requires the numeric module.

### SG81–82 limits and diagnostic ownership

Two inline int64 buffers of capacity 127 use exactly 2,048 bytes. At
128 they require 2,064. The typed snapshot diagnostic cites the binding,
declaration, concrete stride, allowed per-copy bytes and total budget.
The retained-local test also has two scalar call reservations, so its
per-copy bound is 1,000 bytes. The fixed-slot control holds 42 rows
successfully and rejects 43 with 86 slots requiring at least 2,064
bytes. Non-capacity provider failures retain their semantic reason.
The renderer checks the complete backing total once and reports a
planning disagreement as an internal error.

The planner conservatively keeps distinct layouts and partially built
whole results separate. It does not color arbitrary CFG intervals or
redistribute all unused descriptor capacity. Repeated distinct whole
results and unguarded scalar materializations can still accumulate.
The 4,120-byte RuntimeHash provider is separate debt. There is no
change to recursion cost policy or the existing staged storage rules.

### Compiler excerpts

The physical width is bounded at publication.

```php
foreach ($dynamic as $slot => $_) $this->limits[$slot] = min($limit, $this->widths[$slot] ?? $limit);
```

The cleanup planner checks the acquisition before accepting the slot.

```php
$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $to);
++$this->next_guard;
$this->function->allow_scratch_reuse($to);
```

### SG83 qualification

Nine retained edits including failure and repair matched fresh builds
with nine distinct verified LLVM units. Of 60 serialized convention
controls, 58 are byte-identical. Only the propagated per-copy limit
changed for more_forward (2,048 to 2,024) and more_mixed_call (2,024
to 2,000). Both widen a computed Integer result. Each accounts for one
additional 24-byte place. Parameter mappings and ABI are unchanged.

Valgrind passed inferred, same_twice, throw_retry, retained, scale,
throw, ternary, match and short_circuit. The two strict scans each
checked 467 units with zero errors or migration sites. Style passed
on 724 PHP files. Inventories cover 241 static decisions, 174 route
reasons, 1,702 live and 375 retired sites. Local frontend samples
measured 1.046 ms both times, with process peaks of 21,048,544 and
21,064,592 bytes. These samples exclude native compilation.

On dev002 the Clang default preset published the Runtime 2 SDK with
PHP 8.5 and host flag override. The supported SDK default set passed
144/144 in 15.21 seconds at 24 jobs. The three new defaults took
1.15–2.25 seconds. Shared and storage on-demand suites passed 49/49
in 170.98 seconds at 24 jobs, including the SG59–74 ownership and
near-limit controls. Three initial policy failures used unfinished
inventories. All 15 supplemental checks passed after reconciliation.
The changed compiler, fixtures, policies and inventories matched the
remote checkout by checksum. Retired backend suites were excluded.

All 15 slower defaults passed in isolation. Seven pre-existing policy
and projection suites still exceeded three seconds. No tests moved.
Five dev002 preparation medians ranged from 0.614 to 0.649 ms, with a
21,343,704-byte process peak.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and policies | 177 | 13 | 10 |
| Tests and CMake | 391 | 5 | 0 |
| Planning and inventories | 206 | 476 | 0 |
