"""Call all six general mixed predicates through the C++ and JS source surfaces."""
from pathlib import Path
import sys
import tempfile

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

kinds = ['null', 'bool', 'int', 'float', 'string', 'array']
values = ['null', 'false', '0', '0.0', '"0"', '[]']
rows = [bytes(49 if observed == actual else 48 for observed in kinds) for actual in kinds]
expected = b''.join(rows)
edited = b''.join(b'|' + row for row in rows)

with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    for flavor in ('cpp', 'js'):
        signature = 'void classify(mixed value)' if flavor == 'cpp' else 'function classify(value: mixed): void'
        api = signature + '{echo ' + ','.join('(int)is_'+k+'(value)' for k in kinds) + ';}'
        decl = 'mixed x' if flavor == 'cpp' else 'let x: mixed'
        main = decl+'=null;' + ''.join('x='+v+';classify(x);' for v in values) + 'return 8;'
        manifest = {'module.json': '{"general_api":true,"entry":"main.'+flavor+'"}'}
        checks = {'rebuilt': {1: ['api'], 2: []}} if '--llvm' in sys.argv else {}
        revisions(work, flavor, {'main': main, 'api': api}, [(None, None, expected),
                  ('api', api.replace('{echo ', '{echo "|",'), edited),
                  (None, None, edited)],
                  support_sources=manifest, **checks)
