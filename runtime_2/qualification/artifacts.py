"""Count published LLVM bodies in a rehearsal without including failed or stale builds."""
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import re
import subprocess


def inventory(path):
    manifest = json.loads((path/'gen/llvm-manifest.json').read_text())
    for key in ('support_sources','native_sources','helper_calls','bindings'):
        assert not manifest[key], (path,key)
    stats = Counter()
    names = set()
    fallbacks = []
    definitions = re.compile(r'^define (.*?)@([^\s(]+)\(', re.M)
    for origin,filename in manifest['sources'].items():
        assert filename.endswith('.ll') and Path(filename).name == filename, filename
        source = (path/'gen'/filename).read_bytes()
        assert hashlib.sha256(source).hexdigest() == manifest['artifacts'][filename], (path,filename)
        stats['units'] += 1
        stats['bytes'] += len(source)
        provider = origin == '@runtime_2/text'
        if provider:
            stats['text_bytes'] += len(source)
        for attrs,name in definitions.findall(source.decode()):
            if 'available_externally' in attrs:
                stats['visible'] += 1
            elif name.startswith('fn_g.'):
                assert name not in names, (path,name)
                names.add(name)
                stats['shared'] += 1
            elif name.startswith('fn_Q_') and '_internal_7_generic_internal_' in name:
                fallbacks.append(name)
                stats['concrete'] += 1
            elif name.startswith('fn_'):
                stats['ordinary'] += 1
            elif provider and name.startswith('r2.'):
                stats['text_functions'] += 1
            elif name != 'main':
                stats['support'] += 1
    binary = path/'bin/program'
    stats['executable_bytes'] = binary.stat().st_size
    dynamic = subprocess.check_output(['readelf','-d',binary],text=True)
    assert re.findall(r'\(NEEDED\).*?\[(.*?)\]',dynamic)==['libc.so.6'], path
    return dict(id=path.name,counts=dict(stats),concrete=fallbacks)


def selected(root):
    if (root/'report.jsonl').is_file():
        for line in (root/'report.jsonl').read_text().splitlines():
            item=json.loads(line)
            if item['status']=='passed':
                yield root/item['id']
    else:
        for folder in sorted(root.iterdir()):
            if (folder/'gen/llvm-manifest.json').is_file() and (folder/'bin/program').is_file():
                yield folder


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work',type=Path)
    parser.add_argument('report',type=Path)
    args = parser.parse_args()
    if not __debug__:
        parser.error('Enable assertions')
    items = [inventory(path) for path in selected(args.work)]
    assert items
    totals = Counter()
    for item in items:
        totals.update(item['counts'])
        if item['concrete']:
            print(item['id'],len(item['concrete']),'concrete generic functions')
    args.report.write_text(''.join(json.dumps(row,sort_keys=True)+'\n' for row in items))
    print(len(items),'programs',dict(totals))
