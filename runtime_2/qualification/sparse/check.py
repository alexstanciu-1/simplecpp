"""Qualify trusted sparse LLVM 2 operations in a disposable installation.

Usage: python3 -B check.py STAGE WORK
STAGE is an existing Runtime 2 stage with its compiler catalog and text SDK.
"""
import json
import os
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PROVIDER = REPO / 'compiler/tests/compiler_capabilities/rt2/provider/table.phs'


def invoke(*args):
    return subprocess.run(args, capture_output=True, timeout=10, env=dict(os.environ, XDEBUG_MODE='off'))


def verify(stage, work):
    app = work / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps({
        'name': 'sparse_probe',
        'general_api': True,
        'entry': 'main.phs',
        'sources': ['main.phs', 'table.phs'],
    }))
    (app / 'table.phs').write_text(PROVIDER.read_text().replace('export data struct SparseProbe', 'data struct SparseProbe'))
    (app / 'main.phs').write_text((HERE / 'client.phs').read_text())
    ir = work / 'generated'
    ir.mkdir()
    reject = invoke('php', HERE / 'emit.php', stage, app, ir, 'denied')
    assert reject.returncode == 1 and b'Unavailable in runtime_2: sparse-storage' in reject.stderr, reject
    assert not list(ir.glob('*.ll'))
    built = invoke('php', HERE / 'emit.php', stage, app, ir, 'trusted')
    assert built.returncode == 0, built.stderr
    units = sorted(ir.glob('*.ll'))
    assert len(units) == 2, units
    program = work / 'program'
    linked = invoke('clang', '-O1', *units, '-o', program)
    assert linked.returncode == 0, linked.stderr
    for args, expected in (
        ([], (0, b'10|hole|reused|relocated', b'')),
        (['fail'], (1, b'10|hole|10', b'buffer_index_out_of_range\n')),
    ):
        result = invoke(program, *args)
        assert (result.returncode, result.stdout, result.stderr) == expected, result
    for file in units:
        text = file.read_text()
        assert not any(name in text for name in ('@scpp_sparse_', 'landingpad', 'personality')), file
    (app / 'main.phs').write_text(
        '$table SparseProbe<float,int>;\n$table->reserve(6);\necho $table->next_live(0);\nreturn 0;\n'
    )
    unqualified = work / 'unqualified'
    unqualified.mkdir()
    reject = invoke('php', HERE / 'emit.php', stage, app, unqualified, 'trusted')
    assert reject.returncode == 1 and b'Unqualified Runtime 2 sparse product' in reject.stderr, reject
    assert not list(unqualified.glob('*.ll'))
    print('Trusted sparse storage passed and the ordinary service gate remains closed')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
