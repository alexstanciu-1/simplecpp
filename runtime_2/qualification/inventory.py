"""Static references, separate from executable coverage. Run from a full source checkout."""
import csv
import json
from collections import Counter, defaultdict
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[2]
BACK = ROOT/'compiler/05_backend'
OLD = ROOT/'specs/planning/v0.2_release/runtime_2_r20b_inventory.csv'


def scan():
    """Rebuild the lowering vocabulary and retain old non-enum routing markers."""
    with OLD.open() as stream:
        old = {(r['category'], r['name']): r['proposal'] for r in csv.DictReader(stream)}
    declared = {}
    for file in sorted((BACK/'lowering').glob('*.php')):
        text = file.read_text()
        for block in re.finditer(r'^enum (\w+)[^{]*\{(.*?)^\}', text, re.S | re.M):
            for case in re.finditer(r'\bcase (\w+)\s*[=;]', block[2]):
                key = block[1], case[1]
                assert key not in declared, key
                declared[key] = (file.name, text.count('\n', 0, block.start(2) + case.start()) + 1)
        for match in re.finditer(r'\bclass (\w+)[^{]*?implements\s+lowered_operation\b', text):
            declared['operation', match[1]] = file.name, text.count('\n', 0, match.start()) + 1
    markers = {'step test', 'prepass', 'generator operand', 'runtime bit op'}
    for key in old:
        if key[0] in markers:
            declared.setdefault(key, ('historical marker', ''))
    assert len(declared) >= 500, 'Check declaration scanner against current source'
    return old, declared


def references():
    """Find explicit mentions, including unsupported checks. Shared routes need manual review."""
    refs = defaultdict(list)
    for file in sorted((BACK/'emit_llvm_2').glob('*.php')):
        for line, text in enumerate(file.read_text().splitlines(), 1):
            for word in set(re.findall(r'\b\w+(?:::\w+)?', text)):
                refs[word].append(f'{file.name}:{line}')
    return refs


def write(folder):
    folder.mkdir(parents=True, exist_ok=True)
    old, declared = scan()
    refs = references()
    totals = Counter()
    with (folder/'inventory.tsv').open('w') as stream:
        writer = csv.writer(stream, delimiter='\t', lineterminator='\n')
        writer.writerow(['kind', 'name', 'source', 'line', 'initial_proposal', 'llvm2_explicit_mentions'])
        for (kind, name), (file, line) in sorted(declared.items()):
            symbol = f'{kind}::{name}' if line and kind != 'operation' else name
            hits = refs[symbol]
            totals[kind, bool(hits)] += 1
            writer.writerow([kind, name, file, line, old.get((kind, name), 'new'), ','.join(hits)])
    print('Current', len(declared), 'added', sorted(declared.keys()-old.keys()), 'removed', sorted(old.keys()-declared.keys()))
    for kind in sorted(set(kind for kind, _ in declared)):
        print(kind, totals[kind, True], 'mentioned of', totals[kind, True] + totals[kind, False])
    target = json.loads((ROOT/'compiler/metadata/linux-x86_64.json').read_text())
    (folder/'services.txt').write_text('\n'.join(sorted(target['services']))+'\n')
    print(len(target['services']), 'published services')


if __name__ == '__main__':
    write(Path(sys.argv[1]))
