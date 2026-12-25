"""Build the RT1 native subset without an SDK, authored headers or archives.

Run after the root build has generated the physical headers.
    python3 -B compiler/tests/compiler_capabilities/release/native_core.py WORK
"""
from pathlib import Path
import argparse
import os
import shlex
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[4]
NATIVE = Path('compiler/05_backend/native')
LLVM = NATIVE.parent / 'emit_llvm/native'
SDK = Path('runtime_next/string')
PUBLIC = Path('runtime/generated/public')
SOURCES = [LLVM / 'owners.cpp', LLVM / 'integer_error.cpp', SDK / 'boot.cpp',
           Path('runtime/src/ownership/owner_access.cpp')]
HEADERS = [
    LLVM / 'integer_error.hpp', LLVM / 'buffer_bytes.inc', LLVM / 'inline_lifetime.inc',
    NATIVE / 'exact_owner.hpp', LLVM / 'exact_owners.inc', LLVM / 'general_owners.inc', NATIVE / 'owner_support.hpp', NATIVE / 'callable_support.hpp',
    NATIVE / 'compact_buffer.hpp', NATIVE / 'inline_buffer.hpp', NATIVE / 'buffer_range.hpp',
    SDK / 'boot.hpp', SDK / 'storage.hpp', PUBLIC / 'scpp/owner_access.hpp',
    *(PUBLIC / 'scpp/detail' / name for name in
      ['physical_storage.hpp', 'vector_application_storage.hpp', 'shared_vector_storage.hpp', 'collection_operations.hpp']),
]


def check(work):
    work.mkdir(parents=True)
    for path in SOURCES + HEADERS:
        (work / path).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(ROOT / path, work / path)
    probe = Path(__file__).with_suffix('.cpp')
    shutil.copyfile(probe, work / probe.name)
    env = dict(os.environ, TMPDIR=str(work))
    env.pop('CPATH', None)

    def run(*cmd):
        return subprocess.run(cmd, check=True, cwd=work, text=True, env=env, stdout=subprocess.PIPE).stdout

    flags = ['clang++', '-std=c++23', '-stdlib=libc++', '-O1', '-I', PUBLIC, '-I', NATIVE, '-I', SDK]
    objects = []
    closure = set()
    for path in SOURCES:
        obj = path.stem + '.o'
        run(*flags, '-fPIC', '-MMD', '-c', path, '-o', obj)
        deps = (work / (path.stem + '.d')).read_text().replace('\\\n', ' ')
        closure.update((work / p).resolve().relative_to(work) for p in shlex.split(deps)[1:])
        objects.append(obj)
    if closure != set(SOURCES + HEADERS):
        raise RuntimeError(f'Unexpected physical dependency change: {closure ^ set(SOURCES + HEADERS)}')

    # Resolve references between native units before checking all remaining imports.
    # A standalone link also rejects unexpected strong imports with unfamiliar names.
    run('ld', '-r', *objects, '-o', 'core.o')
    imports = run('nm', '-u', '-C', 'core.o')
    (work / 'imports.txt').write_text(imports)
    if any(name in imports for name in ('scpp', 'fn_Q_', 'g_buffer_', 'g_element_')):
        raise RuntimeError(f'Unresolved project dependency in native core:\n{imports}')
    run(*flags, '-shared', '-Wl,-z,defs', 'core.o', '-o', 'core.so')
    run(*flags, probe.name, 'core.o', '-o', 'probe')
    run('./probe')
    print(f'{len(objects)} native objects, {len(HEADERS)} physical headers, isolated link and callbacks passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    check(parser.parse_args().work.resolve())
