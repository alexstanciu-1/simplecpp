"""Preserve an interface's dispatch table through weak fields, vector copies, returns and expiration."""
from pathlib import Path
import os
import re
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

provider = '''
interface Priced {public function price():int;}
final class BaseRate implements Priced {
    public override function price():int {return 4;}
    public function __destruct() {echo "D";}
}
final class PeakRate implements Priced {
    public override function price():int {return 9;}
}
struct Quote {public weak<Priced> $rate;}
function absent():?BaseRate {echo "A";return null;}
function optional_view(?BaseRate $rate):?Priced {return $rate;}
function fresh_view():Priced {return new PeakRate();}
function required_view():Priced {return absent();}
function observe(Priced $rate):weak<Priced> {return weak($rate);}
function read_price(Priced $rate):int {return $rate->price();}
'''
main = '''
$empty Quote;if (!$empty->rate->is_empty()) {return 1;}
$a ?BaseRate=new BaseRate();$b=new PeakRate();
$empty->rate=observe($a);$rows vector<Quote> =[];$rows[]=$empty;
$empty->rate=observe($b);$rows[]=$empty;$copy=$rows;
$x=lock($copy[0]->rate);$y=lock($copy[1]->rate);
echo read_price($x),read_price($y);$a=null;echo read_price($x);$x=null;
if ($copy[0]->rate->is_empty() || lock($copy[0]->rate)!==null) {return 2;}
echo read_price(lock($rows[1]->rate)),(int)(optional_view(null)===null),read_price(fresh_view());return 8;'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    options = dict(executable_prefix=memcheck_prefix(work), restart_before=(2,),
                   rebuilt={1: ['provider'], 2: ['provider'], 3: []}) if llvm else {}
    revisions(work, 'php', dict(main=main, provider=provider),
              [(None, None, b'494D919'), ('provider', provider.replace('return 4;', 'return 7;'), b'797D919'),
               ('provider', provider, b'494D919'), (None, None, b'494D919')], **options)
    bad = 'function wrong(Priced $view):PeakRate {echo "C";return object_cast($view, PeakRate::class);}'
    guard(work, 'php', 'wrong_class', provider + bad + 'wrong(new BaseRate());return 8;',
          'invalid_object_cast', expected_stdout=b'CD')
    if llvm:
        ir = ''.join(path.read_text() for path in (work / 'php-ir').glob('*.ll'))
        modes = re.findall(r'(?:call|invoke) void @fresh_record_select_interface\([^\n)]*, i64 0, i64 ([01])\)', ir)
        assert set(modes) == {'0', '1'}, modes
    elif os.getenv('SCPP_CPP_BACKEND') == 'cpp_via_middleware':
        headers = [path.read_text() for path in (work / 'php-out').rglob('*.hpp')]
        assert any('if (source.ptr) source.ptr->retain_strong();' in text for text in headers)
        assert any('if (!source.ptr) ::scpp::throw_empty_owner();' in text for text in headers)
    guard(work, 'php', 'required_view', provider + 'required_view();return 8;', 'ownership_empty_access',
          expected_stdout=b'A', **(dict(executable_prefix=options['executable_prefix']) if llvm else {}))
