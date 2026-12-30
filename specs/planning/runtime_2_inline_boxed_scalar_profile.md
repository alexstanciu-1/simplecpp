# Runtime 2 inline boxed scalar profile

Doc Status: planning

`inline-boxed-scalars-v1` is an explicitly selected Linux x86-64 catalog
profile for [mixed and dynamic](../dynamic_types.md). The full
[boxed publication contract](../boxed_slice.md) governs integrations that
also publish owned tags and collection operations.

## Profile contract

| Surface | Qualification |
| --- | --- |
| Family identity | Canonical `mixed` and `dynamic` remain distinct. A same-family copy preserves the tag and payload. Implicit family crossing rejects. |
| Ingress | Inline null, bool, int64 and binary64. Ordinary integer inputs that fit losslessly in int64 use the common widening rule. |
| Storage | Each family has 24 bytes and 8-byte alignment. The private layout holds a tag, a payload word and a zero reserved word. Qualification covers synchronous local bindings, direct value snapshots, writable borrows and by-value returns. |
| Extraction | Explicit casts to int64 and string. Generated actions come from the validated ordinary conversion plan. A float-to-int conversion checks range and truncates toward zero. |
| Output | PHP echo for both families and PHP interpolation for mixed. Dynamic interpolation keeps its existing preparation diagnostic. Formatting uses the canonical Runtime 2 text provider. |
| Failure | Invalid int64 extraction propagates through the tagged failure path and runs finally. A root Exception catch does not match the boxed-kind status. |

The target catalog supplies the geometry, tag domain, extraction contexts
and per-family output policy. The compiler generator validates these facts
against the ordinary type and conversion plans. It registers the families
and exposes their physical services only in the selected staged catalog.
The catalog stamp covers the generated types and registry. LLVM consumes
common lowered instructions, and returned boxes publish through the ordinary
indirect result slot after the callee selects a successful return.

Preparation grants local copying independently of generic and managed
Element lifetime. Element, HashKey and generic binding checks reject
unsupported applications before instantiation, including generic calls whose
only requested capability is Copyable. Field and global declarations,
nullable and result carriers, and callbacks and yield transports lack a
published box transport. Container construction and indexing use the
existing collection preparation paths and diagnose the missing capability.
This profile also leaves kind predicates, numeric and equality operators,
reset and explicit family crossing unavailable.

## WSL evidence

- The owner witnesses for both families print `3`. Both retain exact int64
  endpoints. The checked null extraction fixture prints `1|77`, reports
  `boxed_scalar_kind` and exits with status 1. This records one producer
  evaluation and the old destination value after failure. The binary64
  range witness reports `integer_cast_out_of_range`.
- A PHP consumer imported provider units written in each of the four Simple
  C++ syntax flavors. Each provider was edited, given an invalid initializer
  and repaired. Every recovered result matched a fresh compilation. The
  emitted slots use 8-byte aligned three-word aggregates. The pure copy
  return provider IR contains no calls.
- The unchanged `boxed_elements.phs` stops at its first Copyable generic
  call. `boxed_policies.phs` stops at its first keyed probe. The unmodified
  `boxed_elements_buffer.phs` and `boxed_elements_collections.phs` stop at
  their first table literal. `boxed_elements_records.phs` reports both
  unsupported box fields. These results come from `scpp check`, before
  LLVM emission. Independent probes reach the Element checks for vector,
  hash and buffer.
- The unchanged scalar-text function and its null helper from the frozen
  owned-strings fixture match the reference output byte for byte. The full
  project reaches the separate owned-text global startup limitation for
  `g_owned_banner`. The unselected catalog diagnoses `mixed` as an
  unknown type.

## Concrete mixed move candidate

The `cbba4ed10` experiment layers this opt-in profile on the current
coordinator. A prepared move from an inline `mixed` binding copies the
three-word value into a private destination and clears the source to the
canonical null slot. The existing boxed return path publishes the value
through caller-owned storage. The existing source flow check diagnoses
a read of the moved binding.

A source-defined, synchronous free function with a single `Movable` binder
can use the concrete `mixed` specialization when its first by-value
parameter and result both name that binder. The candidate uses the
existing concrete specialization route. Element, generic record and
imported generic transport still need their own publication.

The symbolic descriptor path has acquire, retire and replacement
operations. Retirement does not supply an initialized default slot. The
ordinary shared-body analyzer also leaves explicit moves and finally
outside its scope. The concrete boxed specialization uses existing
`box_copy` and `box_null` operations and the existing saved-result slot
across finally. It requires no descriptor shape or boxed representation
change.

The extracted frozen scalar reducer produces `3`. A private caller of the
compiler-emitted specialization observes a zeroed source slot and the
exact integer payload in the result. The cross-unit generic finally probe
matches native preview. It emits `F7|9` on success and `Fcancel:11|9` when
the finalizer throws, preserving the previous caller destination. The
unchanged frozen `release.value_move` then stops at the independent table
literal on line 140.

## Later qualification

| Work | Requirements |
| --- | --- |
| Additional inline extraction and operators | Project the existing checked actions for bool, binary64 and narrow integer targets, typed destinations and argument delivery. Explicit scalar family crossing, kind tests, reset and operator dispatch can be specified against the four inline kinds. |
| Boxed strings | Define the immutable byte owner, exact binary length, acquisition rollback, independent string extraction and allocation-free box copies. The full ordinary inline string representation already consumes the slot extent. |
| Tables and tuples | Define owner and tag transport, retain and finalization, mixed detachment and transactional rooted write-back, dynamic identity and live child aliases, and immutable tuple composition. Preserve the existing key normalization, insertion order, present-null and failure rules. |
| Element, fields, carriers and generic transport | Publish whole-box copy, move-to-null, reset and drop evidence before granting descriptors, nested composition or cross-unit generic transport. Heap-tag retention changes the lifecycle needed by these users. |
| Boxed module bindings | Qualify JSON, form/query, regex and other consumers against the owned tags, prepared provider roles and rollback rules they use. |

## Reproduce

From the checkout, choose a fresh staging directory outside the repository.

```sh
stage=$(mktemp -d)/stage
bash runtime_2/stage.sh "$stage"
(
  cd "$stage"
  XDEBUG_MODE=off php compiler/metadata/publish.php "$PWD/compiler/generated" --profile=inline-boxed-scalars-v1
  XDEBUG_MODE=off php publish_text.php
)
python3 -B runtime_2/qualification/boxed_scalar_profile.py "$stage"
```

All observations ran locally on WSL with PHP 8.5.7 and Clang 18.1.3.
