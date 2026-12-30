"""Count pipe requests after disk and retained builds. Use --full for 20 files x 50 sites."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import subprocess
import tempfile

from app_namespace_native import artifacts, invoke

ROOT = Path(__file__).resolve().parents[2]
PROVIDER = '''#!/usr/bin/env python3
import json, os, re, sys
from pathlib import Path
sources, handles = {}, {}
with open(os.environ["REQUEST_LOG"], "a", buffering=1) as log:
    for line in sys.stdin:
        r = json.loads(line)
        op, source = r["op"], r["source"]
        print(json.dumps([source, op]), file=log)
        reply = dict(version=1, id=r["id"])
        if op == "source":
            sources[source] = r["text"].encode()
        elif op == "parse":
            match = re.compile(rb"\\{ (\\$id) \\}").match(sources[source], r["opening"])
            handle = f"{os.getpid()}:{r['id']}"
            handles[handle] = (source, match.start())
            reply.update(end=match.end(), captures=[match.start(1)], handle=handle, root_type="App")
        else:
            assert handles[r["handle"]][0] == source
            value = "strlen($arg0)" if r["parameters"][0]["type"] == "string" else "$arg0"
            if r["parameters"][0]["type"] == "bool_t":
                value = "($arg0 ? 1 : 0)"
            if r["parameters"][0]["type"] == "mixed":
                reply["error"] = dict(message="unsupported capture type")
            reply["body"] = "$v App = ['value' => " + value + " + " + Path("schema").read_text() + "]; return $v;"
        print(json.dumps(reply), flush=True)
'''


def verify(work, facts, files, sites, resident, llvm):
    flags = [] if llvm else ['--ir-cpp']
    manifest = 'llvm-manifest.json' if llvm else 'manifest.json'

    def emitted(path):
        if not llvm:
            return artifacts(path)
        result = {p.name: p.read_bytes() for p in path.glob('*.ll')}
        assert result
        return result

    app = work/'billing'
    app.mkdir(parents=True)
    provider = work/'provider'
    provider.write_text(PROVIDER)
    provider.chmod(0o755)
    schema = app/'schema'
    schema.write_text('1')
    main = app/'main.phs'
    original = 'data struct App { public int $value; }\nfunction seed(): int { return 7; }\nreturn 0;'
    main.write_text(original)
    paths = [f'invoice{i}.phs' for i in range(files)]
    for i, path in enumerate(paths):
        (app/path).write_text('\n'.join(
            f'function q{i}_{j}(): App {{ $id = {"seed()" if i == 0 and j == 0 else "1"}; return query {{ $id }}; }}'
            for j in range(sites)))
    (app/'module.json').write_text(json.dumps(dict(entry='main.phs', sources=['main.phs', *paths],
        expression_providers=dict(query=dict(provider='openm3', inputs=['schema'], site_cache='file')))))
    log = work/'requests'
    env = dict(os.environ, REQUEST_LOG=str(log), XDEBUG_MODE='off',
               SCPP_EXPRESSION_PROVIDERS=json.dumps(dict(openm3=dict(executable=str(provider)))))
    out = work/'out'
    disk = ['php', ROOT/'compiler/main.php', 'project', app, facts]
    process = subprocess.Popen(['php', ROOT/'compiler/tests/incremental_executable.php', app, out, '--standard'],
        stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env=env) if resident else None

    def build(label, expected, noop=False, failure=False):
        log.write_text('')
        if process:
            report = invoke(process)
            if failure:
                assert 'unsupported capture type' in report.get('error', ''), report
            else:
                assert 'error' not in report, report
            if noop:
                assert not report['emitted_sources'], report
        else:
            result = subprocess.run([*disk, out, *flags], env=env, text=True, capture_output=True, timeout=60)
            if failure:
                assert result.returncode and 'unsupported capture type' in result.stderr, result
            else:
                assert result.returncode == 0, result.stderr
                assert json.loads(result.stdout)['rebuilt'] != noop
        actual = Counter(tuple(json.loads(line)) for line in log.read_text().splitlines())
        want = Counter()
        for path, count in expected.items():
            for op, n in [('source', 1), ('parse', count), ('generate', count)]:
                want['billing/'+path, op] = n
        assert actual == want, (label, actual-want, want-actual)
        print(f'{label}: {sum(expected.values())} parse, {sum(expected.values())} generate')

    try:
        all_sites = dict.fromkeys(paths, sites)
        build('cold', all_sites)
        first = emitted(out)
        with (app/paths[-1]).open('a') as f:
            f.write('\n// comment')
        build('comment', {paths[-1]: sites})
        assert first == emitted(out)
        main.write_text(original.replace('int { return 7;', 'mixed { return (mixed)7;'))
        published = (out/manifest).read_bytes()
        for attempt in range(2):
            build(f'failed capture {attempt+1}', {paths[0]: 1}, failure=True)
            assert (out/manifest).read_bytes() == published
        main.write_text(original.replace('int { return 7;', 'string { return "seven";'))
        build('capture type', {paths[0]: 1})
        assert first != emitted(out)
        main.write_text(original.replace('int { return 7;', 'bool { return false;'))
        build('boolean capture', {paths[0]: 1})
        build('boolean no-op', {}, noop=True)
        schema.write_text('2')
        build('schema', all_sites)
        build('no-op', {}, noop=True)
        provider.write_text(PROVIDER + '\n# new executable\n')
        build('provider executable', all_sites)
        fresh = work/'fresh'
        subprocess.run([*disk, fresh, *flags], env=env, check=True, stdout=subprocess.DEVNULL)
        assert emitted(out) == emitted(fresh)
    finally:
        if process:
            process.stdin.close()
            process.wait(timeout=10)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('build', type=Path)
    parser.add_argument('--full', action='store_true')
    parser.add_argument('--resident', action='store_true')
    parser.add_argument('--llvm', action='store_true')
    args = parser.parse_args()
    if args.llvm and args.resident:
        parser.error('Use --llvm for the disk cache')
    with tempfile.TemporaryDirectory() as tmp:
        verify(Path(tmp), args.build.resolve()/'native-layout/facts.json',
               20 if args.full else 2, 50 if args.full else 2, args.resident, args.llvm)
