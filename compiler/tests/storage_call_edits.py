"""Compare retained and fresh field-rooted calls after editing only the callee body."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


CHECK = """
$changes = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$unchanged_through = count($changes) - 1;
require 'collection_edit_check.php';
"""


def cases(sdk):
    helper = 'function helper():void { echo "unexpected"; }'
    setup = """
class Tree { public vector<Row> $rows; }
$t=new Tree();
$r Row;
$t->rows=[$r];
"""
    caller = setup + """
$result=CALL;
echo $result,":",$t->rows[0]->n;
return 8;
"""
    method = helper + """
struct Row {
    public int $n=1;
    public function bump():int { BODY $this->n++; return $this->n; }
}
"""
    reference = helper + """
function bump(int &$n):int { BODY $n++; return $n; }
"""
    row = 'struct Row { public int $n=1; }\n'
    yield 'method', method, caller.replace('CALL', '$t->rows[0]->bump()'), 'helper();'
    yield 'reference', reference, row + caller.replace('CALL', 'bump($t->rows[0]->n)'), 'helper();'
    if sdk:
        loop = setup + """
foreach ($t->rows as &$item) {
    $result=CALL;
    echo $result,":";
}
echo $t->rows[0]->n;
return 8;
"""
        yield 'loop-method', method, loop.replace('CALL', '$item->bump()'), 'helper();'
        yield 'loop-reference', reference, row + loop.replace('CALL', 'bump($item->n)'), 'helper();'
        yield 'ordinary', 'function two():int { BODY return 2; }', """
struct Slot { public int $n=1; }
class Session { public static ?self $current=null; public vector<Slot> $rows; }
$s=new Session();
Session::$current=$s;
$x Slot;
$s->rows[]=$x;
$s->rows[0]->n=two();
return 8;
""", '$alias=Session::$current ?? new Session(); $alias->rows=[];'


def verify(sdk):
    for name, model, caller, invalidation in cases(sdk):
        print(name, flush=True)
        safe = model.replace('BODY', '')
        unsafe = model.replace('BODY', invalidation)
        changes = [(safe, caller, None), (unsafe, caller, 'survives the call'), (safe, caller, None)]
        with TemporaryDirectory(prefix='storage-call-') as work:
            command = [os.getenv('PHP_EXECUTABLE', 'php'), '-r', CHECK, work]
            if sdk:
                command.append(sdk.resolve())
            subprocess.run(command, cwd=Path(__file__).parent, input=json.dumps(changes), text=True, check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    verify(parser.parse_args().sdk)
