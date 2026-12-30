"""Qualify PHP boxed captures through a relocated packed-history launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import struct
import subprocess
import sys


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback


CASES = (
    ('lifetime', (0, b'1813dm', b'')),
    ('bad_row', (1, b'12m:2', b'boxed_scalar_kind\n')),
    ('bad_root', (1, b'mcaller', b'boxed_expected_container\n')),
    ('keyed', (0, b'-7:1;-8:2;-9:3;m11:9;16d', b'')),
    ('keyed_failure', (1, b'11:1;d:1', b'boxed_scalar_kind\n')),
    ('text_keyed', (0, b'7:1;first long key from the mixed capture\0tail:2;last:3;m|last|4;16d|'
                       b'first long key from the dynamic capture\0tail', b'')),
    ('text_keyed_failure', (1, b'7:1;d:1:7', b'boxed_scalar_kind\n')),
    ('text_keyed_call', (1, b'callfirst:42;calldrop:42:first', b'division_by_zero\n')),
    ('text_keyed_order', (1, b'ARMd:17', b'boxed_scalar_kind\n')),
)
MODES = (('debug', ()), ('release', ('--release',)))


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(stage, project, mode, flags):
    result = run(stage / 'scpp', 'build', project, *flags)
    assert result.returncode == 0 and not result.stderr, result
    executable = Path(result.stdout.decode().strip())
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not any(manifest['adapters'].values()), manifest
    [archive] = map(Path, manifest['link_inputs'])
    assert archive.parent.parent == stage / 'runtime_2/fields', archive
    assert digest(archive) == archive.stem
    assert digest(archive.parent / 'interface.json') == archive.parent.name
    dependencies = run('readelf', '-d', executable)
    assert dependencies.returncode == 0 and b'[libc.so.6]' in dependencies.stdout, dependencies
    assert b'libc++' not in dependencies.stdout and b'libstdc++' not in dependencies.stdout, dependencies
    return executable, generated


def observe(executable, expected):
    result = run(executable)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


def audit_allocations(work, generated, name, expected, sanitize):
    audit = work / f'{name}_allocations'
    audit.mkdir()
    (audit / 'gen').symlink_to(generated)
    probe = rollback.compile_probe(audit, audit, sanitize)
    if expected[0] == 0:
        count, output = rollback.run(probe, 0)
        assert count > 0 and output == expected[1]
    else:
        result = run(probe)
        assert (result.returncode, result.stdout, result.stderr[:-16]) == expected, result
        count, live = struct.unpack('<qq', result.stderr[-16:])
        assert count > 0 and live == 0, (count, live)
    for ordinal in range(1, count + 1):
        _, output = rollback.run(probe, ordinal)
    if name == 'text_keyed_order':
        # The last acquisition is after ARM and before the intentionally invalid value conversion.
        assert output == expected[1], output
    print(f'{name}: {count} allocation denials retired all owned values.', flush=True)


def qualify(stage, work, sanitize):
    work.mkdir()
    for name, expected in CASES:
        project = work / name
        project.mkdir()
        shutil.copyfile(HERE / f'{name}.phs', project / 'main.phs')
        producer = project / 'producer.phs'
        shutil.copyfile(HERE / 'producer.phs', producer)
        (project / 'module.json').write_text(json.dumps({
            'name': name, 'general_api': True, 'sources': ['main.phs', 'producer.phs'],
        }))
        if name == 'lifetime':
            dump = run('php', HERE / 'dump.php', stage, project)
            assert dump.returncode == 0 and not dump.stderr, dump
        for mode, flags in MODES:
            executable, generated = build(stage, project, mode, flags)
            observe(executable, expected)
            if mode == 'debug' and name in ('lifetime', 'keyed', 'text_keyed', 'text_keyed_failure', 'text_keyed_call', 'text_keyed_order'):
                audit_allocations(work, generated, name, expected, sanitize)
            if name == 'lifetime':
                original = producer.read_text()
                producer.write_text(original.replace('echo "m";', 'echo "M";'))
                edited, _ = build(stage, project, mode, flags)
                observe(edited, (0, b'1813dM', b''))
                pin = digest(edited)
                producer.write_text(original.replace('yield (int)', 'yield ('))
                failure = run(stage / 'scpp', 'build', project, *flags)
                assert failure.returncode and b'producer.phs:' in failure.stderr, failure
                assert digest(edited) == pin
                producer.write_text(original)
                recovered, _ = build(stage, project, mode, flags)
                observe(recovered, expected)
    print('Boxed cursor lifetime, conversion failures and recovery passed in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.sanitize)
