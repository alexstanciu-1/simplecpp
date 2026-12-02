# Hash reservation and map heap on dev002

All operation times are ns/op. Each cell represents a median of 12 timed samples on core 6. Memory comes from separate untimed processes. An exact hint is used unless the table specifies otherwise. Entries and buckets name the two independent allocations. In both, entry storage is allocated first. In index_first the allocation order is reversed.

## 1,024 prebuilt keys

| Entries | Value bytes | Variant | Build | Lookup | Replace |
|---|---|---|---|---|---|
| 1024 | 8 | none | 41.55 | 16.51 | 17.41 |
| 1024 | 8 | entries | 38.74 | 16.84 | 17.69 |
| 1024 | 8 | buckets | 26.38 | 15.92 | 16.89 |
| 1024 | 8 | both | 24.27 | 16.68 | 17.38 |
| 1024 | 8 | unordered | 47.93 | 17.54 | 17.47 |
| 1024 | 8 | unordered_reserved | 33.73 | 15.44 | 15.25 |
| 1024 | 64 | none | 46.20 | 17.23 | 18.53 |
| 1024 | 64 | entries | 38.93 | 17.58 | 18.31 |
| 1024 | 64 | buckets | 31.03 | 16.79 | 17.97 |
| 1024 | 64 | both | 23.88 | 16.69 | 18.19 |
| 1024 | 64 | unordered | 44.64 | 17.63 | 18.28 |
| 1024 | 64 | unordered_reserved | 35.17 | 15.33 | 17.35 |

[Raw results](dev002-reserve-native.jsonl)

## 1,025 prebuilt keys

| Entries | Value bytes | Variant | Build | Lookup | Replace |
|---|---|---|---|---|---|
| 1025 | 8 | none | 44.26 | 16.43 | 17.90 |
| 1025 | 8 | entries | 39.06 | 16.72 | 18.13 |
| 1025 | 8 | buckets | 31.26 | 16.77 | 18.13 |
| 1025 | 8 | both | 24.64 | 16.68 | 18.18 |
| 1025 | 8 | unordered | 41.90 | 18.29 | 18.44 |
| 1025 | 8 | unordered_reserved | 36.22 | 17.63 | 19.33 |
| 1025 | 64 | none | 64.71 | 19.10 | 19.23 |
| 1025 | 64 | entries | 40.85 | 18.18 | 18.83 |
| 1025 | 64 | buckets | 50.47 | 18.88 | 19.30 |
| 1025 | 64 | both | 25.94 | 18.85 | 18.81 |
| 1025 | 64 | unordered | 45.03 | 18.96 | 19.99 |
| 1025 | 64 | unordered_reserved | 37.87 | 19.64 | 20.73 |

[Raw results](dev002-reserve-odd.jsonl)

## PHP and Rust controls

| Entries | Value bytes | Variant | Build | Lookup | Replace |
|---|---|---|---|---|---|
| 1024 | 8 | php | 23.16 | 36.72 | 29.38 |
| 1024 | 8 | rust | 61.75 | 19.78 | 34.55 |
| 1024 | 8 | rust_reserved | 29.99 | 19.06 | 33.19 |
| 1024 | 64 | php | 23.64 | 36.91 | 30.06 |
| 1024 | 64 | rust | 138.29 | 22.57 | 39.27 |
| 1024 | 64 | rust_reserved | 35.15 | 20.81 | 37.03 |

[Raw results](dev002-reserve-peers.jsonl)

## Allocation order at both counts

| Entries | Value bytes | Variant | Build | Lookup | Replace |
|---|---|---|---|---|---|
| 1024 | 8 | none | 41.31 | 16.41 | 17.23 |
| 1024 | 8 | both | 25.57 | 16.90 | 17.60 |
| 1024 | 8 | index_first | 24.57 | 16.63 | 17.28 |
| 1024 | 64 | none | 47.36 | 17.48 | 18.89 |
| 1024 | 64 | both | 25.00 | 16.82 | 18.29 |
| 1024 | 64 | index_first | 24.81 | 16.97 | 18.12 |
| 1025 | 8 | none | 43.06 | 16.29 | 17.90 |
| 1025 | 8 | both | 24.24 | 16.57 | 18.22 |
| 1025 | 8 | index_first | 23.80 | 16.55 | 18.17 |
| 1025 | 64 | none | 64.01 | 18.67 | 18.79 |
| 1025 | 64 | both | 25.85 | 18.45 | 18.82 |
| 1025 | 64 | index_first | 25.67 | 18.49 | 18.77 |

[Raw results](dev002-reserve-order-native.jsonl)

## Incremental map heap at 1,024 entries

| Value bytes | Variant | Retained bytes | Peak live bytes | Cumulative allocated bytes | Allocations |
|---|---|---|---|---|---|
| 8 | none | 40056 | 53896 | 79160 | 39 |
| 8 | entries | 40056 | 43144 | 45352 | 23 |
| 8 | buckets | 40056 | 56968 | 73864 | 21 |
| 8 | both | 40056 | 40056 | 40056 | 5 |
| 8 | unordered | 70136 | 70136 | 82752 | 1034 |
| 8 | unordered_reserved | 65544 | 65544 | 65544 | 1025 |
| 64 | none | 97400 | 139912 | 193624 | 39 |
| 64 | entries | 97400 | 100488 | 102696 | 23 |
| 64 | buckets | 97400 | 142984 | 188328 | 21 |
| 64 | both | 97400 | 97400 | 97400 | 5 |
| 64 | unordered | 119288 | 119288 | 131904 | 1034 |
| 64 | unordered_reserved | 114696 | 114696 | 114696 | 1025 |
| 8 | php | 41016 | 61496 | — | — |
| 8 | rust | 92184 | 122952 | 159840 | 1034 |
| 8 | rust_reserved | 92184 | 92184 | 92184 | 1025 |
| 64 | php | 41016 | 61496 | — | — |
| 64 | rust | 208896 | 297008 | 391016 | 1034 |
| 64 | rust_reserved | 208880 | 208880 | 208880 | 1025 |

C++ and Rust count glibc usable allocation sizes, excluding prebuilt inputs, stack state, allocator bookkeeping and process RSS. All measured live blocks are released at teardown. PHP uses its own allocator’s used-byte delta and peak above the same logical input boundary. It can share both the rows and keys with the fixture. PHP allocation traffic was not measured. The native raw file includes additional counts and inaccurate hints.

## Model matrix

| Types | Value bytes | Variant | Lookup | Replace | Spare insert | Growth | Clang s | Frontend s | Source bytes | Linked text bytes | ELF bytes |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | 8 | none | 15.35 | 16.69 | 21.88 | 193.18 | 1.09 | 0.93 | 27427 | 171724 | 394200 |
| 1 | 8 | entries | 15.23 | 16.98 | 22.20 | 199.52 | 1.11 | 0.95 | 28310 | 171820 | 394376 |
| 1 | 8 | buckets | 14.66 | 16.65 | 21.93 | 190.22 | 1.13 | 0.97 | 28367 | 171836 | 394392 |
| 1 | 8 | both | 15.26 | 16.85 | 22.07 | 187.10 | 1.11 | 0.95 | 28391 | 171852 | 394400 |
| 1 | 64 | none | 15.58 | 16.50 | 22.71 | 702.30 | 1.10 | 0.94 | 27595 | 172348 | 394896 |
| 1 | 64 | entries | 15.77 | 16.49 | 22.91 | 663.85 | 1.11 | 0.95 | 28478 | 172444 | 395072 |
| 1 | 64 | buckets | 15.56 | 15.92 | 21.85 | 674.56 | 1.11 | 0.94 | 28535 | 172460 | 395088 |
| 1 | 64 | both | 16.16 | 16.96 | 22.14 | 911.66 | 1.15 | 0.98 | 28559 | 172476 | 395096 |
| 64 | 8 | none | 16.22 | 17.67 | 22.89 | 190.70 | 3.78 | 1.52 | 1142743 | 304780 | 773136 |
| 64 | 8 | entries | 16.31 | 17.69 | 23.45 | 194.03 | 3.90 | 1.53 | 1194593 | 310924 | 784656 |
| 64 | 8 | buckets | 16.27 | 17.66 | 23.77 | 194.71 | 3.96 | 1.56 | 1194650 | 311948 | 785680 |
| 64 | 8 | both | 16.13 | 17.49 | 23.61 | 196.25 | 3.91 | 1.55 | 1194674 | 312972 | 786704 |
| 64 | 64 | none | 16.89 | 17.78 | 24.28 | 689.75 | 4.01 | 1.53 | 1153495 | 344716 | 818128 |
| 64 | 64 | entries | 16.45 | 17.38 | 23.97 | 686.94 | 4.10 | 1.55 | 1205345 | 350860 | 829648 |
| 64 | 64 | buckets | 16.30 | 17.13 | 24.15 | 690.46 | 4.12 | 1.55 | 1205402 | 351884 | 830672 |
| 64 | 64 | both | 16.72 | 17.76 | 23.94 | 824.06 | 4.07 | 1.53 | 1205426 | 352908 | 831696 |
| 320 | 8 | none | 16.56 | 18.33 | 23.83 | 193.77 | 15.18 | 3.77 | 5681235 | 845452 | 2317672 |
| 320 | 8 | entries | 16.31 | 17.93 | 24.07 | 198.65 | 15.81 | 3.90 | 5940189 | 876172 | 2375520 |
| 320 | 8 | buckets | 16.47 | 18.12 | 24.16 | 196.87 | 15.96 | 3.95 | 5940246 | 881292 | 2380640 |
| 320 | 8 | both | 16.26 | 17.89 | 24.33 | 196.89 | 15.85 | 3.93 | 5940270 | 886412 | 2385760 |
| 320 | 64 | none | 17.10 | 18.36 | 25.15 | 661.82 | 16.24 | 3.84 | 5734995 | 1045132 | 2542632 |
| 320 | 64 | entries | 16.78 | 17.90 | 24.84 | 693.41 | 16.76 | 3.94 | 5993949 | 1075852 | 2600480 |
| 320 | 64 | buckets | 16.65 | 17.68 | 24.69 | 679.69 | 16.75 | 3.95 | 5994006 | 1080972 | 2605600 |
| 320 | 64 | both | 16.97 | 18.27 | 24.87 | 788.86 | 16.83 | 3.90 | 5994030 | 1086092 | 2610720 |

[Raw results](dev002-reserve-models.jsonl)

## Model matrix with reversed allocation order

| Types | Value bytes | Variant | Lookup | Replace | Spare insert | Growth | Clang s | Frontend s | Source bytes | Linked text bytes | ELF bytes |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | 8 | none | 15.68 | 17.08 | 23.23 | 198.10 | 1.46 | 1.29 | 27427 | 171724 | 394200 |
| 1 | 8 | both | 15.45 | 17.10 | 22.75 | 191.81 | 1.14 | 0.98 | 28391 | 171852 | 394400 |
| 1 | 8 | index_first | 15.36 | 16.99 | 22.94 | 190.34 | 1.12 | 0.96 | 28391 | 171852 | 394408 |
| 1 | 64 | none | 16.11 | 17.24 | 24.32 | 722.59 | 1.11 | 0.94 | 27595 | 172348 | 394896 |
| 1 | 64 | both | 16.65 | 17.64 | 23.86 | 936.27 | 1.11 | 0.95 | 28559 | 172476 | 395096 |
| 1 | 64 | index_first | 16.49 | 17.31 | 24.02 | 916.54 | 1.13 | 0.96 | 28559 | 172476 | 395104 |
| 64 | 8 | none | 16.58 | 18.00 | 23.57 | 194.39 | 3.83 | 1.52 | 1142743 | 304780 | 773136 |
| 64 | 8 | both | 16.41 | 17.81 | 24.25 | 200.84 | 4.01 | 1.59 | 1194674 | 312972 | 786704 |
| 64 | 8 | index_first | 16.33 | 17.77 | 24.16 | 198.06 | 3.95 | 1.55 | 1194674 | 312972 | 786712 |
| 64 | 64 | none | 17.31 | 18.30 | 25.30 | 703.89 | 4.08 | 1.56 | 1153495 | 344716 | 818128 |
| 64 | 64 | both | 17.14 | 18.12 | 24.75 | 836.60 | 4.17 | 1.58 | 1205426 | 352908 | 831696 |
| 64 | 64 | index_first | 17.08 | 17.93 | 24.51 | 871.69 | 4.15 | 1.58 | 1205426 | 352908 | 831704 |
| 320 | 8 | none | 16.83 | 18.64 | 24.30 | 196.92 | 15.70 | 3.90 | 5681235 | 845452 | 2317672 |
| 320 | 8 | both | 16.49 | 18.18 | 25.02 | 203.25 | 16.35 | 4.06 | 5940270 | 886412 | 2385760 |
| 320 | 8 | index_first | 16.48 | 18.08 | 24.67 | 201.72 | 16.21 | 3.98 | 5940270 | 886412 | 2385768 |
| 320 | 64 | none | 17.41 | 18.79 | 25.61 | 674.89 | 16.91 | 4.06 | 5734995 | 1045132 | 2542632 |
| 320 | 64 | both | 17.30 | 18.62 | 25.07 | 800.10 | 17.23 | 4.04 | 5994030 | 1086092 | 2610720 |
| 320 | 64 | index_first | 17.21 | 18.35 | 25.31 | 879.66 | 17.87 | 4.03 | 5994030 | 1086092 | 2610728 |

[Raw results](dev002-reserve-order-models.jsonl)
