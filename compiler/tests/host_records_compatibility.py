"""Compare host records at their public boundaries with an independently supplied compiler checkout."""
import argparse
import hashlib
import json
import math
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def invoke(command, *, code=0, env=None, data=None):
    p = subprocess.run(command, input=data, capture_output=True, text=True, timeout=60,
                       env={**os.environ, 'XDEBUG_MODE': 'off', **(env or {})})
    assert p.returncode == code, (command, p.stdout, p.stderr)
    return p


def tool(path, source):
    path.write_text(source)
    path.chmod(0o755)
    return path


def generator(work, old, facts):
    app = work / 'generator'
    app.mkdir()
    config = dict(executable='fixture', inputs=['model.txt'], output_dir='generated', outputs=['model.phs'])
    (app / 'module.json').write_text(json.dumps(dict(generator=config)))
    (app / 'main.phs').write_text('return model();')
    model = app / 'model.txt'
    model.write_text('1')
    exe = tool(work / 'generate', '''#!/usr/bin/env python3
from pathlib import Path
import json, sys
model, = json.loads(Path(sys.argv[1]).read_text())
value = Path(model).read_text()
(Path(sys.argv[2]) / 'model.phs').write_text('function model():int {return '+value+';}')
with open('../generator-calls', 'a') as log: print(value, file=log)
sys.exit(1 if value == 'fail' else 0)
''')
    env = dict(SCPP_SOURCE_GENERATORS=json.dumps({'fixture': str(exe)}))
    def build(root, fail=False):
        result = invoke(['php', root/'compiler/main.php', 'project', app, facts, work/'generated-bundle'],
                        code=int(fail), env=env)
        if fail:
            assert 'Source generator failed' in result.stderr
    def state():
        target = (app/'generated').resolve()
        return target, (target.parent/'state.json').read_bytes(), (target/'model.phs').read_bytes()

    build(old)
    first = state()
    build(ROOT)
    assert state() == first
    model.write_text('2')
    build(ROOT)
    second = state()
    assert second[0] != first[0] and json.loads(second[1])['key'] != json.loads(first[1])['key']
    assert json.loads(second[1])['outputs'] == {'model.phs': hashlib.sha256(second[2]).hexdigest()}
    model.write_text('fail')
    build(ROOT, True)
    build(old, True)
    assert state() == second
    model.write_text('2')
    build(ROOT)
    build(old)
    assert state() == second and (work/'generator-calls').read_text().splitlines() == ['1','2','fail','fail']
    model.write_text('3')
    build(ROOT)
    recovered = state()
    assert recovered[0] != second[0] and b'return 3;' in recovered[2]
    build(old)
    assert state() == recovered


def reports(work, root, facts):
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    main = app/'main.phs'
    main.write_text('return 8;')
    bundle, native = work/'bundle', work/'native'
    cli = ['php', root/'compiler/main.php']
    def project(*flags):
        return json.loads(invoke([*cli, 'project', app, facts, bundle, *flags]).stdout)
    cold, warm, forced = project(), project(), project('--force')
    assert cold['changes'] == {str(main): 'added'} and warm['rebuilt'] is False and 'changes' not in warm
    assert forced['rebuilt'] and forced['changes'] == {}
    explicit = json.loads(invoke([*cli, 'program', app, 'main.phs', facts, bundle, 'php', 'main.phs']).stdout)
    assert explicit['changes'] == {}
    flags = ['-std=c++23', '-stdlib=libc++', '-I', str(ROOT/'runtime/generated/public')]
    config = work/'config.json'
    driver = tool(work/'ninja-driver', '#!/bin/sh\necho stdout-proof\necho stderr-proof >&2\nexit "${EXIT_PROOF:-0}"\n')
    cfg = dict(cxx='clang++', flags=flags, ninja=str(driver), cache='relative-cache')
    config.write_text(json.dumps(cfg))
    def build(fail):
        report = json.loads(invoke([*cli, 'build', app, facts, bundle, native, config], code=int(fail),
                                   env={'EXIT_PROOF': '7' if fail else '0'}).stdout)
        r = report['native']
        assert r['exit_code'] == (7 if fail else 0) and r['stdout'] == 'stdout-proof\n' and r['stderr'] == 'stderr-proof\n'
        assert ('executable' in r) != fail and r['qualification_key'] is None
        for key in ('qualification_ms','native_ms'):
            assert math.isfinite(r[key]) and r[key] >= 0
            del r[key]
        return report
    success, failure = build(False), build(True)
    request = dict(action='publish_graph', bundle=str(bundle), native=str(native), cwd=str(work), config=cfg)
    graph = json.loads(invoke(['php', root/'compiler/tests/native_build_host.php'], data=json.dumps(request)+'\n').stdout)['result']
    assert graph == {'graph': str(native/'build.ninja')} and Path(graph['graph']).is_file()
    for invalid, diagnostic in [(dict(jobs=0), 'Native jobs must be in 1..1024'),
                                (dict(extra=True), 'Unknown native toolchain configuration field')]:
        config.write_text(json.dumps({**cfg, **invalid}))
        failed = invoke([*cli, 'build', app, facts, bundle, native, config], code=1)
        assert failed.stderr.strip() == diagnostic
    # Invoke the actual compiler host and Ninja with its built-in default configuration.
    host = ['php', root/'tools/fcgi_dev/compiler.php', app, work/'fcgi', '']
    replies = [json.loads(line) for line in invoke(host, data='build\nbuild\n').stdout.splitlines()]
    binary = work/'fcgi/native/program'
    assert replies == [{'ready': hashlib.sha256(binary.read_bytes()).hexdigest()}]*2
    invoke([binary], code=8)
    return [cold, warm, forced, explicit, success, failure, graph]


def service(work, root):
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    (app/'main.phs').write_text('return 8;')
    def send(command):
        return json.loads(invoke(['php', root/'compiler/main.php', 'frontend', app, command]).stdout)
    assert send('status') == {'running': False}
    replies = []
    try:
        replies.append(send('frontend'))
        replies.append(send('status'))
        helper = app/'helper.phs'
        for change in ('function helper():int {return 1;}', 'function helper():int {return 12;}', None):
            if change is None:
                helper.unlink()
            else:
                helper.write_text(change)
            replies.append(send('frontend'))
    finally:
        replies.append(send('stop'))
    assert send('status') == {'running': False}
    updates = [r for r in replies if 'counts' in r]
    assert [r['generation'] for r in updates] == [1,2,3,4]
    assert [tuple(r['counts'].values()) for r in updates] == [(1,0,0,0),(1,0,0,1),(0,1,0,1),(0,0,1,1)]
    pid = replies[0]['pid']
    for r in replies:
        assert r.pop('pid') == pid and pid > 0
        if 'frontend_ms' in r:
            assert math.isfinite(r['frontend_ms']) and r.pop('frontend_ms') >= 0
    return replies


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path)
    parser.add_argument('build', type=Path)
    parser.add_argument('--service-only', action='store_true')
    args = parser.parse_args()
    facts = args.build.resolve()/'native-layout/facts.json'
    old = args.baseline.resolve()
    with tempfile.TemporaryDirectory() as tmp:
        work = Path(tmp)
        if not args.service_only:
            generator(work, old, facts)
            print('Baseline generator state reused; failure and recovery preserved the published generation.', flush=True)
        for proof in ([service] if args.service_only else [reports, service]):
            results = []
            for root in (old, ROOT):
                stage = work/'comparison'
                stage.mkdir()
                results.append(proof(stage, root, facts) if proof == reports else proof(stage, root))
                shutil.rmtree(stage)
            assert json.dumps(results[0]) == json.dumps(results[1]), results
            print(proof.__name__, 'matched baseline', flush=True)
