"""Qualify the private Runtime 2 cooperative-word profile without installing its driver."""
import argparse
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent
SCENARIOS = {
    'protected': [
        ('success', [], None, 0, b'BApcdXfr|42', 2, 1, 2),
        ('source-throw', ['fail'], None, 0, b'BApcdXfrC[child]|7', 2, 1, 2),
        ('root-allocation', [], '1', 1, b'BA', 0, 0, 0),
        ('child-allocation', [], '2', 1, b'BApXfr', 1, 0, 1),
    ],
    'timer_ready': [
        ('negative', [], None, 0, b'SR9', 0, 0, 1),
        ('zero', ['one'], None, 0, b'SR9', 0, 0, 1),
        ('positive', ['one', 'two'], None, 0, b'SR9', 1, 0, 1),
    ],
}


def run(args, *, check=True, **kwargs):
    env = {key: value for key, value in os.environ.items() if key != 'SCPP_WORD_FRAME_FAIL_AT'}
    env.update({'XDEBUG_MODE': 'off'} | kwargs.pop('env', {}))
    result = subprocess.run(args, env=env, capture_output=True, timeout=10, **kwargs)
    if check:
        assert result.returncode == 0, (args, result.stderr)
    return result


def emit(stage, work, case):
    project = work / case
    shutil.copytree(ROOT / case, project)
    result = run(['php8.5', ROOT / 'emit.php', stage, project, work / (case + '-ir')])
    manifest = Path(os.fsdecode(result.stdout.strip()))
    data = json.loads(manifest.read_text())
    assert data['format'] == 'scpp-llvm-text-v1', data
    assert not any(data[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings', 'link_inputs')), data
    units = {source: manifest.parent / file for source, file in data['sources'].items()}
    assert len(set(units.values())) == len(units) and all(file.suffix == '.ll' for file in units.values())
    if case == 'protected':
        child = units['child.phs'].read_text()
        parent = units['parent.phs'].read_text()
        entry = units['main.phs'].read_text()
        assert 'define hidden ptr @fn_child(' in child and 'define hidden ptr @fn_child(' not in parent
        assert 'define hidden ptr @fn_parent(' in parent and 'define hidden ptr @fn_parent(' not in entry
        assert 'call ptr @fn_child(' in parent and 'call ptr @fn_parent(' in entry
        assert 'call {i64, i64} @scpp_r2_word_read(' in parent
        assert 'call {i64, i64} @scpp_r2_word_wait(' in entry
        assert 'llvm.coro.' not in child + parent and 'presplitcoroutine' not in child + parent
        assert 'define internal void @fn_child.resume(' in child and 'define internal void @fn_parent.destroy(' in parent
    return units.values()


def verify(executable, scenario):
    name, args, fault, status, stdout, timers, child_calls, frames = scenario
    env = {} if fault is None else {'SCPP_WORD_FRAME_FAIL_AT': fault}
    result = run([executable, *args], env=env, check=False)
    assert (result.returncode, result.stdout) == (status, stdout), (name, result)
    assert (b'allocation_failed' in result.stderr.splitlines()) == bool(fault), (name, result.stderr)
    assert len(set(re.findall(rb'tid=([0-9]+)', result.stderr))) == 1, (name, result.stderr)
    phases = [line.partition(b' tid=')[0] for line in result.stderr.splitlines()]
    assert phases.count(b'timer armed') == phases.count(b'driver timer wait') == timers
    assert phases.count(b'child scheduled') == phases.count(b'parent scheduled') == child_calls
    assert phases.count(b'read') == phases.count(b'retire') == frames
    for i, phase in enumerate(phases):
        if phase == b'timer armed':
            assert phases[i + 1:i + 4] == [b'resume leave', b'driver timer wait', b'resume enter']
        if phase in (b'child scheduled', b'parent scheduled'):
            assert phases[i + 1:i + 3] == [b'resume leave', b'resume enter']
    owners = [i for i, event in enumerate(phases) if event == b'observe tagged owner']
    if name == 'source-throw':
        last_timer = max(i for i, event in enumerate(phases) if event == b'driver timer wait')
        assert len(owners) == 2 and phases.count(b'retire tagged owner') == 1
        assert owners[0] < last_timer < owners[1] < phases.index(b'retire tagged owner')
    else:
        assert not owners and b'retire tagged owner' not in phases


def reject(stage, project, expected):
    result = run(['php8.5', stage / 'scpp', 'build', project], cwd=stage, check=False)
    assert result.returncode != 0 and expected in result.stderr, result


def qualifier(stage, default_stage, work):
    assert not (stage / 'compiler/05_backend/emit_cpp').exists()
    assert not (stage / 'compiler/05_backend/emit_llvm/tasks.php').exists()
    for case, scenarios in SCENARIOS.items():
        units = list(emit(stage, work, case))
        for optimization in ('-O1', '-O2'):
            executable = work / (case + optimization)
            run(['clang', optimization, '-Wno-override-module', '-fvisibility=hidden', '-fuse-ld=lld',
                 *units, ROOT / 'handles.ll', ROOT / 'driver.c', '-Wl,--wrap=free', '-o', executable])
            dependencies = run(['readelf', '-d', executable]).stdout
            assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
            exported = run(['readelf', '--dyn-syms', '--wide', executable]).stdout
            assert b'scpp_r2_word_' not in exported and b'fn_child' not in exported and b'fn_parent' not in exported
            for scenario in scenarios:
                verify(executable, scenario)
            print(case, optimization, 'passed', flush=True)

    reject(stage, work / 'protected', b'Unavailable in runtime_2: cooperative-word-frames')
    if default_stage:
        reject(default_stage, work / 'protected', b'Unpublished async result: int64')
    for name, source, expected in [
        ('managed-result', 'async function reject():string {return "text";}', b'Unpublished async result: string'),
        ('weak-capture', 'struct Item {public int $id;} async function reject(weak<Item> $value):int {return 1;}', b'Cooperative frames require an int, bool, float, string, nullable int, nullable bool, nullable float, nullable string, int-backed enum, shared record, or unique record value parameter'),
        ('export', 'export async function reject():int {return 1;}', b'Expected individual function export'),
    ]:
        app = work / name
        app.mkdir()
        (app / 'main.phs').write_text(source)
        manifest = {'name': 'rejection', 'sources': ['main.phs']}
        if name == 'export':
            manifest['kind'] = 'library'
        else:
            manifest['entry'] = 'main.phs'
        (app / 'module.json').write_text(json.dumps(manifest))
        reject(stage, app, expected)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--default-stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-cooperative-word-') as temporary:
        qualifier(args.stage.resolve(), args.default_stage.resolve() if args.default_stage else None, Path(temporary))
