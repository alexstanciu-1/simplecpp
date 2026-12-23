"""Index the verified LLVM printer output once at SDK publication."""
import json
from pathlib import Path
import re
import sys


def pieces(path):
    text = path.read_text()
    attrs = dict(re.findall(r'^attributes (#\d+) = \{ (.*) \}$', text, re.M))
    body = []
    for line in text.splitlines():
        line = line.partition(';')[0].rstrip()
        if not line or line.startswith('attributes '):
            continue
        if not body and not line.startswith(('define ', 'declare ', '%"')):
            raise ValueError(line)
        if not body:
            line = re.sub(r'#\d+', lambda m: attrs[m[0]], line)
        body.append(line)
        if body[0].startswith('define ') and line != '}':
            continue
        name = line.split(' = ')[0] if line.startswith('%') else body[0].split('@')[1].split('(')[0]
        yield name, '\n'.join(body) + '\n'
        body.clear()
    if body:
        raise ValueError('incomplete LLVM body')


base = Path(sys.argv[1])
abi = dict(pieces(base.with_suffix('.abi.ll')))
parts = dict(pieces(base.with_suffix('.ll')))
index = {}
for name, text in parts.items():
    # A direct reference inside a body needs a declaration even when the caller
    # does not independently request the callee's optimization body.
    deps = set(re.findall(r'%"[^"]+"|(?<=@)[\w.]+', text)) - {name}
    pending = list(deps)
    while pending:
        dep = pending.pop()
        if dep.startswith('%'):
            for child in re.findall(r'%"[^"]+"', parts[dep]):
                if child not in deps:
                    deps.add(child)
                    pending.append(child)
    if deps - parts.keys():
        raise ValueError(deps - parts.keys())
    if text.startswith('define '):
        index[name] = dict(abi=abi[name], body=text, needs=sorted(deps))
    else:
        index[name] = dict(abi=text)
for name, text in abi.items():
    index.setdefault(name, dict(abi=text))
base.with_suffix('.json').write_text(json.dumps(index, indent=2) + '\n')
