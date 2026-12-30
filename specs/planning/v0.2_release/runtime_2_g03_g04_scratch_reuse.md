# Focused G03/G04 receiver and destination freeze checks

Doc Status: planning

At joined `b79e7a0e010f1cc825e0d259ea79e4e7dcb3edf6` the installed
Wide replay matched nine original G03 cases and one complete grouped
program in both Debug and Release. The cases include forwarded string
and coincident hash receivers, member snapshot and weak swap,
int8 checked destination, paired enum and byte destinations,
missing-key delivery, two-field layout, and nested hash iteration.
It reported 12 shared definitions and no concrete plans per build.
Two original G04 denials and their positive neighbors also matched.

A second bounded selection covered composed receiver, nullable owner,
JSON document, inline value, paired text, hash iteration, and reordered
collection cases. Six passed per build. The emitted application rejected
`combined/readCompare/string,string,uint32` in both builds with
`runtime_2 shared scratch exceeds frame budget: Duo::probe`. Both frozen
Preview backends executed the original generated source successfully.
Their local SDK catalogs lack JSON. The native comparator kept the
original source bytes and removed only the unused JSON module from
its disposable manifest. The same manifest reduction was used for
the six verified controls from the first set. The installed runner
used all original manifests.

The reduced shared method still fails on the original compiler with
just an ordinary checked vector read, checked hash read using a receiver
field, and the original shape of its short-circuit comparison. The
integer method binder is unnecessary to reproduce the reservation
problem. Common cleanup shows two longer lived result owners. The
lookup-key snapshot lives through the checked hash call and retires
on both its return edges. The comparison-field snapshot is acquired
only after successful lookup and key retirement. Its cleanup runs
before the short-circuit branch. The emitter previously reserved four
entry slots at 672 bytes each, totaling 2,688. The simultaneous
reservation requires three slots. The concrete call supplies verified
24-byte, 8-aligned string descriptors for both binders. The prepared
upper bound after reuse is `672 + 672 + max(672, 672) = 2,016`
under the existing 2,048-byte shared scratch limit.

Compiler commit `e7e7f3b1d` preserves both checked copies and cleanup
actions. Common lowering marks only the single, guarded receiver-field
copy used within a synchronous forwarded operand or comparison region.
The cleanup planner assigns reusable backing only when none of its
previous members is live. LLVM reserves the maximum of the qualified
descriptor widths. Independent, staged or unqualified slots keep
their existing storage. The overlap control passes two eligible field
snapshots into the same forwarded call and emits separate allocas.

The [focused scratch replay](../../../runtime_2/qualification/shared_scratch_reuse/check.py)
runs the unchanged G03 witness with its original manifest and checks
the actual shared-body layout, prepared descriptor bounds, retirement
before reuse and the short-circuit branch. A separate caller checks
the true and false outcomes and retains its prior result on failure.
Both modes passed 25 and 26 counted denials for those branches, six
after the guarded caller entered on each branch. Every denial released
all allocations observed by the instrumentation. ASan and UBSan
were enabled. LeakSanitizer was disabled for the WSL sandbox, where
its process inspection is unavailable. The allocation observer
independently checked that no live allocations remained.

```sh
python3 -B runtime_2/qualification/shared_scratch_reuse/check.py "$WIDE" "$WORK/scratch"
python3 -B runtime_2/qualification/support_replay.py "$WORK/composition" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row G03 --row G04 \
  --composition-case '^combined/readCompare/(string,string,uint32|int,string,uint32)$' \
  --composition-case '^receivers/coincident/hash<string,int>$' \
  --composition-case '^destinations/rejectDestination/owner$'
```

These focused cases do not qualify the full 4,486 positive and 32
diagnostic cases or the complete old projection fingerprint. The
provider, descriptor format and Element admission contract are unchanged.

## Composed Alpha replay

At `6c355e8ef7b8add7ae369ace101546bdffba2353`, three original G03
cases and one original G04 denial with its positive neighbor matched
on installed Wide Debug and Release. The original `Duo::probe`
and retained-overlap control passed with the expected LLVM backing.
The composed sweep passed 102 allocation denials with zero observed
live allocations. ASan and UBSan remained enabled with LeakSanitizer
disabled for the counted probe.

Core passed the full unchanged record application, including
`composed.inc`, from source and detached archives in both modes. Both
SDKs retained their catalogs and all 342 compiler inputs. The full
G03 and G04 inventories remain a frozen candidate gate.
[Composed selection](/tmp/scpp-r2-labels-scratch-composed.diqjmuZe/composition/report.json)
· [Scratch allocation and overlap evidence](/tmp/scpp-r2-labels-scratch-composed.diqjmuZe/scratch)

## Nullable owner receiver and guarded record result

On `0de41e4d1162db2248e1e8b5f6e975d86b0ae034`, the unchanged G03
`presence/presence_mixedUse/empty,?Box` rejects in installed Debug and
Release with `runtime_2 shared scratch exceeds frame budget: Duo::probe`.
The reduced [receiver fixture](../../../runtime_2/qualification/shared_scratch_reuse/receiver.phs)
has the same denial, and enters the replacement branch on success.
Frozen Preview C++ and LLVM both accept the original empty and live
nullable witnesses and match the reduced fixture's output. The native
comparison kept original source bytes and removed only the unused JSON
dependency from the disposable manifests because the frozen SDKs lack it.
The other seven selected positive cases also pass on both native backends.

`cc0be9e85f4c909770bc586f477674a33d3645e4` retains the local
owner through the equality, conditional replacement and result delivery.
The two equality copies stay distinct while the comparator uses them and
retire right then left before the branch. The replacement's checked
copy transfers into the local on commit and disarms its guard. The two
receiver snapshots for the return then occupy distinct backing,
and both stay live during the checked delivery into the caller's
inactive output fields. The three backing limits are 1,000 for the
local, 1,000 for the largest reusable copy, and 24 for the other
equality and return snapshot. The 2,024-byte element reservation fits
the existing 2,048-byte limit. The earlier overlap control still emits
separate backing for two simultaneous forwarded operands.

The [receiver result qualifier](../../../runtime_2/qualification/shared_scratch_reuse/receiver_result.py)
builds the original empty and live sources with their original installed
manifests, inspects the actual shared body and runs a separate live
caller with an engaged prior destination. It forces the selected
checked callback to fail before the second receiver snapshot or
second output field writes, since the scalar copy normally cannot
fail from allocation. The latter edge retires the first output,
then both input snapshots in reverse order, then the local.
The caller's finally still sees its prior owner and scalar value,
and both source owners retire once. ASan and UBSan remained enabled
with LeakSanitizer disabled in the sandbox. The allocation observer
reported zero outstanding allocations.

The exact candidate replay attested 342 staged compiler inputs per
profile at `aad61f241b869723cb91c145f4dd89b77a24cc267ccdb44b8600fc2f3193dcbc`.
On Wide each mode matched nine G03 originals with twelve shared
definitions and zero concrete plans. Three G04 original denials
and their three positive neighbors matched in each mode. The denied
cases use writable forwarding through a readonly reference, a named
call that lacks named routing, and an incompatible reference storage type.

```sh
python3 -B runtime_2/qualification/shared_scratch_reuse/receiver_result.py "$WIDE" "$WORK/receiver"
python3 -B runtime_2/qualification/shared_scratch_reuse/check.py "$WIDE" "$WORK/previous"
python3 -B runtime_2/qualification/support_replay.py "$WORK/selected" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row G03 --row G04 \
  --composition-case '^combined/(readBranch|keyAndWidth|compareTransfer)/string,string,uint32$' \
  --composition-case '^mixed_delivery/(project_pass/string,string|project_write/string,int)$' \
  --composition-case '^member_destinations/(member_liveAlias/hash<string,int>|member_liveSwap/vector<vector<int>>)$' \
  --composition-case '^presence/presence_mixedUse/(empty|live),\?Box$' \
  --composition-case '^destinations/rejectDestination/(const|named)$' \
  --composition-case '^predicates/compareForward/Box,int16,string$'
```

[Exact selected replay](/tmp/scpp-r2-g03-managed-receiver.tMLmbcnx/final/replay/report.json)
· [Frozen native logs](/tmp/scpp-r2-g03-managed-receiver.tMLmbcnx)
· [Guarded failure artifacts](/tmp/scpp-r2-g03-managed-receiver.tMLmbcnx/final/receiver)

## Composed guarded-result replay

Installed Wide at `44ac18b017306f5aaeda9f998bc60d79332bc620`
passed the original empty and live nullable-owner receivers in
Debug and Release. The verified 2,024-byte reservation leaves the
overlapping equality operands and overlapping result snapshots
separate. Both injected second-copy failures preserved the caller's
engaged result and released each owner once. The existing allocation
and overlap qualifier also passed on the preceding `a14886d1b`
freshly installed Wide compiler.
[Composed guarded-result evidence](/tmp/scpp-r2-h01-packed-overlay.l1pJqpPJ/guarded-receiver)
