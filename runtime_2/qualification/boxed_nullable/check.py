"""Qualify PHP nullable scalar input to packed-history boxes."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
sys.path[:0] = [str(HERE.parent), str(HERE.parents[2] / 'compiler/tests/compiler_capabilities/standard_collections')]
import rollback
from boxed_conversions import program as full_conversions


NULLABLE = b'-32768|false|-0|false:|true|2:true|managed optional content with binary\0tail|'
CONVERSIONS = (
    (0, b'-71-71-71-41-71-71true', b''),
    (1, b'1:8', b'integer_cast_out_of_range\n'),
    (1, b'', b'boxed_scalar_kind\n'),
    (1, b'13', b'boxed_container_family_conversion\n'),
)


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def require_output(binary, expected):
    for count, result in enumerate(expected):
        seen = run(binary, *(['arg'] * count))
        assert (seen.returncode, seen.stdout, seen.stderr) == result, (count, seen)


def project(work, name, source, helper=False):
    path = work / name
    path.mkdir()
    sources = ['main.phs']
    if helper:
        sources.append('producer.phs')
        shutil.copyfile(HERE / 'producer.phs', path / 'producer.phs')
    (path / 'main.phs').write_text(source)
    (path / 'module.json').write_text(json.dumps({
        'name': name, 'general_api': True, 'sources': sources,
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    return path


def build(launcher, app, mode):
    flags = ('--release',) if mode == 'release' else ()
    seen = run(launcher, 'build', *flags, app)
    assert seen.returncode == 0 and not seen.stderr, seen
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    return Path(seen.stdout.decode().strip())


def qualify(stage, work, native, native_conversions, sanitize):
    work.mkdir()
    launcher = stage / 'scpp'
    full = project(work, 'full_conversions', full_conversions())
    nullable = project(work, 'boxed_nullable', (HERE / 'main.phs').read_text(), helper=True)
    require_output(native, ((0, NULLABLE, b''),))
    require_output(native_conversions, CONVERSIONS)
    for mode in ('debug', 'release'):
        require_output(build(launcher, full, mode), CONVERSIONS)
        require_output(build(launcher, nullable, mode), ((0, NULLABLE, b''),))

    fault = project(work, 'nullable_rollback', (HERE / 'rollback.phs').read_text(), helper=True)
    build(launcher, fault, 'debug')
    audit = work / 'audit'
    audit.mkdir()
    (audit / 'gen').symlink_to(fault / '.scpp/debug/compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize)
    total, output = rollback.run(probe, 0)
    success = b'begin|committed|1:managed optional content with binary\0tail'
    assert output == success, output
    outcomes = [rollback.run(probe, ordinal)[1] for ordinal in range(1, total + 1)]
    assert b'begin|1:prior' in outcomes, outcomes
    assert all(value in (b'', b'begin|1:prior', b'begin|committed|1:') for value in outcomes), outcomes
    print(f'Unchanged conversions and nullable carriers matched native. All {total} denials released every allocation.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('stage', 'work', 'native', 'native_conversions'):
        parser.add_argument(name, type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve(), args.native_conversions.resolve(), args.sanitize)
