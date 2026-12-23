"""Execute the admitted builtins.php cases in grouped applications. Run with WORK [--sanitize]."""
from collections import defaultdict
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import execute, run


def expectations(label):
    family, kind, op = label.split('-', 2) if label.count('-') == 2 else ('', '', '')
    if label.startswith('function-') or label == 'fixed-general':
        return None
    if label.startswith('fixed-'):
        return 'true' if label == 'fixed-member' else '2'
    if family == 'list' and (op == 'contains' or (op == 'isset' and not kind.startswith('?'))):
        return None
    if kind.startswith('?') and op in ('member', 'implicit'):
        return None
    if op in ('member', 'isset', 'contains', 'has'):
        return 'true'
    return 'false' if op == 'empty' else '1'


def groups():
    source = run('php', '-r', 'echo json_encode(require $argv[1]);', Path(__file__).with_name('builtins.php'))
    cases = json.loads(source.stdout)
    assert len(cases) == 310
    grouped = defaultdict(list)
    for name, body in cases.items():
        expected = expectations(name)
        if expected is not None:
            grouped[name.split('-')[0]].append((name, body, expected))
    assert sum(map(len, grouped.values())) == 253
    for family, rows in grouped.items():
        functions = []
        calls = []
        for i, (_, body, _) in enumerate(rows):
            functions.append(f'function builtin_case_{i}(): void {{ {body} }}')
            calls.append(f'builtin_case_{i}(); echo "|";')
        yield family, '\n'.join(functions + calls), ''.join(row[2] + '|' for row in rows)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='builtin-runtime-', dir=work))
    print('Trial', trial, flush=True)
    apps = list(groups())
    for client, sanitized in clients(work, trial):
        for family, source, expected in apps:
            out, _, paths = client.build('builtins-' + family, source)
            execute(out / 'bin/program', expected)
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
            print(client.name, family, 'passed', flush=True)


if __name__ == '__main__':
    main()
