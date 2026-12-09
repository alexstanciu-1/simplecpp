"""Compile a host against the opt-in native model header and emitted object providers."""
import json
from pathlib import Path
import subprocess

from app_namespace_native import invoke, service

ROOT = Path(__file__).resolve().parents[2]


def owner_service(app, out, names):
    return service(app, out, '--ir-cpp', *(name + '()' for name in names))


def publish_owners(app, out, names):
    resident = owner_service(app, out, names)
    try:
        return invoke(resident)
    finally:
        resident.stdin.close()
        resident.wait()


def run_owner_probe(work, flavor, out, name, libraries, memcheck, flags, expected):
    bundle = json.loads((out / 'manifest.json').read_text())
    units = [out / unit for unit in bundle['translation_units'] if unit != 'entry.cpp']
    header, = (out / item for item in bundle['headers'] if Path(item).name == 'native_models.hpp')
    fixture = Path(__file__).with_name(name + '.cpp')
    for compiler, library in libraries.items():
        binary = work / (flavor + '-' + name + '-' + compiler)
        build = subprocess.run([compiler, '-std=c++23', *flags, '-Wall', '-Wextra', '-Werror',
            '-I', ROOT / 'runtime/generated/public', '-I', header.parent, fixture, *units, library,
            '-o', binary], capture_output=True, text=True)
        assert build.returncode == 0, build.stderr
        run = subprocess.run([binary], capture_output=True)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run
        if memcheck:
            check = subprocess.run(['valgrind', '--leak-check=full', '--errors-for-leak-kinds=all',
                '--error-exitcode=99', binary], capture_output=True, text=True)
            assert check.returncode == 0 and 'All heap blocks were freed' in check.stderr, check.stderr
