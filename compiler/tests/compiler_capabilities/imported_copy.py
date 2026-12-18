"""Compile one grouped program for the enabled handle providers and exercise both backends."""
from concurrent.futures import ThreadPoolExecutor
from contextlib import nullcontext
import json
from pathlib import Path
import subprocess
import sys
import tempfile

fixtures = Path(__file__).resolve().parent
root = fixtures.parents[2]
sys.path.insert(0, str(fixtures.parent))
from database_desktop_native import private_database

php, clang, archive, *modules = sys.argv[1:]
build = Path(archive).parent
common = (fixtures / 'imported_copy.phs').read_text()


def verify(mode):
    output = work / mode
    if mode == 'native':
        output.mkdir()
        units = [fixtures / 'desktop_release.cpp']
    else:
        emit = [php, root / 'compiler/tools/lowered_ir.php', mode, manifest, output]
        subprocess.run(emit, check=True)
        units = sorted(output.rglob('*.cpp'))
        if mode == 'llvm':
            units += sorted(output.rglob('*.ll'))
        # Both emitters use the same native segment implementation.
        if mode == 'llvm' or 'ui' in modules:
            units.append(build / 'libscpp_llvm_support.a')
    libs = [build / f'libscpp_{m}.a' for m in modules]
    deps = [lib for m in modules for lib in sorted((build / f'{m}-deps').glob('*.so'))]
    app = output / 'run'
    subprocess.run([clang, '-std=c++23', '-stdlib=libc++', '-Wl,--gc-sections', '-I',
                    root / 'runtime/generated/public', *units, *libs, archive, *deps, '-o', app], check=True)
    if mode == 'native':
        result = subprocess.run(['xvfb-run', '-a', app], cwd=work, timeout=30)
        assert result.returncode == 73, result.returncode
    return app


with tempfile.TemporaryDirectory(prefix='scpp-copy-') as tmp:
    work = Path(tmp)
    # Neither emitter may discover the other's generated C++ units or the database files.
    source_dir = work / 'source'
    source_dir.mkdir()
    manifest = source_dir / 'module.json'
    manifest.write_text(json.dumps({'entry': 'main.phs', 'general_api': True,
                                    'dependencies': {'runtime': {'modules': modules}}}))
    main = source_dir / 'main.phs'
    if 'mysqli' in modules:
        start = '$db=new mysqli(); $id=1; $s mysqli_stmt=$db->prepare("SELECT ?"); '
        bind = '$ok=$s->bind_param("i",$id); '
        for copy in ('$alias=$s;', '$alias=retained($s);'):
            for body in (copy + bind, bind + copy):
                main.write_text(common + start + body + 'return 0;')
                rejected = subprocess.run([php, root / 'compiler/tools/lowered_ir.php', 'cpp',
                                           manifest, work / 'invalid'], capture_output=True, text=True)
                assert rejected.returncode and 'must stay confined' in rejected.stderr, rejected.stderr
    source = common + ''.join((fixtures / f'imported_copy_{m}.phs').read_text() for m in modules)
    main.write_text(source.replace('@SOCKET@', str(work / 'db.sock')) + 'return 0;')
    modes = ['cpp', 'llvm']
    if 'ui' in modules:
        modes.append('native')
    with ThreadPoolExecutor(len(modes)) as pool:
        apps = pool.map(verify, modes)
        display = ['xvfb-run', '-a', 'dbus-run-session', '--'] if 'ui' in modules else []
        with private_database(work) if 'mysqli' in modules else nullcontext():
            for mode, app in zip(modes, apps):
                if mode != 'native':
                    subprocess.run([*display, app], cwd=work, timeout=30, check=True)
