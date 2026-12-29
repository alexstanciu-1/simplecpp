"""Compare installed explicit record and vector casts with native preview."""
import argparse
import json
from pathlib import Path

import check
from removal_check import native_program
from static_check import PROFILES, ROOT, app, build, rejects, transcript


FIXTURES = ROOT/'compiler/tests/fixtures/lowered_ir'
POINT = 'data struct Point { public bool $ok; public float $rate; public vector<string> $names; }'
ROLLBACK = '''$p Point = {ok:true,rate:2.5,names:["a heap-backed record export member"]};
$m mixed = ["prior"=>7];
$d dynamic = ["prior"=>9];
echo "begin|";
$mixed_done = false;
$dynamic_done = false;
try {
    $m = (mixed)$p;
    $mixed_done = true;
    $d = (dynamic)$p;
    $dynamic_done = true;
} finally {
    if (!$mixed_done) echo (int)$m["prior"], (int)$d["prior"];
    else if (!$dynamic_done) echo (int)$d["prior"];
}
$names=$m["names"]; $dynamic_names=$d["names"];
echo (bool)$m["ok"] ? "T" : "F", (float)$d["rate"], (string)$names[0], "|", (string)$dynamic_names[0];
'''
SUCCESS = b'begin|T2.5a heap-backed record export member|a heap-backed record export member'


def published_cases():
    for leaf in ('casts', 'vectors'):
        folder = FIXTURES/f'boxed_record_{leaf}'
        sources = {path.name: path.read_text() for path in sorted(folder.iterdir()) if path.suffix in ('.phs', '.cpp', '.js')}
        main = sources['main.phs']
        if leaf == 'casts':
            # Interface dispatch has its own focused qualification.
            main = main[:main.index('interface ReplyConsumer')] + main[main.index('$p Packet ='):]
        else:
            # Keep source mutation and separately qualify the indexed copy and write lifetimes.
            main = main.replace('echo "["; copyPoint($v); echo "]";\n', '')
            main = main.replace('$v[0]=$b;', '$v=[];')
        yield leaf, sources | {'main.phs': main}


def verify_llvm(sdk, project, mode):
    generated = project/'.scpp'/mode/'compiler/generated'
    receipt = json.loads((generated/'llvm-manifest.json').read_text())
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    fields = sdk/'runtime_2/fields'
    assert all(Path(archive).parent.parent == fields for archive in receipt['link_inputs']), receipt
    assembly = '\n'.join(unit.read_text() for unit in generated.glob('llvm-*.ll'))
    assert 'call i64 @boxed.set(' in assembly and 'from_record' not in assembly
    return generated


def rollback(generated, audit, sanitize):
    audit.mkdir()
    (audit/'gen').symlink_to(generated)
    test = check.rollback.compile_probe(audit, audit, sanitize)
    total, output = check.rollback.run(test, 0)
    assert output == SUCCESS
    preserved = {b'begin|79': 0, b'begin|9': 0}
    for ordinal in range(1, total+1):
        reached, output = check.rollback.run(test, ordinal)
        assert ordinal == reached, (ordinal, reached)
        if output in preserved:
            preserved[output] += 1
        else:
            assert SUCCESS.startswith(output), (ordinal, output)
    mixed, dynamic = preserved.values()
    assert mixed > 0 and dynamic > 0
    print(f'{total} denials, zero live blocks. Prior destination preserved at {mixed} mixed and {dynamic} dynamic cast failures.', flush=True)


def qualify(sdk, preview, work, sanitize):
    work.mkdir()
    for case, sources in (*published_cases(), ('rollback', {'main.phs': ROLLBACK, 'point.phs': POINT})):
        project = work/case
        app(project, sources)
        native = native_program(preview, project, project)
        arguments = ((), ('fail',)) if case != 'rollback' else ((),)
        expected = [transcript(native, args) for args in arguments]
        assert expected[0][0] == (0 if case == 'rollback' else 8), expected
        for mode, flags in PROFILES:
            program = build(sdk, project, flags)
            assert [transcript(program, args) for args in arguments] == expected, (case, mode)
            generated = verify_llvm(sdk, project, mode)
            if case == 'rollback':
                rollback(generated, work/f'{mode}-allocations', sanitize)
                continue
            point = project/'point.phs'
            original = point.read_text()
            old_manifest = (generated/'llvm-manifest.json').read_bytes()
            point.write_text(original.replace('public int $x;', 'public int $x; public hash<int,int> $bad;'))
            rejects(sdk, project, b'Point::$bad', flags)
            assert (generated/'llvm-manifest.json').read_bytes() == old_manifest
            point.write_text(original)
            assert [transcript(build(sdk, project, flags), args) for args in arguments] == expected


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.preview.resolve(), args.work.resolve(), args.sanitize)
