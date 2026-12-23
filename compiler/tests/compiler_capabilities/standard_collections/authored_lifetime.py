"""Check observable lifetime traces on production and installed SDKs.

Run authored_lifetime.py WORK [--sanitize] from the checkout root after
building the native prerequisites in census.py and publishing SDKs as in
fields.py. Native record vector remove/resize lack production lowering, so
the installed SDKs exercise those calls against a separate exact oracle.
"""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from run import TARGETS, TESTS


# Each bracket isolates observable effects during the named operation.
# The unbracketed suffix includes destruction of independent source values.
SHARED = {
    'authored_lifetime': (
        'erase[P2/P1/P3]P3P2P1|'
        'alias[P2/P2/P2]P2P2P1|'
        'optional[P1P1/P2P2/]P3P3P3P2P1|'
        'nested[/I12P2P1/I32P2P3]I32P2P3|'
    ),
    'authored_vector': (
        'append[T1T2T3]reserve[]alias[T1/T3]clear[T1T3T3T1]T3T2T1|'
        'T4T5nested[/T5T4]T5T4T5T4T5T4|'
    ),
}
INSTALLED = {
    'authored_repeated': 'NID5[ID5]D7|D5D5D5D7|D7',
    'authored_erase': (
        'D1D2D3D4compact[]erase[D2/D1/D4]clear[D3]D4D3D2D1|'
        'resize[/D6/D5]D6D5|'
    ),
}


def main():
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='authored-', dir=root))
    print('Trial', work, flush=True)
    expected = SHARED | INSTALLED
    cases = {name: (TESTS / (name + '.phs')).read_text() for name in expected}
    for target in TARGETS:
        label, rows = census(work, {name: cases[name] for name in SHARED}, 'production', target, None)
        for name, trace in SHARED.items():
            assert rows[name] == ['run', 0, trace.encode().hex(), ''], (label, name, rows[name], trace)
        print(label, 'authored lifetimes passed', flush=True)
    for client, sanitized in clients(root, work):
        for name, trace in expected.items():
            out, _, paths = client.check(name, cases[name], trace)
            if sanitized:
                client.sanitize(out, paths, sanitized, trace)
            _, report, _ = client.check(name, cases[name], trace)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'authored lifetimes passed', flush=True)


if __name__ == '__main__':
    main()
