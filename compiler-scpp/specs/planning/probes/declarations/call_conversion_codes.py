"""Run call conversion storage, settlement, lookup and reset with the mirror's uint16 codes."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = repo / 'compiler-scpp'
calls = (mirror / '03_parse/structures/functions.phs').read_text().split('class ast_call_expression extends', 1)[1]
call = calls.split('/** The final positional operand', 1)[0]
codes = (mirror / 'types/conversion.phs').read_text().split('final class value_conversion', 1)[1]
constants = '\n'.join(re.findall(r'^\s*public const uint16 [^;]+;', codes, re.M))
methods = ['bind_target', 'settle_runtime', 'settle_callable_call', 'settle_construction', 'settle_function',
           'has_runtime_conversions', 'conversion', 'reset_preparation']
storage = call[call.index('private weak<prepared_call_target>'):call.index('/** CONSTRUCTOR */')]
model = 'final class value_conversion {' + constants + '\n}\n' + '''
struct constant_fact {}
class type_definition { public virtual function tag():int {return 0;} }
class class_union_type_definition extends type_definition {public weak<ast_call_expression> $seen;
    public type_definition $view;
    public function __construct() {$this->view=new shared_record_type_definition();}
    public function receiver_view(ast_call_expression $call):?type_definition {$this->seen=weak($call); return $this->view;}}
class shared_record_type_definition extends type_definition {}
interface prepared_call_target { public function name():string; }
class symbol_entry implements prepared_call_target {
    public override function name():string {return "entry";}
    public runtime_function $implementation;
    public function __construct() {$this->implementation=new runtime_function();}
    public function callable_implementation():?runtime_function {return $this->implementation;}
}
class called_method_instance extends symbol_entry {}
class ast_local_binding extends symbol_entry {}
class callback_type_definition {public type_definition $result; public function __construct(set:$result) {}}
class runtime_function {
    public function parameter_count():int {return 2;}
    public type_definition $result;
    public function __construct() {$this->result=new type_definition();}
    public function return_type_def():type_definition {return $this->result;}
}
class expr {
    public ?type_definition $settled=null;
    public function settle_value(type_definition $type, constant_fact $fact):void {$this->settled=$type;}
    public virtual function reset_preparation():void {}
}
class ast_call_expression extends expr {
    public vector<expr> $arguments=[];
    public bool $ancestor_dispatch=false;
    public bool $interface_dispatch=false;
    public ?string $mt_operation=null;
    public ?string $segment_borrow=null;
    public ?string $cardinality=null;
    public bool $suspending_operands=false;
''' + storage
for name in methods:
    model += re.search(r'^\t(?:private|public) [^\n]*function ' + name + r'\(.*?^\t}', call, re.M | re.S)[0] + '\n'
model += '}'
main = '''
function missing(ast_call_expression $call,uint32 $index):bool {
    try {$code=$call->conversion($index);}
    catch (Exception $error) {return $error->get_message() === "Argument conversion is not settled";}
    return false;
}
$c=new ast_call_expression();
$r=new runtime_function();
if (!missing($c,0)) {return 1;}
$c->settle_runtime($r);
if ($c->has_runtime_conversions() || $c->conversion(1) !== value_conversion::identity || !missing($c,2)) {return 2;}
$a=(uint16)(value_conversion::EXTRACT | value_conversion::integer_widen);
$b=(uint16)(value_conversion::WRAP | value_conversion::integer_checked);
$codes vector<uint16>=[$b,$a];
$c->settle_runtime($r,$codes);
if (!$c->has_runtime_conversions() || $c->conversion(0) !== $b || $c->conversion(1) !== $a) {return 3;}
$c->settle_runtime($r,[$a]);
if ($c->conversion(0) !== $a || $c->conversion(1) !== value_conversion::identity) {return 4;}
$t=new shared_record_type_definition();
$c->settle_construction(new symbol_entry(),$t,[$b]);
if ($c->conversion(0) !== $b || !missing($c,1)) {return 5;}
$c->settle_callable_call(null,new callback_type_definition($t),[$a,$b]);
if ($c->conversion(0) !== $a || $c->conversion(1) !== $b) {return 6;}
$c->arguments = [new expr(),new expr()];
$target=new symbol_entry();
$union=new class_union_type_definition();
$target->implementation->result=$union;
ast_call_expression::settle_function($c,$target,[$b,$a]);
if (lock($union->seen) !== $c || $c->settled !== $union->view) {return 10;}
if ($c->conversion(0) !== $b || $c->conversion(1) !== $a || !missing($c,2)) {return 9;}
$c->reset_preparation();
if ($c->has_runtime_conversions() || !missing($c,0)) {return 7;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
