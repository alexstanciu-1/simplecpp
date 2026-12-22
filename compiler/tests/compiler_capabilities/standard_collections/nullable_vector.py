"""Replay the nullable_vector driver with installed providers and production.

Run nullable_vector.py WORK [--sanitize] after publishing SDKs as in fields.py.
"""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from run import ROOT, TARGETS, run


def verify(program):
    # Keep embedded NULs, failed-write side effects and key order observable.
    result = run(program)
    expected = ('replacement failed;10:20:90:70;10:20;IIIreplacement failed;80;null;empty;90;null;'
                'KKKKreplacement failed;Kreplacement failed;100:120:100:10:10;replacement failed;'
                '0=empty;1=10;3=null;5=120;2=10;6=10;'
                'SSSSreplacement failed;Sreplacement failed;110:110;'
                'A=141;A\0B=empty;A\0C=10;A\0E=null;A\0D=10;reset:1;')
    assert (result.stdout, result.stderr) == (expected, ''), result
    for args, trace, error in ((['absent'], '', 'carrier_no_value'),
                               (['vector', 'bounds'], 'I', 'sequence_index_out_of_range')):
        result = run(program, *args, status=1)
        # Some installed providers omit the final newline on uncaught exceptions.
        assert result.stdout == trace and result.stderr in (error, error + '\n'), result


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='optional-vectors-', dir=root))
    source = (ROOT/'compiler/tests/fixtures/lowered_ir/nullable_vector/main.phs').read_text()
    for target in TARGETS:
        label, rows = census(work, {'optional': source}, 'production', target, None)
        assert rows['optional'][0] == 'run', rows
        verify(work/label/'optional/bin/program')
    for client, sanitized in clients(root, work):
        out, _, links = client.build('optional', source)
        verify(out/'bin/program')
        if sanitized:
            verify(client.instrument(out, links, sanitized))
        _, report, _ = client.build('optional', source)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'nullable vector passed', flush=True)
