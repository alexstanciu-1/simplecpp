"""Replay the frozen process fixture through a selected installed Runtime 2 process module."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


ROOT = Path(__file__).resolve().parents[3]
FROZEN = ROOT / 'compiler/tests/fixtures/lowered_ir/process_module'
CASES = (
    ((), 0, b'A\0B|a b;*|problem|127', b''),
    (('closed-child',), 1, b'', b'carrier_no_value\n'),
    (('absent-channel', 'extra'), 1, b'', b'carrier_no_value\n'),
)
FAILED_CAST = r'''
$child process_handle = process_start("/bin/sh", ["-c", "printf prior-managed-destination-longer-than-inline; exit 23"], "", 0);
$wait bool = process_wait($child);
$prior process_output = (process_output)process_result($child);
$closed bool = process_close($child);
if (!$wait || !$closed) { return 1; }
try { $prior = (process_output)process_result($child); }
finally { echo $prior->stdout_text, "|", $prior->exit_code; }
'''


def verify(stage, work, native):
    work.mkdir()
    project = work / 'frozen process'
    shutil.copytree(FROZEN, project, ignore=shutil.ignore_patterns('module.sources.json'))
    (work / 'fixture-php').symlink_to(shutil.which('php8.5'))
    (work / 'worker.php').symlink_to(stage / 'compiler/host/fragment_worker.php')
    launcher = stage / 'scpp'

    def run(*command, expected=(0, b'', b'')):
        observed = subprocess.run(command, cwd=work, env=os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'},
                                  capture_output=True, timeout=15)
        assert (observed.returncode, observed.stdout, observed.stderr) == expected, (command, observed)

    cast = work / 'failed cast'
    cast.mkdir()
    config = json.loads((project / 'module.json').read_bytes()) | {'name': 'failed_process_output_cast'}
    (cast / 'module.json').write_text(json.dumps(config) + '\n')
    (cast / 'main.phs').write_text(FAILED_CAST)
    run(launcher, 'check', project)
    run(launcher, 'check', cast)

    invalid = work / 'wrong cast payload'
    invalid.mkdir()
    (invalid / 'module.json').write_text(json.dumps(config | {'name': 'wrong_process_output_cast'}))
    (invalid / 'main.phs').write_text('''function result_word(): result<int> { return 1; }
$bad = (process_output)result_word();
''')
    denial = subprocess.run([launcher, 'check', invalid], cwd=work, capture_output=True, timeout=15)
    assert denial.returncode == 1 and not denial.stdout, denial
    assert b'Cast to process_output requires result<process_output>' in denial.stderr, denial
    package = stage / 'runtime_2/process'
    generation = package / json.loads((package / 'module.json').read_bytes())['publication']
    interface = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == generation.name
    archives = {generation / (digest + '.a') for digest in json.loads(interface)['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        for args, *expected in CASES:
            run(launcher, 'run', project, *flags, '--', *args, expected=tuple(expected))
        run(launcher, 'run', cast, *flags, expected=(
            1, b'prior-managed-destination-longer-than-inline|23', b'carrier_no_value\n'))
        manifest = json.loads((project / f'.scpp/{profile}/compiler/generated/llvm-manifest.json').read_bytes())
        assert archives <= set(map(Path, manifest['link_inputs'])), manifest
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest

    if native is not None:
        for args, *expected in CASES:
            run(native, *args, expected=tuple(expected))
    print(f'Frozen process and failed checked cast passed in Debug and Release with {generation.name}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
