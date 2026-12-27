# Concrete typed hashes

Doc Status: normative

[Generic collection requirements](metaprogramming_contract.md#generic-collections) govern symbolic formation and substitution. Concrete publication remains separate.

Scope: bounded v0.2 native runtime/API generation. Compiler type resolution is now
connected through [published hash identities](../compiler/docs/hash_types.md); source
[empty construction and keyed operations](../compiler/docs/hash_operations.md) are supported; native traversal uses the [common protocol](collection_traversal.md); the [compiler foreach slice](../compiler/docs/foreach.md) consumes it.

## Owners and publication

`runtime/metadata/runtime.json` owns the optional hash binding/policy record.
`tools/api_generator/php/families.php` prepares concrete requested identities and methods;
`tools/api_generator/php/render_modules.php` emits declarations and wiring from that plan.
`tools/api_generator/templates/collections/hash.concrete.json` selects the concrete
storage recipe. Its key/value providers implement the common `ConcreteType` interface.
`runtime/src/hash/hash_storage.hpp` owns the associative table for published hashes,
application hashes and keyed mixed/dynamic arrays. A private entry descriptor
supplies alignment, copy, destruction, hashing and one typed range relocation
per growth. The generated key policy selects hashing and equality. Each entry
stores its value inline. `concrete_index.hpp` implements the common bucket
index, and `concrete_index_impl.hpp` supplies native key hashing functions.

A publication requests `hashes: {specializations: [{value: "int64", key: "string"}]}`.
The metadata provider owns the header; an optional legacy header must agree with it. The name is `hash_VALUE_KEY`, matching source
`hash<V,K>`. The default publication includes the four int64/string combinations,
uint8 values with int64 keys, and bool and uint16 values with string keys.
String-keyed hashes of int64, string, bool and uint16 also publish nullable
whole-hash storage. An absent hash, a present empty hash and a populated hash
are distinct states. Assigning a hash to the carrier preserves a snapshot.
The regex-enabled profile additionally requests vector_string values with
string keys for named capture columns.

A string-keyed hash of required application class owners also has optional
storage, for example `?hash<Declaration,string>`. A present empty hash differs
from absence. Copying a populated hash into the optional snapshots its entries
and retains the same objects even after source entries are replaced.

Publication requires int64 counts, bool_t, the requested key/value types and an
existing nullable specialization for each value type. No hidden dependency or
alternate lookup carrier is synthesized. String keys use complete bytes including
embedded NUL. Numeric strings remain strings; no normalization/coercion is performed.
Hashing borrows key bytes rather than creating temporary strings. Public headers
remain template-free. Generated src/hash.cpp is linked alongside src/runtime.cpp;
private implementation templates never enter the public include closure.

## MySQLi statement cache

With the mysqli module selected, `hash<mysqli_stmt,string>` stores owning statement values under string keys. Inserting a handle and reading an entry both retain the same prepared statement. Removing or replacing an entry releases that entry’s ownership. A previously retrieved handle remains usable after removal while its statement and connection stay open. This specialization uses checked indexing and key presence. It has no nullable `find` result.

## API and states

- Default construction is empty and allocation-free.
- size() returns int64; empty()/has(key) return bool_t.
- The PHP indexed coalescing binding selects the concrete recipe’s `coalescing_lookup` method. It returns an owned hit/miss snapshot and probes once, without insertion or default construction of a missing value. PHP uses its null-presence rules on a hit before deciding whether to evaluate the fallback.
- For a hash of shared class owners, `h[key] ?? null` returns an optional shared owner. A hit retains the original object identity. A missing key or a stored empty owner yields an empty result.
- at(const Key&) returns a value copy, throwing std::out_of_range for absence.
- find(const Key&) returns nullable<Value>, empty for absence and an owned copied
  value for presence. Allocation/copy failure still throws; absence itself does not.
- set(Key, Value) inserts/replaces and returns void. remove(const Key&) returns
  bool_t indicating whether removal occurred. clear() releases storage and is noexcept.
- append(Value) exists only for int64 keys and returns the assigned int64 key.
- `reserve(expected_entries)` takes an int64 total live-entry hint. It preserves keys,
  values, deletion holes and traversal order. Smaller hints never shrink. After
  success, inserting up to that total without further removals needs no additional
  table allocation. Key/value construction can still allocate. Negative hints and
  hints above UINT32_MAX/2 throw std::length_error("hash_reserve_size_limit").
- Reads/probes and unsuccessful removal never materialize empty storage.
- Generated code uses `checked_slot(key)` on an lvalue hash to follow an existing
  intermediate key during a [nested write](vector_slice.md#nested-collection-writes).
  It checks for absence with the same error as `at`. The compiler uses the slot
  during the access and saves keys across user code. Source indexed reads return values.
- Native iterators, operator[], implicit conditions, std-container accessors and
  blanket native-argument overloads remain outside the API.

Copies own independent keys/values; copy assignment prepares a replacement first.
Moves transfer storage and leave empty reusable sources; self-copy/self-move preserve
the value. Strings copied out cannot mutate stored values. Materializing a hash adds
one private storage-owner allocation beyond the table's arrays/index allocations.

For inline record values, an occupied-key store assigns into the live entry.
Removing the entry ends its lifetime. A successfully inserted record has its own
authored destruction. Internal snapshots and storage transfers release their
members and resources without invoking authored record destructors. Source values,
including by-value function results used in a store, retain their ordinary cleanup
rules. Failure before publication releases pending resources. Side effects of
evaluating the operands follow the ordinary evaluation rules.

## Append and ordering

Top-level array semantics and runtime/specs/hash_t.md require the next existing
numeric key, not entry count or a historical insertion counter. The reviewed typed
hash donor makes the rule precise: use one greater than the largest live nonnegative
integer key; use zero if none exists. Negative keys do not affect append.

Deleting the largest key can therefore make that key available to the next append.
Deleting a lower key does not fill that hole while a higher key remains. A present
INT64_MAX rejects append with std::overflow_error before changing membership.
Removing it permits append based on the new maximum. clear() restarts at zero.

Replacement retains entry position. Removal preserves other key identities and
positions. Reinserted keys occupy new physical positions at the end. Native traversal visits live physical slots, skipping holes, without promising
stable visitation under mutation. No compaction or traversal subscriptions are added.

## Reuse and failure boundary

Donor: runtime/include/scpp/support/hash_t.hpp at 0c230e0bc. Reuse includes control
bytes/fingerprints, linear probing, deleted buckets, live-slot tracking,
load-based rehash/growth and uint8/uint16/uint32 physical entry indexes. The boxed wrapper supplies its existing key encoding and string pool when it
uses the common table. Typed hash providers retain their own key and equality rules.

Index width depends on physical entries including erased positions: up to 256
positions use uint8, up to 65,536 use uint16, then uint32. Growth/copy capacity and
physical-entry limits reject with std::length_error before integer truncation or
capacity wrap. These guards retain the donor's choices within its representable
storage domain; this is not unlimited-capacity storage.

The common storage engine owns raw, aligned entry storage and a live-byte array. Each live
entry contains its key and value; erased positions contain no constructed objects.
Removal destroys the entry without invoking either type's default constructor. Growth
moves only live entries and preserves holes; copying constructs only live entries.

Allocation and replacement-index construction finish before a new entry is committed.
A replacement index is published only after successful preparation. set/append allocation or argument-copy failure
leaves logical membership, values and order unchanged, though private capacities or
an empty storage owner may remain allocated. Admitted key/value move construction,
move assignment and destruction are statically required to be nonthrowing; copying may
throw. Default construction is not required. Copy failures do not change the original or assignment destination.
No collection-wide transaction copy is performed on each insertion.

## Proof obligations

Prove collision/update/delete behavior, insertion order, empty and moved-from reuse,
append after deletion/negative/high/maximum keys, strict byte keys, no implicit native
adapters, nullable absence/presence, and failure recovery. Exercise both physical
index-width transitions under churn with small live membership. Preserve independent
contract traces and reviewed donor algorithms rather than using new implementation
output as its own expected result. Check generated dependency rejection, deterministic
publication, public include boundaries, Release/UBSan, focused lifetime sanitizers,
standalone export and allocation/lookup/churn costs.

## Runtime 2 ordered source provider

The installed collections source may supply the map methods through ordinary
shared generic records. HashKey carries coherent equality and hashing for
active integer keys and canonical strings. String keys compare the entire
byte sequence including embedded zeroes. Equal keys have equal nonnegative
hashes. The hash algorithm and seed are private. Forward only demanded
operations through generic calls. No native pair registration is required.

The provider owns probing, dense insertion order, capacity policy and index
reconstruction. Only trusted sources may use the existing checked control
operations. Group reads require four initialized 64-bit words. Bits 0–31
mark matching lanes and bits 32–63 empty lanes in address order. First-bit
on zero returns the width and removing the first bit of zero returns zero.
An unsuccessful acquisition leaves no new entry, including when a key has
already been copied. Physical growth may remain. Replacement preserves
position, removal preserves survivor order and reinsertion appends. Clear
releases storage. Apply the ordinary duplicate and missing-key rules.
This qualification covers methods. It does not extend language syntax,
whole-map descriptor or traversal permissions.

### Runtime 2 source operations

For installed ordered maps apply the standard [collection rules](authored_libraries.md#L532)
to literals, count, indexed reads and writes, presence, coalescing, updates,
iteration and integer-key append. Retain all literal operands in source order
before insertion. Select append storage before evaluating the value. Compute
the next live integer key after the value succeeds using a validated authored
operation. Overflow reports hash_append_key_overflow without inserting.

A projected map position is one-based. Zero means absent. Check the current
dense extent before accessing a value and report hash_missing_key for an
invalid required position. Re-resolve by key after potentially mutating
effects. For immediate PHP coalescing of a value that cannot be absent,
the probe can branch directly to owned delivery or the lazy fallback without
publishing an intermediate nullable type. Evaluate the receiver and key once.
A failed copy never selects the fallback. Preserve ordinary optional payload
rules and require a supported representation for any escaping optional value.

Dense traversal captures the initial size and reloads the current extent at
each step. Writable traversal borrows the value slot only. Preserve key
immutability and structural mutation restrictions. Copying an eligible map
or storing it in another eligible collection follows ordinary independent
record ownership, including partial acquisition rollback.
