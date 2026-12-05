"""Executable-relative source locations and PHP byte helpers from a relocated application."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as temporary:
    work = Path(temporary)
    package = work / "first package"
    source = package / "src"
    source.mkdir(parents=True)
    (package / "module.json").write_text(json.dumps({"name": "relocation", "entry": "src/main.phs"}))
    (source / "main.phs").write_text('echo __FILE__, "\\n", helper();')
    nested = source / "nested"
    nested.mkdir()
    helper = nested / "other.phs"
    body = r'''function helper():string {
        if (ord("") !== 0 || ord(chr(-1)) !== 255 || ord(chr(256)) !== 0) { return "byte"; }
        if (strrev("a\0" . chr(255)) !== chr(255) . "\0a") { return "reverse"; }
        if (str_rot13("NaZz-\0" . chr(255)) !== "AnMm-\0" . chr(255)) { return "rotate"; }
        if (chop(" a \n") !== " a" || chop("xx..", ".") !== "xx") { return "trim"; }
        return __DIR__ . "|" . __file__;
    }'''
    helper.write_text(body)
    native = package / 'bin'
    bundle = work / 'cpp'
    config = work / 'toolchain.json'
    config.write_text(json.dumps({'cxx': 'clang++', 'flags': ['-std=c++23', '-stdlib=libc++',
        '-I', str(ROOT/'runtime/generated/public')], 'cache': str(ROOT/'build/clang/native-qualification')}))
    cmd = ['php', ROOT/'compiler/main.php', 'build', package, ROOT/'build/clang/native-layout/facts.json',
           bundle, native, config]
    llvm = '--llvm' in sys.argv
    if llvm:
        _, php, clang, facts, archive = sys.argv[1:]
        cmd = [sys.executable, ROOT/'compiler/tools/llvm/native_build.py', bundle, native, archive,
               '--project', package, '--facts', facts, '--php', php, '--clang', clang]
    env = dict(os.environ, XDEBUG_MODE='off')
    def compile_project():
        return subprocess.run(cmd, capture_output=True, text=True, env=env)
    def verify(root):
        actual = subprocess.check_output([work/'launcher'], cwd=work, text=True)
        assert actual == f"{root}/src/main.phs\n{root}/src/nested|{root}/src/nested/other.phs", actual
    built = compile_project()
    assert built.returncode == 0, built.stderr
    if llvm:
        assert json.loads(built.stdout)['compiled_objects'] == 3, built.stdout
    (work/'launcher').symlink_to(native/'program')
    verify(package)
    helper.write_text(body.replace('__file__', '__MISSING__'))
    assert 'Unknown constant' in compile_project().stderr
    verify(package)
    helper.write_text(body)
    built = compile_project()
    assert built.returncode == 0, built.stderr
    verify(package)
    if llvm:
        restored = json.loads(built.stdout)
        assert not restored['objects'] and not restored['linked'], restored
        # Rebuild from the persisted IR in a different output directory through the resident worker.
        alternate = package / 'other' / 'native'
        native_only = [sys.executable, ROOT/'compiler/tools/llvm/native_build.py', bundle, alternate, archive,
                       '--clang', clang, '--resident', '--jobs', '2', '--compile-flag=-O2']
        run = subprocess.run(native_only, input='build\nbuild\n', text=True, capture_output=True, check=True, env=env)
        fresh, repeated = map(json.loads, run.stdout.splitlines())
        assert fresh['compiled_objects'] == 3 and not repeated['objects'] and not repeated['linked'], run.stdout
        assert subprocess.check_output([alternate/'program']) == subprocess.check_output([native/'program'])
        original_entry = (source / 'main.phs').read_text()
        helper.write_text('function helper():string {return "ok";}')
        (source / 'main.phs').write_text('echo helper();')
        removed = json.loads(compile_project().stdout)
        assert removed['compiled_objects'] == 2 and removed['linked'], removed
        assert subprocess.check_output([work/'launcher']) == b'ok'
        checkpoint = json.loads((native/'native-state.json').read_text())['state']
        assert len(checkpoint['objects']) == 2, checkpoint
        helper.write_text(body)
        (source / 'main.phs').write_text(original_entry)
        restored = json.loads(compile_project().stdout)
        assert restored['compiled_objects'] == 3 and restored['linked'], restored
        verify(package)
        native = package / 'nested output' / 'bin'
        native.parent.mkdir()
        (package / 'bin').rename(native)
        cmd[3] = native
        changed = json.loads(compile_project().stdout)
        assert changed['objects'] == ['<source-root>'] and changed['linked'], changed
        (work/'launcher').unlink()
        (work/'launcher').symlink_to(native/'program')
        verify(package)
    relocated = work / 'moved package'
    package.rename(relocated)
    (work/'launcher').unlink()
    (work/'launcher').symlink_to(relocated/native.relative_to(package)/'program')
    verify(relocated)
    generated = ''.join(unit.read_text() for unit in bundle.rglob('*.ll' if llvm else '*.cpp'))
    assert str(package) not in generated and (llvm or '"src/nested/other.phs"' in generated)
