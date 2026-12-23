"""Run production and pinned SDK position indexes after publishing numeric support."""
import json
from pathlib import Path
import sys
import tempfile

from census import compile_one
from fields import clients
from modules import generated
from position_cases import cases
from run import FLAGS, ROOT, TARGETS, execute

NUMERIC = ('numeric',)
# A throwing construction must release an earlier successful observer exactly once.
EXTRA = '''
function slot(vector<int> $input):int {
    $observed = index_positions($input, index_strategy::hash);
    return $observed->find(14) ?? -1;
}
function makeIds():vector<int> { $a vector<int> = [7,14]; return $a; }
$copy = index_positions(makeIds(),index_strategy::direct,32);
if (($copy->find(14) ?? -1) !== 1 || slot(makeIds()) !== 1) { return 16; }
$empty vector<int> = [];
$zero = index_positions($empty,index_strategy::direct,0);
if (isset($zero->find(9))) { return 17; }
for ($i=0; $i<5; $i++) {
    $loopIds vector<int> = [8,2];
    $idx = index_positions($loopIds,index_strategy::hash);
    if (($idx->find(8) ?? -1) !== 0) { return 18; }
    if ($i < 3) { continue; }
    break;
}
'''
FAILURES = [('duplicate_index_id', '[7,7]', 'hash'),
            ('duplicate_index_id', '[7,7]', 'direct'),
            ('index_direct_budget_exceeded', '[1,2]', 'direct,7')]
DENIED = ['$ids[] = 9;', '$ids[0]=42;', '$ids->clear();']


def program(flavor):
    source = cases(flavor == 'phs')
    return source.replace('\nreturn 0;', EXTRA + '\nreturn 0;') if flavor == 'phs' else source


def ordinary(trial, target):
    base = trial / ('ordinary-' + target)
    base.mkdir()
    config = base/'config.json'
    config.write_text(json.dumps(dict(cxx='clang++', cache=str(base/'cache'),
                                      flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')])))
    for flavor in ('cpp', 'phs'):
        observed = compile_one(ROOT, ROOT/'build/clang', config, base/flavor, program(flavor), target, flavor, NUMERIC)
        assert observed == ['run', 0, '', ''], (target, flavor, observed)
    print(target, 'ordinary position indexes passed', flush=True)


def installed(client, sanitized):
    for flavor in ('cpp', 'phs'):
        out, _, links = client.build(flavor, program(flavor), suffix=flavor, modules=NUMERIC)
        execute(out/'bin/program', '')
        if sanitized:
            client.sanitize(out, links, sanitized, '')
        source = program(flavor)
        original = generated(out)
        changed = source.replace('index_strategy::hash', 'index_strategy::direct', 1)
        out, _, _ = client.build(flavor, changed, suffix=flavor, modules=NUMERIC)
        execute(out/'bin/program', '')
        assert generated(out) != original
        client.build(flavor, source.replace('index_strategy::hash', '0', 1),
                     suffix=flavor, modules=NUMERIC, error='index_strategy')
        recovered, _, _ = client.build(flavor, source, suffix=flavor, modules=NUMERIC)
        execute(recovered/'bin/program', '')
        assert generated(recovered) == original
    init = '$ids vector<int> = [7,8]; $index = index_positions($ids, index_strategy::hash);'
    for mutation in DENIED:
        client.build('unstable', init + mutation, error='stable ID storage')
    for i, (message, ids, args) in enumerate(FAILURES):
        code = init + f'$other vector<int> = {ids}; $bad = index_positions($other, index_strategy::{args});'
        out, _, _ = client.build(f'fail{i}', code)
        execute(out/'bin/program', message, True)
    print(client.name, 'position indexes and construction failures passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='positions-', dir=work))
    print(trial, flush=True)
    for target in TARGETS:
        ordinary(trial, target)
    for client, sanitized in clients(work, trial):
        installed(client, sanitized)
