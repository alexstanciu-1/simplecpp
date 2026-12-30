"""Execute installed composition groups from matrix.php. Run on dev002 in a fresh directory."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path.cwd()
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'standard_collections'))
from run import FLAGS, ENV


def execute(job):
    app, backend = job
    label = str(app.parent.name + '/' + app.name)
    out = args.output / label / backend
    out.mkdir(parents=True)
    config = out / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, jobs=1, cache=str(args.output / 'cache'))))
    cmd = ['php', 'compiler/main.php', 'build', app, ROOT / 'build/clang/native-layout/facts.json',
           out / 'gen', out / 'bin', config]
    if backend == 'cpp':
        cmd.append('--ir-cpp')
    compiled = subprocess.run(cmd, capture_output=True, env=ENV, timeout=180)
    (out / 'build.log').write_bytes(compiled.stderr + compiled.stdout)
    if compiled.returncode:
        return label, backend, 'build'
    if backend == 'llvm':
        report = json.loads(compiled.stdout)
        bundle = json.loads(Path(report['manifest']).read_text())
        assert bundle['format'] == 'scpp-llvm-text-v1' and not report['native']['cpp_objects']
        assert not bundle['bindings'] and not any(bundle['adapters'].values())
    result = subprocess.run([out / 'bin/program'], cwd=out, env=ENV, capture_output=True, timeout=15)
    failure = app / 'failure'
    expected = (0, b'', b'')
    if failure.exists():
        before, error = failure.read_bytes().split(b' ', 1)
        expected = 1, before, error
    observed = result.returncode, result.stdout, result.stderr
    if observed != expected:
        (out / 'error').write_text(repr((observed, expected)))
        return label, backend, 'runtime'
    return label, backend, 'pass'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('cases', type=Path)
    parser.add_argument('output', type=Path)
    parser.add_argument('--jobs', type=int, default=8)
    parser.add_argument('--only', default='*')
    args = parser.parse_args()
    args.output = args.output.resolve()
    groups = sorted(p.parent for p in args.cases.resolve().glob(args.only + '/*/main.phs'))
    assert groups and __debug__
    with ThreadPoolExecutor(args.jobs) as pool:
        results = list(pool.map(execute, ((app, backend) for app in groups for backend in ('llvm', 'cpp'))))
    (args.output / 'outcomes.json').write_text(json.dumps(results))
    errors = [row for row in results if row[-1] != 'pass']
    print(len(results), 'executions,', len(errors), 'failed', errors[:10])
    sys.exit(bool(errors))
