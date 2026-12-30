"""Isolate and exercise the RT2 physical member after generating runtime headers.

python3 -B compiler/tests/compiler_capabilities/rt2/native/check.py WORK [--sanitize]
"""
import argparse
import os
from pathlib import Path
import shlex
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[5]
NATIVE = Path('compiler/05_backend/native')
SOURCE = NATIVE.parent / 'emit_llvm/native/sparse_buffer.cpp'
PUBLIC = Path('runtime/generated/public')
SDK = Path('sdk')
HEADERS = ['compact_buffer', 'inline_buffer', 'buffer_range', 'buffer_record', 'sparse_owner', 'sparse_buffer']
DETAIL = ['collection_operations', 'shared_vector_storage', 'vector_application_storage']


def check(work, public, sanitize):
    files = {path: ROOT / path for path in [SOURCE, *(NATIVE / (name + '.hpp') for name in HEADERS)]}
    for name in DETAIL:
        path = Path('scpp/detail') / (name + '.hpp')
        files[PUBLIC / path] = public / path
    files[SDK / 'scpp/detail/buffer_boot.hpp'] = ROOT / 'runtime_next/string/storage.hpp'
    files[SDK / 'boot.hpp'] = ROOT / 'runtime_next/string/boot.hpp'
    work.mkdir(parents=True)
    for path, source in files.items():
        (work / path).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(source, work / path)
    shutil.copyfile(Path(__file__).with_name('storage.cpp'), work / 'storage.cpp')
    env = dict(os.environ, TMPDIR=str(work))
    for name in ['CPATH', 'CPLUS_INCLUDE_PATH']:
        env.pop(name, None)

    def run(*cmd):
        return subprocess.run(cmd, check=True, cwd=work, text=True, env=env, stdout=subprocess.PIPE).stdout

    flags = ['clang++', '-std=c++23', '-stdlib=libc++', '-O1', '-Wall', '-Wextra', '-Werror',
             '-I', PUBLIC, '-I', NATIVE]
    if sanitize:
        flags.extend(['-fsanitize=address,undefined', '-fno-sanitize-recover=all'])
    # The checkout member binds the failure hook supplied by packs.cpp.
    # A missing SDK must not silently introduce high-level string dependencies.
    if not sanitize:
        run(*flags, '-c', SOURCE, '-o', 'checkout.o')
        imports = run('nm', '-u', '-C', 'checkout.o')
        names = [line.split(' U ')[-1] for line in imports.splitlines() if 'scpp' in line]
        if names != ['scpp_buffer_failure']:
            raise RuntimeError(f'Unexpected checkout imports: {names}')
    flags.extend(['-I', SDK])
    run(*flags, '-fPIC', '-MMD', '-c', SOURCE, '-o', 'sparse.o')
    deps = (work / 'sparse.d').read_text().replace('\\\n', ' ')
    closure = {(work / path).resolve().relative_to(work) for path in shlex.split(deps)[1:]}
    if closure != set(files):
        raise RuntimeError(f'Unexpected physical dependencies: {closure ^ set(files)}')
    imports = run('nm', '-u', '-C', 'sparse.o')
    (work / 'imports.txt').write_text(imports)
    if any(name in imports for name in ['scpp', 'fn_Q_', 'g_buffer_', 'g_element_']):
        raise RuntimeError(f'Unresolved project dependency:\n{imports}')
    if not sanitize:
        run(*flags, '-shared', '-Wl,-z,defs', 'sparse.o', '-o', 'sparse.so')
    run(*flags, 'storage.cpp', 'sparse.o', '-o', 'probe')
    print(run('./probe'), end='')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--public', type=Path, default=ROOT / PUBLIC)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    check(args.work.resolve(), args.public.resolve(), args.sanitize)
