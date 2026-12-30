"""Trace the ordinary Wide link for the unchanged PHP shell_exec fixture."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
EXPECTED = b'arg|literal stdout|A\0B|empty|16386'
PIPE_IMPORTS = {'popen', 'fread', 'ferror', 'pclose'}
PROXY = '''
import json, os, sys
with open(os.environ['RT1_TRACE'], 'a') as trace:
    trace.write(json.dumps([os.getcwd(), sys.argv[1:]]) + '\\n')
clang = os.environ['RT1_CLANG']
os.execv(clang, [clang, *sys.argv[1:]])
'''


def run(*args, **options):
    return subprocess.run(args, capture_output=True, check=True, timeout=30, **options).stdout


def selected(sdk, alias):
    root = sdk / 'runtime_2' / alias
    pin = json.loads((root / 'module.json').read_bytes())['publication']
    interface = root / pin / 'interface.json'
    contents = interface.read_bytes()
    assert hashlib.sha256(contents).hexdigest() == pin
    metadata = json.loads(contents)
    [digest] = metadata['archives']
    archive = interface.with_name(digest + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return pin, metadata, archive


def undefined(path):
    return {line.split()[0].split(b'@', 1)[0].decode()
            for line in run('nm', '-P', '--undefined-only', path).splitlines() if line.strip()}


def link(sdk, work, case, app, mode, flags, expected, clang, env, process, fields, export):
    trace = work / f'{case}-{mode}.jsonl'
    program = Path(os.fsdecode(run(sdk / 'scpp', 'build', app, *flags, env=env | {'RT1_TRACE': str(trace)}).strip()))
    executed = subprocess.run([program], capture_output=True, check=True, timeout=10)
    assert (executed.stdout, executed.stderr) == (EXPECTED, b'inherited stderr\n' if expected else b'')
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert {Path(path) for path in manifest['link_inputs']} == {process, fields}, manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    assert not any(manifest['adapters'].values()) and 'private_worker_pin' not in manifest
    assert 'private_cooperative_pin' not in manifest
    commands = [json.loads(line) for line in trace.read_bytes().splitlines()]
    assert all(not any(arg.endswith(('.c', '.cpp', '.cxx', '.cc')) for arg in args) for _, args in commands)
    compile_jobs = [args for _, args in commands if '-c' in args]
    assert compile_jobs and all(args[args.index('-x') + 1] == 'ir' for args in compile_jobs)
    [(cwd, original)] = [(cwd, args) for cwd, args in commands if '-o' in args
                         and (Path(cwd) / args[args.index('-o') + 1]).resolve() == program.resolve()]
    objects = [Path(cwd) / arg for arg in original if arg.endswith('.o')]
    object_imports = [undefined(obj) for obj in objects]
    assert sum(export in imports for imports in object_imports) == int(expected)
    assert all(not imports & PIPE_IMPORTS for imports in object_imports)
    replay = work / f'{case}-{mode}.relinked'
    map_path = work / f'{case}-{mode}.map'
    args = original.copy()
    args[args.index('-o') + 1] = str(replay)
    run(clang, *args, '-Xlinker', '-Map', '-Xlinker', map_path, cwd=cwd)
    assert replay.read_bytes() == program.read_bytes()
    inclusion = map_path.read_text().split('Merging program properties', 1)[0]
    members = {archive: re.findall(r'^' + re.escape(str(archive)) + r'\(([^)]+)\)', inclusion, re.M)
               for archive in (process, fields)}
    shell = hashlib.sha256(b'shell.phs').hexdigest() + '.o'
    assert members[process] == ([shell] if expected else []) and not members[fields], members
    imports = undefined(program)
    assert imports & PIPE_IMPORTS == (PIPE_IMPORTS if expected else set())
    assert not any(name.startswith(('_Z', '__cxa_', 'pthread_')) for name in imports if name != '__cxa_finalize')
    assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', program)) == [b'libc.so.6']
    ir = (generated / manifest['sources']['shell_probe/main.phs']).read_bytes()
    assert (b'@' + export.encode() + b'(' in ir) == expected
    assert b'@popen(' not in ir
    native_imports, text_imports = [], []
    if expected:
        member = work / shell
        member.write_bytes(run('ar', 'p', process, shell))
        assert export.encode() in run('nm', '-g', '--defined-only', member)
        member_imports = undefined(member)
        assert member_imports & PIPE_IMPORTS == PIPE_IMPORTS
        native_imports = sorted(member_imports & imports)
        text_imports = sorted(member_imports - imports)
        assert text_imports and all(name.startswith('r2.Q_local_73646b74657874_') for name in text_imports)
        defined = {line.split()[0].decode() for obj in objects
                   for line in run('nm', '-g', '-P', '--defined-only', obj).splitlines() if line.strip()}
        assert set(text_imports) <= defined
    print(json.dumps(dict(case=case, mode=mode, llvm_jobs=len(compile_jobs), members=members[process],
                          process_os_imports=native_imports, process_text_imports=text_imports,
                          executable_sha=hashlib.sha256(program.read_bytes()).hexdigest())),
          flush=True)


def qualify(stage, work, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'relocated SDK', symlinks=True))
    for name in ('process', 'process-rss-build', 'publish_process_peak_rss.php'):
        (sdk / name).rename(work / ('parked-' + name))
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    pin, meta, process = selected(sdk, 'process')
    _, _, fields = selected(sdk, 'fields')
    export = meta['functions'][r'process\shell_output']['symbol']
    print(json.dumps(dict(publication=pin, archive=process.stem, export=export,
                          members=run('ar', 't', process).decode().splitlines())), flush=True)
    tools = work / 'tools'
    tools.mkdir()
    proxy = tools / 'clang'
    proxy.write_text('#!' + sys.executable + '\n' + PROXY)
    proxy.chmod(0o755)
    env = dict(os.environ, PATH=str(tools) + os.pathsep + os.environ['PATH'], XDEBUG_MODE='off', LC_ALL='C', RT1_CLANG=clang)
    for case, expected in (('process', True), ('control', False)):
        app = work / case
        app.mkdir()
        shutil.copyfile(HERE / 'module.json', app / 'module.json')
        if expected:
            shutil.copyfile(HERE / 'main.phs', app / 'main.phs')
        else:
            (app / 'main.phs').write_text(r'echo "arg|literal stdout|A\0B|empty|16386";')
        for mode, flags in (('debug', []), ('release', ['--release'])):
            link(sdk, work, case, app, mode, flags, expected, clang, env, process, fields, export)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    clang = shutil.which('clang')
    if not clang:
        parser.error('clang executable not found')
    qualify(args.stage.resolve(), args.work.resolve(), clang)
