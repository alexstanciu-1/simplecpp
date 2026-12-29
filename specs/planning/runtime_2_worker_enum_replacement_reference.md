# Worker segment enum replacement reference

Doc Status: planning

Joined `d4b7e4f929229d0af63ed3e195d3480e4b1f2654` added whole-cell
replacement of a qualified scalar-payload enum through a worker vector
segment. The installed coordinator replay covered seven outcomes in Debug
and Release under active and sleep waits, and inspected the typed enum
loads and stores. The adjacent [enum read proofs](runtime_2_worker_nested_enum_grants.md)
cover reading the enum cell while workers update independently writable
scalar slots.

I built the [unchanged replacement fixture](../../runtime_2/qualification/workers_threaded/read_enum_replacement/)
with the frozen preview compiler at `/tmp/scpp-o4-rt33.KnBtiG/src`.
The compiler's `main.php` SHA-256 was
`f003cfdd22e28ee1d548aeb5240625f9895beeff0d5c84ff98160c96c2defd9d`.
The build used Clang 18, the selected SDK's layout facts, and the same
source inventory and numeric grant as the [qualification driver](../../runtime_2/qualification/workers_threaded/check_record_parity.py).
The [existing reference verifier](../../runtime_2/qualification/p01_differential.py)
attested each native SDK and its input files.

| Frozen backend | SDK interface SHA-256 | Replacement build | Existing enum-read control |
| --- | --- | --- | --- |
| C++ | `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127` | Exit 1, no executable | 32 matching runs |
| LLVM | `d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924` | Exit 1, no executable | 32 matching runs |

Both replacement builds stop at `worker.phs:13:5` with
`Unsupported scalar lowering: scpp\compiler\ast_index_assignment`.
The frozen common lowering handles identity segment assignment for float,
bool and int. It rejects the nominal payload enum before the backend can
emit either C++ or LLVM. Each backend successfully compiled and ran the
unchanged `read_enum` control. All 16 expected results matched under each
wait policy, including the existing bounds and overlap denials. That control
does not assign an enum cell through a worker segment.

The fixture's two sources and the seven replacement expectations occur
only in the new worker qualifier. No existing independent native execution
of that operation on the unchanged fixture was found. Indexed writes of
scalar cells, reading enum cells and assigning enum values outside a
worker grant cannot supply this fixture's replacement transcript.

The updated qualifier keeps the enum and nested enum checks paired with
their native executable oracles. It runs the seven replacement outcomes as
installed checks in each build and wait mode, with the exact worker pin,
enum layout and typed loads and stores in the emitted worker unit. The
[worker grant contract](../compiler_entry_v0_2.md) describes overlap
admission and in-place writable slots.

The focused run on joined Wide SDK `269d7c2a648a355d44627b80ca72e9cfea6fc153`
passed 84 native comparisons, 28 installed replacement traces and the five
existing paired rejection cases. The installed stage was attested against
341 compiler and launcher inputs. It selected worker publication
`726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03`
and archive
`0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f.a`.
The native-positive control used the existing direct C++ helper at
`e0cb73aca22cda4b4cd609fdb8ef8ab6d88395a7` with Clang 18. The two
frozen build denials above remain separate compatibility evidence.

```sh
XDEBUG_MODE=off python3 -B runtime_2/qualification/workers_threaded/check_read_enum.py \
  /tmp/scpp-r2-alpha-269.eQU4LJ2g/wide /tmp/scpp-new-enum-replay \
  --native-checkout /home/alexv/__AI/simple_cpp/simple_cpp_04 \
  --native-archive /home/alexv/__AI/simple_cpp/simple_cpp_04/build/clang/libscpp_runtime.a \
  --clang clang++-18
```

[Installed replay and stage attestation](/tmp/scpp-r2-worker-enum-qualifier.xopsbvWH)

[Replay capture](/tmp/scpp-r2-worker-enum-native-differential.kB7JwoEs) includes
the exact resolved commands, source hashes and both diagnostics in
`report.json`, plus `cpp-read_enum/traces.json` and
`llvm-read_enum/traces.json`. All work was a focused offline WSL replay.
