"""Check authored text startup and retirement through ordinary installed LLVM 2."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from support_replay import artifact_record
from support_witnesses import horizontal_observations


def process(argv, **kwargs):
    result = subprocess.run(argv, capture_output=True, timeout=30, **kwargs)
    return result.returncode, result.stdout, result.stderr


def built(sdk, app, mode):
    status, stdout, stderr = process([sdk / 'scpp', 'build', app, *(['--release'] if mode == 'release' else [])])
    assert status == 0 and not stderr, (app, mode, status, stdout, stderr)
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    for package in map(Path, receipt['link_inputs']):
        assert package.is_relative_to(sdk / 'runtime_2') and package.suffix == '.a', package
        assert hashlib.sha256(package.read_bytes()).hexdigest() == package.stem, package
    executable = Path(os.fsdecode(stdout.strip()))
    provider = '@runtime_2/text'
    text_pin = receipt.get('runtime_text_archive')
    installed_indexes = (sdk / 'compiler/generated').glob('text-*.O2.native.json')
    if mode == 'release' and provider in receipt['sources'] and any(installed_indexes):
        assert text_pin and text_pin['format'] == 'runtime2-text-elf-sections-O2-v1', receipt
        archives = artifact_record(app, executable, mode)['link_archives']
        archive = sdk / 'compiler/generated' / f"text-{text_pin['sha256']}.a"
        assert archives.get(str(archive)) == text_pin['sha256'], archives
    else:
        assert text_pin is None, receipt
    return executable, generated, receipt


def observe(generated, receipt, trial):
    trial.mkdir()
    units = []
    for unit in receipt['sources'].values():
        text = (generated / unit).read_text()
        text, count = re.subn(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', r'\1 sanitize_address {', text, flags=re.M)
        assert count == len(re.findall(r'^define ', text, re.M)), unit
        witness = trial / unit
        witness.write_text(text)
        units.append(witness)
    executable = trial / 'observe'
    command = ['clang', '-Wno-override-module', '-fsanitize=address,undefined', *units, HERE / 'observe.c',
               *receipt['link_inputs'], '-Wl,--wrap=malloc,--wrap=free', '-o', executable]
    status, stdout, stderr = process(command)
    assert (status, stdout, stderr) == (0, b'', b''), (status, stdout, stderr)
    env = dict(os.environ)
    env.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')
    env.pop('SCPP_STARTUP_DENY', None)
    return executable, env


def verify(sdk, work):
    work.mkdir(parents=True)
    fault = work / 'fault'
    fault.mkdir()
    for name in ('main.phs', 'module.json', 'provider.phs', 'peer.phs'):
        shutil.copyfile(HERE / name, fault / name)
    caps = HERE.parents[2] / 'compiler/tests/compiler_capabilities/run.py'
    cases = runpy.run_path(str(caps))
    original = work / 'owned_strings'
    original.mkdir()
    cases['stage_fixture']('owned_strings', original)
    expected, _ = horizontal_observations('owned_strings', cases)
    success = (b'entry|first long global includes \x00\xc3\xa9|second long nullable global \x00text|'
               b'finally|changed first global is heap-backed|owner|changed first global is heap-backed|')
    for mode in ('debug', 'release'):
        executable, _, _ = built(sdk, original, mode)
        for args, status, stdout, stderr in expected:
            assert process([executable, *args]) == (status, stdout, stderr), (mode, args)
        executable, generated, receipt = built(sdk, fault, mode)
        assert process([executable]) == (0, success, b'')
        assert process([executable, 'arg']) == (1, success, b'entry failure\n')
        sources = {key: (generated / unit).read_text() for key, unit in receipt['sources'].items()}
        assert not any('@llvm.global_ctors' in text or '@llvm.global_dtors' in text for text in sources.values())
        entry = sources[receipt['entry']]
        assert re.findall(r'call i64 @fn_Q_startup_[^\n]*_ns_\d+_(\w+)\(\)', entry) == ['last', 'first', 'second']
        executable, env = observe(generated, receipt, work / (mode + '-allocator'))
        assert process([executable], env=env) == (0, success, b'+01|+02|+03|+04|+05|-02|-03|-04|-05|-01|')
        assert process([executable, 'arg'], env=env) == (
            1, success, b'+01|+02|+03|+04|+05|-02|+06|-03|-04|-05|-01|entry failure\n-06|')
        for ordinal, progress in enumerate((b'!01|', b'+01|!02|-01|', b'+01|+02|!03|-02|-01|'), 1):
            attempt = process([executable], env=env | {'SCPP_STARTUP_DENY': str(ordinal)})
            assert attempt == (1, b'', progress + b'allocation_failed\n'), (mode, ordinal, attempt)
        print(f'{mode} matched {len(expected)} original cases and normal, failed-entry, and three denied-startup traces.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
