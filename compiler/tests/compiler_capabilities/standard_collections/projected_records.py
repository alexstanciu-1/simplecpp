"""Instrument managed generic outputs in both installed SDKs.

Run projected_records.py WORK --sanitize with SDKs published as in fields.py.
"""
from pathlib import Path
import sys
import tempfile

from cross_source import CASES
from fields import clients
from run import CHECK, FLAGS, ROOT, TESTS, execute, run


def check_lifetime(out, sanitize):
    unit = next(path for path in (out/'gen').glob('*.ll')
                if 'define internal void @g.record.assign(' in path.read_text())
    ir = out/'assign.ll'
    run('llvm-extract-18', '-S', '--recursive', '--func=g.record.assign', unit, '-o', ir)
    if sanitize:
        ir.write_text(ir.read_text().replace(') {', ') sanitize_address {'))
    binary = out/'check-lifetime'
    run('clang++', *FLAGS, *(CHECK if sanitize else []), '-Wno-override-module',
        '-I', ROOT/'compiler/05_backend/native', TESTS/'projected_lifetime.cpp', ir, '-o', binary)
    execute(binary, '')


def main(work):
    trial = Path(tempfile.mkdtemp(prefix='projection-', dir=work)).resolve()
    for client, sanitized in clients(work, trial):
        for name in ('import-record', 'paired', 'member-vectors'):
            expected, sources = CASES[name]
            helpers = [(path, body) for path, body in sources.items() if path != 'main.phs']
            out, _, paths = client.build(name, sources['main.phs'], helpers=helpers)
            execute(out / 'bin/program', expected)
            if client.target == 'llvm' and name == 'paired':
                check_lifetime(out, bool(sanitized))
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
        print(client.name, 'projected records passed', flush=True)


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
