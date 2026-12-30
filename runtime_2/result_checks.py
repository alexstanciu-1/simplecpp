"""Cross-unit correctness and cleanup for authored Runtime 2 results."""

PRODUCER = r'''function authored_text(int $mode):result<string> {
    if ($mode === 0) { return ""; }
    if ($mode === 1) { return "inline"; }
    if ($mode === 2) { return "text occupying heap storage beyond the inline extent"; }
    return new Exception("long authored diagnostic containing a raw\0byte");
}
function forward_text(int $mode):result<string> { return authored_text($mode); }
function throw_authored_text():int {
    try {throw new Exception(authored_message());}
    finally {echo "P";}
}
function authored_message():string {
    echo "E";
    return "long authored diagnostic containing a raw\0byte";
}
function pending_text(int $mode, int $divisor):result<string> {
    $result = authored_text($mode);
    try {
        try { return $result; }
        finally { echo is_success($result) ? "S" : "F"; }
    } finally { echo 1 / $divisor; }
}
function checked_text(int $mode):int {
    if ($mode === 0) {
        $result = forward_text(3);
        $text string = "keep";
        try { $extracted string = $result; $text = $extracted; }
        catch (Exception $error) {echo "unexpected catch";}
        finally { echo $text, "/", $result->error()->get_line(); }
    } else {
        try { $text string = forward_text(3); }
        catch (Exception $error) {echo "unexpected catch";}
        finally { echo "temporary"; }
    }
    return 99;
}
function nullable_text_reply(int $mode):result<?string> {
    if ($mode === 0) {return null;}
    if ($mode === 3) {return new Exception("long diagnostic from the nullable text producer");}
    $payload ?string = $mode === 1 ? "" : "text occupying heap storage beyond the inline extent";
    return $payload;
}
function nullable_text_forward(int $mode):result<nullable<string>> {
    try {return nullable_text_reply($mode);}
    finally {echo "F";}
}
function nullable_text_sentinel(int $mode):result_or_bool<nullable<string>> {
    if ($mode === 0) {return false_sentinel;}
    if ($mode === 1) {return true_sentinel;}
    if ($mode === 2) {return null;}
    $payload ?string = $mode === 3 ? "" : "text occupying heap storage beyond the inline extent";
    return $payload;
}
function nullable_text_sentinel_forward(int $mode):result_or_bool<?string> {
    try {return nullable_text_sentinel($mode);}
    finally {echo "F";}
}
struct ResultItem {
    public int $id;
    public string $text;
    public function __destruct(){echo "D",$this->id;}
}
function make_result_item(int $mode):result<ResultItem> {
    if ($mode === 0) return new Exception("candidate failed");
    $item ResultItem;
    $item->id=$mode;
    $item->text="the text exceeds the inline allocation threshold";
    return $item;
}
function relay_result_item(int $mode, int $divisor):result<ResultItem> {
    try {return make_result_item($mode);}
    finally {echo "F",8/$divisor;}
}
function maybe_result_item(int $mode):result<?ResultItem> {
    if ($mode === 0) return new Exception("candidate failed");
    if ($mode === -1) return null;
    $item ResultItem;
    $item->id=$mode;
    $item->text="the text exceeds the inline allocation threshold";
    return $item;
}
function relay_maybe_result_item(int $mode, int $divisor):result<nullable<ResultItem>> {
    try {return maybe_result_item($mode);}
    finally {echo "F",8/$divisor;}
}
function authored_nullable_float(int $mode):result<?float> {
    if ($mode === 0) return null;
    if ($mode === 1) return -17.5;
    return new Exception("candidate failed");
}
function authored_nullable_bool(int $mode):result<?bool> {
    if ($mode === 0) return null;
    if ($mode === 1) return false;
    return new Exception("candidate failed");
}
'''

ERROR = 'long authored diagnostic containing a raw\0byte'
HEAP = 'text occupying heap storage beyond the inline extent'



def verify_scalar_result_elvis(case):
    case('authored_word_elvis', r'''
        function left(float $value):result<float> {echo "L";return $value;}
        function right():result<float> {echo "R";return 4.5;}
        function no():result<bool> {echo "B";return false;}
        function yes():result<bool> {echo "T";return true;}
        $zero=left(-0.0) ?: right();
        if (take($float) = $zero) {if ($float !== 4.5) return 1;}
        else {return 1;}
        $inf=1e300*1e300;
        $nan=left($inf-$inf) ?: right();
        if (take($float) = $nan) {if ($float === $float) return 2;}
        else {return 2;}
        $bool=no() ?: yes();
        if (take($flag) = $bool) {if (!$flag) return 3;}
        else {return 3;}
    ''', out='LRLBT')
    case('authored_failed_word_elvis', r'''
        function left():result<int> {echo "L";return new Exception("stored error");}
        function right():result<int> {echo "unexpected";return 7;}
        function select_word():result<int> {return left() ?: right();}
        $held=12;
        try {$held = (int)select_word();}
        finally {echo "F", $held;}
    ''', code=1, out='LF12', err='carrier_no_value\n')


def verify(case, work, module, build):
    source = work / 'app' / 'result_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(PRODUCER)
    try:
        verify_scalar_result_elvis(case)
        case('authored_root_throw', 'try {echo throw_authored_text();} finally {echo "F";}',
             code=1, out='EPF', err=ERROR+'\n')
        case('authored_root_catch', '''
            $held Exception;
            try {throw_authored_text();}
            catch (Exception $error) {$held=$error;echo "C";}
            finally {echo "F";}
            echo $held->get_message();
        ''', out='EPCF' + ERROR)
        case('authored_root_rethrow', '''
            try {
                try {throw_authored_text();}
                catch (Exception $error) {$error=new Exception("new");echo $error->get_message();throw;}
                finally {echo "F";}
            } catch (Exception $original) {echo $original->get_message();}
        ''', out='EPnewF' + ERROR)
        case('authored_root_catch_guard', '''
            function checked_guard(int $v):int {return 1/$v;}
            try {echo checked_guard(0);}
            catch (Exception $error) {echo "unexpected";}
            finally {echo "F";}
        ''', code=1, out='F', err='division_by_zero\n')
        case('authored_root_supersedes', '''
            try {echo "A";throw new Exception("first diagnostic requiring owned heap storage");}
            finally {echo "B";throw new Exception("second diagnostic requiring owned heap storage");}
        ''', code=1, out='AB', err='second diagnostic requiring owned heap storage\n')
        case('authored_text_result', f'''$kept string = "unchanged";
$result = forward_text(3);
take($kept, $error, $ok) = $result;
if ($ok || $kept !== "unchanged" || !$error || is_success($result)) {{ return 1; }}
if ($error->get_file() !== "app/result_provider.phs" || $error->get_line() !== 5) {{ return 2; }}
if ($result->error()->get_message() !== "long authored diagnostic containing a raw\\0byte") {{ return 3; }}
take($kept, $error, $ok) = forward_text(0);
if (!$ok || $error || $kept !== "") {{ return 4; }}
$inline = forward_text(1);
if (take($value) = $inline) {{ if ($value !== "inline") {{ return 5; }} }} else {{ return 5; }}
take($kept, $error, $ok) = pending_text(2, 1);
if (!$ok || $error || $kept !== "{HEAP}") {{ return 6; }}
take($kept, $error, $ok) = pending_text(3, 1);
if ($ok || !$error || $kept !== "{HEAP}") {{ return 7; }}
echo $error->get_message();
return 0;''', out='S1F1' + ERROR)
        for mode, marker in ((2, 'S'), (3, 'F')):
            case(f'authored_text_cancel_{mode}', f'''$kept string = "keep";
try {{ take($kept) = pending_text({mode}, 0); }}
finally {{ echo $kept; }}
return 99;''', code=1, out=marker + 'keep', err='division_by_zero\n')

        # The scalar entry unit has no canonical string signature or carrier.
        case('authored_text_retain', 'return checked_text(0);', code=1, out='keep/5', err='carrier_no_value\n')
        case('authored_text_consume', 'return checked_text(1);', code=1, out='temporary', err='carrier_no_value\n')
        case('authored_text_no_error', 'forward_text(1)->error(); return 99;',
             code=1, err='result_no_error\n')
        case('authored_text_operators', f'''$left = forward_text(1);
$right = forward_text(2);
if ($left >= $right || $left >= "t") {{return 1;}}
$joined = $left . $right;
$joined .= forward_text(1);
echo $joined;''', out='inline' + HEAP + 'inline')
        case('authored_checked_text_comparison', '''
function replace_peer(string &$source): result<string> {
    echo "R";
    $prior = $source;
    $source = "replacement";
    return $prior;
}
$local = "old\\0managed text longer than inline";
echo $local === replace_peer($local), "|", $local, "|";
echo forward_text(1) === "inline", "|", forward_text(1) !== forward_text(2);
''', out='Rtrue|replacement|true|true')
        for label, expression, trace in (
            ('concat_left', '$kept = failed() . right();', 'Lkeep'),
            ('concat_right', '$kept = right() . failed();', 'RLkeep'),
            ('order', 'if (failed() < right()) echo "unexpected";', 'Lkeep'),
            ('equality', 'if (failed() === right()) echo "unexpected";', 'Lkeep'),
        ):
            case('authored_text_operator_' + label, f'''
function failed(): result<string> {{echo "L"; return forward_text(3);}}
function right(): string {{echo "R"; return "right";}}
$kept = "keep";
try {{ {expression} }} finally {{echo $kept;}}
''', code=1, out=trace, err='carrier_no_value\n')
        mixed_producers = '''
function text_peer(int $mode):result<string> {echo "T"; return forward_text($mode);}
function word_peer(bool $fail):result<int> {
    echo "W";
    if ($fail) return new Exception("word comparison failed");
    return 0;
}
'''
        case('authored_heterogeneous_checked_values', mixed_producers + '''
echo text_peer(2) === word_peer(false), "|", word_peer(false) === text_peer(0), "|";
echo text_peer(0) !== word_peer(false), "|", word_peer(false) !== text_peer(2);
''', out='TWfalse|WTfalse|TWtrue|WTtrue')
        for left, right, trace in (
            ('text_peer(3)', 'word_peer(false)', 'T'),
            ('word_peer(true)', 'text_peer(2)', 'W'),
            ('word_peer(false)', 'text_peer(3)', 'WT'),
            ('text_peer(2)', 'word_peer(true)', 'TW'),
        ):
            case('authored_heterogeneous_checked_failure_' + trace, mixed_producers + f'''
$kept bool = true;
try {{ $kept = {left} === {right}; }}
catch (Exception $error) {{echo "unexpected catch";}}
finally {{echo $kept;}}
''', code=1, out=trace + 'true', err='carrier_no_value\n')
        case('authored_nullable_text_result', f'''$kept ?string = "prior";
take($kept,$reason,$ok) = nullable_text_forward(0);
if (!$ok || $reason || isset($kept)) {{return 1;}}
take($kept,$reason,$ok) = nullable_text_forward(1);
if (!$ok || $reason || !isset($kept) || (string)$kept !== "") {{return 2;}}
take($kept,$reason,$ok) = nullable_text_forward(2);
if (!$ok || $reason || (string)$kept !== "{HEAP}") {{return 3;}}
$result = nullable_text_forward(3);
take($kept,$reason,$ok) = $result;
if ($ok || !$reason || is_success($result) || (string)$kept !== "{HEAP}") {{return 4;}}
if ($reason->get_file() !== "app/result_provider.phs") {{return 5;}}
echo $reason->get_message();
''', out='FFFFlong diagnostic from the nullable text producer')
        case('authored_nullable_text_sentinel', f'''$kept ?string = "prior";
$f = nullable_text_sentinel_forward(0); $t = nullable_text_sentinel_forward(1);
$n = nullable_text_sentinel_forward(2); $e = nullable_text_sentinel_forward(3);
$s = nullable_text_sentinel_forward(4);
take($kept,$ok) = $f;
if ($ok || is_success($f) || $f !== false || (string)$kept !== "prior") {{return 1;}}
take($kept,$ok) = $t;
if ($ok || is_success($t) || $t !== true || (string)$kept !== "prior") {{return 2;}}
take($kept,$ok) = $n;
if (!$ok || !is_success($n) || isset($kept) || $n !== null) {{return 3;}}
take($kept,$ok) = $e;
if (!$ok || !is_success($e) || !isset($kept) || (string)$kept !== "") {{return 4;}}
take($kept,$ok) = $s;
if (!$ok || (string)$kept !== "{HEAP}" || $s !== nullable_text_reply(2)) {{return 5;}}
echo "ok";
''', out='FFFFFok')
        for label, expr, out in (
            ('error_first', 'nullable_text_forward(3) === nullable_text_sentinel_forward(1)', 'F'),
            ('sentinel_first', 'nullable_text_sentinel_forward(1) === nullable_text_forward(3)', 'FF'),
        ):
            case('authored_nullable_text_peer_'+label, f'echo {expr};',
                 code=1, out=out, err='carrier_no_value\n')
        case('authored_nullable_text_output', r'''
function binary_text():result_or_bool<?string> {return "a\0b";}
$f=nullable_text_sentinel(0); $t=nullable_text_sentinel(1);
$n=nullable_text_sentinel(2); $b=binary_text();
echo $f,"|",$t,"|",$n,"|",$b,"|",(string)$f,"|",(string)$t,"|",(string)$b;
''', out='false|true||a\0b|false|true|a\0b')
        case('authored_nullable_text_empty_cast', '''
$kept="prior";
try {$kept=(string)nullable_text_sentinel_forward(2);}
finally {echo $kept;}
''', code=1, out='Fprior', err='carrier_no_value\n')
        case('authored_record_result', '''$item ResultItem; $item->id=1;
take($item,$err,$ok)=relay_result_item(7,2);
echo "S",$item->id,"|",$item->text;
''', out='D7F4D7S7|the text exceeds the inline allocation thresholdD7')
        case('authored_record_result_failure', '''$item ResultItem; $item->id=1;
take($item,$err,$ok)=relay_result_item(0,2);
echo "E",$item->id,"|",$err->get_message();
''', out='F4E1|candidate failedD1')
        case('authored_record_result_cancel', '''$item ResultItem; $item->id=1;
try {take($item,$err,$ok)=relay_result_item(7,0);}
finally {echo "X",$item->id;}
''', code=1, out='D7FD7X1D1', err='division_by_zero\n')
        case('authored_nullable_record_result', '''$item ?ResultItem=null;
take($item,$err,$ok)=relay_maybe_result_item(7,2);
echo "S",$item->id,"|",$item->text;
take($item,$err,$ok)=relay_maybe_result_item(0,2);
if ($ok || !$err || $item->id !== 7) return 1;
echo "|E",$err->get_message();
take($item,$err,$ok)=relay_maybe_result_item(-1,2);
if (!$ok || $err) return 2;
echo "N",isset($item);
''', out='D7F4D7S7|the text exceeds the inline allocation thresholdF4|Ecandidate failedF4D7Nfalse')
        case('authored_nullable_record_result_cancel', '''$item ?ResultItem=null;
try {take($item,$err,$ok)=relay_maybe_result_item(7,0);}
finally {echo "X",isset($item);}
''', code=1, out='D7FD7Xfalse', err='division_by_zero\n')
        for variant, declared, producer in (
            ('inline', 'ResultItem', 'make_result_item(0)'),
            ('nullable', '?ResultItem', 'maybe_result_item(0)'),
        ):
            case(f'authored_{variant}_record_failed_extraction', f'''
$held = {producer};
try {{ $value {declared} = $held; echo "unexpected value"; }}
catch (Exception $error) {{echo "unexpected catch";}}
finally {{echo $held->error()->get_message();}}
''', code=1, out='candidate failed', err='carrier_no_value\n')
        for scalar, value in (('float', '-17.5'), ('bool', 'false')):
            case('authored_nullable_'+scalar, f'''$kept ?{scalar}=null;
take($kept,$reason,$ok)=authored_nullable_{scalar}(1);
if (!$ok || $reason || $kept !== {value}) return 1;
take($kept,$reason,$ok)=authored_nullable_{scalar}(2);
if ($ok || !$reason || $kept !== {value}) return 2;
echo $reason->get_message(),"|";
take($kept,$reason,$ok)=authored_nullable_{scalar}(0);
if (!$ok || $reason || $kept !== null) return 3;
echo "ok";
''', out='candidate failed|ok')
        for scalar, failure, diagnostic in (
            ('string', 'nullable_text_reply(3)', 'long diagnostic from the nullable text producer'),
            ('bool', 'authored_nullable_bool(2)', 'candidate failed'),
            ('float', 'authored_nullable_float(2)', 'candidate failed'),
        ):
            for operation, read in (
                ('initialize', f'$value ?{scalar} = $held; echo isset($value);'),
                ('cast', f'echo ({scalar})$held;'),
            ):
                case(f'authored_nullable_{scalar}_failed_{operation}', f'''
$held = {failure};
try {{ {read} }}
catch (Exception $error) {{echo "unexpected catch";}}
finally {{echo $held->error()->get_message();}}
''', code=1, out=diagnostic, err='carrier_no_value\n')
        producer = [path.read_text() for path in (work/'authored_text_result'/'gen').glob('llvm-*.ll')]
        joined = '\n'.join(producer)
        assert 'define i64 @fn_authored_text(ptr %out, i64 %p0)' in joined
        assert 'call i64 @fn_authored_text(ptr %call.' in joined
        assert 'trunc i64 %call.' in joined
        assert 'ptr @root.error.finish' in joined
        assert 'call i64 @text.result.deliver(ptr %out' in joined
        module['sources'] = ['main.phs']
        case('authored_text_same_unit', PRODUCER + '''
echo authored_text(0), authored_text(1), authored_text(3);
echo match (authored_text(3)) { "" => "empty", default => "default" };
if (authored_text(1)) { echo "true"; }
if (authored_text(0)) { return 98; }
return checked_text(1);''', code=1, out='inline' + ERROR + 'defaulttruetemporary', err='carrier_no_value\n')
        module['sources'].append(source.name)

        case('authored_text_derived_failure', '''
class Child extends Exception {}
function failed_text():result<string> {return new Child();}
echo failed_text()->error()->get_message();
''', out='Exception')
        for name, denied, witness in (
            ('parameter', 'function unsupported(result<string> $r):void {}', 'Result parameters are unavailable'),
            ('reference', 'function unsupported(result<string> &$r):void {}', 'Result parameters are unavailable'),
            ('field', 'struct X { public result<string> $member; }', 'Result protocols cannot be stored'),
            ('nested_result', 'function unsupported():result<result<string>> {return null;}', 'Unavailable runtime specialization'),
        ):
            build(denied, name=f'deny_authored_text_{name}', reject=witness)
    finally:
        module.clear()
        module.update(original)
        source.unlink()



def checked_owner_results(case, verify_ir, inject, work, module, build):
    source = work/'app/owner_result_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''struct OwnerRow {
    public int $id;
    public function __construct(int $id) {$this->id=$id;}
    public function __destruct() {echo "D",$this->id;}
}
function owner_reply(int $id):result<shared<OwnerRow>> {
    if ($id<0) {return new Exception("producer failure");}
    if ($id===0) {return null;}
    return new OwnerRow($id);
}
function observe_owner(shared<OwnerRow> $owner):result<weak<OwnerRow>> {return weak($owner);}
function expired_owner():result<weak<OwnerRow>> {
    $owner shared<OwnerRow> = new OwnerRow(2);
    return weak($owner);
}
function missing_observer():result<weak<OwnerRow>> {return new Exception("weak failure");}
function relay_owner(int $id, int $gate):result<shared<OwnerRow>> {
    try {return owner_reply($id);}
    finally {echo "F",8/$gate;}
}
function relay_observer(shared<OwnerRow> $owner, int $gate):result<weak<OwnerRow>> {
    try {return observe_owner($owner);}
    finally {echo "W",8/$gate;}
}
function sentinel_owner(int $id, string $mark):result_or_false<shared<OwnerRow>> {
    echo $mark;
    if ($id<0) {return false_sentinel;}
    if ($id===0) {return null;}
    return new OwnerRow($id);
}
function relay_sentinel_owner(int $id,int $gate):result_or_false<shared<OwnerRow>> {
    try {return sentinel_owner($id,"P");}
    finally {echo "F",8/$gate;}
}
function sentinel_fallback():shared<OwnerRow> {echo "X";return new OwnerRow(8);}
function sentinel_bool():bool {echo "B";return false;}
function sentinel_peer(shared<OwnerRow> $owner,string $mark):result_or_false<shared<OwnerRow>> {
    echo $mark;
    return $owner;
}
function sentinel_rebind(shared<OwnerRow> &$slot):result_or_false<shared<OwnerRow>> {
    echo "S";$old=$slot;$slot=new OwnerRow(8);return $old;
}
function sentinel_checked_peer():result<shared<OwnerRow>> {echo "E";return new Exception("checked");}
''')
    try:
        case('authored_owner_results', '''
$owner=relay_owner(1,2);
if (!(take($first)=$owner)) {return 1;}
if (!(take($second)=$owner)) {return 2;}
$held shared<OwnerRow>=$owner;
if ($first !== $second || $held !== $first) {return 3;}
$live=observe_owner($held);
$view weak<OwnerRow>=$live;
if (!(take($old)=$live)) {return 4;}
if (lock($view) !== $held || lock($old) !== $held) {return 5;}
$ended=expired_owner();
if (!(take($expired)=$ended)) {return 6;}
if (!is_success($ended) || $expired->is_empty() || lock($expired) !== null) {return 7;}
$empty=owner_reply(0);
if (!is_success($empty) || isset($empty) || $empty !== null || $empty) {return 8;}
if (!(take($first)=$empty)) {return 9;}
if ($first !== null) {return 10;}
$bad=relay_owner(-1,2);
take($held,$error,$ok)=$bad;
if ($ok || $held !== $second || $error->get_message() !== "producer failure"
    || $error->get_file() !== "app/owner_result_provider.phs" || $error->get_line() !== 7
    || $bad->error()->get_line() !== 7) {return 11;}
$weak_bad=missing_observer();
take($view,$error,$ok)=$weak_bad;
if ($ok || lock($view) !== $held || $error->get_message() !== "weak failure"
    || $error->get_line() !== $weak_bad->error()->get_line()) {return 12;}
take($view,$error,$ok)=observe_owner(null);
if (!$ok || $error || !$view->is_empty()) {return 13;}
echo "ok";
''', out='F4D2F4okD1')
        case('authored_owner_cancel', '''
$destination shared<OwnerRow>=new OwnerRow(9);
try {take($destination)=relay_owner(7,0);}
finally {echo "X",$destination->id;}
''', code=1, out='FD7X9D9', err='division_by_zero\n')
        case('authored_weak_cancel', '''
$source shared<OwnerRow>=new OwnerRow(3);
$kept shared<OwnerRow>=new OwnerRow(4);
$observer=weak($kept);
try {take($observer)=relay_observer($source,0);}
finally {echo "Y",lock($observer)->id;}
''', code=1, out='WY4D4D3', err='division_by_zero\n')
        for label, kind, value in (('shared', 'shared', 'owner_reply(-1)'), ('weak', 'weak', 'missing_observer()')):
            case('authored_owner_checked_' + label, f'''
try {{$value {kind}<OwnerRow> = {value};}}
catch (Exception $error) {{echo "unexpected";}}
finally {{echo "Z";}}
''', code=1, out='Z', err='carrier_no_value\n')
        case('authored_owner_acquisition', '''
$destination shared<OwnerRow>=new OwnerRow(9);
try {take($destination)=relay_owner(7,2);}
finally {echo "X",$destination->id;}
''', out='F4D9X7D7')
        verify_ir('authored_owner_acquisition', 1, 'F4X9D9', 'allocation_failed\n',
                  lambda ir: inject(ir,1) if 'define i64 @fn_owner_reply(' in ir else ir, provider=True)
        case('authored_sentinel_shared_states', '''
$destination shared<OwnerRow>=new OwnerRow(9);
take($destination,$ok)=relay_sentinel_owner(-1,2);
if ($ok || $destination->id!==9) {return 1;}
take($destination,$ok)=relay_sentinel_owner(0,2);
if (!$ok || $destination!==null) {return 2;}
$live=relay_sentinel_owner(3,2);
if (!(take($destination)=$live)) {return 3;}
if (!(take($retained)=$live)) {return 4;}
if ($destination!==$retained || !is_success($live) || $destination->id!==3) {return 5;}
echo "ok";
''', out='PF4PF4D9PF4okD3')
        case('authored_sentinel_shared_observations', '''
echo is_success(sentinel_owner(-1,"A")),is_success(sentinel_owner(0,"B")),is_success(sentinel_owner(7,"C"));
if (sentinel_owner(-1,"D")) {echo "unexpected";}
if (sentinel_owner(0,"E")) {echo "unexpected";}
if (sentinel_owner(7,"F")) {echo "yes";}
echo isset(sentinel_owner(0,"G")),isset(sentinel_owner(7,"H"));
echo isset(sentinel_owner(-1,"I"));
''', code=1, out='AfalseBtrueCtrueD7DEFD7yesGfalseHD7trueI', err='carrier_no_value\n')
        case('authored_sentinel_shared_peer', '''
echo sentinel_owner(-1,"A") === sentinel_bool(), sentinel_bool() !== sentinel_owner(-1,"C");
echo sentinel_owner(0,"D") === false;
echo sentinel_owner(-1,"E") === null, null !== sentinel_owner(-1,"F");
echo sentinel_owner(0,"G") === null, null === sentinel_owner(7,"H");
echo sentinel_owner(-1,"I") === sentinel_owner(-1,"J"),sentinel_owner(-1,"K") !== sentinel_owner(0,"L");
$left shared<OwnerRow>=new OwnerRow(6);
echo $left === sentinel_rebind($left),":",$left->id;
echo sentinel_peer($left,"M") === sentinel_rebind($left),":",$left->id;
''', out='ABtrueBCfalseDfalseEfalseFtrueGtrueHD7falseIJtrueKLtrueSD6true:8MSD8true:8D8')
        for label, expr, out in (
            ('left', 'sentinel_checked_peer() === sentinel_owner(-1,"P")', 'E'),
            ('right', 'sentinel_owner(-1,"P") === sentinel_checked_peer()', 'PE'),
        ):
            case('authored_sentinel_shared_checked_peer_' + label, f'echo {expr};',
                 code=1, out=out, err='carrier_no_value\n')
        for label, operator in (('coalesce', '??'), ('elvis', '?:')):
            case('authored_sentinel_shared_' + label, f'''
$null=sentinel_owner(0,"B") {operator} sentinel_fallback();
$live=sentinel_owner(7,"C") {operator} sentinel_fallback();
echo $null->id,$live->id;
''', out='BXC87D7D8')
            case('authored_sentinel_shared_' + label + '_false',
                 f'$failed=sentinel_owner(-1,"A") {operator} sentinel_fallback();',
                 code=1, out='A', err='carrier_no_value\n')
        for label, value, out in (('false',-1,'PFK9D9'), ('null',0,'PFK9D9'), ('live',1,'PFD1K9D9')):
            case('authored_sentinel_shared_cancel_' + label, f'''
$destination shared<OwnerRow>=new OwnerRow(9);
try {{take($destination)=relay_sentinel_owner({value},0);}}
finally {{echo "K",$destination->id;}}
''', code=1, out=out, err='division_by_zero\n')
        case('authored_sentinel_shared_acquisition', '''
$destination shared<OwnerRow>=new OwnerRow(9);
try {take($destination)=relay_sentinel_owner(7,2);}
finally {echo "K",$destination->id;}
''', out='PF4D9K7D7')
        verify_ir('authored_sentinel_shared_acquisition', 1, 'PF4K9D9', 'allocation_failed\n',
                  lambda ir: inject(ir,1) if 'define i64 @fn_sentinel_owner(' in ir else ir, provider=True)
        build('function denied():result_or_bool<shared<OwnerRow>> {return new OwnerRow(1);}',
              name='deny_authored_owner_bool_sentinel', reject='Unavailable runtime specialization')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def unique_results(case, verify_ir, inject, work, module, build):
    source = work/'app/unique_result_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(r'''
struct Ticket {
    public int $id=9;
    public function __destruct() {echo "D",$this->id;}
}
function sentinel_ticket(int $mode):result_or_bool<unique<Ticket>> {
    if ($mode===0) return false_sentinel;
    if ($mode===1) return true_sentinel;
    return new Ticket();
}
function checked_ticket(bool $fail):result<unique<Ticket>> {
    if ($fail) return new Exception("X");
    return new Ticket();
}
function empty_ticket():result_or_bool<unique<Ticket>> {
    $out unique<Ticket>;
    return move($out);
}
function empty_checked_ticket():result<unique<Ticket>> {
    $out unique<Ticket>;
    return move($out);
}
function relay_ticket(int $mode, bool $cancel):result_or_bool<unique<Ticket>> {
    $out=sentinel_ticket($mode);
    try {return move($out);}
    finally {
        echo "F";
        if ($cancel) throw new Exception("B");
    }
}
function later_ticket_operand():int {echo "unexpected"; return 0;}

struct TicketChild {
    public int $id;
    public function __construct(int $id) {$this->id=$id;}
    public function __destruct() {echo "c",$this->id;}
}
struct TicketParent {
    public int $id;
    public shared<TicketChild> $first;
    public shared<TicketChild> $second;
    public function __construct(int $id) {
        $this->id=$id;
        $this->first=new TicketChild($id);
        $this->second=new TicketChild($id+1);
    }
    public function __destruct() {echo "D",$this->id;}
}
function construct_ticket(int $id):result<unique<TicketParent>> {return new TicketParent($id);}
''')
    try:
        case('authored_unique_results', '''
$held unique<Ticket>=new Ticket();
$held->id=7;
$f=relay_ticket(0,false);
$t=relay_ticket(1,false);
if ($f || !$t) return 1;
if (take($held)=$f) return 2;
if (take($held)=$t) return 3;
echo $held->id;
$bad=checked_ticket(true);
if (take($held,$error)=$bad) return 4;
if ($error->get_message()!=="X" || $bad->error()->get_message()!=="X") return 9;
echo $held->id;
$checked result<unique<Ticket>> = checked_ticket(false);
if (!(take($fresh)=$checked)) return 5;
echo $fresh->id;
$s=relay_ticket(2,false);
if (!(take($held)=$s)) return 6;
echo $held->id;
try {take($held)=relay_ticket(2,true);}
catch (Exception $cancel) {echo $cancel->get_message();}
echo $held->id;
if (!(take($held)=empty_ticket())) return 7;
if ($held!==null) return 8;
$empty=empty_checked_ticket();
if (!is_success($empty)) return 10;
if (!(take($fresh)=$empty)) return 11;
if ($fresh!==null) return 12;
''', out='FF779FD79FD9B9D9D9')
        case('authored_unique_checked_access', '''
try {echo isset(checked_ticket(true)),later_ticket_operand();}
catch (Exception $error) {echo "unexpected";}
finally {echo "Z";}
''', code=1, out='Z', err='carrier_no_value\n')
        case('authored_unique_acquisition', '''
$dest unique<TicketParent>=new TicketParent(9);
try {take($dest)=construct_ticket(3);}
finally {echo "F",$dest->id;}
''', out='D9c10c9F3D3c4c3')
        verify_ir('authored_unique_acquisition', 1, 'c3F9D9c10c9', 'allocation_failed\n',
                  lambda ir: inject(ir,5) if 'define i64 @fn_construct_ticket(' in ir else ir, provider=True)
        for label, declaration, error in (
                ('sentinel', 'function no():result_or_false<unique<Ticket>> {return false_sentinel;}',
                 'Unavailable runtime specialization'),
                ('async', 'async function no():result<unique<Ticket>> {return new Ticket();}',
                 'Unique results require a synchronous source-defined free function'),
                ('nested', '$items buffer<result<unique<Ticket>>>;',
                 'Unique result protocols require a direct local or return type'),
                ('consumed', '''
function no():result_or_bool<unique<Ticket>> {
    $r=sentinel_ticket(2);
    try {return move($r);}
    finally {echo is_success($r);}
}''', 'Move-only result may already be consumed: r')):
            build(declaration, name='deny_authored_unique_' + label, reject=error)
    finally:
        module.clear()
        module.update(original)
        source.unlink()



def checked_vector_string_results(case, verify_ir, inject, work, module):
    import json
    config = work/'config.json'
    original_config = config.read_bytes()
    source = work/'app/vector_result_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    source.write_text('''function fetch_vector_result(int $state,int &$calls):result<vector<string>> {
    ++$calls;
    echo "S";
    if ($state<0) {return new Exception("producer declined");}
    if ($state===0) {$empty vector<string> = []; return $empty;}
    $items vector<string> = ["copied long text in a successful result","a second long text in the same vector result"];
    return $items;
}
function relay_vector_result(int $state,int $divisor,int &$calls):result<vector<string>> {
    try {return fetch_vector_result($state,$calls);}
    finally {echo "F",8/$divisor;}
}
''')
    try:
        case('authored_vector_string_result', '''
$calls=0;
$existing vector<string> = ["preserved"];
$r=relay_vector_result(1,2,$calls);
if (!(take($first)=$r)) {return 1;}
$first[0]="changed";
if (!(take($second)=$r)) {return 2;}
if ($second[0]!=="copied long text in a successful result" || count($second)!==2 || $calls!==1) {return 3;}
$miss=relay_vector_result(-1,2,$calls);
take($existing,$error,$ok)=$miss;
if ($ok || $existing[0]!=="preserved" || $calls!==2 || $error->get_message()!=="producer declined") {return 4;}
if ($error->get_line()!==4 || $error->get_file()!=="app/vector_result_provider.phs" || $miss->error()->get_line()!==4) {return 5;}
$fresh vector<string> = fetch_vector_result(1,$calls);
$copied vector<string> = $r;
$copied[1]="edit";
if (count($fresh)!==2 || $second[1]!=="a second long text in the same vector result" || $calls!==3) {return 6;}
take($existing,$error,$ok)=fetch_vector_result(0,$calls);
if (!$ok || $error || !empty($existing) || $calls!==4) {return 7;}
echo "ok";
''', out='SF4SF4SSok')
        for label, lookup, trace in (
            ('fresh', 'fetch_vector_result(-1,$calls)', ''),
            ('stored', '$miss', '$miss=fetch_vector_result(-1,$calls);'),
        ):
            case('authored_vector_string_checked_' + label, f'''
$calls=0;
$existing vector<string> = ["preserved"];
{trace}
try {{$staged vector<string> = {lookup}; $existing=$staged;}}
catch (Exception $failure) {{echo "unexpected";}}
finally {{echo "Q",$calls,$existing[0];}}
''', code=1, out='SQ1preserved', err='carrier_no_value\n')
        case('authored_vector_string_cancel', '''
$calls=0;
$existing vector<string> = ["preserved"];
try {take($existing)=relay_vector_result(1,0,$calls);}
finally {echo "K",$calls,$existing[0];}
''', code=1, out='SFK1preserved', err='division_by_zero\n')
        case('authored_vector_string_acquire', '''
$calls=0;
$existing vector<string> = ["preserved"];
try {take($existing)=relay_vector_result(1,2,$calls);}
finally {echo "K",$calls,count($existing),"|",$existing[0];}
''', out='SF4K12|copied long text in a successful result')
        verify_ir('authored_vector_string_acquire', 1, 'SF4K11|preserved', 'allocation_failed\n',
                  lambda ir: inject(ir,1) if 'define i64 @fn_fetch_vector_result(' in ir else ir, provider=True)
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()


def checked_vector_int_results(case, verify_ir, inject, work, module, build):
    import json
    config = work / 'config.json'
    original_config = config.read_bytes()
    source = work / 'app/vector_int_result_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    source.write_text('''function fetch_int_vector(int $state):result<vector<int>> {
    echo "S";
    if ($state < 0) { return new Exception("producer declined"); }
    if ($state === 0) { $empty vector<int> = []; return $empty; }
    $values vector<int> = [0,-19,9223372036854775807];
    return move($values);
}
function relay_int_vector(int $state, int $divisor):result<vector<int>> {
    try { return fetch_int_vector($state); }
    finally { echo "F",8/$divisor; }
}
''')
    try:
        case('authored_vector_int_result', '''
$r result<vector<int>> = relay_int_vector(1,2);
if (!(take($first)=$r)) {return 1;}
$first[0] = 99;
if (!(take($second)=$r)) {return 2;}
if (count($second)!==3 || $second[0]!==0 || $second[1]!==-19 || $second[2]!==9223372036854775807) {return 3;}
$existing vector<int> = [42];
$miss = relay_int_vector(-1,2);
take($existing,$error,$ok) = $miss;
if ($ok || $existing[0]!==42 || $error->get_message()!=="producer declined") {return 4;}
if ($miss->error()->get_line()!==3) {return 5;}
take($existing,$error,$ok) = fetch_int_vector(0);
if (!$ok || $error || !empty($existing)) {return 6;}
echo "ok";
''', out='SF4SF4Sok')
        case('authored_vector_int_checked', '''
$existing vector<int> = [42];
try { $staged vector<int> = fetch_int_vector(-1); $existing=$staged; }
finally { echo "K",count($existing),"|",$existing[0]; }
''', code=1, out='SK1|42', err='carrier_no_value\n')
        case('authored_vector_int_cancel', '''
$existing vector<int> = [42];
try { take($existing)=relay_int_vector(1,0); }
finally { echo "K",count($existing),"|",$existing[0]; }
''', code=1, out='SFK1|42', err='division_by_zero\n')
        case('authored_vector_int_acquire', '''
$existing vector<int> = [42];
$stored = relay_int_vector(1,2);
try { take($existing)=$stored; }
finally { echo "K",count($existing),"|",$existing[0]; }
''', out='SF4K3|0')
        verify_ir('authored_vector_int_acquire', 1, 'SF4K1|42', 'allocation_failed\n', lambda ir: inject(ir, 1))
        # A single word row has a composed result transport. A second managed field is outside that profile.
        build('struct Row { public int $id; } function unsupported():result<vector<Row>> {return false;}',
              reject='Unsupported explicit conversion from bool_t to vector<Row>')
        build('struct Row { public int $id; public string $text; } function unsupported():result<vector<Row>> {return false;}',
              reject='Unavailable runtime specialization: result<vector<Row>>')
        for declaration in (
            'async function unsupported():result<vector<int>> {}',
            'function unsupported(result<vector<int>> $value):void {}',
            'struct Wrapper { public function unsupported():result<vector<int>> {} }',
        ):
            build(declaration, reject='Unavailable runtime specialization: result<vector<int>>')
        module.pop('entry')
        module.update(kind='library', sources=['main.phs'])
        build('export function unsupported():result<vector<int>> {}',
              reject='Unavailable runtime specialization: result<vector<int>>')
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()



def sentinel_vector_int_results(case, verify_ir, inject, work, module, build):
    import json
    config = work/'config.json'
    original_config = config.read_bytes()
    source = work/'app/sentinel_vector_int_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    setup = '$existing vector<int> = [42];'
    try:
        for sentinel, other in [('false', 'false_sentinel'), ('bool', 'true_sentinel')]:
            signature = f'result_or_{sentinel}<vector<int>>'
            source.write_text(f'''function select_vector(int $state):{signature} {{
    if ($state < -1) return false_sentinel;
    if ($state < 0) return {other};
    $values vector<int>;
    if ($state > 0) $values=[0,-19,9223372036854775807];
    return move($values);
}}
function relay_vector(int $state,int $divisor):{signature} {{
    try {{return select_vector($state);}}
    finally {{echo "F",8/$divisor;}}
}}
''')
            alternate = 'false' if sentinel == 'false' else 'true'
            case(f'authored_sentinel_vector_int_{sentinel}', setup + f'''
$absent {signature}=select_vector(-1);
if ($absent !== {alternate} || is_success($absent)) return 1;
if (select_vector(-2) !== false || is_success(select_vector(-2))) return 2;
if (take($existing)=$absent) return 3;
if ($existing[0]!==42) return 3;
$empty {signature}=select_vector(0);
if (!is_success($empty)) return 4;
if (!(take($existing)=$empty)) return 4;
if (count($existing)!==0) return 4;
$stored {signature}=relay_vector(1,2);
if (!(take($first)=$stored)) return 5;
if (!(take($second)=$stored)) return 5;
$first[0]=42;
if ($second[0]!==0 || $second[1]!==-19 || $second[2]!==9223372036854775807) return 6;
echo "ok";
''', out='F4ok')
            case(f'authored_sentinel_vector_int_cancel_{sentinel}', setup + '''
try {take($existing)=relay_vector(1,0);}
finally {echo "K",$existing[0];}
''', 1, 'FK42', 'division_by_zero\n')
            acquire = f'authored_sentinel_vector_int_acquire_{sentinel}'
            case(acquire, setup + '''
$stored=relay_vector(1,2);
try {take($existing)=$stored;}
finally {echo "K",$existing[0];}
''', out='F4K0')
            verify_ir(acquire, 1, 'F4K42', 'allocation_failed\n', lambda ir: inject(ir, 1))
            for declaration in (
                f'async function unsupported():{signature} {{}}',
                f'function unsupported({signature} $value):void {{}}',
                f'struct Wrapper {{public function unsupported():{signature} {{}}}}',
            ):
                build(declaration, reject=f'Unavailable runtime specialization: {signature}')
        module.pop('entry')
        module.update(kind='library', sources=['main.phs'])
        for sentinel in ('false', 'bool'):
            signature = f'result_or_{sentinel}<vector<int>>'
            build(f'export function unsupported():{signature} {{}}',
                  reject=f'Unavailable runtime specialization: {signature}')
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()

def compact_collection_results(case, verify_ir, inject, work, module, build):
    import json
    config = work / 'config.json'
    original_config = config.read_bytes()
    source = work / 'app/compact_collection_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name],
                  dependencies=dict(runtime=dict(modules=['numeric'])))
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    try:
        vectors = (
            ('vector_byte', 'vector<byte>', '0', '', '(byte)255', '(byte)1'),
            ('vector_bool', 'vector<bool>', '0', '', 'false', 'true'),
            ('vector_float', 'vector<float>', '0', '', '2.5', '7.25'),
        )
        int_value = ('int', '45', '87')
        text_value = ('string', '"selected heap-backed hash text"', '"prior heap-backed hash text"')
        int_key = ('int', '7')
        text_key = ('string', '"heap-backed key that stays owned"')
        hash_shapes = (
            (int_value, int_key),
            (int_value, text_key),
            (text_value, int_key),
            (text_value, text_key),
            (('byte', '(byte)254', '(byte)2'), text_key),
            (('bool', 'false', 'true'), text_key),
            (('float', '2.5', '7.25'), text_key),
            (text_value, ('byte', '(byte)251')),
            (text_value, ('int16', '(int16)-302')),
        )
        hashes = tuple(
            (f'hash_{value_type}_{key_type}', f'hash<{value_type},{key_type}>', key, f'{key}=>', value, replacement)
            for (value_type, value, replacement), (key_type, key) in hash_shapes
        )
        for label, payload, index, input_key, value, replacement in vectors + hashes:
            for protocol, failure, check_alternate in (
                ('result', 'new Exception("declined")', ''),
                ('result_or_false', 'false_sentinel', ' || $miss !== false'),
                ('result_or_bool', 'true_sentinel', ' || $miss !== true || select_compact_collection(-2) !== false'),
            ):
                signature = f'{protocol}<{payload}>'
                alternate = '    if ($state < -1) return false_sentinel;\n' if protocol == 'result_or_bool' else ''
                source.write_text(f'''function previous_compact_collection():{payload} {{
    $prior {payload} = [{input_key}{replacement}];
    return move($prior);
}}
function select_compact_collection(int $state):{signature} {{
{alternate}    if ($state < 0) return {failure};
    $values {payload};
    if ($state > 0) $values=[{input_key}{value}];
    return move($values);
}}
function relay_compact_collection(int $state, int $divisor):{signature} {{
    try {{return select_compact_collection($state);}}
    finally {{echo 'F', 8/$divisor;}}
}}
''')
                name = f'compact_{label}_{protocol}'
                prior = '$prior = previous_compact_collection();'
                case(name, prior + f'''
$miss {signature} = select_compact_collection(-1);
if (is_success($miss){check_alternate}) return 1;
if (take($prior)=$miss) return 2;
if ($prior[{index}] !== {replacement}) return 3;
if (!(take($prior)=select_compact_collection(0))) return 4;
if (count($prior) !== 0) return 5;
$r {signature} = relay_compact_collection(1,2);
if (!(take($first)=$r)) return 6;
if (!(take($second)=$r)) return 7;
$first[{index}] = {replacement};
if ($second[{index}] !== {value}) return 8;
echo 'ok';
''', out='F4ok')
                retained = f"finally {{ echo 'K', $prior[{index}] === {replacement}; }}"
                case(name + '_cancel', prior + 'try { take($prior)=relay_compact_collection(1,0); }' + retained,
                     1, 'FKtrue', 'division_by_zero\n')
                case(name + '_acquire', prior + '$stored=relay_compact_collection(1,2);try { take($prior)=$stored; }' + retained,
                     out='F4Kfalse')
                verify_ir(name + '_acquire', 1, 'F4Ktrue', 'allocation_failed\n', lambda ir: inject(ir, 1))
        for _, payload, *_ in vectors + hashes:
            signature = f'result<{payload}>'
            build(f'function unsupported({signature} $value):void {{}}',
                  reject=f'Unavailable runtime specialization: {signature}')
        for protocol in ('result', 'result_or_false', 'result_or_bool'):
            signature = f'{protocol}<hash<string,int16>>'
            for declaration in (
                f'async function unsupported():{signature} {{}}',
                f'function unsupported({signature} $value):void {{}}',
                f'struct Wrapper {{public function unsupported():{signature} {{}}}}',
            ):
                build(declaration, reject=f'Unavailable runtime specialization: {signature}')
        module.pop('entry')
        module.update(kind='library', sources=['main.phs'])
        for protocol in ('result', 'result_or_false', 'result_or_bool'):
            signature = f'{protocol}<hash<string,int16>>'
            build(f'export function unsupported():{signature} {{}}',
                  reject=f'Unavailable runtime specialization: {signature}')
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()


def compact_composed_collection_results(case, verify_ir, inject, work, module, build):
    import json
    config = work / 'config.json'
    original_config = config.read_bytes()
    source = work / 'app/compact_composed_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    cell = 'struct Cell {public int $id;}'
    owner = 'class KeyNode {public int $id; public function __construct(int $id) {$this->id=$id;}}'
    row_value = '$cell Cell; $cell->id=$n; return $cell;'
    text = 'if ($n===1) return "selected long owned text"; return "prior long owned text";'
    nested_text = ('if ($n===1) {$v vector<string>=["selected long owned text"]; return $v;} '
                   '$v vector<string>=["prior long owned text"]; return $v;')
    shapes = (
        ('vector_row', 'vector<Cell>', 'Cell', cell, 'int', '0',
         row_value, '$value->id', 1, 2, '[$key]=composed_sample(2)'),
        ('vector_words', 'vector<vector<int>>', 'vector<int>', '', 'int', '0',
         '$v vector<int>=[$n]; return $v;', '$value[0]', 1, 2, '[$key][0]=2'),
        ('vector_texts', 'vector<vector<string>>', 'vector<string>', '', 'int', '0',
         nested_text, 'strlen($value[0])', 24, 21, '[$key][0]="changed"'),
        ('hash_row', 'hash<Cell,string>', 'Cell', cell, 'string', '"long retained hash key"',
         row_value, '$value->id', 1, 2, '[$key]=composed_sample(2)'),
        ('hash_texts', 'hash<vector<string>,string>', 'vector<string>', '', 'string', '"long retained hash key"',
         nested_text, 'strlen($value[0])', 24, 21, '[$key][0]="changed"'),
        ('hash_optional', 'hash<nullable<string>,string>', 'nullable<string>', '', 'string', '"long retained hash key"',
         'if ($n===1) return "selected long owned text"; return null;',
         'strlen($value ?? "")', 24, 0, '[$key]=null'),
        ('hash_identity', 'hash<string,KeyNode>', 'string', owner, 'KeyNode', 'new KeyNode(7)',
         text, 'strlen($value)', 24, 21, '[$key]="changed"'),
    )
    try:
        for label, payload, value_type, declarations, key_type, key, sample, view, chosen, old, edit in shapes:
            input_key = '$key=>' if payload.startswith('hash<') else ''
            for protocol, failure, sentinel in (
                ('result', 'new Exception("declined")', ''),
                ('result_or_false', 'false_sentinel', ' || $miss !== false'),
                ('result_or_bool', 'true_sentinel', ' || $miss !== true || choose_compact_composed($key,-2) !== false'),
            ):
                signature = f'{protocol}<{payload}>'
                alternate = '    if ($state < -1) return false_sentinel;\n' if protocol == 'result_or_bool' else ''
                source.write_text(f'''{declarations}
function make_composed_key():{key_type} {{return {key};}}
function composed_sample(int $n):{value_type} {{{sample}}}
function observe_composed({value_type} $value):int {{return {view};}}
function prior_compact_composed({key_type} $key):{payload} {{
    $values {payload} = [{input_key}composed_sample(2)];
    return move($values);
}}
function choose_compact_composed({key_type} $key, int $state):{signature} {{
{alternate}    if ($state < 0) return {failure};
    $values {payload};
    if ($state > 0) $values=[{input_key}composed_sample(1)];
    return $values;
}}
function relay_compact_composed({key_type} $key, int $divisor):{signature} {{
    try {{return choose_compact_composed($key,1);}}
    finally {{echo 'F', 8/$divisor;}}
}}
''')
                name = f'composed_result_{label}_{protocol}'
                prior = '$key=make_composed_key();$prior=prior_compact_composed($key);'
                case(name, prior + f'''
$miss {signature} = choose_compact_composed($key,-1);
if (is_success($miss){sentinel}) return 1;
if (take($prior)=$miss) return 2;
if (observe_composed($prior[$key]) !== {old}) return 3;
if (!(take($prior)=choose_compact_composed($key,0))) return 4;
if (count($prior) !== 0) return 5;
$stored {signature} = relay_compact_composed($key,2);
if (!(take($first)=$stored)) return 6;
if (!(take($second)=$stored)) return 7;
$first{edit};
if (observe_composed($second[$key]) !== {chosen}) return 8;
echo 'ok';
''', out='F4ok')
                retained = f"finally {{ echo 'K', observe_composed($prior[$key]) === {old}; }}"
                case(name + '_cancel', prior + 'try { take($prior)=relay_compact_composed($key,0); }' + retained,
                     1, 'FKtrue', 'division_by_zero\n')
                case(name + '_acquire', prior + '$stored=relay_compact_composed($key,2);try { take($prior)=$stored; }' + retained,
                     out='F4Kfalse')
                verify_ir(name + '_acquire', 1, 'F4Ktrue', 'allocation_failed\n', lambda ir: inject(ir, 1))
                if label == 'hash_identity':
                    with source.open('a') as provider:
                        provider.write(f'''
function materialize_identity(weak<KeyNode> &$watch):{payload} {{
    $key=make_composed_key();
    $watch=weak($key);
    $stored {signature}=choose_compact_composed($key,1);
    $rows {payload};
    take($rows)=$stored;
    return move($rows);
}}
''')
                    case(name + '_retained_key', '''
$watch weak<KeyNode>;
$rows=materialize_identity($watch);
echo lock($watch)!==null,"|";
foreach ($rows as $key=>$value) {echo $key->id,":",observe_composed($value),"|";break;}
$rows->clear();
echo lock($watch)===null;
''', out='true|7:24|true')
        denied = 'result<hash<nullable<string>,string>>'
        build(f'function unsupported({denied} $value):void {{}}', reject=f'Unavailable runtime specialization: {denied}')
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()


def sentinel_vector_string_results(case, work, module):
    import json
    config = work/'config.json'
    original_config = config.read_bytes()
    source = work/'app/sentinel_vector_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    config.write_text(json.dumps(dict(json.loads(original_config), runtime_sources=['collections'])))
    source.write_text('''function maybe(int $state, int &$calls): result_or_false<vector<string>> {
    echo "S";
    ++$calls;
    if ($state < 0) {return false_sentinel;}
    $words vector<string> = [];
    if ($state > 0) {$words=["nonempty result text with shared storage"];}
    return $words;
}
function choose(int $state, int &$calls): result_or_bool<vector<string>> {
    echo "S";
    ++$calls;
    if ($state < -1) {return false_sentinel;}
    if ($state < 0) {return true_sentinel;}
    $words vector<string> = [];
    if ($state > 0) {$words=["nonempty result text with shared storage"];}
    return $words;
}
function relay_false(int $state, int $divisor, int &$calls): result_or_false<vector<string>> {
    try {return maybe($state,$calls);}
    finally {echo "F",8/$divisor;}
}
function relay_bool(int $state, int $divisor, int &$calls): result_or_bool<vector<string>> {
    try {return choose($state,$calls);}
    finally {echo "F",8/$divisor;}
}
function flag(bool $value): bool {
    echo "B";
    return $value;
}
''')
    setup = '''$calls=0;
$existing vector<string> = ["preserved"];
'''
    try:
        case('authored_sentinel_vector_string', setup + '''if (!is_success(relay_false(0,2,$calls)) || is_success(relay_false(-1,2,$calls))) {return 1;}
if (!is_success(relay_bool(0,2,$calls)) || is_success(relay_bool(-1,2,$calls)) || is_success(relay_bool(-2,2,$calls))) {return 2;}
if (is_success(maybe(-1,$calls)) !== flag(false) || flag(false) !== is_success(choose(-1,$calls)) || is_success(choose(-2,$calls)) !== flag(false)) {return 3;}
if (is_success(maybe(0,$calls)) !== flag(true) || flag(true) !== is_success(choose(0,$calls)) || is_success(choose(0,$calls)) !== flag(true)) {return 4;}
if (maybe(-1,$calls) !== false || false !== choose(-2,$calls) || true !== choose(-1,$calls)) {return 12;}
if (choose(-1,$calls) === false || maybe(0,$calls) === false || true === choose(0,$calls)) {return 13;}
if (take($existing)=maybe(-1,$calls)) {return 5;}
if (take($existing)=choose(-1,$calls)) {return 6;}
if (take($existing)=choose(-2,$calls)) {return 7;}
if ($existing[0] !== "preserved") {return 8;}
$r=choose(1,$calls);
if (!(take($first)=$r)) {return 9;}
if (!(take($second)=$r)) {return 9;}
$first[0]="changed";
if ($second[0] !== "nonempty result text with shared storage") {return 10;}
if (!(take($existing)=maybe(0,$calls))) {return 11;}
if (!empty($existing) || $calls!==22) {return 11;}
echo "ok";
''',
             out='SF4SF4SF4SF4SF4SBBSSBSBBSSBSSSSSSSSSSSok')
        for label, relay in (('false', 'relay_false'), ('bool', 'relay_bool')):
            case('authored_sentinel_vector_string_cancel_' + label, setup + f'''
try {{take($existing)={relay}(1,0,$calls);}}
finally {{echo "K",$calls,$existing[0];}}
''', 1, 'SFK1preserved', 'division_by_zero\n')
        for label, value, before in (
            ('fresh', 'relay_false(-1,2,$calls)', ''),
            ('stored', '$miss', '$miss=relay_bool(-1,2,$calls);'),
        ):
            case('authored_sentinel_vector_string_checked_' + label, setup + before + f'''
try {{$staged vector<string> = {value}; $existing=$staged;}}
catch (Exception $failure) {{echo "unexpected";}}
finally {{echo "K",$calls,$existing[0];}}
''', 1, 'SF4K1preserved', 'carrier_no_value\n')
    finally:
        module.clear()
        module.update(original_module)
        config.write_bytes(original_config)
        source.unlink()


def nullable_record_sentinels(case, work, module):
    source = work/'app/nullable_record_sentinel_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''class Note {
    public int $id;
    public function __destruct() { echo "G", $this->id; }
}
struct Part {
    public ?string $text;
    public int $id;
    public ?Note $note;
}
struct Parcel { public ?Part $part; }
function make_sentinel(int $state): result_or_bool<?Parcel> {
    echo "S";
    if ($state < -1) { return false_sentinel; }
    if ($state < 0) { return true_sentinel; }
    if ($state === 0) { return null; }
    $leaf Part;
    $leaf->id=$state;
    $note = new Note();
    $note->id=$state;
    $leaf->note=$note;
    $leaf->text="a persistent label that outlives the source";
    $item Parcel;
    $item->part=move($leaf);
    $answer ?Parcel = move($item);
    return move($answer);
}
function relay_sentinel(int $state, int $divisor): result_or_bool<?Parcel> {
    try { return make_sentinel($state); }
    finally { echo "F",8/$divisor; }
}
function old_parcel(): Parcel {
    $old Parcel;
    $leaf Part;
    $leaf->id=8;
    $note = new Note();
    $note->id=8;
    $leaf->note=$note;
    $leaf->text="preserved";
    $old->part=move($leaf);
    return $old;
}
''')
    setup = '''$dest ?Parcel = old_parcel();
'''
    try:
        case('authored_nullable_record_sentinel', setup + '''$failure=relay_sentinel(-1,2);
if (is_success($failure) || $failure !== true || $failure === null) { return 1; }
if (!(false === make_sentinel(-2))) { return 2; }
if (take($dest)=$failure) { return 3; }
if ($dest->part->id !== 8) { return 4; }
if (!(take($dest)=relay_sentinel(0,2))) { return 5; }
if ($dest !== null) { return 6; }
$none=relay_sentinel(0,2);
if (!is_success($none) || $none !== null || $none === false) { return 7; }
if (!(take($dest)=relay_sentinel(3,2))) { return 8; }
if ($dest->part->id !== 3 || $dest->part->text !== "a persistent label that outlives the source") { return 9; }
echo "K";
''',
             out='SF4SSF4G8SF4SF4KG3')
        case('authored_nullable_record_sentinel_cancel', setup + '''
try { take($dest)=relay_sentinel(4,0); }
finally { echo "K", $dest->part->id; }
''', 1, 'SFG4K8G8', 'division_by_zero\n')
        case('authored_nullable_record_sentinel_checked', setup + '''
try { $staged ?Parcel = relay_sentinel(-1,2); $dest=$staged; }
catch (Exception $failure) { echo "?"; }
finally { echo "K", $dest->part->id; }
''', 1, 'SF4K8G8', 'carrier_no_value\n')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def false_inline_record_sentinels(case, work, module):
    source = work/'app/false_inline_record_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''struct Guarded { public int $n; public function __destruct() { echo "G", $this->n; } }
struct GuardPair { public Guarded $one; public Guarded $two; }
function make_pair(bool $failure, int $first): result_or_false<GuardPair> {
    echo "S";
    if ($failure) { return false_sentinel; }
    $pair GuardPair;
    $pair->one->n=$first;
    $pair->two->n=$first+1;
    return $pair;
}
function relay_pair(bool $failure, int $first, int $divisor): result_or_false<GuardPair> {
    try { return make_pair($failure,$first); }
    finally { echo "F",8/$divisor; }
}
class PairNote { public function __destruct() { echo "N"; } }
struct MovablePair { public string $text; public ?PairNote $note; }
function move_pair(): result_or_false<MovablePair> {
    $source MovablePair;
    $source->text="owned inline text exceeding small capacity";
    $source->note=new PairNote();
    return move($source);
}
''')
    setup = '''$dest GuardPair;
$dest->one->n=8;
$dest->two->n=9;
'''
    try:
        case('authored_false_inline_record', setup + '''$failure=relay_pair(true,1,2);
if (is_success($failure) || $failure !== false) { return 1; }
if (take($dest)=$failure) { return 2; }
if ($dest->one->n !== 8) { return 3; }
$r=relay_pair(false,1,2);
if (!is_success($r) || $r === false) { return 4; }
if (!(take($dest)=$r)) { return 5; }
if ($dest->one->n !== 1 || $dest->two->n !== 2) { return 6; }
if (!(take($fresh)=move_pair())) { return 7; }
if ($fresh->text !== "owned inline text exceeding small capacity" || $fresh->note === null) { return 8; }
echo "K";
''',
             out='SF4SG2G1F4KG2G1G2G1N')
        case('authored_false_inline_record_cancel', setup + '''
try { take($dest)=relay_pair(false,4,0); }
finally { echo "K",$dest->one->n; }
''', 1, 'SG5G4FG5G4K8G9G8', 'division_by_zero\n')
        case('authored_false_inline_record_checked', setup + '''
try { $staged GuardPair=relay_pair(true,1,2); $dest=$staged; }
catch (Exception $failure) { echo "?"; }
finally { echo "K",$dest->one->n; }
''', 1, 'SF4K8G9G8', 'carrier_no_value\n')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def root_value_throws(case, verify_ir, inject, work, module, build):
    source = work/'app/root_value_throw_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    message = 'heap message from exact-root factory'
    source.write_text(r'''
use Exception as RootFailure;
function throw_factory_value():void {
    try { throw RootFailure::make(throw_factory_message()); }
    finally { echo "P"; }
}
function throw_factory_message():string {
    echo "E";
    return "heap message from exact-root factory";
}
''')
    try:
        # Keep the diagnostic's ordinary caller-held value alive while throwing from another unit.
        case('root_value_factory', f'''
$kept=Exception::make("keep");
try {{throw_factory_value();}}
catch (Exception $caught) {{
    if ($caught->get_file() !== "app/root_value_throw_provider.phs" || $caught->get_line() !== 4
        || $caught->get_message() !== "{message}") return 1;
    echo "C";
}}
finally {{echo $kept->get_message();}}
''', out='EPCkeep')
        # Fail the owner allocation and the message and origin copies within the producer.
        for allocation in (1, 2, 3):
            verify_ir('root_value_factory',1,'EPkeep','allocation_failed\n',
                      lambda ir: inject(ir,allocation) if 'define i64 @fn_throw_factory_value(' in ir else ir, provider=True)

        case('root_value_named', '''
$original=Exception::make("old");
try {
    try {throw $original;}
    catch (Exception $caught) {
        echo $original->get_message(),":",$caught->get_message(),":";
        $caught=Exception::make("new");
        throw $caught;
    }
    finally {echo "F:";}
} catch (Exception $outside) {echo $outside->get_message(),":";}
echo $original->get_message();
''', out='old:old:F:new:old')
        case('root_value_nullable', '''
$held ?Exception=Exception::make("optional");
try {throw $held;}
catch (Exception $error) {echo $error->get_message(),":";}
echo $held->get_message();
''', out='optional:optional')
        for label, declaration in [('plain','$error Exception;'),('nullable','$error ?Exception=null;')]:
            case('root_value_absent_'+label, declaration+'''
try {throw $error;}
catch (Exception $caught) {echo "unexpected";}
finally {echo "F";}
''', 1, 'F', 'absent_exception\n')
        case('root_value_lexical_rethrow', '''
try {throw Exception::make("first");}
catch (Exception $error) {
    $error=Exception::make("replacement");
    try {throw Exception::make("second");}
    finally {throw;}
}
''', 1, '', 'first\n')
        case('root_value_selected_owner', '''
class MatchProbe {public int $id;public function __destruct(){echo $this->id;}}
$current ?MatchProbe=new MatchProbe();$current->id=1;
$old ?MatchProbe=new MatchProbe();$old->id=2;
$live=weak($current);$selected=weak($old);$old=null;
try {$selected=match(2){1=>$live,default=>throw new Exception("selection failure")};echo "unexpected";}
catch(Exception $error){echo $error->get_message(),"|";}
finally {echo !$selected->is_empty(),"|",lock($selected)===null,"|";}
''', out='2selection failure|true|true|1')
        case('root_value_selected_text', '''
$kept="old";$error=Exception::make("held");
try {$kept=match(2){1=>"replacement",default=>throw $error};}
catch(Exception $caught){echo $caught->get_message(),"|";}
finally {echo $kept,"|",$error->get_message();}
''', out='held|old|held')
        case('root_value_intrinsic_failure', '''
union Choice {public int $number; public byte $byte;}
$value Choice;
try {echo $value->number;}
catch (Exception $error) {echo "unexpected";}
finally {echo "F";}
''', 1, 'F', 'inactive_union_member\n')
        verify_ir('root_value_intrinsic_failure',1,'F','allocation_failed\n',
                  lambda ir: inject(ir,1))
        case('root_value_descendant', '''
class Child extends Exception {}
try {throw new Child();} catch (Exception $error) {echo $error->get_message();}
''', out='Exception')
        build('try {} catch (Exception $error) {} finally {throw;}',
              name='deny_root_value_rethrow_outside_handler', reject='Bare throw requires an enclosing catch body')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def root_members_and_returns(case, verify_ir, inject, work, root, module, build):
    import json

    case('exception_field', (root/'exception_field.phs').read_text(),
         out='empty:failed:retained:failed:cleared:copied')
    source = work/'app/root_member_return_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    message = 'long source diagnostic shared with its record'
    source.write_text(r'''
class JobRoot {
    public ?Exception $failure;
}
function make_job_root():JobRoot {
    $job=new JobRoot();
    $job->failure=make_root_failure();
    return $job;
}
function make_root_failure():Exception {
    return Exception::make("long source diagnostic shared with its record");
}
function save_job_root(bool $cancel):?Exception {
    $job=make_job_root();
    try {return $job->failure;}
    finally {
        $job->failure=null;
        echo "F";
        if ($cancel) throw new Exception("canceled");
    }
}
function empty_root_return():?Exception {return null;}
function relay_root_value(?Exception $value):?Exception {
    $saved ?Exception=$value;
    $value=null;
    return $saved;
}
function require_root_return():Exception {
    return empty_root_return();
}
class JobConstructorRoot {
    public ?Exception $failure;
    public function __construct(int $divisor) {
        $this->failure=make_root_failure();
        $ignored=8/$divisor;
    }
    public function __destruct() {echo "D";}
}
''')
    try:
        case('root_member_source_lifetime', f'''
$held=make_job_root()->failure;
if ($held->get_message() !== "{message}") return 1;
$job=make_job_root();
try {{throw $job->failure;}} catch (Exception $error) {{
    if ($error->get_message() !== "{message}" || !isset($job->failure)) return 2;
}}
$job->failure=$job->failure;
if ($job->failure->get_message() !== "{message}") return 3;
$job->failure=empty_root_return();
if (isset($job->failure)) return 4;
$held=save_job_root(false);
if ($held->get_message() !== "{message}") return 5;
try {{$held=save_job_root(true);}}
catch (Exception $error) {{echo $error->get_message(),":";}}
echo $held->get_message();
''', out='FFcanceled:'+message)
        case('root_member_inline_copy', '''
struct RootHolder {public Exception $member;}
$r RootHolder; echo !$r->member,":";
$r->member=Exception::make("held");
$copy=$r;$optional ?RootHolder=$copy;$optional=null;
$r->member=Exception::make("replaced");
echo $copy->member->get_message(),":",$r->member->get_message();
''', out='true:held:replaced')
        case('root_required_return_empty', '''
try {require_root_return();}
catch (Exception $error) {echo "unexpected";}
finally {echo "F";}
''', 1, 'F', 'ownership_empty_access\n')
        case('root_member_constructor_rollback', '''
try {$job=new JobConstructorRoot(0);}
finally {echo "F";}
''', 1, 'F', 'division_by_zero\n')
        case('root_member_allocation', '''
$job=new JobRoot();
$job->failure=new Exception("keep");
try {$job->failure=make_root_failure();}
catch (Exception $error) {echo "unexpected";}
finally {echo $job->failure->get_message();}
''', out=message)
        # Fail the coallocation and the two copies inside root.error.make.
        for allocation in (1, 2, 3):
            verify_ir('root_member_allocation', 1, 'keep', 'allocation_failed\n',
                      lambda ir: inject(ir,allocation) if 'define i64 @fn_make_root_failure(' in ir else ir,
                      provider=True)
        ir = ''.join(path.read_text() for path in (work/'root_member_source_lifetime/gen').glob('llvm-*.ll'))
        assert '%r_JobRoot = type { ptr }' in ir
        for signature in ('i64 @fn_make_root_failure(ptr %out)', 'i64 @fn_save_job_root(ptr %out, i64 %p0)'):
            assert 'define '+signature in ir
        assert 'declare i64 @fn_save_job_root(ptr %out, i64 %p0)' in ir
        assert 'call i64 @fn_save_job_root(ptr ' in ir
        assert 'define internal void @finish.r_JobRoot(ptr %self, i1 %armed)' in ir
        case('root_nullable_value_parameter', '''
echo relay_root_value(null)===null,":";
$source ?Exception=make_root_failure();
$held=relay_root_value($source);
echo $source->get_message(),":";
$source=null;
echo $held->get_message();
''', out='true:'+message+':'+message)
        build('function unsupported(?Exception &$value):void {} $value ?Exception=null; unsupported($value);',
              name='deny_root_member_reference_parameter', reject='storage:exception')
        library = work/'root_exception_archive'
        library.mkdir()
        (library/'module.json').write_text(json.dumps(dict(
            name='root_error_library', kind='library', sources=['provider.phs'], general_api=True)))
        (library/'provider.phs').write_text('export function unsupported():?Exception {return null;}')
        build('', 'deny_root_exception_export', library, reject='Unsupported export: unsupported')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def verify_installed(check, build, work, module):
    """Use the ordinary package publisher and remove the producer before replay."""
    import hashlib
    import json
    from pathlib import Path
    import shutil

    producer = work / 'text-result-library'
    producer.mkdir()
    (producer/'module.json').write_text(json.dumps(dict(
        name='library_reply', kind='library', sources=['reply.phs'], general_api=True)))
    (producer/'reply.phs').write_text(r'''function stored_error():result<string> {
    return new Exception("long archived diagnostic containing a raw\0byte");
}
export function archived_reply(const string &$input):result<string> {
    if ($input === "miss") { return stored_error(); }
    if ($input === "guard") { return (string)(1 / (strlen($input) - 5)); }
    if ($input === "extract") {
        $text string = stored_error();
        return $text;
    }
    if ($input === "propagate") {
        try {
            throw stored_error()->error();
        } finally { echo "producer"; }
    }
    return $input;
}
''')
    error = 'long archived diagnostic containing a raw\0byte'
    heap = 'heap text across the installed Runtime 2 result archive'
    client = f'''$kept string = "keep";
$input string = "miss";
$result = archived_reply(input: $input);
take($kept, $error, $ok) = $result;
if ($ok || $kept !== "keep" || !$error || $error->get_line() !== 2) {{ return 1; }}
if ($error->get_file() !== "library_reply/reply.phs"
    || $result->error()->get_message() !== "long archived diagnostic containing a raw\\0byte") {{ return 2; }}
archived_reply($input);
$input = "";
take($kept, $error, $ok) = archived_reply($input);
if (!$ok || $error || $kept !== "") {{ return 3; }}
$input = "inline";
take($kept, $error, $ok) = archived_reply($input);
if (!$ok || $error || $kept !== "inline") {{ return 4; }}
$input = "{heap}";
take($kept, $error, $ok) = archived_reply($input);
$input = "replaced";
if (!$ok || $error || $kept !== "{heap}") {{ return 5; }}
echo $kept;
return 0;'''
    saved = module.copy()
    module['dependencies'] = {'library_reply': {'path': '../text-result-library'}}
    try:
        check(client, out=heap, name='source_text_result')
        report = build('', 'text_result_package', producer)
        original = Path(report['interface'])
        metadata = json.loads(original.read_text())
        row = metadata['functions']['archived_reply']
        assert row['result'] == 'result<string>' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == [dict(name='input', mode='readonly_reference', type='string')]
        assert metadata['target'] == 'Linux-x86_64-lp64-tagged-v1'
        assert {'authored-result-string', 'canonical-string'} <= set(metadata['services'])
        archive = work / 'relocated text result'
        original.parent.parent.rename(archive)
        producer.rename(work / 'detached-text-result-library')
        module['dependencies'] = {'library_reply': {'path': '../relocated text result'}}

        cold = check(client, out=heap, name='installed_text_result')
        warm = check(client, out=heap, name='installed_text_result')
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        for mode, out, err in (('guard', 'keep', 'division_by_zero\n'),
                               ('extract', 'keep', 'carrier_no_value\n'),
                               ('propagate', 'producerkeep', error + '\n')):
            check(f'''$input string = "{mode}";
$kept string = "keep";
try {{ take($kept) = archived_reply($input); return 99; }}
finally {{ echo $kept; }}''', 1, out, err, name='installed_text_' + mode)
        check('''$input string = "propagate";
$held string = "keep";
try {take($held) = archived_reply($input); return 99;}
catch (Exception $error) {echo $error->get_message();}
finally {echo "|", $held;}''', out='producer' + error + '|keep', name='installed_text_catch')

        generation = archive / original.parent.name
        [owned] = generation.glob('*.a')
        manifest = json.loads((work/'installed_text_result/gen/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(owned)]
        product = Path(warm['executable'])
        initial = product.read_bytes()
        contents = owned.read_bytes()
        try:
            owned.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
            build(client, 'installed_text_result', reject='Missing or stale archive for library_reply')
            assert product.read_bytes() == initial
        finally:
            owned.write_bytes(contents)

        row['abi'] = 'managed-v1'
        data = json.dumps(metadata).encode()
        digest = hashlib.sha256(data).hexdigest()
        stale = work / 'wrong_text_result_abi'
        shutil.copytree(generation, stale/digest)
        (stale/digest/'interface.json').write_bytes(data)
        (stale/'module.json').write_text(json.dumps(dict(
            name='library_reply', kind='archive', publication=digest)))
        module['dependencies'] = {'library_reply': {'path': '../wrong_text_result_abi'}}
        build(client, 'installed_text_result', reject='Invalid exported signature')
        assert product.read_bytes() == initial

        module['dependencies'] = {'library_reply': {'path': '../relocated text result'}}
        check(client, out=heap, name='installed_text_result')
        assert product.read_bytes() == initial
    finally:
        module.clear()
        module.update(saved)


def words(case, verify_ir, inject, work, module, build):
    source = work / 'app' / 'word_result_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''
function make_word(int $word):result<int> {
    if ($word === -1) { return new Exception("ordinary failure"); }
    return $word;
}
function forward_word(int $word):result<int> { return make_word($word); }
function pending_word(int $word, int $divisor):result<int> {
    $result = forward_word($word);
    try { return $result; }
    finally { echo is_success($result), 8 / $divisor; }
}
''')
    try:
        # Keep the frozen owner.result spelling, including implicit checked arithmetic.
        case('owner_result', 'function f():result<int>{return 4;}$r=f();echo is_success($r),$r+2;', out='true6')
        case('word_result_values', '''
$kept int = 17;
$result = forward_word(-1);
take($kept, $error, $ok) = $result;
if ($ok || $kept !== 17 || is_success($result)) { return 1; }
if ($error->get_message() !== "ordinary failure" || $result->error()->get_message() !== "ordinary failure") { return 2; }
if (is_success($result) && $result > 0) { return 6; }
if (match ($result) { 0 => "zero", default => "failed" } !== "failed") { return 7; }
take($kept, $error, $ok) = pending_word(0, 2);
if (!$ok || $error || $kept !== 0) { return 3; }
take($kept, $error, $ok) = pending_word(-1, 2);
if ($ok || !$error || $kept !== 0) { return 4; }
if (forward_word(-9223372036854775807 - 1) !== -9223372036854775807 - 1) { return 5; }
take($kept) = forward_word(9223372036854775807);
echo $kept;
forward_word(-1);
''', out='true4false49223372036854775807')
        case('word_result_cancel', '''
$kept int = 17;
try { take($kept) = pending_word(-1, 0); }
finally { echo "|", $kept; }
''', code=1, out='false|17', err='division_by_zero\n')
        case('word_result_order', '''
function later():int { echo "later"; return 2; }
$kept int = 17;
$failed = forward_word(-1);
try { $kept = $failed + later(); }
catch (Exception $error) {echo "unexpected catch";}
finally { echo $kept, "|", $failed->error()->get_message(); }
''', code=1, out='17|ordinary failure', err='carrier_no_value\n')
        case('word_result_compare_order', '''
function later():int { echo "later"; return 2; }
try { echo forward_word(-1) === later(); }
finally { echo "done"; }
''', code=1, out='done', err='carrier_no_value\n')
        case('word_result_cast', '''
$kept int = 17;
try { $kept = (int)forward_word(-1); }
finally { echo $kept; }
''', code=1, out='17', err='carrier_no_value\n')
        case('word_result_text', '''
$minimum = forward_word(-9223372036854775807-1);
echo (string)$minimum, "|", (string)forward_word(0);
$kept string = "keep";
try { $kept = (string)forward_word(-1); }
finally { echo "|", $kept; }
''', code=1, out='-9223372036854775808|0|keep', err='carrier_no_value\n')
        case('word_result_acquisition', '''
$kept int = 17;
try { take($kept) = forward_word(-1); }
finally { echo $kept; }
''', out='17')
        verify_ir('word_result_acquisition', 1, '17', 'allocation_failed\n', lambda ir: inject(ir, 1), provider=True)
        case('word_result_no_error', 'forward_word(0)->error();', code=1, err='result_no_error\n')
        units = list((work / 'word_result_values' / 'gen').glob('llvm-*.ll'))
        joined = '\n'.join(path.read_text() for path in units)
        assert 'define { i64, i64 } @fn_make_word(i64 %p0)' in joined
        assert 'declare { i64, i64 } @fn_forward_word(i64 %p0)' in joined
        assert 'call { i64, i64 } @fn_forward_word(' in joined
        assert 'trunc i64 %call.' in joined and 'ptr @root.error.finish' in joined
        assert '@text.result.deliver' not in joined

        for name, denied, witness in (
            ('parameter', 'function unsupported(result<int> $r):void {}', 'Result parameters are unavailable'),
            ('field', 'struct X { public result<int> $member; }', 'Result protocols cannot be stored'),
            ('copy', '$r=forward_word(0);$copy=$r;', 'Cannot copy a whole result'),
            ('argument', 'function plain(int $value):void {} plain(forward_word(0));', 'Extract the result payload'),
            ('coalesce', 'echo forward_word(-1) ?? 3;', 'Coalescing requires a nullable payload'),
        ):
            build(denied, name=f'deny_authored_word_{name}', reject=witness)
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def scalar_words(case, verify_ir, inject, work, module, build):
    source = work/'app/checked_scalar_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(r'''
function flag(): result<bool> { return false; }
function ratio(): result<float> { return 1.25; }
function checked_bool(int $mode):result<bool> {
    echo "B";
    if ($mode === 0) return new Exception("bool failed");
    if ($mode < 0) return (1/($mode+1)) === 1;
    return false;
}
function checked_float(int $mode):result<float> {
    echo "D";
    if ($mode === 0) return new Exception("floating failed");
    if ($mode < 0) return 1/($mode+1);
    return -0.0;
}
function relay_bool(int $mode):result<bool> {
    try{return checked_bool($mode);}
    finally{echo "F";}
}
function relay_float(int $mode):result<float> {
    try{return checked_float($mode);}
    finally{echo "F";}
}
function cancel_float(int $divisor):result<float> {
    try{return checked_float(0);}
    finally{echo "X";echo 1/$divisor;}
}
''')
    try:
        # Keep the positive producers and extraction checks from the frozen sdk.results case.
        case('checked_scalar_success', '''
if (!(take($ok) = flag())) { return 8; }
if ($ok) { return 8; }
if (!(take($f) = ratio())) { return 9; }
if ($f !== 1.25) { return 9; }
$negative=relay_float(1);
take($f, $error, $present)=$negative;
if (!$present || $error || $f !== 0.0 || $negative) {return 10;}
echo $ok,"|",$f,"|",$negative,"|",(int)ratio();
''', out='DFfalse|-0|-0|1')
        case('checked_scalar_ordinary_failure', '''
$b bool=true; $f float=1.5;
$one=relay_bool(0);
$two=relay_float(0);
take($b,$first,$one_ok)=$one;
take($f,$second,$two_ok)=$two;
if ($one_ok || $two_ok || !$first || !$second || !$b || $f !== 1.5) {return 1;}
echo $first->get_message(),"|",$two->error()->get_message();
''', out='BFDFbool failed|floating failed')
        for name, body, out, error in (
            ('bool_guard', '$held bool=true; try {take($held)=relay_bool(-1);} finally {echo $held;}',
             'BFtrue', 'division_by_zero\n'),
            ('float_guard', '$held float=1.25; try {take($held)=relay_float(-1);} finally {echo $held;}',
             'DF1.25', 'division_by_zero\n'),
            ('float_extract', '$held float=1.25; try {$held=(float)relay_float(0);} finally {echo $held;}',
             'DF1.25', 'carrier_no_value\n'),
            ('float_cancel', '$held float=1.25; try {take($held)=cancel_float(0);} finally {echo $held;}',
             'DX1.25', 'division_by_zero\n'),
        ):
            case('checked_scalar_'+name, body, code=1, out=out, err=error)
        case('checked_scalar_acquire', '''
$held float=1.25; try {take($held)=relay_float(0);} finally {echo $held;}
''', out='DF1.25')
        verify_ir('checked_scalar_acquire', 1, 'DF1.25', 'allocation_failed\n',
                  lambda ir: inject(ir, 1), provider=True)

        ir = ''.join(path.read_text() for path in (work/'checked_scalar_success/gen').glob('llvm-*.ll'))
        for name, parameter in [('flag', ''), ('ratio', ''), ('relay_float', 'i64 %p0')]:
            signature = f'{{ i64, i64 }} @fn_{name}({parameter})'
            assert 'define '+signature in ir
            assert 'declare '+signature in ir
            assert f'call {{ i64, i64 }} @fn_{name}(' in ir
        assert 'insertvalue {i64, i64} zeroinitializer, i64 -9223372036854775808, 0' in ir
        for type_ in ('bool', 'float'):
            build(f'function unsupported(result<{type_}> $r):void {{}}',
                  name=f'deny_checked_{type_}_param', reject='Result parameters are unavailable')
            build(f'struct X {{ public result<{type_}> $member; }}',
                  name=f'deny_checked_{type_}_field', reject='Result protocols cannot be stored')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def narrow_words(case, verify_ir, inject, work, module, build):
    source = work/'app/checked_narrow_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name],
                  dependencies=dict(runtime=dict(modules=['numeric'])))
    source.write_text(r'''
function checked_narrow(): result<int32> { return 3; }
function small():result<int32> { return 23; }
function make_int32(int $value):result<int32> {
    if ($value === 17) return new Exception("int32 failed");
    return (int32)$value;
}
function forward_int32(int $value):result<int32> {
    try{return make_int32($value);}
    finally{echo "F";}
}
function cancel_int32(int $divisor):result<int32> {
    $pending=make_int32(17);
    try{return $pending;}
    finally{echo "X";echo 1/$divisor;}
}
function make_uint16(int $word):result<uint16> {
    if ($word === -1) return new Exception("unsigned exponent failed");
    return (uint16)$word;
}
function forward_uint16(int $word):result<uint16> {return make_uint16($word);}
''')
    try:
        case('checked_uint16_values', '''
$base ?byte=(byte)4;
$exponent result<uint16>=(uint16)4;
if ($base ** $exponent !== 256) return 7;
$held uint16=0;
take($held,$error,$ok)=forward_uint16(65535);
if (!$ok || $error || (int)$held!==65535) return 8;
take($held,$error,$ok)=forward_uint16(-1);
if ($ok || (int)$held!==65535) return 9;
echo $error->get_message();
''', out='unsigned exponent failed')
        case('checked_uint16_order', '''
function later():int {echo "late";return 1;}
$held=0;$failure=forward_uint16(-1);
try {$held=$failure ** later();}
finally {echo $held,"|",$failure->error()->get_message();}
''', 1, '0|unsigned exponent failed', 'carrier_no_value\n')
        case('checked_uint16_bound', '''
$held uint16=5;
try {take($held)=forward_uint16(65536);}
finally {echo $held;}
''', 1, '5', 'integer_cast_out_of_range\n')
        # Keep the frozen narrow producer and comparison with result<int>.
        case('checked_int32_values', '''
function checked_count():result<int> {return 3;}
$a=checked_count();
if (checked_narrow() != $a || $a != checked_narrow() || checked_narrow() === $a) { return 77; }
if (!(take($i) = small())) { return 20; }
if ($i != 23) { return 21; }
$kept int32=0;
take($kept,$error,$ok)=forward_int32(-2147483648);
if (!$ok || $error || (int)$kept !== -2147483648) return 1;
echo $kept,"|";
take($kept,$error,$ok)=forward_int32(2147483647);
if (!$ok || $error || (int)$kept !== 2147483647) return 2;
echo $kept,"|";
$failed=forward_int32(17);
take($kept,$error,$ok)=$failed;
if ($ok || !$error || (int)$kept !== 2147483647) return 3;
echo $failed->error()->get_message();
''', out='F-2147483648|F2147483647|Fint32 failed')
        for name, value in [('too_small',-2147483649), ('too_large',2147483648)]:
            case('checked_int32_'+name, f'''
$held int32=5;
try {{take($held)=forward_int32({value});}}
finally {{echo $held;}}
''', 1, 'F5', 'integer_cast_out_of_range\n')
        case('checked_int32_extract', '''
$held int32=5;
try {$held=(int32)forward_int32(17);}
finally {echo $held;}
''', 1, 'F5', 'carrier_no_value\n')
        case('checked_int32_cancel', '''
$held int32=5;
try {take($held)=cancel_int32(0);}
finally {echo $held;}
''', 1, 'X5', 'division_by_zero\n')
        case('checked_int32_acquisition', '''
$held int32=5;
try {take($held)=forward_int32(17);}
finally {echo $held;}
''', out='F5')
        verify_ir('checked_int32_acquisition',1,'F5','allocation_failed\n',lambda ir:inject(ir,1),provider=True)

        ir = ''.join(path.read_text() for path in (work/'checked_int32_values/gen').glob('llvm-*.ll'))
        assert 'define { i64, i64 } @fn_make_int32(i64 %p0)' in ir
        assert 'declare { i64, i64 } @fn_forward_int32(i64 %p0)' in ir
        producer_ir = ir.split('define { i64, i64 } @fn_make_int32(',1)[1].split('\n}',1)[0]
        assert 'icmp sge i64' in producer_ir and ', -2147483648' in producer_ir
        assert 'icmp sle i64' in producer_ir and ', 2147483647' in producer_ir
        assert 'call { i64, i64 } @fn_forward_int32(i64 2147483647)' in ir
        assert 'trunc i64 %call.' in ir
        build('function unsupported(result<int32> $r):void {}', name='deny_checked_int32_param',
              reject='Result parameters are unavailable')
        build('function missing():result<int16>{return 1;}', name='deny_checked_int16_width',
              reject='Unavailable runtime specialization: result<int16>')
        module.pop('dependencies')
        build('echo 0;', name='deny_checked_int32_no_numeric', reject='Type int32 requires module runtime-numeric')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def checked_nullable_int(case, verify_ir, inject, work, module, build):
    source = work/'app/checked_nullable_int_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    error = 'heap diagnostic for checked nullable integer'
    source.write_text(r"""function nullable_word(int $mode, ?int $value):result<?int> {
    if ($mode === 1) {return new Exception("heap diagnostic for checked nullable integer");}
    if ($mode === 2) {return null;}
    return $value;
}
function relay_nullable_word(int $mode, ?int $value):result<nullable<int>> {
    return nullable_word($mode,$value);
}
function pending_nullable_word(int $mode, int $divisor):result<?int> {
    try {return relay_nullable_word($mode, 25);}
    finally {echo "F"; echo 8/$divisor;}
}
function empty_nullable_error(): result<?int> {
    $error Exception;
    return $error;
}
function traced_nullable_word(int $mode, ?int $value):result<?int> {
    echo "R";
    return relay_nullable_word($mode,$value);
}
function traced_nullable(?int $value):?int {
    echo "N";
    return $value;
}
""")
    try:
        case('checked_nullable_int_states', f"""
$kept ?int=17;
$miss=relay_nullable_word(1,null);
take($kept,$error,$ok)=$miss;
if ($ok || $kept !== 17 || is_success($miss) || !$error) return 1;
if ($error->get_file() !== "app/checked_nullable_int_provider.phs" || $error->get_line() !== 2
    || $error->get_message() !== "{error}" || $miss->error()->get_message() !== "{error}") return 2;
$empty=relay_nullable_word(2,25);
take($kept,$error,$ok)=$empty;
if (!$ok || $error || $kept !== null || !is_success($empty) || $empty !== null || ($empty ?? 11) !== 11) return 3;
$zero=relay_nullable_word(0,0);
take($kept)=$zero;
if ($kept !== 0 || !is_success($zero) || $zero !== 0 || ($zero ?? 11) !== 0 || $zero) return 4;
$value=pending_nullable_word(0,2);
take($kept)=$value;
if ($kept !== 25 || (int)$value !== 25 || $value+1 !== 26 || !isset($value) || !$value) return 5;
take($kept,$error,$ok)=pending_nullable_word(1,2);
if ($ok || $kept !== 25 || !$error || $error->get_line() !== 2) return 6;
relay_nullable_word(1,null);
echo "ok";
""", out='F4F4ok')
        case('checked_nullable_int_format', """
$min int=-9223372036854775807-1;
$max int=9223372036854775807;
echo (string)traced_nullable(0), "|", (string)traced_nullable($min), "|";
echo (string)traced_nullable_word(0,$max), "|";
$zero=traced_nullable_word(0,0);
$assigned string="prior";
$assigned=(string)$zero;
echo $assigned, "|", (string)traced_nullable_word(0,$min);
""", out='N0|N-9223372036854775808|R9223372036854775807|R0|R-9223372036854775808')
        for label, expression, trace, diagnostic in (
            ('nullable_absent', 'traced_nullable(null)', 'N', 'carrier_no_value'),
            ('result_absent', 'traced_nullable_word(2,25)', 'R', 'carrier_no_value'),
            ('result_error', 'traced_nullable_word(1,25)', 'R', 'carrier_no_value'),
        ):
            case('checked_nullable_int_format_'+label, f"""
$kept string="previous value stays owned and readable";
try {{$kept=(string){expression};}}
finally {{echo $kept;}}
""", 1, trace+'previous value stays owned and readable', diagnostic+'\n')
        case('checked_nullable_int_raise', '''
function later():int {echo "later"; return 1;}
$kept int=17;$miss=relay_nullable_word(1,null);
try {$kept=$miss+later();}
catch (Exception $error) {echo "unexpected catch";}
finally {echo $kept,":",$miss->error()->get_line();}
''', 1, '17:2', 'carrier_no_value\n')
        case('checked_nullable_int_empty_handle', 'empty_nullable_error();', 1, '', 'result_requires_real_error\n')
        case('checked_nullable_int_no_error', 'relay_nullable_word(2,25)->error();', 1, '', 'result_no_error\n')
        for mode in (0, 1):
            case(f'checked_nullable_int_cancel_{mode}', f'''
$kept ?int=17;
try {{take($kept)=pending_nullable_word({mode},0);}}
finally {{echo $kept ?? 0;}}
''', 1, 'F17', 'division_by_zero\n')
        case('checked_nullable_int_acquisition', '''
$kept ?int=17;
try {take($kept)=relay_nullable_word(1,null);}
finally {echo $kept ?? 0;}
''', out='17')
        # Isolate the root allocation and its two owned copies from the literal provider.
        for allocation in (1, 2, 3):
            verify_ir('checked_nullable_int_acquisition',1,'17','allocation_failed\n',
                      lambda ir: inject(ir,allocation) if 'define internal ptr @root.error.make(' in ir else ir,
                      provider=True)

        ir = ''.join(path.read_text() for path in (work/'checked_nullable_int_states/gen').glob('llvm-*.ll'))
        assert '%ir_nullable_int64 = type { i64, i64 }' in ir
        assert '= type { i64, %ir_nullable_int64, ptr }' in ir
        signature = 'i64 @fn_relay_nullable_word(ptr %result, i64 %p0, %ir_nullable_int64 %p1)'
        assert 'define '+signature in ir and 'declare '+signature in ir
        assert 'call i64 @fn_relay_nullable_word(ptr ' in ir
        case('checked_nullable_int_derived_failure', '''
class Child extends Exception {}
function failed_nullable_int():result<?int> {return new Child();}
echo failed_nullable_int()->error()->get_message();
''', out='Exception')
        for label, rejected, reason in (
            ('parameter', 'function no(result<?int> $r):void {}', 'Result parameters are unavailable'),
            ('field', 'struct R {public result<?int> $member;}', 'Result protocols cannot be stored'),
        ):
            build(rejected, name='deny_checked_nullable_int_'+label, reject=reason)
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def nullable_int_sentinel(case, work, module, build):
    source = work/'app/nullable_int_sentinel.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(r'''
function maybe_count(bool $miss): result_or_bool<?int> {
    if ($miss) { return false_sentinel; }
    return 3;
}
function alt_null(): result_or_bool<?int> { return null; }
function variant(int $i):result_or_bool<nullable<int>> {
    if ($i === -2) return false_sentinel;
    if ($i === -1) return true_sentinel;
    if ($i === 0) return null;
    if ($i === 1) return 0;
    return $i;
}
function relay(int $i):result_or_bool<?int> {
    try{return variant($i);}
    finally{echo "F";}
}
function guard_result(int $d):result_or_bool<?int> {
    try{return 12/$d;}
    finally{echo "G";}
}
function cancel_result(int $d):result_or_bool<?int> {
    try{return variant(0);}
    finally{echo "C";echo 12/$d;}
}
''')
    try:
        # Keep the frozen nullable-integer sentinel peers and their operand order.
        case('nullable_int_sentinel_peers', '''
function checked_count():result<int> {return 3;}
function checked_flag():result<bool> {return false;}
$a=checked_count();$c=checked_flag();
if (maybe_count(true) === $a || $a !== maybe_count(false) || maybe_count(false) !== $a) { return 79; }
if ($c !== maybe_count(true) || maybe_count(false) === $c) { return 80; }
$no_flag ?bool=null;$flag ?bool=false;
if ($no_flag !== alt_null() || alt_null() !== $no_flag || alt_null() === $flag || $flag === alt_null()) { return 89; }
if (maybe_count(true) !== $flag || $flag !== maybe_count(true) || maybe_count(true) === $no_flag) { return 86; }
if (alt_null() !== null || null !== alt_null() || maybe_count(true) === null || null === maybe_count(true)) { return 90; }
echo "ok";
''', out='ok')
        case('nullable_int_sentinel_states', '''
$held ?int=17;
$f=relay(-2);$t=relay(-1);$n=relay(0);$z=relay(1);$p=relay(3);
take($held,$a)=$f; if ($a || $held !== 17 || is_success($f) || $f !== false) return 1;
take($held,$b)=$t; if ($b || $held !== 17 || is_success($t) || $t !== true) return 2;
take($held,$c)=$n; if (!$c || $held !== null || !is_success($n) || $n !== null) return 3;
take($held,$d)=$z; if (!$d || $held !== 0 || !is_success($z) || $z !== 0) return 4;
take($held,$e)=$p; if (!$e || $held !== 3 || !is_success($p) || $p !== 3) return 5;
if (!$t || $f || $n || $z || !$p) return 6;
take($held,$min)=relay(-9223372036854775807 - 1);
if (!$min || $held !== -9223372036854775807 - 1) return 7;
take($held,$max)=relay(9223372036854775807);
if (!$max || $held !== 9223372036854775807) return 8;
echo "ok";
''', out='FFFFFFFok')
        for label, fn, trace in [('guard','guard_result','G'), ('cancel','cancel_result','C')]:
            case('nullable_int_sentinel_'+label, f'''
$held ?int=17;
try {{take($held)={fn}(0);}}
finally {{echo $held===17;}}
''', 1, trace+'true', 'division_by_zero\n')

        ir = ''.join(path.read_text() for path in (work/'nullable_int_sentinel_states/gen').glob('llvm-*.ll'))
        assert '%ir_nullable_int64 = type { i64, i64 }' in ir
        assert '= type { i64, %ir_nullable_int64, i64 }' in ir
        signature = 'i64 @fn_relay(ptr %result, i64 %p0)'
        assert 'define '+signature in ir and 'declare '+signature in ir
        assert 'call i64 @fn_relay(ptr ' in ir
        build('function unsupported(result_or_bool<?int> $r):void {}', name='deny_nullable_int_sentinel_param',
              reject='Result parameters are unavailable')
        build('function unsupported():result_or_bool<?bool>{return false_sentinel;}', name='deny_nullable_bool_sentinel',
              reject='Boolean payload overlaps')
    finally:
        module.clear()
        module.update(original)
        source.unlink()


def verify_installed_words(check, build, work, module):
    """Use a relocated ordinary archive for checked word results."""
    import hashlib
    import json
    from pathlib import Path
    import shutil

    producer = work / 'word-result-library'
    producer.mkdir()
    (producer/'module.json').write_text(json.dumps(dict(
        name='library_word', kind='library', sources=['word.phs'])))
    (producer/'word.phs').write_text(r'''function archive_error():result<int> {
    return new Exception("long archived word diagnostic containing a raw\0byte");
}
export function archived_word(int $input):result<int> {
    if ($input === -1) { return archive_error(); }
    if ($input === -2) { return 1 / ($input + 2); }
    if ($input === -3) {
        try {
            throw archive_error()->error();
        } finally { echo "producer"; }
    }
    if ($input === -4) {
        $value int = archive_error();
        return $value;
    }
    return $input;
}
export function archived_bool(int $input):result<bool> {
    if ($input === -1) { return new Exception("archived boolean diagnostic"); }
    if ($input === -2) {
        $quotient int = 1 / ($input + 2);
        return $quotient === 0;
    }
    return $input !== 0;
}
''')
    error = 'long archived word diagnostic containing a raw\0byte'
    client = r'''$kept int = 17;
$result = archived_word(input: -1);
take($kept, $error, $ok) = $result;
if ($ok || $kept !== 17 || !$error || $error->get_line() !== 2) {return 1;}
if ($error->get_file() !== "library_word/word.phs"
    || $result->error()->get_message() !== "long archived word diagnostic containing a raw\0byte") {return 2;}
archived_word(-1);
take($kept, $error, $ok) = archived_word(0);
if (!$ok || $error || $kept !== 0) {return 3;}
if (archived_word(-9223372036854775807 - 1) !== -9223372036854775807 - 1) {return 4;}
$flag bool = true;
take($flag, $error, $ok) = archived_bool(-1);
if ($ok || !$flag || !$error || $error->get_message() !== "archived boolean diagnostic") {return 5;}
take($flag, $error, $ok) = archived_bool(0);
if (!$ok || $flag || $error) {return 6;}
take($flag, $error, $ok) = archived_bool(2);
if (!$ok || !$flag || $error) {return 7;}
echo archived_word(4) + 2;
return 0;'''
    saved = module.copy()
    module['dependencies'] = {'library_word': {'path': '../word-result-library'}}
    try:
        check(client, out='6', name='source_word_result')
        report = build('', 'word_result_package', producer)
        original = Path(report['interface'])
        metadata = json.loads(original.read_text())
        row = metadata['functions']['archived_word']
        assert row['result'] == 'result<int64>' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == [dict(name='input', mode='value', type='int64')]
        bool_row = metadata['functions']['archived_bool']
        assert bool_row['result'] == 'result<bool_t>' and bool_row['abi'] == 'ordinary-v2'
        assert bool_row['parameters'] == row['parameters']
        assert metadata['target'] == 'Linux-x86_64-lp64-tagged-v1'
        assert {'authored-result-int', 'authored-result-bool', 'canonical-string'} <= set(metadata['services'])

        archive = work / 'relocated word result'
        original.parent.parent.rename(archive)
        producer.rename(work / 'detached-word-result-library')
        assert {file.suffix for file in archive.rglob('*') if file.is_file()} == {'.a', '.json'}
        module['dependencies']['library_word']['path'] = '../relocated word result'
        cold = check(client, out='6', name='installed_word_result')
        warm = check(client, out='6', name='installed_word_result')
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        for mode, value, out, err in (('guard', -2, '17', 'division_by_zero\n'),
                                      ('extract', -4, '17', 'carrier_no_value\n'),
                                      ('propagate', -3, 'producer17', error + '\n')):
            check(f'''$kept int = 17;
try {{ take($kept) = archived_word({value}); return 99; }}
finally {{ echo $kept; }}''', 1, out, err, name='installed_word_' + mode)
        check('''$kept bool = true;
try { take($kept) = archived_bool(-2); return 99; }
finally { echo $kept ? "preserved" : "replaced"; }''', 1, 'preserved', 'division_by_zero\n', name='installed_bool_guard')

        generation = archive / original.parent.name
        [owned] = generation.glob('*.a')
        manifest = json.loads((work/'installed_word_result/gen/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(owned)]
        joined = '\n'.join(path.read_text() for path in (work/'installed_word_result/gen').glob('llvm-*.ll'))
        assert 'declare { i64, i64 } @' + row['symbol'] + '(i64 %p0)' in joined
        assert 'call { i64, i64 } @' + row['symbol'] + '(' in joined and 'trunc i64 %call.' in joined
        assert 'call { i64, i64 } @' + bool_row['symbol'] + '(' in joined
        product = Path(warm['executable'])
        initial = product.read_bytes()
        contents = owned.read_bytes()
        try:
            owned.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
            build(client, 'installed_word_result', reject='Missing or stale archive for library_word')
            assert product.read_bytes() == initial
        finally:
            owned.write_bytes(contents)

        wrong_row = dict(metadata, functions={'archived_word': dict(row, abi='managed-v1')})
        wrong_target = dict(metadata, value_abis={'scalar': 'runtime_2-old'})
        wrong_input = dict(metadata, functions={'archived_word': dict(row, parameters=[
            dict(name='input', mode='value', type='result<int64>')])})
        for name, stale, reason in (
            ('signature', wrong_row, 'Invalid exported signature'),
            ('value_abi', wrong_target, 'Incompatible canonical value ABI'),
            ('input', wrong_input, 'Invalid parameter in archived_word'),
            ('bool_input', dict(metadata, functions=metadata['functions'] | {'archived_bool': dict(bool_row, parameters=[
                dict(name='input', mode='value', type='result<bool_t>')])}), 'Invalid parameter in archived_bool'),
        ):
            data = json.dumps(stale).encode()
            digest = hashlib.sha256(data).hexdigest()
            wrong = work / ('wrong_word_result_' + name)
            shutil.copytree(generation, wrong/digest)
            (wrong/digest/'interface.json').write_bytes(data)
            (wrong/'module.json').write_text(json.dumps(dict(
                name='library_word', kind='archive', publication=digest)))
            module['dependencies']['library_word']['path'] = '../'+wrong.name
            build(client, 'installed_word_result', reject=reason)
            assert product.read_bytes() == initial

        module['dependencies']['library_word']['path'] = '../relocated word result'
        check(client, out='6', name='installed_word_result')
        assert product.read_bytes() == initial
    finally:
        module.clear()
        module.update(saved)


def verify_installed_sentinel_text(check, build, work, module):
    """Use the ordinary false-or-text result row through a detached Runtime 2 archive."""
    import hashlib
    import json
    import os
    from pathlib import Path
    import shutil
    import subprocess

    producer = work/'sentinel-text-library'
    producer.mkdir()
    (producer/'module.json').write_text(json.dumps(dict(
        name='library_label', kind='library', sources=['label.phs'], general_api=True)))
    (producer/'label.phs').write_text(r'''
export function lookup_label(const ?string &$label, bool $fail):result_or_false<string> {
    if ($label === null) { return false_sentinel; }
    $copy = ($label ?? "") . "!";
    if ($fail) { throw new Exception("label rollback"); }
    return move($copy);
}
export function archive_env(const string &$name):result_or_false<string> {
    try {echo "E"; return env_get($name);}
    finally {echo "F";}
}
''')
    heap = 'heap text across the installed Runtime 2 sentinel archive'
    client = f'''$kept string = "keep";
$label ?string = null;
$none = lookup_label(fail:false, label:$label);
take($kept, $ok) = $none;
if ($ok || $none !== false || $kept !== "keep") {{return 1;}}
$label = "";
take($kept, $ok) = lookup_label($label, false);
if (!$ok || $kept !== "!") {{return 2;}}
$label = "{heap}";
take($kept, $ok) = lookup_label($label, false);
$label = null;
if (!$ok || $kept !== "{heap}!") {{return 3;}}
echo $kept;'''
    saved = module.copy()
    module['dependencies'] = {'library_label': {'path': '../sentinel-text-library'}}
    try:
        check(client, out=heap+'!', name='source_sentinel_text')
        report = build('', 'sentinel_text_package', producer)
        original = Path(report['interface'])
        metadata = json.loads(original.read_text())
        rows = metadata['functions']
        for name, parameters in [('lookup_label', [
            dict(name='label', mode='readonly_reference', type='nullable<string>'),
            dict(name='fail', mode='value', type='bool')]),
            ('archive_env', [dict(name='name', mode='readonly_reference', type='string')])]:
            row = rows[name]
            assert row['result'] == 'result_or_false<string>' and row['abi'] == 'ordinary-v2'
            assert row['parameters'] == parameters
        assert metadata['requires'] == {}
        assert metadata['target'] == 'Linux-x86_64-lp64-tagged-v1'
        assert {'canonical-string', 'entry-environment'} <= set(metadata['services'])

        archive = work/'relocated sentinel text'
        original.parent.parent.rename(archive)
        producer.rename(work/'detached-sentinel-text-library')
        assert {file.suffix for file in archive.rglob('*') if file.is_file()} == {'.a', '.json'}
        module['dependencies']['library_label']['path'] = '../relocated sentinel text'

        cold = check(client, out=heap+'!', name='installed_sentinel_text')
        warm = check(client, out=heap+'!', name='installed_sentinel_text')
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        check(f'''$label ?string = "{heap}"; $kept string = "keep";
try {{take($kept) = lookup_label($label, true); return 99;}}
finally {{echo $kept, "|", $label ?? "absent";}}''', 1, 'keep|'+heap,
              'label rollback\n', name='installed_sentinel_throw')
        check(r'''$name = "SCPP_R2_FWD\0suffix"; $kept string = "keep";
try {take($kept) = archive_env($name); return 99;}
finally {echo $kept;}''', 1, 'EFkeep', 'environment name must not contain NUL\n', name='installed_sentinel_guard')

        env_report = build('''$name="SCPP_R2_FWD"; $kept string="keep";
try {take($kept, $ok)=archive_env($name); echo $ok,"|";}
finally {echo $kept;}''', 'installed_sentinel_env')
        env = dict(os.environ)
        env.pop('SCPP_R2_FWD', None)
        for value, out in [(None, b'EFfalse|keep'), (b'', b'EFtrue|'),
                           (b'raw archived environment payload \xff', b'EFtrue|raw archived environment payload \xff')]:
            run = subprocess.run([env_report['native']['executable']], capture_output=True, timeout=5,
                                 env=env if value is None else dict(env, SCPP_R2_FWD=value))
            assert (run.returncode, run.stdout, run.stderr) == (0, out, b''), run

        generation = archive/original.parent.name
        [owned] = generation.glob('*.a')
        manifest = json.loads((work/'installed_sentinel_text/gen/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(owned)]
        for name, function, signature in [('installed_sentinel_text', 'lookup_label', 'ptr %out, ptr %p0, i64 %p1'),
                                           ('installed_sentinel_env', 'archive_env', 'ptr %out, ptr %p0')]:
            symbol = rows[function]['symbol']
            joined = ''.join(path.read_text() for path in (work/name/'gen').glob('llvm-*.ll'))
            assert f'declare i64 @{symbol}({signature})' in joined
            assert f'call i64 @{symbol}(ptr ' in joined and f'define i64 @{symbol}(' not in joined

        symbol = rows['lookup_label']['symbol']
        ir = ''.join(path.read_text() for path in (work/'sentinel_text_package/gen/library-llvm').glob('*.ll'))
        assert f'define i64 @{symbol}(ptr %out, ptr %p0, i64 %p1)' in ir
        assert 'call void @nullable.nullable_string.deliver(ptr %out,' in ir

        product = Path(warm['executable'])
        initial = product.read_bytes()
        contents = owned.read_bytes()
        try:
            owned.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
            build(client, 'installed_sentinel_text', reject='Missing or stale archive for library_label')
            assert product.read_bytes() == initial
        finally:
            owned.write_bytes(contents)

        wrong = work/'wrong_sentinel_text_abi'
        stale = dict(metadata, functions=dict(rows, lookup_label=dict(rows['lookup_label'], abi='managed-v1')))
        data = json.dumps(stale).encode()
        digest = hashlib.sha256(data).hexdigest()
        shutil.copytree(generation, wrong/digest)
        (wrong/digest/'interface.json').write_bytes(data)
        (wrong/'module.json').write_text(json.dumps(dict(name='library_label', kind='archive', publication=digest)))
        module['dependencies']['library_label']['path'] = '../'+wrong.name
        build(client, 'installed_sentinel_text', reject='Invalid exported signature')
        assert product.read_bytes() == initial

        module['dependencies']['library_label']['path'] = '../relocated sentinel text'
        check(client, out=heap+'!', name='installed_sentinel_text')
        assert product.read_bytes() == initial
    finally:
        module.clear()
        module.update(saved)
