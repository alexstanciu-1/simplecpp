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

Keep the old enum and nested enum checks paired with their native executable
oracles. Give the replacement fixture a separate installed regression that
checks the seven explicit outcomes, artifact pins and typed loads and stores
under both modes and waits. Record the frozen diagnostic separately. The
current `compare()` always builds a native executable first, so its replacement
call fails before checking any installed outcomes and cannot substantiate the
reported native-comparison count. The [worker grant contract](../compiler_entry_v0_2.md)
provides the reference for overlap admission and in-place writable slots.
A future independent oracle must be labeled by its actual execution path.

[Replay capture](/tmp/scpp-r2-worker-enum-native-differential.kB7JwoEs) includes
the exact resolved commands, source hashes and both diagnostics in
`report.json`, plus `cpp-read_enum/traces.json` and
`llvm-read_enum/traces.json`. All work was a focused offline WSL replay.
