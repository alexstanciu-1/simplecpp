"""Collection defaults and aliases on production and installed SDKs.

Run defaults.py WORK --sanitize with the same publications as fields.py.
"""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from modules import generated
from run import TESTS, TARGETS, execute

EXPECTED = {'defaults': 'ACCCNok', 'nested_defaults': 'message1ok', 'ref_defaults': 'SRok'}


def default_edits(client, flavor, helper):
    entry = 'return sizeOfInput()\n' if flavor == 'py' else 'echo sizeOfInput(); return 0;'
    changed = helper.replace('vector<int>', 'hash<int,string>')
    removed = changed.replace('=[]', '')

    def check(label, source, error=None):
        result = client.build(label + '-' + flavor, entry, suffix=flavor,
                              helpers=(('lib.' + flavor, source),), error=error)
        if not error:
            out, report, _ = result
            execute(out / 'bin/program', '' if flavor == 'py' else '0')
            return report, generated(out)

    _, initial = check('default-edit', helper)
    report, emitted = check('default-edit', helper)
    assert emitted == initial
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    assert check('default-edit', changed)[1] == check('fresh-change', changed)[1]
    for label in ('default-edit', 'fresh-error'):
        check(label, removed, 'Argument count mismatch')
    assert check('default-edit', helper)[1] == check('fresh-restore', helper)[1] == initial


def verify_defaults(client):
    for flavor, helper in (
        ('phs', 'function sizeOfInput(vector<int> $xs=[]):int {return count($xs);}'),
        ('cpp', 'int sizeOfInput(vector<int> xs=[]) {return count(xs);}'),
        ('js', 'function sizeOfInput(xs:vector<int> =[]):int {return count(xs);}'),
        ('py', 'def sizeOfInput(xs: vector<int> =[]) -> int:\n    return count(xs)\n'),
    ):
        default_edits(client, flavor, helper)
    for key, code, error in (
        ('nonempty', 'function no(vector<int> $v=[1]):void {}', 'Parameter defaults require literals'),
        ('ref', 'function no(vector<int> &$v=[]):void {}', 'Reference parameter defaults'),
        ('other', 'struct R {public int $x;} function no(R $r=[]):void {}', 'Parameter defaults require literals'),
    ):
        client.build('default-' + key, code, error=error)
    print(client.name, 'collection default edits, recovery and denials passed', flush=True)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='defaults-', dir=root))
    cases = {label: (TESTS / (label + '.phs')).read_text() for label in EXPECTED}
    for target in TARGETS:
        _, rows = census(work, cases, 'production', target, None)
        for label, expected in EXPECTED.items():
            assert rows[label] == ['run', 0, expected.encode().hex(), ''], rows
        print(target, 'production defaults passed', flush=True)
    for client, sanitized in clients(root, work):
        for label, source in cases.items():
            out, _, paths = client.check(label, source, EXPECTED[label])
            if sanitized:
                client.sanitize(out, paths, sanitized, EXPECTED[label])
        verify_defaults(client)
