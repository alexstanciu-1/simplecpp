"""Compile the UI and Webview fixtures on a matching SDK-free publication, or run with installed providers."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from database_desktop_native import verify_website

root = Path(__file__).resolve().parents[2]
fixtures = root / 'compiler/tests/fixtures/resource_modules'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('module', choices=('ui', 'webview'))
parser.add_argument('--compile-only', action='store_true')
parser.add_argument('--build', type=Path, default=root / 'build/clang')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
build = args.build.resolve()


def check(mode, manifest, work):
    out = work / mode
    subprocess.run([args.php, root / 'compiler/tools/lowered_ir.php', mode, manifest, out], check=True)
    units = sorted(out.rglob('*.cpp'))
    if mode == 'llvm':
        bridge = (out / 'runtime_bindings.cpp').read_text()
        publication = json.loads((root / f'runtime/metadata/{args.module}_publication.json').read_text())
        for operation in publication['operations']:
            assert '::' + operation['native'] + '(' in bridge, operation['native']
        for unit in sorted(out.rglob('*.ll')):
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
            units.append(unit)
        if not args.compile_only:
            native = root / 'compiler/05_backend/emit_llvm/native'
            units.extend(native / file for file in ('entry.cpp', 'cleanup.cpp', 'errors.cpp', 'packs.cpp'))
    objects = []
    for index, unit in enumerate(units):
        obj = out / f'unit{index}.o'
        subprocess.run([args.clang, '-std=c++23', '-stdlib=libc++', '-O2', '-I', root / 'runtime/generated/public',
                        '-c', unit, '-o', obj], check=True)
        objects.append(obj)
    if args.compile_only:
        return
    families = ('webview', 'ui') if args.module == 'webview' else ('ui',)
    libraries = [build / f'libscpp_{family}.a' for family in families]
    libraries.append(build / 'libscpp_runtime.a')
    for family in families:
        libraries.extend(sorted((build / f'{family}-deps').glob('*.so')))
    app = out / 'app'
    subprocess.run([args.clang, '-stdlib=libc++', *objects, *libraries, '-o', app], check=True)
    command = ['xvfb-run', '-a', 'dbus-run-session', '--', app]
    if args.module == 'ui':
        subprocess.run(command, cwd=out, check=True, timeout=40)
    else:
        shutil.copytree(fixtures / 'assets', out / 'assets')
        verify_website(out, command)


with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    shutil.copyfile(fixtures / ('window.phs' if args.module == 'ui' else 'desktop.phs'), work / 'main.phs')
    manifest = work / 'module.json'
    manifest.write_text(json.dumps({'name': 'desktop', 'general_api': True, 'sources': ['main.phs'],
                                   'dependencies': {'runtime': {'modules': [args.module]}}}))
    with ThreadPoolExecutor(max_workers=3) as pool:
        jobs = [pool.submit(check, mode, manifest, work) for mode in ('current-cpp', 'cpp', 'llvm')]
        for job in jobs:
            job.result()
