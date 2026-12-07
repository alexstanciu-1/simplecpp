"""Cross-unit virtual calls use the selected receiver, the override and the caller's prepared default."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

base = 'class Rate {public virtual function price(int $x=2):int {return $x;}}'
child = '''class Night extends Rate {
    public override function price(int $x=9):int {return $x+10;}
    public virtual function extra():int {return 6;}
}'''
caller = '''function total(Rate $rate):int {return $rate->price();}
function extra(Night $rate):int {return $rate->extra();}
function replace(?Rate &$rate):int {$rate=new Rate();return 5;}'''
entry = '''$night=new Night(); $rate ?Rate=$night;
echo total($night),"/",extra($night),"/",$night->price(),"/",$rate->price(replace($rate)),"/",total($rate);return 8;'''
# The caller sees the polymorphic base. Only its concrete descendant supplies the interface.
api = 'class Asset {public virtual function id():int {return 1;}} interface Rated { public function amount():int; }'
implementation = """class Published extends Asset implements Rated {
    public override function amount():int { return 7; }
}
class Inherited extends Published {}"""
probe = """function supported(?Asset $item):bool {return $item instanceof Rated;}
function checked(Asset $item):Rated {return object_cast($item,Rated::class);}
function fromBase(Published $item):Rated {return $item;}
$item=new Inherited();
echo (int)supported(null),(int)supported(new Asset()),(int)supported($item),
     checked($item)->amount(),fromBase($item)->amount();return 8;"""
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    prefix = memcheck_prefix(work) if llvm else ()
    options = dict(executable_prefix=prefix, restart_before=(2, 4),
                   rebuilt={1: ['child'], 2: ['child'], 5: []}) if llvm else {}
    expected = b'12/6/19/15/2'
    revisions(work, 'php', dict(base=base, child=child, caller=caller, main=entry),
              [(None, None, expected), ('child', child.replace('+10', '+20'), b'22/6/29/25/2'),
               ('child', child, expected),
               ('base', base.replace('public virtual', 'public virtual function tax():int{return 3;} public virtual'), expected),
               ('base', base, expected), (None, None, expected)], **options)
    views = work / 'views'
    views.mkdir()
    options = dict(executable_prefix=prefix, restart_before=(2,), rebuilt={1: ['impl'], 2: ['impl'], 3: []}) if llvm else {}
    revisions(views, 'php', dict(api=api, impl=implementation, main=probe),
              [(None, None, b'00177'), ('impl', implementation.replace('return 7', 'return 9'), b'00199'),
               ('impl', implementation, b'00177'), (None, None, b'00177')], **options)
