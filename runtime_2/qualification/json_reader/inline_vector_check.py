"""Qualify active JSON reader cleanup for class-owned vectors of inline authored rows."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from rollback import compile_probe, run as inject


PRIOR = b'row:retained row with heap-backed text:-5|row:saved row with heap-backed text:7|'
ROWS = (
    b'row:first row with heap-backed text:7|',
    b'row:second row with heap-backed text:7|',
    b'row:third row with heap-backed text:7|',
    b'row:fourth row with escaped\0null:7|',
)
COMPLETE = b''.join(reversed(ROWS))
PREFIX = ROWS[1] + ROWS[0]
ROW_ERROR = b' byte 236 at $["items"][2]["note"]: expected string'
SUCCESS = b'mode:0|selected:4:10|kept:4:10|' + COMPLETE + PRIOR
CASES = (
    (0, SUCCESS, b''),
    (0, b'mode:1|' + PREFIX + b':' + ROW_ERROR + b'|kept:2:9|' + PRIOR, b''),
    (0, b'mode:2|' + PREFIX + b': byte 196 at $: trailing non-whitespace after JSON value|kept:2:9|' + PRIOR, b''),
    (1, b'mode:3|' + PREFIX + b'previous:2:9|' + PRIOR, b'rows.json:' + ROW_ERROR + b'\n'),
)
DENIAL = b'JSON decoding cannot stage inline authored cleanup in vector elements'


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=30)


def reader_archive(stage):
    root = stage / 'runtime_2/json-reader'
    publication = json.loads((root / 'module.json').read_text())['publication']
    package = root / publication
    interface = (package / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == publication
    archives = json.loads(interface)['archives']
    assert len(archives) == 1
    return package / (archives[0] + '.a')


def build(stage, app, mode, archive):
    flags = ('--release',) if mode == 'release' else ()
    result = run(stage / 'scpp', 'build', app, *flags)
    assert (result.returncode, result.stderr) == (0, b''), result
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert manifest['format'] == 'scpp-llvm-text-v1' and str(archive) in manifest['link_inputs'], manifest
    assert not any(manifest.get(k) for k in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    return Path(result.stdout.decode().strip()), generated


def observe(binary):
    for count, expected in enumerate(CASES):
        result = run(binary, *(['arg'] * count))
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)


def allocations(app, work, generated, providers):
    work.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, work, True, providers)
        count, stdout = inject(binary, 0)
        assert stdout == SUCCESS and count > 0, (count, stdout)
        allowed = {b'mode:0|' + b''.join(reversed(ROWS[:n])) + b'selected:2:9|' + PRIOR for n in range(5)}
        seen = set()
        for nth in range(1, count + 1):
            reached, stdout = inject(binary, nth)
            assert reached == nth
            if stdout.startswith(b'mode:0|'):
                assert stdout in allowed, (nth, stdout)
                seen.add(stdout)
            else:
                assert stdout in (b'', b'row:saved row with heap-backed text:7|', PRIOR), (nth, stdout)
        assert seen == allowed, seen
        print(f'{work.name}: {count} allocation denials, zero live blocks, completed prefix retired once and prior retained.')
    finally:
        link.unlink()


def verify(stage, work, previous=None, sanitize=False):
    work.mkdir()
    app = work / 'inline-vector'
    app.mkdir()
    source = (HERE / 'inline_cleanup/vector.phs').read_text()
    path = app / 'main.phs'
    path.write_text(source)
    (app / 'module.json').write_text(json.dumps({
        'name': 'inline_vector', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    if previous:
        result = run(previous / 'scpp', 'check', app)
        assert result.returncode == 1 and DENIAL in result.stderr, result
    archive = reader_archive(stage)
    providers = sorted((stage / 'json-reader-build/library-llvm').glob('*.ll'))
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        observe(binary)
        if sanitize:
            assert providers
            allocations(app, work / mode, generated, providers)
        print(f'{mode}: growth, late row error, trailing-byte rollback and cursor unwind passed.')

    nested = ('data class OtherLink { public readonly int $value; }\n'
              'data struct Other { public ?OtherLink $link = null; public function __destruct() {} }\n')
    nested += source.replace('public readonly int $weight', 'public readonly Other $nested; public readonly int $weight')
    for rejected in (source.replace('data class Rows', 'data struct Rows'), nested):
        path.write_text(rejected)
        result = run(stage / 'scpp', 'build', app)
        assert result.returncode == 1 and DENIAL in result.stderr, result
    path.write_text(source)
    observe(build(stage, app, 'debug', archive)[0])
    print(f'JSON-only manifest used detached reader {archive.parent.name}. Inline parent and nested owner denial checks recovered.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path, help='staged SDK after publishing the pull reader')
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous-stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(),
           args.previous_stage.resolve() if args.previous_stage else None, args.sanitize)
