"""Owned target selection, cross-unit value transport and empty invocation."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions, guard

provider = '''
class Handler {public function<int(int)> $run;}
function install(Handler $h):int {$h->run=fn($n)=>$n+20;return arg();}
function price(int $n):int {return $n+3;}
function build():function<int(int)> {return price(...);}
function apply(function<int(int)> $op):int {$n=$op(1);clean($op);return $n;}
function arg():int {echo "A";return 2;}
'''
entry = '''
$f=build();$saved=$f;
$replace=function() use (&$f):int {$f=fn($n)=>$n+20;return 2;};
echo $f($replace()),"/",$f(1),"/",apply($saved);
$h=new Handler();$h->run=$saved;echo "/",($h->run)(install($h)),"/",($h->run)(1);
clean($f);if (!isset($f) && $saved) {echo "S";}
return 8;
'''
absent = '$h=new Handler();echo ($h->run)(install($h));return 8;'
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    edits = [(None, None, b'5/21/4/A5/21S'), ('provider', provider.replace('+3', '+4'), b'6/21/5/A6/21S'),
             ('provider', provider, b'5/21/4/A5/21S'), (None, None, b'5/21/4/A5/21S')]
    # C++ also compares each revision to fresh output. Keep its default run below three seconds.
    if not llvm and '--all-edits' not in sys.argv:
        edits = edits[:1]
    if llvm:
        edits.append(('main', absent, (1, b'A', b'std::exception\n')))
    revisions(work, 'php', dict(main=entry, provider=provider), edits,
              **({'restart_before': (2,), 'rebuilt': {1: ['provider'], 2: ['provider'], 3: [], 4: ['main']},
                  'executable_prefix': memcheck_prefix(work)} if llvm else {}))
    if not llvm:
        guard(work, 'php', 'absent', provider + absent, exception_type='std::bad_function_call',
              exception_header='functional', expected_stdout=b'A')
