"""Cross-unit static collection initialization, nested ownership and edited defaults."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from modules import generated
from run import ROOT


def verify(program):
    actual = observe(program)
    assert actual == (0, b'227!782|227!782|227!782', b''), actual


def edits(client):
    source = 'echo count(Store::$items); if (count(Store::$items)) { echo Store::$items[0]; }'
    for index, (seed, value, expected) in enumerate(((7, '[SEED]', b'17'), (19, '[SEED]', b'119'),
                                                   (19, '[]', b'0'), (7, '[SEED]', b'17'))):
        helper = f'const int SEED = {seed}; class Store {{ public static vector<int> $items = {value}; }}'
        out, _, _ = client.build('edit', source, helpers=[('store.phs', helper)])
        fresh, _, _ = client.build(f'fresh-{index}', source, helpers=[('store.phs', helper)])
        assert observe(out / 'bin/program') == observe(fresh / 'bin/program') == (0, expected, b''), (index, value)
        assert generated(fresh) and generated(fresh) == generated(out), (index, value)
        _, report, _ = client.build('edit', source, helpers=[('store.phs', helper)])
        assert not report['rebuilt'] and not report['native'].get('linked'), report


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    fixture = ROOT / 'compiler/tests/fixtures/lowered_ir/hash_nested_fields'
    with tempfile.TemporaryDirectory(prefix='statics-', dir=work) as trial:
        for client, sanitized in clients(work, Path(trial)):
            out, _, links = client.build('nested', (fixture / 'main.phs').read_text(), modules=['numeric'],
                                          helpers=[('static_tables.phs', (fixture / 'static_tables.phs').read_text())])
            verify(out / 'bin/program')
            if sanitized:
                verify(client.instrument(out, links, sanitized))
            edits(client)
            print(client.name, 'static collection storage and incremental defaults passed', flush=True)
