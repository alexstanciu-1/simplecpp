"""Qualify packed-history dynamic moves through the installed launcher."""

import argparse
import json
from pathlib import Path
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import rollback
from support_replay import artifact_record


MAIN = """
$source dynamic = [7, "an independently owned heap string in the incoming table"];
$peer = $source;
$out dynamic = [11, "a different heap string in the previous destination"];
$old = $out;
try {
    $out = deliver(INPUT, cli_argc() === 2);
}
catch (Exception $failure) {echo $failure->get_message(),":";}
finally {echo (int)$out[0],":",(int)$old[0],":",(int)$peer[0],"|";}
SELF
replace_peer($out);
$source = [33];
echo (int)$out[0],":",(int)$old[0],":",(int)$peer[0],":",(int)$source[0];
"""

PEER = """
function deliver(dynamic $value, bool $fail):dynamic {
    try {return OUTPUT;}
    finally {
        echo "F";
        if ($fail) throw new Exception("cancel");
        $guard dynamic = [42];
        if ((int)$guard[0] !== 42) throw new Exception("guard");
    }
}
function replace_peer(dynamic &$box):void {$box[0] = 9;}
"""

SUCCESS = b'F7:11:7|9:11:9:33'
CANCEL = b'Fcancel:11:11:7|9:9:7:33'
MODES = (('debug', ()), ('release', ('--release',)))


def fixture(work, name, main, peers=None):
    app = work / name
    app.mkdir()
    sources = {'main.phs': main, **(peers or {})}
    manifest = dict(name='app', entry='main.phs', general_api=True, sources=list(sources),
                    dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(manifest))
    for file, text in sources.items():
        (app / file).write_text(text)
    return app


def execute(executable, arguments=()):
    result = subprocess.run([executable, *arguments], capture_output=True, timeout=30)
    return result.returncode, result.stdout, result.stderr


def build(stage, path, mode, flags):
    result = subprocess.run([stage / 'scpp', 'build', path, *flags], capture_output=True, timeout=60)
    assert (result.returncode, result.stderr) == (0, b''), (path, result)
    executable = Path(result.stdout.decode().strip())
    artifact_record(path, executable, mode)
    return executable


def allocation_probe(work, app, mode, sanitize, subject_argument):
    audit = work / f'{app.name}-{mode}-{subject_argument or "normal"}'
    audit.mkdir()
    (audit / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize, subject_argument=subject_argument)
    expected = SUCCESS if subject_argument is None else CANCEL
    count, output = rollback.run(probe, 0)
    assert count > 0 and output == expected, (audit, count, output)
    return count, [rollback.run(probe, nth)[1] for nth in range(1, count + 1)]


def verify_recovery(stage, work, app):
    peer = app / 'peer.phs'
    original = peer.read_text()
    edited = original.replace('$box[0] = 9;', '$box[0] = 10;')
    assert edited != original
    peer.write_text(edited)
    program = build(stage, app, 'debug', ())
    assert execute(program) == (0, b'F7:11:7|10:11:10:33', b'')
    emitted = app / '.scpp/debug/compiler/generated/llvm-manifest.json'
    warm = {path: path.read_bytes() for path in (program, emitted)}

    peer.unlink()
    rejected = subprocess.run([stage / 'scpp', 'build', app], capture_output=True, timeout=30)
    assert (rejected.returncode, rejected.stdout) == (1, b'') and b'peer.phs' in rejected.stderr, rejected
    assert all(path.read_bytes() == contents for path, contents in warm.items())
    peer.write_text(original)
    restored = build(stage, app, 'debug', ())
    fresh = fixture(work, 'fresh', (app / 'main.phs').read_text(), {'peer.phs': original})
    clean = build(stage, fresh, 'debug', ())
    assert execute(restored) == execute(clean) == (0, SUCCESS, b'')
    assert artifact_record(app, restored, 'debug')['llvm_units'] == artifact_record(fresh, clean, 'debug')['llvm_units']


def verify(stage, work, sanitize):
    comparisons = {}
    for name in ('move', 'copy'):
        if name == 'move':
            main = MAIN.replace('INPUT', 'move($source)').replace('SELF', '$out = move($out);')
            peer = PEER.replace('OUTPUT', 'move($value)')
        else:
            main = MAIN.replace('INPUT', '$source').replace('SELF', '')
            peer = PEER.replace('OUTPUT', '$value')
        comparisons[name] = fixture(work, name, main, {'peer.phs': peer})

    generic = fixture(work, 'generic', """
        $source dynamic = [2];
        $alias = $source;
        $output = transport<dynamic>(move($source));
        $output[0] = 4;
        echo (int)$alias[0];
    """, {'peer.phs': 'function transport<T>(T $input):T where T:Movable {return move($input);}'})
    denial = fixture(work, 'moved_read', '$source dynamic = [1]; $next = move($source); echo (int)$source[0];')
    for mode, flags in MODES:
        executable = build(stage, generic, mode, flags)
        assert execute(executable) == (0, b'4', b'')
        rejected = subprocess.run([stage/'scpp', 'build', denial, *flags], capture_output=True, timeout=30)
        assert (rejected.returncode, rejected.stdout) == (1, b'') and b'Value may already be moved: source' in rejected.stderr, rejected

        for app in comparisons.values():
            executable = build(stage, app, mode, flags)
            assert execute(executable) == (0, SUCCESS, b'')
            assert execute(executable, ('cancel',)) == (0, CANCEL, b'')
        for scenario in (None, 'cancel'):
            moved = allocation_probe(work, comparisons['move'], mode, sanitize, scenario)
            copied = allocation_probe(work, comparisons['copy'], mode, sanitize, scenario)
            assert moved == copied, (mode, scenario, moved, copied)
            later = b'F7:11:7|' if scenario is None else b'Fcancel:11:11:7|'
            assert set(moved[1]) == {b'', b'F11:11:7|', later}, (mode, scenario, moved)
            print(f'{mode} {scenario or "normal"}: move and copy each made {moved[0]} allocation requests. '
                  'Every denial left no live blocks. A failed delivery preserved the prior destination.', flush=True)
    verify_recovery(stage, work, comparisons['move'])


if __name__ == '__main__':
    assert __debug__
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    args.work.mkdir()
    verify(args.stage.resolve(), args.work.resolve(), args.sanitize)
