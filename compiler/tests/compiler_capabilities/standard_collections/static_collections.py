"""Cross-unit static collection initialization, nested ownership and edited defaults."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from modules import generated
from run import ROOT


def verify(program):
    for count in range(4):
        expected = (0, b'227!782|227!782|227!782', b'') if not count else (
            1, b'|'.join([b'227!782'] * (count - 1) + [b'227!7']), b'duplicate_initializer_key\n')
        actual = observe(program, *['duplicate'] * count, host_exception=bool(count))
        assert actual == expected, (count, actual, expected)


def staged_inputs(client, sanitized):
    source = r'''
function rename_entry(string &$value):string { $value = "changed"; return "next"; }
function later_error():int { throw new Exception("last value"); }
$name = "original key and retained payload";
$map hash<string,string> = [$name=>$name, rename_entry($name)=>$name];
if ($map["original key and retained payload"] !== "original key and retained payload"
    || $map["next"] !== "changed") { return 61; }
$existing hash<int,int> = [2=>19];
try {
    $existing = [1=>7, 1=>9, 3=>later_error()];
    return 62;
} catch (Exception $failure) {
    if ($failure->get_message() !== "last value" || count($existing)!==1 || $existing[2]!==19) { return 63; }
}
return 0;
'''
    out, _, links = client.build('staged', source)
    assert observe(out / 'bin/program') == (0, b'', b'')
    if sanitized:
        assert observe(client.instrument(out, links, sanitized)) == (0, b'', b'')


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
            staged_inputs(client, sanitized)
            edits(client)
            print(client.name, 'static collection storage and incremental defaults passed', flush=True)
