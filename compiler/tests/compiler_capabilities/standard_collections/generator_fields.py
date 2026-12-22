"""Replay the nested field generator oracle against production and installed SDKs.

Run generator_fields.py WORK [--sanitize] after publishing SDKs as in fields.py.
"""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from run import ROOT, TARGETS, run


def verify(program):
    # Same suspension, resumption, abandonment and guard cleanup traces as lowered_ir_suspension.py.
    for n, trace in enumerate(('23RI127RIEO1053RI1157RIEOCZ', '23BRI127RIEO1053RI1157RIEOCZ',
                               '23BIOC', '23RIOC', '23RIEO1053RIEOCZ', '23RIOCZ', '23RI127RSIEO1053RI1157RSIEOCZ')):
        result = run(program, *(['x'] * n), status=1 if n == 3 else 0)
        assert result.stdout == trace, (n, result)
        # Some installed providers omit the final newline on uncaught exceptions.
        assert result.stderr in (('inner failed', 'inner failed\n') if n == 3 else ('',)), result


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='generator-fields-', dir=root))
    source = (ROOT/'compiler/tests/fixtures/lowered_ir/suspension/generator_nested_foreach.phs').read_text()
    for target in TARGETS:
        label, rows = census(work, {'nested': source}, 'production', target, None)
        assert rows['nested'][0] == 'run', rows
        verify(work/label/'nested/bin/program')
    for client, sanitized in clients(root, work):
        out, _, links = client.build('nested', source)
        verify(out/'bin/program')
        if sanitized:
            verify(client.instrument(out, links, sanitized))
        _, report, _ = client.build('nested', source)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        client.build('writable', source.replace('=> $outer)', '=> &$outer)'), error='Writable foreach')
        print(client.name, 'nested generator fields passed', flush=True)
