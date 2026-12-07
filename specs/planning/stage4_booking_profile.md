# Stage 4 booking execution profile on dev002

Doc Status: planning

Measured the saved -O2 executables from the three-way comparison with the argument `cycles`, pinned to CPU 4. SHA-256 for current C++ was `12b40a0089774be08fb5692a9b4fc02723829d42d2db936b391c36398328b53a`. Fresh LLVM was `6cba338995edfb8f747bf929cc554069094b2351938b655ce955e9638fb3302e`. Both printed `1290390000 1 1` followed by a newline and exited successfully. The archived binaries were reused without recompilation.

Uninstrumented whole-process medians were 8.434 ms current C++ and 12.359 ms fresh LLVM across 101 randomized pairs after nine warmups. The median within-pair delta was 3.922 ms. Earlier medians were 13.086 and 17.122 ms. The two measurements support a roughly four-millisecond absolute gap, while their relative percentages differ.

Callgrind 3.22 counted 101,147,710 and 139,404,731 user instructions respectively, including startup. The following counts are inclusive edges from the entry into four disjoint calls. Each ran 30,000 times.

| Entry call | Current C++ | Fresh LLVM | Extra instructions |
| --- | ---: | ---: | ---: |
| invoice_from_booking | 34,268,949 | 54,226,059 | 19,957,110 |
| cancel_package | 19,992,516 | 28,265,151 | 8,272,635 |
| reserve_package | 17,605,804 | 22,733,296 | 5,127,492 |
| apply_quantity_change | 5,940,000 | 9,360,000 | 3,420,000 |

The same runtime string copy constructor ran 150,002 versus 570,002 times. Its exclusive instruction count rose from 4,800,064 to 18,240,064. The extra 420,000 calls represent 14 additional copies per booking. For fresh LLVM, 480,000 calls came through fresh_string_copy, 60,000 from the record-element copy callback, and 30,000 from hash insertion. In invoice_from_booking two vector appends consumed 14,430,142 inclusive instructions and the two invoice_item calls consumed another 11,220,000. C++ can inline its item factory so a direct symbol comparison there misses work. The comparable measurement is the enclosing invoice_from_booking call.

Independent native sampling used ITIMER_PROF on CPU 4 across 700 randomly interleaved pairs, sampled after executable load, with an in-process signal handler recording interrupted instruction pointers. Current C++ yielded 4,713 attributed samples and fresh LLVM 7,412. The string copy constructor had 2.0% and 8.0% of samples respectively. The fresh generic record copy and element drop routines had 2.8% and 2.7%. These are exclusive samples and omit library time called by these functions. Timer quantization and sampling skid limit precision.

First isolate moving a newly created invoice item into the vector when its ownership can be transferred. Compare the source output, copy count, inclusive instructions and uninstrumented paired time with the original. Temporary transfer is a hypothesis; this profile does not assign a causal wall-time saving to it.

[Current C++ Callgrind data](../../tests/on_demand/llvm_patterns/stage4_booking_profile/cpp.callgrind.gz) and [fresh LLVM Callgrind data](../../tests/on_demand/llvm_patterns/stage4_booking_profile/fresh.callgrind.gz). Decompress either and open with callgrind_annotate or KCachegrind. The original measurements used the saved binaries under `/tmp/mw-s4-comparison-all` on dev002.

### Consuming the returned invoice item

On dev002 we changed only the two append call sites in the archived invoice-items IR. Each factory writes a 40-byte record into a separate caller-owned return slot. The control copies it into the vector. The experiment obtains an uninitialized vector slot, moves the fields using the existing element descriptor, and increments the size. The caller still destroys the temporary on normal return and unwind. This requires an independent consumed temporary and a nonthrowing move after slot acquisition.

For 30,000 cycles, Callgrind recorded 60,000 element copies in the rebuilt control and zero with transfer. Element moves rose to 60,000. Total string copy constructions fell from 570,002 to 510,002. The factory still made 120,000 string copies. Total instructions fell from 140,074,513 to 137,914,513 (36 fewer per append).

Across 300 randomized four-way blocks pinned to CPU 4 after ten warmups, executable medians including startup were 8.447 ms for archived C++, 12.391 ms for archived fresh LLVM, 11.864 ms for rebuilt copy and 11.798 ms for rebuilt transfer. Every invocation checked exit status, stderr and the complete output. The matched median paired saving was 0.0585 ms (approximate paired bootstrap 95% interval 0.031–0.103 ms), or 1.5% of the historical 3.922 ms gap. The rebuilt control uses the available runtime archive and a relinked image; comparing archived fresh directly to transfer would overstate the gain.

For the exceptional path the first item used a 64-byte heap-backed string. The harness failed operator new during vector growth, before the move. The application returned 1 with empty stdout and std::bad_alloc on stderr. Memcheck found zero errors and zero lost bytes; 16 bytes remained reachable on the exception path. The successful booking run freed all 60,036 allocations. This checks first-slot allocation failure; the timings use ordinary input without injection.

[Build, failure injection, randomized timings, memory checks and raw Callgrind profiles](../../tests/on_demand/llvm_patterns/stage4_booking_profile/transfer/).
