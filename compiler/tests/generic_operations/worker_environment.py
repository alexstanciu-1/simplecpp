"""Check worker admission independently of shared helper availability on LLVM 2."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


MAIN = """
$items vector<int> = [4,8];
$out = mt_join(observe(segment($items,1,1)));
$n = $out[0];
echo $n,"|",$items[0],$items[1];
return 8;
"""
WORKER = """
function observe(read_segment<int> $items):int {
    $n = $items[0];
    return relay<int>($n);
}
"""
HELPERS = """
function leaf<T>(T $x):T where T:Element {return $x;}
function relay<T>(T $x):T where T:Element {return leaf<T>($x);}
"""
BORROW = HELPERS.replace('leaf<T>(T $x)', 'leaf<T>(const T &$x)')


def check(sdk, main=MAIN, worker=WORKER, helpers=HELPERS, reject=None):
    with TemporaryDirectory(prefix='shared-worker-') as tmp:
        app = Path(tmp)
        sources = {'main.phs': main, 'worker.phs': worker, 'helper.phs': helpers}
        module = dict(name='app', general_api=True, entry='main.phs', sources=list(sources))
        (app / 'module.json').write_text(json.dumps(module))
        for name, source in sources.items():
            (app / name).write_text(source)
        env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
        run = subprocess.run([sdk / 'scpp', 'run', app], env=env, capture_output=True, timeout=60)
        if reject:
            if run.returncode != 1 or run.stdout or not any(
                b'worker.phs:' in line and reject in line for line in run.stderr.splitlines()
            ):
                raise AssertionError(f'Expected {reject!r} in the worker, got {run}')
            return
        if (run.returncode, run.stdout, run.stderr) != (8, b'8|48', b''):
            raise AssertionError(run)
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        units = {}
        for name, path in manifest['sources'].items():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
            if Path(name).name in sources:
                units[Path(name).name] = (generated / path).read_text()
        ir = '\n'.join(units.values())
        for name in ('leaf', 'relay'):
            if ir.count(f'define i64 @fn_g.{name}(') != 1 or f'_generic_internal_{len(name)}_{name}_' in ir:
                raise AssertionError(f'Expected one shared implementation of {name}')
        caller = 'worker.phs' if 'relay<int>' in worker else 'main.phs'
        if 'call i64 @fn_g.relay(' not in units[caller] or 'call i64 @fn_g.leaf(' not in units['helper.phs']:
            raise AssertionError(f'Missing shared call chain from {caller}')


def verify(sdk):
    check(sdk)
    # The same reference-taking leaf can execute outside the worker. Only the
    # transitive parameter mode changes in the rejected worker call.
    check(sdk, main=MAIN.replace('echo $n', 'echo relay<int>($n)'),
          worker=WORKER.replace('relay<int>($n)', '$n'), helpers=BORROW)
    check(sdk, helpers=BORROW, reject=b'MT safety: worker helper requires scalar or segment parameters')
    # A symbolic buffer is a local owner even when the incoming and outgoing values are scalar.
    local = HELPERS.replace('return leaf<T>($x);', '$row buffer<T>;return leaf<T>($x);')
    check(sdk, main=MAIN.replace('echo $n', 'echo relay<int>($n)'),
          worker=WORKER.replace('relay<int>($n)', '$n'), helpers=local)
    check(sdk, helpers=local, reject=b'MT safety: worker helper requires scalar or segment parameters')
    check(sdk, worker=WORKER.replace('return relay', 'echo $n; return relay'),
          reject=b'MT safety: unsupported operation scpp\\compiler\\ast_echo_statement')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    verify(parser.parse_args().sdk.resolve())
    print('LLVM 2 shared helper calls and worker restrictions passed')
