"""Retain one installed LLVM project through file edits and library replacement."""
import json
from pathlib import Path
import subprocess
import sys

from arity import ENV, FLAGS, ROOT, execute, ir, run
from r01 import install


def check(work):
    consumer = work / 'consumer'
    sdk = install(consumer)
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, jobs=2, cache=str(work / 'cache'))))
    facts = sdk / 'native-layout/facts.json'
    app, lib, out = (work / name for name in ('app', 'support', 'retained'))
    for folder in (app, lib, out):
        folder.mkdir()
    (lib / 'module.json').write_text('{"name":"support","kind":"library","sources":["ops.phs"]}')
    (app / 'module.json').write_text('{"entry":"main.phs","dependencies":{"support":{"path":"../provider/bin"}}}')
    (app / 'main.phs').write_text('$m hash<int,int>=[1=>40]; echo adjust(read_value<int>($m)); return 0;')
    helper = app / 'helper.phs'
    base = 'function read_value<T>(const hash<T,int> &$m):T {return $m[1];}'
    program = out / 'bin/program'

    def build(src, dest, mode='llvm', status=0):
        options = ['--ir-cpp'] if mode == 'cpp' else []
        return run('php', 'compiler/main.php', 'build', src, facts, dest / 'gen', dest / 'bin', config,
                   *options, status=status, cwd=consumer)

    def publish(delta):
        (lib / 'ops.phs').write_text(f'export function adjust(int $x):int {{return $x+{delta};}}')
        build(lib, work / 'provider')

    cmd = ['php', ROOT / 'compiler/tests/retention/llvm_installed.php', app, out, config]
    with subprocess.Popen(cmd, cwd=consumer, stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                          text=True, env=ENV) as host:
        def edit():
            host.stdin.write('edit\n')
            host.stdin.flush()
            return json.loads(host.stdout.readline())

        def verify(tag, expected=None, error=None):
            if error:
                prior = (program.stat().st_mtime_ns, program.read_bytes(), ir(out))
            result = edit()
            if error:
                assert error in result['error'], result
                assert (program.stat().st_mtime_ns, program.read_bytes(), ir(out)) == prior
            else:
                assert 'error' not in result, result
                execute(program, expected)
            for backend in ('llvm', 'cpp'):
                fresh = work / tag / backend
                response = build(app, fresh, backend, 1 if error else 0)
                if error:
                    assert error in response.stderr and 'Fatal error' not in response.stderr, response
                else:
                    execute(fresh / 'bin/program', expected)
                    if backend == 'llvm':
                        assert ir(out) == ir(fresh), tag
            print(tag, 'passed', flush=True)
            return result

        try:
            publish(2)
            helper.write_text(base)
            verify('baseline', '42')
            publish(3)
            assert verify('relink', '43')['native']['linked']
            helper.write_text(base.replace('$m[1]', '$missing'))
            verify('invalid', error='missing')
            helper.unlink()
            verify('removed', error='read_value')
            helper.write_text(base)
            verify('restored', '43')
            publish(2)
            verify('rollback', '42')
            native = edit()['native']
            assert not native['compiled'] and not native['linked'], native
            print('no-op passed')
        finally:
            host.stdin.close()


if __name__ == '__main__':
    if not __debug__:
        sys.exit('Run with assertions enabled')
    check(Path(sys.argv[1]).resolve())
