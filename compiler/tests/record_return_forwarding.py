"""A fresh inline record is delivered through forwarding calls with one destructor."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = 'struct R {public int $n=7; public function __destruct(){echo "D",$this->n;}} class Box {public R $item;}'
factory = 'function build():R {$v R;return $v;}'
forward = '''
function select(bool $fresh,Box $input):R {
    if ($fresh){return build();}
    return $input->item;
}
function relay(bool $fresh,Box $input):R {return select($fresh,$input);}
'''
forward += """
function protectedFresh():R {try {return build();} finally {echo "T";}}
function protectedCopy(Box $input):R {
    try {try {return $input->item;} finally {echo "I";}}
    finally {echo "O";}
}
"""
entry = '''
$r=new Box();
{ $v=relay(true,$r);echo "F",$v->n; }
{ $v=relay(false,$r);$v->n=9;echo "B",$r->item->n; }
{ $v=protectedFresh();echo "V",$v->n; }
{ $v=protectedCopy($r);echo "P",$v->n; }
return 8;
'''
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main':entry, 'model':model, 'api':forward, 'factory':factory}, [
        (None,None,b'F7D7B7D9TD7V7D7ID7OD7P7D7D7'),
        ('factory',factory.replace('return $v;', '$v->n=3;return $v;'), b'F3D3B7D9TD3V3D3ID7OD7P7D7D7'),
        (None,None,b'F3D3B7D9TD3V3D3ID7OD7P7D7D7')], **({'restart_before': (1,), 'rebuilt': {1: ['factory'], 2: []}} if llvm else {}))
