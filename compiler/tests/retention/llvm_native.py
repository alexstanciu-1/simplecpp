"""Incremental native reference. Run --full on dev002 for failure injection, fresh builds and timings."""
import argparse
import fcntl
import json
import os
import signal
import statistics
import subprocess as sp
import tempfile
import time
from pathlib import Path

from llvm_emission import HERE, PHP, ROOT, Session, command, execute, module, read

FACTS = ROOT/'build/clang/native-layout/facts.json'
CXX = os.getenv('CXX', 'clang++')
FLAGS = ['-std=c++23', '-stdlib=libc++', '-O2', '-g0', '-I', str(ROOT/'runtime/generated/public')]


class Build(Session):
    def __init__(self, base, sources, sdk=None):
        self.base = base
        self.app, self.out, self.native, self.config = [base/n for n in ('app', 'ir', 'native', 'config')]
        base.mkdir(exist_ok=True)
        module(self.app, sources, next(iter(sources)))
        self.options = dict(runtime_provider="native-reference", cxx=CXX, flags=FLAGS, jobs=8, cache=str(base.parent/'qualification'),
                            link_flags=['-fuse-ld=mold', '-Wl,--gc-sections'])
        if os.getenv('SCPP_TEST_THREADED'):
            self.options['llvm_executor'] = 'threaded'
        self.p = sp.Popen([PHP, HERE/'llvm_emission.php', self.app, self.out, self.native, self.config, FACTS, *([sdk] if sdk else [])],
                          text=True, stdin=sp.PIPE, stdout=sp.PIPE)

    def cli(self, out, native):
        return [PHP, ROOT/'compiler/main.php', 'build', self.app, FACTS, out, native, self.config, '--ir-llvm']

    def check(self, expected, compiled=None, linked=None, failure=None, fresh=False):
        self.config.write_text(json.dumps(self.options))
        result = self.run(failure)
        assert command(self.native/'program') == str(expected), result
        if failure is None:
            report = result['native']
            assert report['executor'] == self.options.get('llvm_executor', 'clang')
            if report['executor'] == 'threaded':
                assert bool(report['worker_ms']) == bool(report['compiled'])
            if compiled is not None:
                assert len(report['compiled']) == compiled, (compiled, result)
            if linked is not None:
                assert report['linked'] == linked, result
        if fresh:
            with tempfile.TemporaryDirectory(dir=self.base) as tmp:
                out, native = Path(tmp)/'ir', Path(tmp)/'native'
                cli = self.cli(out, native)
                if failure is not None:
                    assert command(*cli, fail=True)
                else:
                    clean = json.loads(command(*cli))
                    assert clean['native']['linked'] and command(native/'program') == str(expected)
                    clean_ir, retained_ir = read(out), read(self.out)
                    for key in ('artifacts', 'helper_calls'):
                        assert clean_ir[key] == retained_ir[key], key
                    assert (native/'program').read_bytes() == (self.native/'program').read_bytes()
        return result

    def roots(self, failed=False):
        root = self.native
        current = (root/'llvm-current').readlink()
        record = json.loads((root/current/'build.json').read_text())
        previous = Path(record['previous'])
        assert set((root/'llvm-generations').iterdir()) == {root/current, root/previous}
        objects = set(record['objects']) | set(json.loads((root/previous/'build.json').read_text())['objects'])
        assert (root/'llvm-failed.json').exists() == failed
        if failed:
            objects.update(json.loads((root/'llvm-failed.json').read_text()))
        assert {root/p for p in objects} == set((root/'llvm-objects').glob('*.o'))
        return record


def recovery(work, full):
    src = {'main.phs': 'echo f(3); return 0;', 'util.phs': 'function f(int $x):int{return $x+3;}'}
    b = Build(work/'recovery', src)
    util = b.app/'util.phs'
    try:
        b.check(6, 2, True)
        b.check(6, 0, False)
        util.write_text(src['util.phs']+' // same')
        b.check(6, 0, False)
        util.write_text(src['util.phs'].replace('+3', '+4'))
        b.check(7, 1, True)
        obj = b.native/next(iter(b.roots()['objects']))
        obj.write_bytes(b'broken')
        b.check(7, 1, False)
        obj.unlink()
        b.check(7, 1, False)
        archive = b.base/'extra.a'
        archive.write_text('broken library')
        b.options['link_flags'].append(str(archive))
        util.write_text(src['util.phs'].replace('+3', '+5'))
        b.check(7, failure='LLVM link failed')
        b.roots(True)
        archive.write_bytes(b'!<arch>\n')
        b.check(8, 0, True)
        b.roots()
        if not full:
            return
        b.options['link_flags'].append('-Wl,--build-id=sha1')
        b.check(8, 0, True)
        b.check(8, 0, False)
        (b.native/'program').unlink()
        b.check(8, 0, False)
        (b.native/'llvm-current/program').unlink()
        b.check(8, 0, True)
        b.options['flags'] = [x if x != '-O2' else '-O3' for x in FLAGS]
        b.check(8, 2, True)
        b.options['jobs'] = 1
        b.check(8, 0, False)
        util.write_text('function f(int $x):int{return (int)(string)$x;}')
        assert b.check(3, 1, True, fresh=True)['native']['cpp_objects'] == 1
        b.check(3, 0, False)
        util.write_text(src['util.phs'])
        assert b.check(6, 1, True)['native']['cpp_objects'] == 0
        b.roots()
        interrupt(b)
        cli = b.cli(b.out, b.native)
        assert not json.loads(command(*cli))['native']['linked']
        resumed = json.loads(command(*cli))
        assert not resumed['rebuilt'] and not resumed['native']['linked'] and resumed['native']['compiled'] == []
        wrong = b.base/'bad-layout.json'
        layout = json.loads(FACTS.read_text())
        layout['native_integers']['long']['alignment'] = 1
        wrong.write_text(json.dumps(layout))
        cli[cli.index(FACTS)] = wrong
        assert 'ABI mismatch' in command(*cli, fail=True)
        assert command(b.native/'program') == '6'
        b.check(6, 0, False)
        # A concurrent reader may hold either generation, even while the next link is pending.
        with (b.native/'.scpp-native.lock').open() as lock:
            fcntl.flock(lock, fcntl.LOCK_SH)
            util.write_text(src['util.phs'].replace('+3', '+9'))
            b.p.stdin.write('run\n')
            b.p.stdin.flush()
            time.sleep(.15)
            assert command(b.native/'program') == '6'
        assert json.loads(b.p.stdout.readline())['native']['linked']
        assert command(b.native/'program') == '12'
    finally:
        b.close()


def interrupt(b):
    # Hold a staged link open. A killed writer must leave the prior generation runnable.
    linker = b.base/'hold'
    marker = b.base/'ready'
    linker.write_text(f'#!/bin/sh\ntouch "{marker}"\nsleep 30\n')
    linker.chmod(0o755)
    b.options['link_flags'][0] = '--ld-path='+str(linker)
    b.config.write_text(json.dumps(b.options))
    p = sp.Popen(b.cli(b.out, b.native), start_new_session=True, stdout=sp.DEVNULL)
    try:
        for i in range(500):
            if marker.exists() or p.poll() is not None:
                break
            time.sleep(.02)
        assert marker.exists() and command(b.native/'program') == '6'
    finally:
        if p.poll() is None:
            os.killpg(p.pid, signal.SIGKILL)
        p.wait()
    b.options['link_flags'][0] = '-fuse-ld=mold'
    b.check(6, 0, False)
    b.roots()



def external(work):
    b = Build(work/'mixed', {'main.phs': 'echo 7;return 0;'})
    dep = b.base/'dep'
    dep.mkdir()
    libs = b.base/'libs'
    libs.mkdir()
    (dep/'module.json').write_text('{"type":"c++"}')
    (b.app/'module.json').write_text(json.dumps({'dependencies': {'dep': {'path': '../dep'}, 'libs': {'path': '../libs'}}}))
    src = dep/'lib.cpp'
    header = dep/'lib.hpp'
    src.write_text('#include "lib.hpp"\nint external(){return VALUE;}\n')
    header.write_text('#define VALUE 5\n')
    for name in ['a.a','b.a']:
        (libs/name).write_bytes(b'!<arch>\n')
    def order(*names):
        (libs/'module.json').write_text(json.dumps({'type': 'c++', 'artifacts': list(names)}))
    order('a.a','b.a','a.a')
    try:
        # Dependencies supply prebuilt artifacts. Exercise the native consumer with an explicit companion.
        b.check(7, 1, True)
        links = [Path(p).name for p in read(b.out)['link_inputs']]
        assert links.count('a.a') == 2, links
        order('b.a','a.a','a.a')
        b.check(7, 0, True)
        command('ar', 'rcs', libs/'a.a', header)
        b.check(7, 0, True)
        b.check(7, 0, False)
        inject = r"""
        namespace scpp\compiler;
        require 'compiler/boot.php';
        require 'compiler/host/llvm_build.php';
        $path = $argv[1].'/llvm-manifest.json';
        $data = json_decode(file_get_contents($path),true);
        unset($data['inventory_digest']);
        $data['native_sources'] = [$argv[5]];
        foreach ($data['artifacts'] as $name => $digest) {
            $data['artifacts'][$name] = hash_file('sha256',$argv[1].'/'.$name);
        }
        $data['inventory_digest'] = hash('sha256',json_encode($data));
        file_put_contents($path,json_encode($data));
        echo json_encode(Llvm_Build::run($argv[1],$argv[2],Native_Build::configuration($argv[3]),
            $argv[4],$data['inventory_digest']));
        """
        def companion(link=None, failure=None):
            data = command(PHP, '-r', inject, b.out, b.native, b.config, FACTS, src, fail=bool(failure))
            if failure:
                assert failure in data, data
            else:
                report = json.loads(data)
                assert report['linked'] == link and not report['compiled'] and report['cpp_objects'] == 1, data
            assert command(b.native/'program') == '7'
        companion(True)
        companion(False)
        header.write_text('#define VALUE 6\n')
        companion(True)
        header.write_text('#error expected failure\n')
        companion(failure='Native C++ compilation failed')
        header.write_text('#define VALUE 6\n')
        companion(False)
        ir = next(b.out.glob('*.ll'))
        original = ir.read_bytes()
        ir.write_text('broken IR')
        companion(failure='LLVM compilation failed' if 'llvm_executor' in b.options else 'Clang failed')
        ir.write_bytes(original)
        companion(False)
        b.roots()
    finally:
        b.close()


def equivalence(work):
    for suffix in ['phs', 'cpp', 'js']:
        main, util, spare = [f'{name}.{suffix}' for name in ['main', 'util', 'spare']]
        def function(name, body, typ='int'):
            decl = f'{typ} {name}()' if suffix == 'cpp' else f'function {name}():{typ}'
            return decl+'{return '+body+';}'
        src = {main:'echo f();return 0;', util:function('f','3'), spare:function('spare','4')}
        b = Build(work/suffix, src)
        try:
            b.check(3, 3, True, fresh=True)
            b.check(3, 0, False, fresh=True)
            (b.app/util).write_text(function('f','4'))
            b.check(4, 1, True, fresh=True)
            (b.app/util).write_text(function('f','missing()'))
            b.check(4, failure='', fresh=True)
            (b.app/util).write_text(function('f','"ready"','string'))
            b.check('ready', linked=True, fresh=True)
            (b.app/spare).unlink()
            del src[spare]
            module(b.app, src, main)
            b.check(3, linked=True, fresh=True)
            b.roots()
            print(suffix, 'six clean checkpoints passed')
        finally:
            b.close()


def measure(work):
    src = {'main.phs':'echo part0(2); return 0;'}
    for i in range(63):
        src[f'part{i}.phs'] = f'function part{i}(int $x):int {{return $x+{i};}}'
    rows = {}
    for trial in range(8):
        b = Build(work/f'bench{trial}', src)
        b.options['link_flags'][0] = '-fuse-ld=lld'
        try:
            for label, count, value in [('initial',64,2),('noop',0,2),('body',1,3),('restore',0,2),('link',0,2)]:
                if label in ('body', 'restore'):
                    (b.app/'part0.phs').write_text(src['part0.phs'].replace('+0',f'+{value-2}'))
                if label == 'link':
                    b.options['link_flags'].append('-Wl,--build-id=sha1')
                result = b.check(value, count, label != 'noop')
                n = result['native']
                assert n['qualification_cached'], n
                rows.setdefault(label, []).append([result['ns']/1e6, n['native_ms'], n['qualification_ms'],
                    n['objects_ms'], n['cpp_and_plan_ms'], n['link_and_publish_ms']])
            b.roots()
        finally:
            b.close()
    # A separate serial replay collects nested Clang timers without perturbing the reference samples.
    (work/'support.a').symlink_to(ROOT/'build/clang/libscpp_llvm_support.a')
    execute(work, b.out, read(b.out), '2')
    cli = b.cli(b.out, b.native)
    command(*cli)
    wall = []
    for _ in range(6):
        start = time.perf_counter_ns()
        result = json.loads(command(*cli))
        wall.append((time.perf_counter_ns()-start)/1e6)
        assert not result['rebuilt'] and not result['native']['linked'] and not result['native']['compiled']
        assert command(b.native/'program') == '2'
    print('warm CLI ms', round(statistics.median(wall), 3))
    print('median ms total native qualification objects plan link')
    for label, data in rows.items():
        print(label, *(round(statistics.median(col), 3) for col in zip(*data)))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--full', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='llvm-native-') as tmp:
        work = Path(tmp)
        recovery(work, args.full)
        print('native recovery passed')
        if args.full:
            external(work)
            equivalence(work)
            measure(work)
