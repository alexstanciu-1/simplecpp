"""Qualify synchronous lexical predicates and the audited capture-free inputs."""

import argparse
import json
import os
from pathlib import Path
import shutil

from check_nullable_int import PROFILES, REPORT, build, observe, reject, run
from check_nullable_map import snapshot


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'inline_filters'
TEXT = b'heap-backed counted\x00inline predicate text'
EXPECTED = (
    b'visit:2|visit:0|visit:7|' * 2 + b'D0|D7|D2|owner retired|',
    b'visit:4|visit:0|visit:9|' * 2 + b'first|last|',
    b'visit:1|visit:0|visit:2|' * 2 + b'visit:1|visit:-3|prior|' + TEXT + b'|2|',
)
VISITS = b''.join(f'visit:{number}|'.encode() for number in range(1, 12))
PRESERVED = b'state:1|prior:99:' + TEXT + b'|'
COMMITTED = b'arm|' + VISITS + b'commit|state:11|'


def observe_rows(program, expected=EXPECTED):
    for index, output in enumerate(expected):
        observe(program, output, *(['row'] * index))


def verify_rollback(program, probe):
    def allocate(ordinal):
        env = dict(os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal))
        observed = run(program, 'allocate', 'allocate', 'allocate', env=env)
        reached, denied, live = REPORT.unpack(observed.stderr[-REPORT.size:])
        return observed, observed.stderr[:-REPORT.size], reached, denied, live

    success, stderr, count, denied, live = allocate(0)
    assert (success.returncode, success.stdout, stderr, denied, live) == (0, COMMITTED, b'', 0, 0), success
    visits = set()
    for ordinal in range(1, count + 1):
        failure, stderr, reached, denied, live = allocate(ordinal)
        assert (failure.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failure
        assert reached >= ordinal and denied > 0, failure
        if failure.stdout:
            assert failure.stdout.startswith(b'arm|') and failure.stdout.endswith(PRESERVED), failure
            prefix = failure.stdout.removeprefix(b'arm|').removesuffix(PRESERVED)
            assert VISITS.startswith(prefix), failure
            visits.add(prefix.count(b'|'))
    assert any(visit > 1 for visit in visits), visits
    return count


def verify_ir(app, mode, receipt, units):
    manifest = json.loads(receipt)
    entry = units[manifest['entry']]
    for name, argument_type in (
        ('test_inline_owner_filter', b'ptr'),
        ('test_inline_identity_filter', b'i64'),
        ('test_inline_text_filter', b'ptr'),
    ):
        prefix = b'@fn_Q_lambda_' + name.encode().hex().encode() + b'_'
        for index in (b'0', b'1'):
            signature = prefix + index + b'(' + argument_type + b' '
            assert b'define internal { i64, i64 } ' + signature in entry
            assert b'call { i64, i64 } ' + signature in entry
    generated = app / '.scpp' / mode / 'compiler/generated'
    for name in manifest['sources'].values():
        verified = run('opt-18', '-passes=verify', '-disable-output', generated / name)
        assert (verified.returncode, verified.stderr) == (0, b''), verified


def verify_recovery(sdk, work, mode, flags, app, program, entry, units):
    provider = app / 'predicates.phs'
    original = provider.read_text()
    edited = original.replace("'visit:'", "'edited:'")
    provider.write_text(edited)
    assert build(sdk, app, flags) == program
    changed = tuple(output.replace(b'visit:', b'edited:') for output in EXPECTED)
    observe_rows(program, changed)
    edited_snapshot = snapshot(app, mode)
    assert edited_snapshot[1][entry] == units[entry]
    product = program.read_bytes()
    provider.write_text(edited.replace('function positive_for_filter(', 'function renamed_for_filter('))
    rejected = run(sdk / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'positive_for_filter' in rejected.stderr, rejected
    assert program.read_bytes() == product and snapshot(app, mode) == edited_snapshot
    observe_rows(program, changed)
    provider.write_text(original)
    observe_rows(build(sdk, app, flags))
    fresh = work / f'{mode}-fresh'
    shutil.copytree(FIXTURE, fresh)
    observe_rows(build(sdk, fresh, flags))
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == units


def verify_denials(sdk, work):
    node = 'class Node {public int $n = 1;} $items vector<Node> = [new Node()]; '
    sequence = b'sequence_filter requires a canonical scalar vector or hash'
    reject(sdk, work / 'mapped', node + 'sequence_map($items,fn(Node $node):int => $node->n);',
           b'sequence_map requires a canonical scalar vector or hash')
    reject(sdk, work / 'php-alias', node + 'array_filter($items,fn(Node $node):bool => $node->n>0);',
           b'array_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'shared-hash-value',
           'class Node {public int $n = 1;} $items hash<Node,string> = ["key"=>new Node()]; '
           'keyed_filter($items,fn(Node $node):bool => $node->n>0);',
           b'keyed_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'escaping-borrow',
           '$visits=0; $filter function<bool()> = function() use (&$visits):bool { $visits += 1; return $visits > 0; };',
           b'Owned callable cannot erase a borrowed environment')
    reject(sdk, work / 'nullable-int',
           '$items vector<?int> = [null]; sequence_filter($items,fn(?int $word):bool => isset($word));', sequence)
    reject(sdk, work / 'implicit-receiver',
           'class Node {public int $n = 1; public function select(vector<Node> $items):int {'
           'return count(sequence_filter($items,fn(Node $node):bool => $node->n > $this->n));}}',
           b'Unavailable lexical capture transport for sequence_filter')


def verify_capture_transport(sdk, app, flags):
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'name': 'captured_filters', 'sources': ['main.phs'], 'general_api': True}))
    declarations = """
        class Item {
            public int $qty;
            public function __construct(int $qty) { $this->qty=$qty; }
        }
        class Rule {
            public int $minimum;
            public function __construct(int $minimum) { $this->minimum=$minimum; }
            public function accepts(int $qty):bool { return $qty >= $this->minimum; }
        }
        $minimum=2;
        $read=fn():int=>$minimum;
        $minimum=9;
        if ($read() !== 2) { return 1; }
    """
    sources = [declarations]
    for element, items, quantity in (
        ('int', '[1,2,3]', '$item'),
        ('Item', '[new Item(1),new Item(2),new Item(3)]', '$item->qty'),
    ):
        for mode, prefix, comparison in (
            ('empty', '', '2'),
            ('word', '$minimum=2;', '$minimum'),
            ('counter', '$minimum=2; $visits=0;', '$minimum'),
            ('owner_copy', '$rule=new Rule(2);', '$rule->minimum'),
            ('owner_borrow', '$rule=new Rule(2);', '$rule->minimum'),
            ('method', '$rule=new Rule(2);', None),
        ):
            for local in (False, True):
                parameter = f'{element} $item'
                predicate = f'{quantity}>={comparison}' if comparison else f'$rule->accepts({quantity})'
                if mode == 'counter':
                    callback = f'function({parameter}) use ($minimum,&$visits):bool {{++$visits;return {predicate};}}'
                elif mode == 'owner_borrow':
                    callback = f'function({parameter}) use (&$rule):bool {{return {predicate};}}'
                else:
                    callback = f'fn({parameter}):bool=>{predicate}'
                expected = 'count($kept) === 2 && $kept[0] === $items[1] && $kept[1] === $items[2]'
                prefix_local = ''
                if local:
                    prefix_local = f'$keep={callback};'
                    if mode in ('owner_copy', 'method'):
                        prefix_local += '$rule=new Rule(9);'
                    elif mode == 'owner_borrow':
                        prefix_local += '$rule=new Rule(3);'
                        expected = 'count($kept) === 1 && $kept[0] === $items[2]'
                    callback = '$keep'
                visits = 'if ($visits !== 3) { return false; }' if mode == 'counter' else ''
                name = f'filter_{element}_{mode}_{"local" if local else "inline"}'
                sources.append(f"""
                    function {name}():bool {{
                        $items vector<{element}> = {items};
                        {prefix}{prefix_local}
                        $kept=collection_filter($items,{callback});
                        {visits}
                        return {expected};
                    }}
                    if (!{name}()) {{ echo '{name}'; return 2; }}
                """)
    (app / 'main.phs').write_text('\n'.join(sources) + "echo 'captures passed';")
    observe(build(sdk, app, flags), b'captures passed')


def verify(sdk, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled
    verify_denials(sdk, work)
    for mode, flags in PROFILES:
        verify_capture_transport(sdk, work / f'{mode}-captured', flags)
        app = work / f'{mode}-warm'
        shutil.copytree(FIXTURE, app)
        program = build(sdk, app, flags)
        observe_rows(program)
        receipt, units = snapshot(app, mode)
        verify_ir(app, mode, receipt, units)
        count = verify_rollback(program, probe)
        verify_recovery(sdk, work, mode, flags, app, program, json.loads(receipt)['entry'], units)
        print(f'{mode}: shared values, identity keys, and text records passed. {count} allocation denials '
              'left zero live blocks. Warm and fresh LLVM matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
