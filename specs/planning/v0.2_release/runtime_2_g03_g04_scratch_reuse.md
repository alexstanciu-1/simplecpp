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
