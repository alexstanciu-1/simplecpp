"""Check generated data records and resident recovery when a manifest requests frozen reflection."""
import argparse
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from app_namespace_native import ROOT, invoke, service


def run(work, runtime):
    app, out = work / 'app', work / 'out'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'entry': 'main.phs'}))
    (app / 'main.phs').write_text('$p Point = {x:2};$v Packet = {data:[1,2]};$f Flags = {data:[true]};return $p->x;')
    (app / 'records.phs').write_text('data struct Point {public readonly int $x;public int $y=7;}'
                                      'data struct Packet {public vector<int> $data; public int $version=1;}'
                                      'data struct Flags {public vector<bool> $data;}')
    compiler = service(app, out)
    try:
        result = invoke(compiler)
        assert 'error' not in result, result
        def has_schema():
            return any('scpp_escape_data_schema' in p.read_text() for p in out.rglob('*.hpp'))
        assert not has_schema()
        baseline = {p: p.read_bytes() for p in out.rglob('*.hpp')}
        for enabled in (True, False):
            (app / 'module.json').write_text(json.dumps({'entry': 'main.phs', 'reflection': enabled}))
            result = invoke(compiler)
            if enabled:
                assert 'Generated reflection is disabled' in result['error'], result
                assert {p: p.read_bytes() for p in out.rglob('*.hpp')} == baseline
            else:
                assert 'error' not in result, result
            assert not has_schema()
    finally:
        compiler.stdin.close()
        compiler.wait()
    units = sorted(out.rglob('*.cpp'))
    exe = work / 'records'
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-I', ROOT / 'runtime/generated/public',
                    *units, runtime, '-o', exe], check=True)
    assert subprocess.run([exe]).returncode == 2



if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--runtime', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    parser.add_argument('--quick', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory() as tmp:
        run(Path(tmp), args.runtime)
