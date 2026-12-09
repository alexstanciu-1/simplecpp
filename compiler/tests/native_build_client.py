"""Invoke the test host with the same native build context as the compiler CLI."""
from contextlib import contextmanager
import json
import os
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
ENV = {**os.environ, 'XDEBUG_MODE': 'off'}
HOST = ROOT / 'compiler/tests/native_build_host.php'


def run(args, **kwargs):
    return subprocess.run(list(map(str, args)), capture_output=True, text=True, env=ENV, timeout=90, **kwargs)


@contextmanager
def host(cache_only=False, *, allow_error=False):
    command = ['php']
    if cache_only:
        command += ['-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen,pcntl_exec']
    p = subprocess.Popen(command + [str(HOST)], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                         stderr=subprocess.PIPE, text=True, env=ENV)
    def request(data):
        p.stdin.write(json.dumps(data) + '\n'); p.stdin.flush()
        line = p.stdout.readline()
        assert line, p.stderr.read()
        result = json.loads(line)
        if not allow_error:
            assert 'error' not in result, result
        return result
    try:
        yield request
    finally:
        p.stdin.close(); p.wait(timeout=5)
        errors = p.stderr.read()
        assert p.returncode == 0 and errors == '', errors
        p.stdout.close(); p.stderr.close()
