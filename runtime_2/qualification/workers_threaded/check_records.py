"""Qualify the installed pool's canonical vectors of inline scalar records."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

from check import FIXTURE, run


def preview_sources():
    root = FIXTURE.parents[2] / 'compiler/tests/fixtures/lowered_ir/parallel_segments'
    source = (root / 'main.phs').read_text()
    worker = (root / 'worker.phs').read_text()
    before = source.split('try {\n', 1)[0]
    offer = source.split('    if ($offset >= 41) {\n', 1)[1].split('    if ($offset >= 38)', 1)[0]
    room = source.split('    if ($offset >= 11) {\n', 1)[1].split('    if ($offset === 10)', 1)[0]
    finally_block = source[source.rindex('} finally {'):]
    plain = worker.split('struct Room {', 1)[1].split('function inspect_rates', 1)[0]
    nested = worker.split('struct Offer {', 1)[1].split('function update_offer_rows', 1)[0]
    return (before + 'try {\n    if ($offset >= 41) {\n' + offer
            + '    if ($offset >= 11) {\n' + room + finally_block,
            'struct Room {' + plain + 'struct Offer {' + nested)


def check(stage, work):
    stage = Path(shutil.copytree(stage, work / 'installation', symlinks=True))
    run(['php8.5', stage / 'publish_text.php'])
    run(['php8.5', stage / 'publish_worker_probe.php', '--activate'])
    (stage / 'workers').rename(work / 'removed-sources')
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='consumer', general_api=True, entry='main.phs',
        sources=['main.phs', 'worker.phs'], dependencies={'runtime': {'modules': ['numeric']}})))
    source = app / 'main.phs'
    worker = app / 'worker.phs'
    build = ['php8.5', stage / 'scpp', 'build', app]
    product = app / '.scpp/debug/compiler/native/program'
    main_text, worker_text = preview_sources()
    source.write_text(main_text)
    worker.write_text(worker_text)
    run(build)
    preview = [
        (11, 0, b'23:32/2:23:2|4:7/2:2', b''),
        (12, 1, b'/2:2:2|4:7/2:2', b'Overlapping read and write segments\n'),
        (13, 1, b'/2:23:2|4:7/2:2', b'Segment index\n'),
        (41, 0, b'11:22/11:2:20|4:7/2:3', b''),
        (42, 1, b'/2:2:20|4:7/2:3', b'Overlapping read and write segments\n'),
        (43, 1, b'/11:2:20|4:7/2:3', b'Segment index\n'),
    ]
    for mode in ('sleep', 'active'):
        for count, code, stdout, stderr in preview:
            result = run([product, *['arg'] * count], check=False, env={'SCPP_MT_WAIT': mode})
            assert (result.returncode, result.stdout, result.stderr) == (code, stdout, stderr), result
        print(f'{mode}: six unchanged Room and Offer preview cases', flush=True)

    shutil.copyfile(FIXTURE / 'record_batches.phs', source)
    shutil.copyfile(FIXTURE / 'record_batches_worker.phs', worker)
    run(build)
    outcomes = [
        (1, b'1:99|5:20|true:true|false|7', b'Overlapping read and write segments\n'),
        (1, b'1:99|7:20|true:true|false|7', b'Segment index\n'),
        (0, b'2:7|7:22|false:false|true|7', b''),
    ]
    for mode in ('sleep', 'active'):
        for count, expected in enumerate(outcomes):
            result = run([product, *['arg'] * count], check=False, env={'SCPP_MT_WAIT': mode})
            assert (result.returncode, result.stdout, result.stderr) == expected, result
        print(f'{mode}: mixed-field stride, repeated grants, alias conflict and prior result', flush=True)
    generated = app / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert len(manifest['link_inputs']) == 1
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

    worker.write_text('')
    for text, diagnostic in (
        ('struct Bad {public string $s;} function f(segment<Bad> $r):int{return 0;}',
         b'Segment requires isolated inline elements'),
        ('struct R {public int $x;} function f(read_segment<R> $r):int{$r[0]->x=7;return 0;}',
         b'Cannot write through a read-only segment'),
        ('struct R {public int $x;} function f(read_hash_segment<R,int> $r):int{return 0;}',
         b'Caller job requires a supported vector or integer hash segment'),
    ):
        source.write_text(text)
        result = run(build, check=False)
        assert result.returncode and diagnostic in result.stderr, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-installed-record-segments-') as name:
        check(args.stage.resolve(), Path(name))
