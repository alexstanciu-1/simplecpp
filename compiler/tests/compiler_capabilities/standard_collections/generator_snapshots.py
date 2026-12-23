"""Run generator_snapshots.py WORK [--sanitize] after publishing JSON-enabled SDKs as in fields.py."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from run import ROOT, TESTS, TARGETS, run


def member_export(program):
    for mode, expected in (
        ('text', 'admin: alice\nmember: bob\n'),
        ('jsonl', '{"name":"alice","role":"admin"}\n{"name":"bob","role":"member"}\n'),
    ):
        result = run(program, mode, 'admin:alice', 'unknown:foo', 'malformed', 'member:', 'member:bob')
        assert (result.stdout, result.stderr) == (expected, ''), result


def verify(client, sanitized, source):
    out, _, links = client.check('snapshots', source, '1221ok')
    if sanitized:
        client.sanitize(out, links, sanitized, '1221ok')
    for key, invalid, error in (
        ('capture', 'function g(vector<string> &$v):Iterator<string>{yield $v[0];}', 'by-value parameters'),
        ('visit', 'function g(vector<string> $v):Iterator<string>{foreach($v as &$x){yield $x;}}', 'Writable foreach'),
        ('alias', 'function g(vector<string> $v):Iterator<string>{$x=&$v[0];yield $x;}', 'Local aliases are deferred'),
    ):
        client.build('generator-' + key, invalid, error=error)

    sample = ROOT / 'samples/php-developer-qos/member-export'
    main = (sample / 'main.phs').read_text()
    helpers = [(name, (sample / name).read_text()) for name in ('member.phs', 'formats.phs')]
    out, _, links = client.build('member-export', main, modules=['json'], helpers=helpers)
    member_export(out / 'bin/program')
    if sanitized:
        member_export(client.instrument(out, links, sanitized))
    _, report, _ = client.build('member-export', main, modules=['json'], helpers=helpers)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    print(client.name, 'generator snapshots and member export passed', flush=True)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='generators-', dir=root))
    source = (TESTS / 'generator_snapshots.phs').read_text()
    for target in TARGETS:
        _, rows = census(work, {'snapshots': source}, 'production', target, None)
        assert rows['snapshots'] == ['run', 0, b'1221ok'.hex(), ''], rows
    for client, sanitized in clients(root, work):
        verify(client, sanitized, source)
