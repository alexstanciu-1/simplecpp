# Hash insert measurements on dev002

Clang 18.1.3, libc++, -O2 and mold. Core 6, one clean compile per configuration, 12 execution samples per executable in rotating order. Build time covers source through object emission. Source bytes exclude the driver. Binary sizes include the driver and reachable runtime. The timed keys are short strings. Each batch exercises 64 warm tables. Spare insertion fills slot 32, and growth from 32 to 64 slots publishes entry 33. Neither insertion requires an index rehash.

## Insert experiments

| Value bytes | Types | Implementation | Lookup ns | Replace ns | Spare insert ns | Grow ns | Clang s | Frontend s | Generated kB | Linked .text kB | ELF kB |
|---:|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 8 | 1 | Current hash | 23.23 | 36.77 | 36.65 | 221.16 | 1.12 | 0.97 | 25.6 | 171.5 | 393.3 |
| 8 | 1 | Typed range | 23.71 | 36.82 | 38.24 | 216.29 | 1.11 | 0.96 | 25.0 | 171.6 | 394.0 |
| 8 | 1 | Typed range, direct construction | 23.68 | 36.93 | 39.58 | 215.53 | 1.12 | 0.97 | 24.8 | 171.6 | 394.1 |
| 8 | 1 | Typed range, reuse hash | 23.40 | 37.20 | 33.70 | 200.48 | 1.11 | 0.96 | 25.2 | 171.5 | 394.0 |
| 64 | 1 | Current hash | 23.38 | 37.50 | 36.83 | 752.00 | 1.11 | 0.95 | 25.7 | 172.0 | 393.8 |
| 64 | 1 | Typed range | 22.90 | 38.59 | 37.73 | 727.71 | 1.11 | 0.95 | 25.2 | 172.1 | 394.6 |
| 64 | 1 | Typed range, direct construction | 25.36 | 38.88 | 39.33 | 732.71 | 1.11 | 0.96 | 24.9 | 172.1 | 394.7 |
| 64 | 1 | Typed range, reuse hash | 23.61 | 38.31 | 35.09 | 716.39 | 1.11 | 0.96 | 25.3 | 172.2 | 394.9 |
| 8 | 64 | Current hash | 24.70 | 36.47 | 36.21 | 216.34 | 5.74 | 1.67 | 1619.6 | 448.7 | 980.7 |
| 8 | 64 | Typed range | 24.73 | 37.08 | 37.94 | 218.45 | 4.04 | 1.51 | 1013.5 | 326.8 | 789.4 |
| 8 | 64 | Typed range, direct construction | 24.79 | 37.47 | 39.09 | 221.77 | 4.09 | 1.50 | 1013.3 | 334.9 | 800.5 |
| 8 | 64 | Typed range, reuse hash | 26.03 | 37.28 | 33.41 | 203.80 | 4.00 | 1.51 | 1013.7 | 323.7 | 788.1 |
| 64 | 64 | Current hash | 24.70 | 38.16 | 37.53 | 762.81 | 5.86 | 1.68 | 1630.4 | 482.5 | 1016.5 |
| 64 | 64 | Typed range | 24.58 | 38.62 | 38.52 | 724.18 | 4.22 | 1.55 | 1024.3 | 360.6 | 825.5 |
| 64 | 64 | Typed range, direct construction | 24.95 | 38.88 | 40.12 | 721.26 | 4.18 | 1.49 | 1024.0 | 368.7 | 836.6 |
| 64 | 64 | Typed range, reuse hash | 25.85 | 38.73 | 35.86 | 710.47 | 4.20 | 1.50 | 1024.4 | 367.7 | 846.5 |
| 8 | 320 | Current hash | 24.76 | 36.96 | 36.60 | 216.83 | 25.26 | 4.75 | 8102.8 | 1575.1 | 3372.2 |
| 8 | 320 | Typed range | 24.97 | 37.62 | 38.34 | 217.53 | 16.19 | 3.65 | 5036.0 | 957.6 | 2400.5 |
| 8 | 320 | Typed range, direct construction | 24.96 | 37.54 | 39.75 | 217.63 | 16.42 | 3.73 | 5035.8 | 998.5 | 2457.0 |
| 8 | 320 | Typed range, reuse hash | 26.33 | 37.40 | 33.31 | 203.51 | 16.06 | 3.69 | 5036.2 | 942.2 | 2394.3 |
| 64 | 320 | Current hash | 24.53 | 37.80 | 37.70 | 730.30 | 26.56 | 4.75 | 8156.6 | 1744.1 | 3551.4 |
| 64 | 320 | Typed range | 24.65 | 38.25 | 38.44 | 665.46 | 17.46 | 3.76 | 5089.8 | 1126.6 | 2581.0 |
| 64 | 320 | Typed range, direct construction | 24.75 | 38.36 | 40.11 | 665.71 | 17.55 | 3.77 | 5089.6 | 1167.4 | 2637.5 |
| 64 | 320 | Typed range, reuse hash | 25.92 | 38.70 | 35.67 | 657.30 | 17.39 | 3.81 | 5090.0 | 1162.4 | 2686.4 |

[Raw samples](dev002-spare.jsonl)

## Both layouts reuse the lookup hash

| Value bytes | Types | Implementation | Lookup ns | Replace ns | Spare insert ns | Grow ns | Clang s | Frontend s | Generated kB | Linked .text kB | ELF kB |
|---:|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 8 | 320 | Current layout, reuse hash | 24.61 | 36.04 | 32.31 | 204.59 | 25.36 | 4.74 | 8208.4 | 1549.5 | 3373.4 |
| 8 | 320 | Typed range, reuse hash | 26.06 | 37.44 | 33.25 | 202.58 | 16.19 | 3.65 | 5036.2 | 942.2 | 2394.3 |
| 64 | 320 | Current layout, reuse hash | 24.54 | 38.44 | 33.15 | 749.11 | 26.44 | 4.87 | 8262.2 | 1723.6 | 3548.7 |
| 64 | 320 | Typed range, reuse hash | 25.97 | 37.89 | 33.38 | 674.96 | 17.66 | 3.79 | 5090.0 | 1162.4 | 2686.4 |

[Raw samples](dev002-matched.jsonl)
