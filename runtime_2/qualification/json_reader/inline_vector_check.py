"""Qualify active JSON reader cleanup for vectors of inline authored rows."""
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
TAIL_ERROR = b' byte 192 at $["tail"]: expected number'
SUCCESS = b'mode:0|selected:4:10|kept:4:10|' + COMPLETE + PRIOR
CASES = (
    (0, SUCCESS, b''),
    (0, b'mode:1|' + PREFIX + b':' + ROW_ERROR + b'|kept:2:9|' + PRIOR, b''),
    (0, b'mode:2|' + PREFIX + b': byte 196 at $: trailing non-whitespace after JSON value|kept:2:9|' + PRIOR, b''),
    (1, b'mode:3|' + PREFIX + b'previous:2:9|' + PRIOR, b'rows.json:' + ROW_ERROR + b'\n'),
    (0, b'mode:4|' + PREFIX + b':' + TAIL_ERROR + b'|kept:2:9|' + PRIOR, b''),
)
DENIAL = b'JSON decoding cannot stage inline authored cleanup in vector elements'
ROOT_DENIAL = b'JSON tree decoding cannot defer authored child cleanup'
ROOT_PRIOR = b'root:2:9|' + PRIOR
ROOT_INCOMING = b'root:4:10|' + COMPLETE
ROOT_SUCCESS = (ROOT_PRIOR + b'mode:0|' + PRIOR + ROOT_INCOMING
                + b'selected:4:10|kept:4:10|' + ROOT_INCOMING)
ROOT_CASES = (
    (0, ROOT_SUCCESS, b''),
    (0, ROOT_PRIOR + b'mode:1|' + PREFIX + b':' + ROW_ERROR + b'|kept:2:9|' + ROOT_PRIOR, b''),
    (0, ROOT_PRIOR + b'mode:2|' + PREFIX + b': byte 196 at $: trailing non-whitespace after JSON value|kept:2:9|' + ROOT_PRIOR, b''),
    (1, ROOT_PRIOR + b'mode:3|' + PREFIX + b'previous:2:9|' + ROOT_PRIOR, b'rows.json:' + ROW_ERROR + b'\n'),
    (0, ROOT_PRIOR + b'mode:4|' + PREFIX + b':' + TAIL_ERROR + b'|kept:2:9|' + ROOT_PRIOR, b''),
)
INLINE_SUCCESS = b'mode:0|' + PRIOR + b'selected:4:10|kept:4:10|' + COMPLETE
INLINE_CASES = ((0, INLINE_SUCCESS, b''), *CASES[1:])
NAMED_SUCCESS = b'mode:0|' + PRIOR + b'retained:10|' + COMPLETE * 2 + b'selected:4:10|kept:4:10|' + COMPLETE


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


def observe(binary, cases=CASES):
    for count, expected in enumerate(cases):
        result = run(binary, *(['arg'] * count))
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)


def allocations(app, work, generated, providers, success=SUCCESS, *, authored=False):
    work.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, work, True, providers)
        count, stdout = inject(binary, 0)
        assert stdout == success and count > 0, (count, stdout)
        before = ROOT_PRIOR + b'mode:0|' if authored else b'mode:0|'
        kept = b'selected:2:9|' + (ROOT_PRIOR if authored else PRIOR)
        allowed = {before + b''.join(reversed(ROWS[:n])) + kept for n in range(len(ROWS) + 1)}
        setup = {b'', b'row:saved row with heap-backed text:7|', PRIOR}
        if authored:
            # The decoder can publish a complete temporary before a destination copy fails.
            allowed.add(before + ROOT_INCOMING + kept)
            setup.add(ROOT_PRIOR)
        seen = set()
        for nth in range(1, count + 1):
            reached, stdout = inject(binary, nth)
            assert reached == nth
            if stdout.startswith(before):
                assert stdout in allowed, (nth, stdout)
                seen.add(stdout)
            else:
                assert stdout in setup, (nth, stdout)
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

    inline = source.replace('data class Rows', 'data struct Rows')
    path.write_text(inline)
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        observe(binary, INLINE_CASES)
        if sanitize:
            allocations(app, work / f'inline-{mode}', generated, providers, INLINE_SUCCESS)
        print(f'{mode}: temporary inline result transferred its vector and preserved the target on failure.')

    take = '        take($previous, $error, $ok) = read_rows($incoming);'
    retained = '''        $retained = read_rows($incoming);
        take($previous, $error, $ok) = $retained;
        take($again, $error, $again_ok) = $retained;
        if (!$again_ok) return 9;
        if (count($again->items) !== 4 || $again->tail !== 10) return 9;
        echo "retained:", $again->tail, "|";'''
    path.write_text(inline.replace(take, retained, 1))
    observe(build(stage, app, 'debug', archive)[0], ((0, NAMED_SUCCESS, b''),))

    nested = ('data class OtherLink { public readonly int $value; }\n'
              'data struct Other { public ?OtherLink $link = null; public function __destruct() {} }\n')
    nested += source.replace('public readonly int $weight', 'public readonly Other $nested; public readonly int $weight')
    path.write_text(nested)
    result = run(stage / 'scpp', 'build', app)
    assert result.returncode == 1 and DENIAL in result.stderr, result
    authored = inline.replace(
        '    public readonly int $tail;',
        '''    public readonly int $tail;

    public function __destruct() { echo "root:", count($this->items), ":", $this->tail, "|"; }''',
    )
    path.write_text(authored)
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        observe(binary, ROOT_CASES)
        if sanitize:
            allocations(app, work / f'authored-{mode}', generated, providers, ROOT_SUCCESS, authored=True)
        print(f'{mode}: authored root delivery, reverse row rollback and prior destination passed.')

    path.write_text(authored.replace('    public readonly int $tail;',
                                     '    public readonly vector<int> $extra;\n    public readonly int $tail;'))
    result = run(stage / 'scpp', 'check', app)
    assert result.returncode == 1 and ROOT_DENIAL in result.stderr, result
    path.write_text(source)
    observe(build(stage, app, 'debug', archive)[0])
    print(f'JSON-only manifest used detached reader {archive.parent.name}. Inline root and retained result controls passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path, help='staged SDK after publishing the pull reader')
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous-stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(),
           args.previous_stage.resolve() if args.previous_stage else None, args.sanitize)
