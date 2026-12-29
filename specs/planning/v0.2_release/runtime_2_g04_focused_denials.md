# Focused G04 generic promise denials

Doc Status: planning

At joined `5ac366ccdc68eb71d0cb92128dce19b4095d9a55`, the installed
Wide launcher rejected eight previously uncovered original G04 cases
in Debug and Release. All seven distinct positive neighbors executed
successfully in both builds. The [original inventory](../../../compiler/tests/compiler_capabilities/unified_composition/matrix.php)
selected the same source and manifest bytes as the replay inputs.
For positive executions the installed runner added its usual marker
only at the successful return edge. Both SDK copies matched all 342
compiler inputs and had unchanged fingerprints after replay.
The attested inputs digest was
`69da7bd28d2278ae2d46d28b5f85a4605acb843dcd5442dd873b361986b0c89c`
and the Wide catalog digest was
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

| Original invalid case | Installed diagnostic | Original positive neighbor |
| --- | --- | --- |
| `basic/reject/copy only collection` | `Generic record argument must satisfy implicit Element: T` | `basic/vector/project` |
| `basic/reject/independent return` | `Unsupported explicit conversion from A to B` | `basic/forward/int,string` |
| `boundaries/reject/wrongKey` | `Generic record argument must satisfy HashKey: A (missing hash key policy)` | `boundaries/lower/int8` |
| `fixed/relayFlagNamed/string` | `Named arguments require a direct source function, method, constructor or local lambda, or a runtime free function with published parameter names` | `fixed/relayFlag/string` |
| `predicates/compareMixed/Box,int16,string` | `Reference argument requires exact storage type Box` | `predicates/compareMixed/int16,string,int` |
| `presence/presence_borrow/live,Box` | `Reference argument requires exact storage type Box` | `presence/presence_borrow/live,?Box` |
| `destinations/rejectDestination/inline` | `Reference argument requires stable variable storage: a named local or parameter` | `destinations/destRead/int` |
| `destinations/rejectDestination/readonly` | `Cannot write through read-only reference: x` | `destinations/destRead/int` |

Both frozen Preview backends rejected the same eight programs at the
same source locations and executed all seven neighbors successfully
with empty output. Their local SDK catalogs lack JSON. The native
comparator retained the exact generated source bytes and removed
only the unused JSON module from its disposable manifests. The
Copyable-only case used `satisfy Element` in both Preview diagnostics
and `satisfy implicit Element` in Runtime 2. The other seven diagnostics
matched after removing the absolute diagnostic paths. The audited cases
showed no false admission or failure to run a Preview-positive neighbor.

The report correctly marks G04 partial and returns status 1 for the
incomplete freeze inventory. Its two selected-variant observations
both have zero misfits. This WSL run did not attempt the full matrix.

```sh
python3 -B runtime_2/qualification/support_replay.py "$WORK/g04" \
  --core "$CORE" --wide "$WIDE" --revision 5ac366ccd --row G04 \
  --composition-case '^basic/reject/(copy only collection|independent return)$' \
  --composition-case '^boundaries/reject/wrongKey$' \
  --composition-case '^fixed/relayFlagNamed/string$' \
  --composition-case '^predicates/compareMixed/Box,int16,string$' \
  --composition-case '^presence/presence_borrow/live,Box$' \
  --composition-case '^destinations/rejectDestination/(inline|readonly)$'
```

[Installed replay](/tmp/scpp-r2-g04-freeze-denials.ydM3QPjv/installed/report.json)
· [Frozen native evidence](/tmp/scpp-r2-g04-freeze-denials.ydM3QPjv/native-numeric)
