# String-key hash with shared value storage

This standalone trial starts with the PHP compiler's emitted application hashes. The candidate factors their physical storage into a single string-key table and a small typed adapter. A per-model constant descriptor supplies stride, alignment, and four entry-lifetime operations. Each entry is an ordinary C++ aggregate containing the original scpp::string followed by the inline model. There is one extra descriptor reference per allocated table. The descriptor adds zero bytes to an individual entry. The prototype requires standard-layout entries so the common probe can address the first member as a string. Extending this to other layouts requires another design or a fallback.

prototype.py extracts reserve, rehash, probing, deletion, and copy rollback from the real emitted implementation. Both builds use its existing index and the same prebuilt runtime. The compiler source and public hash wrapper are untouched. The proof injects a 64-byte-aligned tracked C++ value and uses AddressSanitizer and UndefinedBehaviorSanitizer on the generated consumer. It covers partial copy failure with a deletion hole, assignment rollback, independent copies, replacement from a borrowed slot, alignment after growth, and balanced destruction.

From a configured dev002 checkout with the qualified Clang/libc++ environment:

    taskset -c 6 python3 -B experiments/hash_values/run.py
    python3 -B experiments/hash_values/check.py

dev002.jsonl contains a clean compile of one emitted translation unit per actor and count (Clang 18.1.3, -O2, libc++, no LTO), plus seven alternating execution samples per executable. Clang wall time covers source through object, excludes linking, and includes the identical benchmark driver. Source bytes exclude the driver. Linked .text and ELF bytes include the driver and reachable runtime. The single compile per configuration supports broad scaling comparisons only.

Each model has one int64 field. The common harness exercises every distinct hash via function pointers to keep the workload code shared. Each batch builds 64 tables with 31 short string keys outside timing. Lookup hits and existing-key replacements use 16 passes per batch. A public set from 31 to 32 entries inserts into spare capacity. A public set from 32 to 33 entries doubles physical capacity and moves 32 live entries. The index has 64 buckets at both points and stays below its rehash threshold. Timing includes key copying where required by set and excludes fixture construction, verification and destruction. These are warm small-table measurements.

## Typed range relocation trial

The third implementation passes the old and new storage, both live-slot arrays and the physical slot count to one typed callback per reserve that grows the buffer. Its loop uses the compile-time entry stride and move constructor, skips deletion holes and preserves physical positions. The shared table still owns allocation, capacity selection and publication of the new buffer. The descriptor replaces its existing relocation pointer, so its size stays the same.

The current runner compares production, per-entry and typed-range relocation at 1, 64 and 320 model types. Run with `--fields 1 8 --samples 9` to reproduce the range trial. Each modeled value has one or eight int64 fields (8 or 64 bytes excluding the string key). The harness initializes every field and checks the first and last after growth and copy. Growth timings include the complete public insertion at the 32-to-33 entry boundary. The lifetime test deletes a middle slot immediately before growth and checks the resulting over-aligned table with sanitizers. See [measurements](range-results.md) and [raw samples](dev002-range.jsonl).

## Inserts into spare capacity

Run the following on the same core with the toolchain environment described above.

    taskset -c 6 python3 -B experiments/hash_values/run.py --spare --samples 12
    taskset -c 6 python3 -B experiments/hash_values/run.py --matched --counts 320 --samples 12
    python3 -B experiments/hash_values/check.py

The first command compares the current hash, typed-range relocation, direct construction and lookup-hash reuse. Both experimental insert paths start with the typed-range table. Direct construction leaves capacity and index preparation shared, moves placement construction and publication into the typed adapter and removes the construction callback. Hash reuse keeps construction shared and passes the lookup's 64-bit hash to index insertion after a miss. Only the hash crosses reserve and rehash. The index chooses the bucket in its current state. The matched control applies this same reuse to the current generated table.

The benchmark times uninstrumented code. A separate sanitizer build counts calls to hash the string during spare insertion, growth and replacement. The 320-type controls compare both table layouts with the same hashing work. See the [insert results](spare-results.md).

## Successful string lookup and native maps

The lookup trial keeps typed range relocation and insert hash reuse. The inlining trial gives the read probe a runtime or compile-time entry stride. The fused trial returns the inline value from the entry whose key matched. The equality trial changes only the table's key-comparison expression to the published string equality operator, and applies the same edit to the current table as a control. All use the same string hash and index.

    taskset -c 6 python3 -B experiments/hash_values/run.py --lookup --samples 12
    taskset -c 6 python3 -B experiments/hash_values/run.py --fused --samples 12
    taskset -c 6 python3 -B experiments/hash_values/run.py --equality --samples 12
    python3 -B experiments/hash_values/check.py
    taskset -c 6 python3 -B experiments/hash_values/native_compare.py

The native comparison uses PHP 8.5.12 CLI with opcache disabled, Clang 18.1.3 with libc++ and -O2, and rustc 1.95.0 with opt-level=3. RUSTC may name an absolute path. Each executable builds 256 empty maps up to 1,024 prebuilt string keys, looks up the first integer in every row in permuted order, then replaces every row in that order. Each replacement uses a general insert-or-replace API. Every variant validates the lookup checksum and the replacement values. The reported medians cover seven runs in rotating process order. Build timing includes natural growth and excludes map destruction. There is no initial reserve. Short keys, prebuilt source values and warm repeated keys are intentional.

PHP uses a native associative array of one- or eight-integer packed arrays and can share both the values and the keys (including cached string hashes). C++ and Rust store the one- or eight-integer records inline. C++ uses insert_or_assign, while Rust's standard HashMap with its default randomized hasher takes an owned String on insert, including replacement. Each driver times its language's loop and ordinary API. Interpret these as application operation costs. The 1,024-key results and the many-model 31-key results use different workloads.

See [lookup and native-map measurements](lookup-results.md).

## Replacement, stable keys and index probing

    python3 -B experiments/hash_values/check_index_object.py
    python3 -B experiments/hash_values/check.py
    taskset -c 6 python3 -B experiments/hash_values/run.py --replace --samples 12
    taskset -c 6 python3 -B experiments/hash_values/native_compare.py --replace
    taskset -c 6 python3 -B experiments/hash_values/native_compare.py --decompose
    taskset -c 6 python3 -B experiments/hash_values/native_compare.py --sized

The normal cross-language build starts empty. The separate sized run includes the up-front allocation and uses the existing checked capacity setup from the keyed initializer. The attribution run rotates three operations on one populated table and verifies every value byte between stages. The pre-resolved addresses are prepared outside timing and remain valid throughout the run. The ordinary general set handles both hits and misses.

The stable-key entry point requires a key whose source value is stable through argument evaluation. Its value argument is still owned. On a miss it snapshots the key before reserve can move a referenced entry. The sanitizer proof exercises both aliased arguments during growth and a replacement that destroys the source of the borrowed key. The index proof covers wraparound, matching fingerprints, tombstone reuse, three position widths and non-power-of-two capacity. Recompiling the runtime hash object with the matching index header produced the exact archived object on dev002. All prototypes remain under experiments. [Measurement tables](replace-results.md)

## Entry storage versus index reservation

    taskset -c 6 python3 -B experiments/hash_values/run.py --reserve --samples 12
    taskset -c 6 python3 -B experiments/hash_values/reserve_native.py --counts 1024 1025
    taskset -c 6 python3 -B experiments/hash_values/reserve_peers.py
    taskset -c 6 python3 -B experiments/hash_values/run.py --reserve_order --samples 12
    taskset -c 6 python3 -B experiments/hash_values/reserve_native.py --order --counts 1024 1025
    python3 -B experiments/hash_values/check.py

All controls use the stable-key insert, range relocation, string equality and index from the replacement trial. The native build timer includes provisioning the empty table. The model matrix reserves exactly 32 entries for hinted cases, exercises lookup and replacement at 31, fills slot 32, then times forced entry growth at 33. Compiling each configuration uses one clean Clang compile through object emission. The generated benchmark instantiates the chosen factory for every model. Reported allocation traffic and peak and retained map heap exclude the input fixtures. For Rust set RUSTC to the toolchain path if needed. [Measurement tables](reservation-results.md)

## Production versus prototype heap

    python3 -B experiments/hash_values/reserve_native.py --heap-only
    php -d opcache.enable_cli=0 experiments/hash_values/native/heap_owned.php 8 1024

The production case uses the compiler's emitted hash directly. The dev002 hash table recipe matched the SHA-256 of the recipe at local revision 3c9a04be0. At 1,024 entries natural-growth retained and peak usable heap each increased by 16 bytes per map in the prototype for both widths. The counted prototype used five allocations; the naturally grown tables used 39. The standalone PHP probe constructs each row and key directly in the map, so their live storage is counted. The peer probe in the reservation trial measures the additional cost of a PHP map over already-live rows and keys. These answer different ownership questions. [C++ raw memory measurements](dev002-heap-production.jsonl) · [Standalone PHP measurements](dev002-heap-owned-php.txt) · [PHP and Rust incremental measurements](dev002-reserve-peers.jsonl)
