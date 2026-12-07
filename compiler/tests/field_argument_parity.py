"""Bind a named field reference before a later written argument replaces its outer owner."""
import os
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

types = '''
class Box {
    public int $n=2;
    public function __destruct() {echo "D",$this->n;}
}
class Runner {
    public function apply(int $input,int &$field):int {$field=$field+$input;return $field;}
}
function replace_box(Box &$box,int $divisor):int {echo "R";$box=new Box();return 6/$divisor;}
'''
main = '''$runner=new Runner();$box=new Box();
echo $runner->apply(field:$box->n,input:replace_box($box,1)),":",$box->n;return 8;'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    options = dict(executable_prefix=memcheck_prefix(work), restart_before=(2,),
                   rebuilt={1: ['types'], 2: ['types'], 3: []}) if llvm else {}
    revisions(work, 'php', dict(main=main, types=types),
              [(None, None, b'RD88:2D2'), ('types', types.replace('return 6/', 'return 7/'), b'RD99:2D2'),
               ('types', types, b'RD88:2D2'), (None, None, b'RD88:2D2')], **options)
    if os.getenv('SCPP_CPP_BACKEND') == 'cpp_via_middleware' and not llvm:
        units = ''.join(path.read_text() for path in (work / 'php-out').rglob('*.cpp'))
        assert 'auto& selected_argument_0' in units and 'field_owner_0' in units
    guard(work, 'php', 'throwing_argument', types+main.replace('$box,1', '$box,0'), 'division_by_zero',
          expected_stdout=b'RD2D2', **(dict(executable_prefix=options['executable_prefix']) if llvm else {}))
