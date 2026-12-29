"""Qualify named and capture-free owned callables borrowing a canonical text vector."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess


HERE = Path(__file__).resolve().parent
PROFILES = (('debug', ()), ('release', ('--release',)))
REPORT = struct.Struct('@NNN')
EXPECTED = (b'first:initial heap-backed text\x00with counted tail|-2|'
            b'second:changed heap-backed text past inline storage|-3|reject|caught|'
            b'last:restored heap-backed text after failed callback|-3|integer:29|')


def run(*command, env=None):
    return subprocess.run(command, capture_output=True, timeout=30, env=env)


def observe(program, probe, *arguments):
    result = run(program, *arguments, env=dict(
        os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT='0',
    ))
    assert (result.returncode, result.stdout, result.stderr[:-REPORT.size]) == (0, EXPECTED, b''), result
    allocations, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
    assert allocations and not denied and not live, result
    return allocations


def verify_ir(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not any(manifest['adapters'].values()), manifest

    sources = manifest['sources']
    entry = manifest['entry']
    readers_unit = Path(entry).with_name('readers.phs').as_posix()
    caller = (generated / sources[entry]).read_text()
    readers = (generated / sources[readers_unit]).read_text()
    assert 'define { i64, i64 } @fn_read_words(ptr %p0)' in readers

    # Both paths forward the projection of the retained caller's actual Input field.
    field_arguments = re.findall(r'@fn_read_selected\(ptr %s\d+, ptr (%v\d+), i64 %v\d+\)', caller)
    assert len(field_arguments) == 4, field_arguments
    for argument in field_arguments:
        assert f'{argument} = getelementptr %r_Input,' in caller
    relay = caller.split('define { i64, i64 } @fn_read_selected(', 1)[1].split('\n}', 1)[0]
    assert '@fn_read_words(ptr %p1)' in relay
    assert re.search(r'call \{ i64, i64 \} %call\.\d+\.target\(ptr %p1, ptr %v\d+\)', relay), relay
    adapters = re.findall(r'^define internal \{ i64, i64 \} @fn_Q_named_\w+\(ptr %p0, ptr %p1\) \{\n(.*?)\n\}',
                          caller, re.M | re.S)
    adapter, = [unit for unit in adapters if '@fn_read_words' in unit]
    assert adapter.count(' = call ') == 1 and '@fn_read_words(ptr %p0)' in adapter, adapter

    lambdas = re.findall(r'^define internal \{ i64, i64 \} @fn_Q_lambda_\w+\(ptr %p0, ptr %p1\) \{\n(.*?)\n\}',
                         caller, re.M | re.S)
    lambda_body, = [unit for unit in lambdas if '@fn_read_words' in unit]
    assert '@fn_read_words(ptr %p0)' in lambda_body, lambda_body

    for filename in sources.values():
        verified = run('opt-18', '-passes=verify', '-disable-output', generated / filename)
        assert verified.returncode == 0, verified


def reject(stage, project, source, diagnostic=b'Unsupported scalar lowering'):
    project.mkdir()
    (project / 'module.json').write_text('{"entry":"main.phs","general_api":true,"sources":["main.phs"]}\n')
    (project / 'main.phs').write_text(source)
    result = run(stage / 'scpp', 'build', project)
    assert result.returncode == 1 and diagnostic in result.stderr, result


def verify(stage, work):
    app = work / 'text-reader'
    app.mkdir(parents=True)
    for name in ('main.phs', 'readers.phs', 'module.json'):
        shutil.copyfile(HERE / name, app / name)
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled

    for mode, flags in PROFILES:
        built = run(stage / 'scpp', 'build', app, *flags)
        assert (built.returncode, built.stderr) == (0, b''), built
        program = Path(built.stdout.decode().strip())
        owned = observe(program, probe)
        direct = observe(program, probe, 'direct')
        anonymous = observe(program, probe, 'capture-free', 'reader')
        assert owned == direct == anonymous, (owned, direct, anonymous)
        verify_ir(app, mode)
        print(f'{mode}: direct, named and capture-free readonly borrows match, {owned} allocations each, zero live blocks.', flush=True)

    reject(stage, work / 'byte-reader',
           'function read(const vector<byte> &$x):int {return count($x);} '
           '$v vector<byte> = [(byte)7]; $op function<int(const vector<byte>&)> = read(...); echo $op($v);')
    reject(stage, work / 'text-result',
           'function read(const vector<string> &$x):string {return $x[0];} '
           '$v vector<string> = ["word"]; $op function<string(const vector<string>&)> = read(...); echo $op($v);')
    reject(stage, work / 'bool-result',
           'function read(const vector<string> &$x):bool {return count($x) > 0;} '
           '$v vector<string> = ["word"]; $op function<bool(const vector<string>&)> = read(...); echo $op($v);')
    reject(stage, work / 'value-lambda',
           '$v vector<string> = ["word"]; $op function<int(vector<string>)> = fn($x) => count($x); echo $op($v);',
           b'Unavailable runtime service: closures')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
