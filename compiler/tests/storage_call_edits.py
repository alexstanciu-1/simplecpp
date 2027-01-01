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


def cases():
    caller = """
class Tree { public vector<Row> $rows; }
$t=new Tree();
$r Row;
$t->rows=[$r];
$result=CALL;
echo $result,":",$t->rows[0]->n;
return 8;
"""
    yield 'method', """
struct Row {
    public int $n=1;
    public function bump():int { BODY $this->n++; return $this->n; }
}
""", caller.replace('CALL', '$t->rows[0]->bump()')
    yield 'reference', """
function bump(int &$n):int { BODY $n++; return $n; }
""", 'struct Row { public int $n=1; }\n' + caller.replace('CALL', 'bump($t->rows[0]->n)')


def verify(sdk):
    for name, model, caller in cases():
        print(name, flush=True)
        model += 'function helper():void { echo "unexpected"; }'
        safe = model.replace('BODY', '')
        unsafe = model.replace('BODY', 'helper();')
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
