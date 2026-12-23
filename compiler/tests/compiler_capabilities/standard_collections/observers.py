"""Observer storage lifetime and provider boundaries. Run observers.py WORK [--sanitize]."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from partial_profiles import reduced
from run import Client, ROOT

FIXTURE = ROOT / 'compiler/tests/fixtures/lowered_ir/weak_hash'
TRACE = (b'firstlast:2:3:1:1|raw:gone,last,|live:first,last,'
         b'|raw:gone,last,expired,tail,|live:first,last,expired,tail,'
         b'|raw:gone,last,expired,tail,|live:first,last,tail,'
         b'|raw:17,23,|live:1,23,')
HELPERS = [(name, (FIXTURE / name).read_text()) for name in ('node.phs', 'keys.js')]


def check(client, sanitized, trial):
    for name, file, helpers, expected in (
            ('weak-values', FIXTURE / 'main.phs', HELPERS, (0, TRACE, b'')),
            ('weak-keys', ROOT / 'compiler/tests/weak_key_map.phs', [], (8, b'', b''))):
        source = file.read_text()
        out, _, links = client.build(name, source, helpers=helpers)
        assert observe(out / 'bin/program') == expected
        if sanitized:
            assert observe(client.instrument(out, links, sanitized)) == expected
        _, report, _ = client.build(name, source, helpers=helpers)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
    omit = ['scpp/detail/weak_identity_table.hpp', 'scpp/detail/hash_storage.hpp']
    if not (client.pkg / 'scpp/position_index.hpp').exists():
        omit.append('scpp/detail/concrete_index.hpp')
    older = reduced(client, trial, omit=omit)
    older.build('weak-keys', (ROOT / 'compiler/tests/weak_key_map.phs').read_text(),
                error='Type weak_key_map is not published')
    older.build('weak-values', (FIXTURE / 'main.phs').read_text(), helpers=HELPERS,
                error='Type weak_hash is not published')
    older.check('plain', '$m hash<int,string> = ["a"=>8]; echo $m["a"];', '8')
    client = Client(client.base, client.consumer, client.pkg, client.target)
    restored, _, _ = client.build('weak-values', (FIXTURE / 'main.phs').read_text(), helpers=HELPERS)
    assert observe(restored / 'bin/program') == (0, TRACE, b'')
    print(client.name, 'weak values, weak keys, expiry, partial publication and recovery passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    with tempfile.TemporaryDirectory(prefix='observers-', dir=work) as trial:
        for runner, san in clients(work, Path(trial)):
            with tempfile.TemporaryDirectory(dir=runner.base) as folder:
                check(runner, san, Path(folder))
