"""Check the published FastCGI inert defaults through the normal installed launcher."""

import argparse
import os
from pathlib import Path
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from support_replay import artifact_record, package_info, write_json
from support_witnesses import standard
from switch_rehearsal import tree


def invoke(*command):
    return subprocess.run(command, env=dict(os.environ, XDEBUG_MODE='off'), capture_output=True, timeout=20)


def build(stage, app, mode, expected, archive_pin):
    flags = ('--release',) if mode == 'release' else ()
    compiled = invoke(stage / 'scpp', 'build', *flags, app)
    assert (compiled.returncode, compiled.stderr) == (0, b''), compiled
    program = Path(os.fsdecode(compiled.stdout.strip()))
    result = invoke(program)
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
    artifact = artifact_record(app, program, mode)
    assert set(artifact['needed']) == {'libfcgi.so.0', 'libc.so.6'}, artifact
    archives = artifact['link_archives']
    assert archive_pin in archives.values() and all(Path(name).is_relative_to(stage) for name in archives), artifact
    return program, artifact


def setup(app, sources, modules):
    app.mkdir()
    write_json(app / 'module.json', dict(name='app', entry='main.phs', general_api=True, sources=list(sources),
               dependencies={'runtime': {'modules': modules}}))
    for name, source in sources.items():
        (app / name).write_text(source)


def verify(stage, work):
    work.mkdir()
    before = tree(stage)
    selected = package_info(stage / 'runtime_2/fcgi')
    archive_pin, = selected['archives']
    modules = standard('independent_modules')
    source, expected = next((source, expected) for module, name, source, expected in modules.cases()
                            if (module, name) == ('fcgi', 'fcgi'))
    original = work / 'original'
    setup(original, {'main.phs': source}, ['fcgi'])

    fields = ('public fcgi_exchange $exchange; public fcgi_listener $listener; '
              'public fcgi_request $request;')
    default = 'struct State { ' + fields + ' public int $revision = 7; }\n'
    replacement = default.replace(' = 7;', ' = 8;')
    invalid = replacement.replace('public int', 'public process_handle $child; public int')
    entry = ('$value State; $snapshot = $value->request; fcgi_close($value->listener); '
             'if ($snapshot->body !== "" || count($snapshot->header_names) !== 0) return 1; '
             'echo $value->revision;\n')
    record = {}
    for mode in ('debug', 'release'):
        _, original_artifact = build(stage, original, mode, expected.encode(), archive_pin)
        app = work / (mode + '-warm')
        sources = {'main.phs': entry, 'state.phs': default}
        setup(app, sources, ['fcgi', 'process'])
        state = app / 'state.phs'
        _, initial = build(stage, app, mode, b'7', archive_pin)
        state.write_text(replacement)
        program, edited = build(stage, app, mode, b'8', archive_pin)
        assert edited['executable'] != initial['executable']
        manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        warm = {path: (path.read_bytes(), path.stat().st_mtime_ns) for path in (program, manifest)}
        state.write_text(invalid)
        flags = ('--release',) if mode == 'release' else ()
        rejected = invoke(stage / 'scpp', 'build', *flags, app)
        assert rejected.returncode == 1 and not rejected.stdout, rejected
        assert b'Inline field requires a zero-argument constructor: process_handle' in rejected.stderr, rejected
        assert all(warm[path] == (path.read_bytes(), path.stat().st_mtime_ns) for path in warm)
        assert invoke(program).stdout == b'8'
        state.write_text(default)
        _, restored = build(stage, app, mode, b'7', archive_pin)
        fresh = work / (mode + '-fresh')
        setup(fresh, sources, ['fcgi', 'process'])
        _, clean = build(stage, fresh, mode, b'7', archive_pin)
        assert initial['llvm_units'] == restored['llvm_units'] == clean['llvm_units']
        record[mode] = dict(original=original_artifact, initial=initial, edited=edited, restored=restored, clean=clean,
                            diagnostic=rejected.stderr.decode())
        print(mode, 'original defaults, ungranted process handle, and incremental recovery passed', flush=True)
    assert tree(stage) == before
    write_json(work / 'report.json', dict(package=selected, profiles=record, unchanged=True))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
