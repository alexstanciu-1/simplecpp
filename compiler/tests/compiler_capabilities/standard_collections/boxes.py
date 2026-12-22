"""Boxing works with the core collections SDK alone. See fields.py for invocation."""
from pathlib import Path
import re
import sys
import tempfile

from census import census
from fields import clients, observe
from run import run, TARGETS


BODY = r'''
data struct Packet { public vector<string> $words; }
function once():vector<int> {echo "!"; return [3,5];}
$ints vector<int> = [2,3];
$words vector<string> = ["a\0b","a longer string beyond inline capacity"];
$p Packet={words:$words};
$a mixed=(mixed)once();
$b dynamic=(dynamic)$ints;
$u mixed=(mixed)$words;
$v dynamic=(dynamic)$words;
$s mixed=(mixed)$p;
$t dynamic=(dynamic)$p;
$ints[1]=7;
$words[0]="changed";
echo (int)$a[1],(int)$b[1],(string)$u[0],(string)$v[1];
echo (string)$s["words"][1],(string)$t["words"][0];
$l mixed="left";
$r mixed="right";
echo (string)($l.$r);
$x dynamic=3;
$y dynamic=4;
echo (int)($x+$y);
var_dump($s);
var_dump($t);
'''


def verify(work, trial):
    expected = None
    for target in TARGETS:
        _, rows = census(trial, {'boxes': BODY}, 'production', target, None)
        row = rows['boxes']
        assert row[:2] == ['run', 0] and row[3] == '', row
        current = (0, bytes.fromhex(row[2]), b'')
        if expected is not None:
            assert current == expected, (target, current, expected)
        expected = current
    assert expected[1].startswith(b'!53a\0b' + b'a longer string beyond inline capacity'*2 + b'a\0bleftright7'), expected
    print('production C++ and LLVM matched', flush=True)
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('boxes', BODY)
        assert not any('json' in path.name for path in paths), paths
        program = out/'bin/program'
        assert observe(program) == expected, client.name
        symbols = run('nm', '-C', '--defined-only', program).stdout
        assert not re.search(r'\bscpp::(?:vector_|hash_(?:int|string)|json::)', symbols)
        if sanitized:
            probe = client.instrument(out, paths, sanitized)
            assert observe(probe) == expected, client.name
        _, report, _ = client.build('boxes', BODY)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'boxed values passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='boxes-', dir=work))
    print(trial, flush=True)
    verify(work, trial)
