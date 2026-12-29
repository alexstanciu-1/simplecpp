# Focused installed Runtime 2 G03/G04 replay

Doc Status: planning

At `c8b76ce74547231b6ab5f8162f9686779419f6c8`, the installed support
runner verified 340 compiler and launcher inputs against Git for both
SDKs. The Core catalog was `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3`
and the Wide catalog was `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The fresh Core stage was attested. Both rows are routed to Wide by
the published support table. The private Wide copy reused the staged
provider packages. Only the installed compiler inputs in
`compiler/01_prepare_inputs/modules.php`, `compiler/03_parse/parser.php`,
`compiler/compiler/incremental.php`, and `compiler/compiler/program.php`
needed replacing to match this revision.

The following counts apply independently to Debug and Release.

| Row | Original cases and outcome | Sharing evidence |
| --- | --- | --- |
| G03 | Five selected positives and both complete original group programs matched. The individual cases cover same-width method addition on `int8` and `int`, checked method overflow on `int8`, and the two assignment orders. | Five shared plans, zero concrete plans, and five source-owned shared LLVM definitions across the five standalone builds. The original assignment and method-overflow groups emitted two and one shared definitions respectively. |
| G04 | Three expected source denials left no executable. `Element` alone did not authorize arithmetic, the missing `HashKey` policy was diagnosed, and a temporary could not supply stable writable storage. All three original positive neighbors matched. | The Integer, typed hash lookup, and destination neighbors produced four shared plans and four source-owned shared LLVM definitions in total, with zero concrete plans. |

At `e30b65e55`, `methods/same/plus/int8` failed in both variants
with `runtime_2 unsupported element action truncate`. The current replay
used the same original source, instrumented success source, and manifest
digests with the same Wide catalog. It passed in both variants and
`Duo::probe` used one shared definition with descriptor projection
`d2`. The emitted narrowing reads the descriptor width and truncates
and stores an `i8` in the one-byte branch. The checked overflow control
passed independently. Accepted products had an audited LLVM inventory,
verified archive digests, and libc-only dynamic linkage.

Both rows remain **partial**. The runner reports 5 of 4,486 G03 cases
and 3 of 32 G04 cases, exits 1 for the incomplete aggregate, and reports
no misfits in this selection. No sanitizer or dev002 run is claimed.

```bash
XDEBUG_MODE=off python3 -B runtime_2/qualification/support_replay.py "$work" \
  --revision c8b76ce74 --core "$core" --wide "$wide" --timeout 35 \
  --row G03 --row G04 \
  --composition-case '^methods/same/plus/int(8)?$' \
  --composition-case '^boundaries/methodOverflow/int8$' \
  --composition-case '^basic/(assignment/(first|second)|reject/(element arithmetic|implicit key))$' \
  --composition-case '^destinations/rejectDestination/temporary$'
```

[Installed replay report](/tmp/scpp-r2-r03-final.0jM85S4H/replay/report.json) ·
[Stage attestation](/tmp/scpp-r2-r03-final.0jM85S4H/attestation.json) ·
[Original Debug failure](/tmp/scpp-r2-g03-g04.bB4AcFwb/smoke-final/logs/00047.err) ·
[Original Release failure](/tmp/scpp-r2-g03-g04.bB4AcFwb/smoke-final/logs/00048.err)
