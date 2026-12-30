"""Fresh versus retained LLVM emission. Use --full for native checks and the measurement sweep."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import statistics
import subprocess as sp
import tempfile
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
PHP = os.getenv('PHP_EXECUTABLE', 'php')
CLI = [PHP, ROOT/'compiler/main.php', 'project']
FACTS = {'schema': 1, 'native_integers': {'int': {'signed': True, 'digits': 31}}}


def command(*args, fail=False):
    p = sp.run(args, text=True, capture_output=True, timeout=60)
    assert (p.returncode != 0) == fail, (args, p.stdout, p.stderr)
    return p.stdout if not fail else p.stderr


def read(directory):
    data = json.loads((directory/'llvm-manifest.json').read_text())
    for name, digest in data['artifacts'].items():
        assert hashlib.sha256((directory/name).read_bytes()).hexdigest() == digest
    return data


class Session:
    def __init__(self, app, out):
        self.p = sp.Popen([PHP, HERE/'llvm_emission.php', app, out], text=True, stdin=sp.PIPE, stdout=sp.PIPE)

    def run(self, fail=None):
        self.p.stdin.write('run\n')
        self.p.stdin.flush()
        result = json.loads(self.p.stdout.readline())
        if fail is None:
            assert 'error' not in result, result
        else:
            assert fail in result['error'], result
        return result

    def close(self):
        self.p.stdin.close()
        assert self.p.wait(timeout=10) == 0


def module(app, sources, entry='main.phs'):
    app.mkdir(exist_ok=True)
    (app/'module.json').write_text(json.dumps({'entry': entry, 'sources': list(sources)}))
    for name, text in sources.items():
        (app/name).write_text(text)


def execute(work, out, data, stdout):
    # Compile the support inventory once, as an archive. Timing here excludes SDK publication.
    flags = ['clang++-18','-O2','-g0','-std=c++23','-stdlib=libc++','-ffunction-sections',
             '-fdata-sections','-I',ROOT/'runtime/generated/public']
    archive = work/'support.a'
    if not archive.exists():
        objects = []
        for source in data['support_sources']:
            obj = work/(Path(source).name+'.o')
            command(*flags,'-c',source,'-o',obj)
            objects.append(obj)
        command('llvm-ar-18','rcs',archive,*objects)
    objects = []
    start = time.perf_counter_ns()
    totals = {'Total Frontend': 0, 'Total Optimizer': 0, 'Total CodeGenPasses': 0}
    for path in [*[out/name for name in data['artifacts']], *map(Path,data['native_sources'])]:
        obj = work/(path.name+'.o')
        command(*flags,'-ftime-trace','-Wno-override-module','-c',path,'-o',obj)
        for event in json.loads(obj.with_suffix('.json').read_text())['traceEvents']:
            if event['name'] in totals:
                totals[event['name']] += event['dur']/1000
        objects.append(obj)
    compiled = time.perf_counter_ns()
    command(*flags,'-fuse-ld=lld','-Wl,--gc-sections',*objects,archive,*data['link_inputs'],'-o',work/'program')
    linked = time.perf_counter_ns()
    assert command(work/'program') == stdout
    print('native ms',round((linked-start)/1e6,2),'link',round((linked-compiled)/1e6,2),totals)


def measure(work):
    app, out = work/'bench', work/'bench-out'
    src = {'main.phs':'echo part0(2); return 0;'}
    for i in range(63):
        src[f'part{i}.phs'] = f'function part{i}(int $x):int {{return $x+{i};}}'
    module(app,src)
    samples = {}
    for trial in range(8):
        s = Session(app,out)
        try:
            for label,delta in [('cold',None),('noop',None),('body',1),('restore',0)]:
                if delta is not None:
                    (app/'part0.phs').write_text(src['part0.phs'].replace('+0',f'+{delta}'))
                result = s.run()
                assert len(result['emitted_sources']) == {'cold':64,'noop':0,'body':1,'restore':1}[label],result
                samples.setdefault(label,[]).append(result['ns']/1e6)
                if trial == 0 and label in ('cold','body'):
                    reference = work/'reference'
                    command(PHP,ROOT/'compiler/tools/lowered_ir.php','llvm',app/'module.json',reference)
                    data = read(out)
                    for key,name in data['sources'].items():
                        assert (out/name).read_bytes() == (reference/Path(key).with_suffix('.ll')).read_bytes()
                    execute(work,out,data,str(2+(delta or 0)))
        finally:
            s.close()
    for label,rows in samples.items():
        print('retained ms',label,round(statistics.median(rows),3),[round(x,2) for x in rows])


def exercise(work, full):
    app, out, fresh, facts = [work/n for n in ('app','retained','fresh','facts.json')]
    facts.write_text(json.dumps(FACTS))
    main, a, b = 'main.phs', 'a.phs', 'b.phs'
    src = {main:'echo first(4) + second(6); return 0;',
           a:'function first(int $x):int {return (int)(string)$x;}',
           b:'function second(int $x):int {return (int)(string)$x;}'}
    module(app, src)
    session = Session(app, out)
    count = 0

    def check(label, expected=None, stdout=None):
        nonlocal count
        result = session.run()
        emitted = [Path(p).name for p in result['emitted_sources']]
        if expected is not None:
            assert sorted(emitted) == sorted(expected), (label, result)
        data = read(out)
        assert len(data['sources']) == len(src)
        command(PHP, ROOT/'compiler/tools/lowered_ir.php', 'llvm', app/'module.json', fresh)
        for key, name in data['sources'].items():
            reference = fresh/Path(key).with_suffix('.ll')
            assert reference.read_bytes() == (out/name).read_bytes(), (label,key)
        assert (fresh/'runtime_bindings.cpp').exists() == bool(data['bindings'])
        if data['bindings']:
            assert (out/data['bindings']).read_bytes() == (fresh/'runtime_bindings.cpp').read_bytes()
        if full and stdout is not None:
            execute(work, out, data, stdout)
        count += 1
        print(label, result['preparation'], emitted, flush=True)
        return data

    try:
        initial = check('baseline', src, '10')
        assert initial['bindings'] and len(set(sum(initial['adapters'].values(), []))) == 1
        stamp = (out/'llvm-manifest.json').stat().st_mtime_ns
        check('no-op', [])
        assert (out/'llvm-manifest.json').stat().st_mtime_ns == stamp
        (app/a).write_text(src[a]+' // comment')
        assert initial == check('same IR', [a])
        (app/a).write_text('function first(int $x):int {return $x+1;}')
        assert check('remaining binding', [a], '11')['bindings']
        (app/b).write_text('function second(int $x):int {return $x;}')
        assert check('last binding removed', [b], '11')['bindings'] is None
        assert not (out/'runtime_bindings.cpp').exists()
        before = read(out)
        (app/b).write_text('function second(')
        session.run('')
        assert read(out) == before
        (app/b).write_text('function second(int $x):int {return missing();}')
        session.run('missing')
        assert read(out) == before
        (app/b).write_text(src[b])
        collision = out/'runtime_bindings.cpp'
        collision.write_text('unowned')
        session.run('collision')
        assert read(out) == before and collision.read_text() == 'unowned'
        collision.unlink()
        check('retry', [b], '11')
        (app/a).write_text('function first(int $x):float {return (float)$x;}')
        check('signature')
        (app/a).write_text(src[a])
        check('restore signature')
        src['setup.phs'] = 'include as ():void; echo "S";'
        src['other.phs'] = 'include as ():void; echo "T";'
        src[main] = "require_once 'setup.phs'; require_once 'other.phs'; return 0;"
        module(app,src)
        check('add files', stdout='ST')
        stamp = (app/main).stat().st_mtime_ns
        src[main] = "require_once 'other.phs'; require_once 'setup.phs'; return 0;"
        (app/main).write_text(src[main])
        os.utime(app/main,ns=(stamp,stamp))
        check('slot reorder', src, 'TS')
        del src[b]
        (app/b).unlink()
        module(app,src)
        last = check('remove file', stdout='TS')
        assert not (out/initial['sources']['app/b.phs']).exists()
        if full:
            src[main] = 'function start():int {return 8;}'
            src[a] = 'echo start(); return 0;'
            module(app,src,entry=a)
            last = check('entry change',src,'8')
        check('final no-op', [])
        print('equivalent generations',count)
    finally:
        session.close()
    project = [*CLI,app,facts,work/'cli', '--native-reference','--ir-llvm']
    assert json.loads(command(*project))['rebuilt']
    assert not json.loads(command(*project))['rebuilt']
    assert json.loads(command(*project,'--force'))['rebuilt']
    manifest = read(work/'cli')
    assert manifest['artifacts'] == last['artifacts']
    (work/'cli'/next(iter(manifest['artifacts']))).write_text('damaged')
    assert json.loads(command(*project))['rebuilt']
    assert read(work/'cli') == manifest
    if full:
        import fcntl
        with (work/'cli'/'.scpp-bundle.lock').open() as lock:
            fcntl.flock(lock, fcntl.LOCK_SH)
            writer = sp.Popen([*project,'--force'],stdout=sp.PIPE,stderr=sp.PIPE)
            try:
                writer.wait(timeout=0.5)
            except sp.TimeoutExpired:
                assert read(work/'cli') == manifest
            else:
                raise AssertionError('writer bypassed active reader')
        stdout,stderr = writer.communicate(timeout=10)
        assert writer.returncode == 0 and json.loads(stdout)['rebuilt'],stderr
    command(*project,'--ir-cpp',fail=True)
    command(*project,'--native-model=X',fail=True)
    facts.write_text(json.dumps(FACTS).replace('31','15'))
    assert '31' in command(*project,fail=True)
    assert read(work/'cli') == manifest
    facts.write_text(json.dumps(FACTS))
    bad = {**manifest, 'link_inputs': []}
    (work/'cli'/'llvm-manifest.json').write_text(json.dumps(bad))
    assert 'Damaged LLVM manifest' in command(*project,fail=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--full',action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as folder:
        exercise(Path(folder),args.full)
        if args.full:measure(Path(folder))
