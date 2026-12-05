"""A checked child read creates exactly one independent vector of inline records."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = 'struct R {public string $s;public function __destruct(){echo "D",strlen($this->s);}}'
ops = ''
for name, container, initializer, key in [
    ('sequence', 'vector<vector<R>>', '[$v]', '0'),
    ('table', 'hash<vector<R>,string>', '["row"=>$v]', '"row"'),
]:
    ops += f'''function {name}():void {{
        $r R;$r->s="one";$v vector<R>=[$r];$rows {container}={initializer};
        echo "|";$snapshot=$rows[{key}];echo "A";$dst vector<R>=[];$dst=$rows[{key}];
        echo "B";$snapshot->clear();$dst->clear();echo "|";
    }}'''
expected = b'D0|ABD3D3|D3D3D3' * 2
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'ops': ops, 'main': 'sequence();table();return 8;'}, [
        (None, None, expected), ('ops', ops.replace('"one"', '"four"'), expected.replace(b'D3', b'D4')),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops']}} if llvm else {}))
