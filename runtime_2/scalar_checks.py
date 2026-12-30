"""Checked expressions and declaration visibility in a standalone installation."""
import re
import subprocess


def modules(check, build, module, helper):
    helper.write_text('function slots():int{return cli_argument_count();}')
    native = check('echo slots(),cli_argc();', out='11', name='argc')
    run = subprocess.run([native['executable'], 'x', 'y'], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'33', b''), run
    helper.write_text('global $n int = 3;function read_count():int{return $n;}')
    check(r'echo read_count();\$n+=2;echo read_count();',out='35',name='scalar_global')
    source = 'function read(int $v):int16{return (int16)$v;} echo (int)read(-32768);'
    module['dependencies'] = dict(runtime=dict(modules=['numeric']))
    check(source, out='-32768', name='width')
    check('''
        $a int8=-127;$b int16=-32768;$c int32=-99;$d uint16=65535;$e uint32=4294967295;
        echo $a->to_string(),(string)$b,"$c",$d->to_string(),$e->to_string();
    ''',out='-127-32768-99655354294967295',name='width_text')
    nullable_word_globals(check, build, helper)
    nullable_shared_owner_globals(check, build, helper)
    synchronous_named_callables(check, build, helper)
    synchronous_named_callbacks(check, build, helper)
    synchronous_unique_reference_callbacks(check, build, helper)
    lexical_object_defaults(check, build, helper)
    lexical_owner_reference_returns(check, build, helper)
    unsigned_word_fingerprint(check, build, module, helper)
    module.pop('dependencies')
    build(source, 'width', reject='requires module runtime-numeric')
    integer_widening(check, build, module, helper)
    integer_narrowing(check, build, module, helper)



def entry_globals(folder, startup, cleanup):
    """Managed globals in a unit with text join the entry's reverse cleanup sequence."""
    ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
    assert '@llvm.global_dtors' not in ir and '@llvm.global_ctors' not in ir
    entry, = re.findall(r'^define i32 @main\(.*?^}', ir, re.M | re.S)
    assert re.findall(r'call i64 @fn_Q_startup_g_(\w+)\(\)', entry) == startup
    retired = re.findall(r'(?:\.drop\(ptr |store ptr null, ptr )%g_(\w+)', entry)
    assert retired[-len(cleanup):] == cleanup, retired
    return ir


def nullable_word_globals(check, build, helper):
    """Use the same split storage for constants and cross-unit typed access."""
    original = helper.read_text()
    try:
        helper.write_text(r'''
            global $limit ?byte = 255;
            global $signed_limit ?int32 = -5;
            class Settings {
                public static ?int $timeout;
                public static ?uint32 $wide = 4294967295;
                public static ?float $factor = 1.5;
                public static ?bool $enabled = false;
            }
            function overwrite():result<int> {Settings::$timeout = null;return 2;}
            function zero():int {echo "Z";return 0;}
            function read_limits():int {return (int)$limit+(int)$signed_limit;}
        ''')
        source = r'''
            if (read_limits() !== 250 || Settings::$timeout !== null || Settings::$enabled === null) {return 1;}
            \$limit++;
            \$signed_limit -= 2;
            Settings::$wide++;
            Settings::$factor *= 2;
            Settings::$enabled ??= true;
            Settings::$timeout ??= 30;
            Settings::$timeout += overwrite();
            if (read_limits() !== -7 || (int)Settings::$wide !== 0 || (float)Settings::$factor !== 3.0
                || (bool)Settings::$enabled || (int)Settings::$timeout !== 32) {return 2;}
            if (cli_argc() > 1) {
                try {Settings::$timeout /= zero();}
                finally {echo (int)Settings::$timeout;}
            } else {echo "ok";}
        '''
        report = check(source, out='ok', name='nullable_word_globals')
        run = subprocess.run([report['executable'], 'fail'], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (1, b'Z32', b'division_by_zero\n'), run
        folder = helper.parent.parent/'nullable_word_globals/gen'
        ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
        assert '@r2.g_limit = hidden global %ir_nullable_u8 { i8 1, i8 255 }' in ir
        assert '@r2.g_limit = external hidden global %ir_nullable_u8' in ir
        assert 'hidden global %ir_nullable_int64 zeroinitializer' in ir
        assert 'hidden global %ir_nullable_bool_t { i64 1, i64 0 }' in ir
        assert '@llvm.global_ctors' not in ir and '@llvm.global_dtors' not in ir
        helper.write_text(r'''
            global $prefix ?string = "a\0b";
            global $banner string = "ready";
            function change_globals():void {
                \$prefix="a heap-owned optional text";
                \$banner="a heap-owned required text";
            }
        ''')
        source = '''echo (string)$prefix,"|",$banner,"|";change_globals();
            echo (string)$prefix,"|",$banner;
            if(cli_argc()>1){throw new Exception("body error");}
        '''
        expected = 'a\0b|ready|a heap-owned optional text|a heap-owned required text'
        report = check(source,out=expected,name='owned_text_globals')
        run = subprocess.run([report['executable'],'fail'],capture_output=True,timeout=5)
        assert (run.returncode,run.stdout,run.stderr)==(1,expected.encode(),b'body error\n'), run
        folder = helper.parent.parent/'owned_text_globals/gen'
        entry_globals(folder, ['prefix', 'banner'], ['banner', 'prefix'])
    finally:
        helper.write_text(original)


def nullable_shared_owner_globals(check, build, helper):
    """Entry retires the declaring unit's owners on normal return and tagged unwind."""
    original = helper.read_text()
    try:
        helper.write_text("""
            class Payload {
                public int $n;
                public function __construct(int $n) {$this->n=$n;}
                public virtual function n():int {return $this->n;}
                public function __destruct() {echo "D",$this->n;}
            }
            class Exact extends Payload {}
            class Slots {
                public static string $label = "M";
                public static ?Payload $first = null;
                public static ?Payload $second = null;
            }
            function populate():void {
                Slots::$first = new Exact(1);
                Slots::$second = new Exact(2);
            }
            function reject_owner():Payload {throw new Exception("rollback");}
        """)
        source = """
            if (Slots::$first !== null || Slots::$second !== null) {return 7;}
            populate();
            $local = Slots::$first;
            Slots::$first = Slots::$first;
            Slots::$label = "long enough to allocate a heap-owned text global";
            $old = weak($local);
            Slots::$first = new Exact(3);
            if (lock($old) !== $local) {return 8;}
            $local = null;
            if (lock($old) !== null) {return 9;}
            Slots::$second = null;
            if (Slots::$second !== null) {return 10;}
            Slots::$second = new Exact(4);
            if (cli_argc() > 1) {
                try {Slots::$second=reject_owner();}
                finally {echo "F",Slots::$first->n(),Slots::$second->n();}
            }
            echo "N",Slots::$first->n(),Slots::$second->n();
        """
        report = check(source, out='D1D2N34D4D3', name='nullable_shared_owner_globals')
        run = subprocess.run([report['executable'], 'fail'], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (1, b'D1D2F34D4D3', b'rollback\n'), run
        folder = helper.parent.parent/'nullable_shared_owner_globals/gen'
        label = 'Q_5_Slots_member_5_label'
        ir = entry_globals(folder, [label], ['Q_5_Slots_member_6_second', 'Q_5_Slots_member_5_first', label])
        for slot in ('g_Q_5_Slots_member_5_first', 'g_Q_5_Slots_member_6_second'):
            assert ir.count(f'@r2.{slot} = hidden global ptr null, align 8') == 1, slot
            assert ir.count(f'@r2.{slot} = external hidden global ptr\n') == 1, slot
        assert '%control = type { i32, i32, i32, ptr }' in ir
        helper.write_text('class Callables {public static function<string(int)> $slot;}')
        build('return 0;', 'callable_static_denied', reject='Unavailable in runtime_2: globals')
        helper.write_text(original)
        build('class Payload {} global $owner ?Payload = null;', 'namespace_owner_denied',
              reject='Unknown or unsupported type: Payload')
    finally:
        helper.write_text(original)



def synchronous_named_callables(check, build, helper):
    """Retain the selected named target and deliver owners through the ordinary call ABI."""
    original = helper.read_text()
    try:
        helper.write_text("""
            struct Payload {
                public int $n = 9;
                public function __destruct() {echo "D";}
            }
            class Targets {
                public function<weak<Payload>(shared<Payload>,unique<Payload>)> $field;
                public static function<weak<Payload>(shared<Payload>,unique<Payload>)> $installed;
            }
            function first(shared<Payload> $s, unique<Payload> $u):weak<Payload> {echo "C",$u->n;return weak($s);}
            function next(shared<Payload> $s, unique<Payload> $u):weak<Payload> {echo "R",$u->n;return weak($s);}
            function fail(shared<Payload> $s, unique<Payload> $u):weak<Payload> {
                echo "T",$u->n;
                throw new Exception("target failure");
            }
            function argument():unique<Payload> {echo "A";return new Payload();}
            function replace_target(Targets $targets, unique<Payload> $u):unique<Payload> {
                $targets->field = next(...);
                return move($u);
            }
        """)
        source = """
            $owner shared<Payload> = new Payload();
            if (cli_argc() === 2 || cli_argc() === 3) {
                $missing ?Targets;
                try {
                    if (cli_argc() === 2) {(Targets::$installed)($owner,argument());}
                    else {($missing?->field)($owner,argument());}
                } catch (Exception $failure) {echo "unexpected catch";}
                finally {echo "F";}
                return 1;
            }
            if (cli_argc() === 4) {
                $previous = weak($owner);
                Targets::$installed = fail(...);
                try {$previous = (Targets::$installed)($owner,argument());}
                finally {if (lock($previous) === $owner) {echo "F";}}
            }
            $targets = new Targets();
            $targets->field = first(...);
            Targets::$installed = first(...);
            $moved unique<Payload> = new Payload();
            $first = ($targets->field)($owner,replace_target($targets,move($moved)));
            $next = ($targets->field)($owner,new Payload());
            $installed = (Targets::$installed)($owner,new Payload());
            if ($moved !== null || lock($first) !== $owner || lock($next) !== $owner || lock($installed) !== $owner) {return 2;}
            $owner = null;
            if ($first->is_empty() || $installed->is_empty() || lock($first) !== null || lock($installed) !== null) {return 3;}
        """
        report = check(source, out='C9DR9DC9DD', name='synchronous_named_callables')
        for args, output, failure in [
            (['absent'], b'ADFD', b'empty_owner\n'),
            (['absent','receiver'], b'ADFD', b'empty_owner\n'),
            (['throw','inside','target'], b'AT9DFD', b'target failure\n'),
        ]:
            run = subprocess.run([report['executable'], *args], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (1, output, failure), run
        folder = helper.parent.parent/'synchronous_named_callables/gen'
        units = [file.read_text() for file in folder.glob('llvm-*.ll')]
        assert sum(unit.count('@llvm.global_dtors =') for unit in units) == 1
        ir = '\n'.join(units)
        assert ir.count('define internal i64 @fn_Q_named_') == 4
        assert 'call i64 @fn_first(ptr %s0, ptr %p0, ptr %p1)' in ir
        assert 'call void @retain.weak(' in ir
        helper.write_text('class Targets {public static function<int(int)> $installed;}')
        build('Targets::$installed = fn(int $x):int=>$x+1;', 'callable_static_lambda_denied',
              reject='Unavailable runtime service: closures')
        helper.write_text(original)
        build('''
            function snapshot(float $value):function<int()> {return fn():int => (int)$value;}
            $stored=snapshot(7.5);echo $stored();
        ''', 'escaping_scalar_capture_denied', reject='Unavailable runtime service: closures')
        check('''
            class Value {public int $n=7;}
            $outer=function():int {
                $value=new Value();
                $stored function<int()> = fn():int => $value->n;
                return $stored();
            };
            echo $outer();
        ''', out='7', name='nested_owned_capture')
        report = check('''
            class CapturedOwner {public int $id=1;}
            function watch_empty_later(weak<CapturedOwner> $watch):function<bool()> {
                return fn() => $watch->is_empty();
            }
            $observer function<bool()>;
            if (cli_argc() === 1) {
                $watch weak<CapturedOwner>;
                $observer=watch_empty_later($watch);
                echo $observer();
                $owner=new CapturedOwner();
                $observer=watch_empty_later(weak($owner));
            }
            echo $observer();
        ''', out='truefalse', name='owned_bool_invoke')
        run = subprocess.run([report['executable'], 'empty'], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (1, b'', b'empty_owner\n'), run
    finally:
        helper.write_text(original)


def synchronous_named_callbacks(check, build, helper):
    """Borrow a named pointer across a source unit and preserve the ordinary owner edges."""
    original = helper.read_text()
    try:
        helper.write_text("""
            struct CallbackOwner {
                public int $n=7;
                public function __destruct() {echo "D";}
            }
            struct CallbackScope {public function __destruct() {echo "S";}}
            function callback_consume(unique<CallbackOwner> $owner, int $later):int {echo "C";return $later;}
            function callback_throw(unique<CallbackOwner> $owner, int $later):int {
                echo "T";
                throw new Exception("target failure");
            }
            function callback_fail_later():int {echo "F";throw new Exception("later argument failed");}
            function callback_relay(callback<int,unique<CallbackOwner>,int> $op,
                unique<CallbackOwner> $owner, int $later):int {
                return $op(move($owner),$later);
            }
            function callback_forward(callback<int,unique<CallbackOwner>,int> $op,
                unique<CallbackOwner> $owner, int $later):int {
                return callback_relay($op,move($owner),$later);
            }
            function callback_failed_argument(callback<int,unique<CallbackOwner>,int> $op):int {
                $scope CallbackScope;
                $owner unique<CallbackOwner>=new CallbackOwner();
                return $op(move($owner),callback_fail_later());
            }
            function callback_move(unique<CallbackOwner> $owner):unique<CallbackOwner> {return move($owner);}
            function callback_pass(callback<unique<CallbackOwner>,unique<CallbackOwner>> $op,
                unique<CallbackOwner> $owner):unique<CallbackOwner> {return $op(move($owner));}
            function callback_observe(weak<CallbackOwner> $view):weak<CallbackOwner> {return $view;}
            function callback_weak_relay(callback<weak<CallbackOwner>,weak<CallbackOwner>> $op,
                weak<CallbackOwner> $view):weak<CallbackOwner> {return $op($view);}
            function callback_print(int $n):void {echo "V",$n;}
            function callback_void(callback<void,int> $op):void {$op(4);}
            function callback_word(callback<int,int> $op):int {return $op(4);}
        """)
        source = """
            if (cli_argc() === 2) {return callback_failed_argument(callback_consume(...));}
            $owner unique<CallbackOwner>=new CallbackOwner();
            if (cli_argc() === 3) {
                try {return callback_forward(callback_throw(...),move($owner),7);}
                finally {if ($owner===null) echo "Z";}
            }
            echo callback_forward(callback_consume(...),move($owner),7);
            if ($owner!==null) return 2;
            $owner=new CallbackOwner();
            $received=callback_pass(callback_move(...),move($owner));
            if ($owner!==null || $received->n!==7) return 3;
            $strong shared<CallbackOwner>=new CallbackOwner();
            $view=callback_weak_relay(callback_observe(...),weak($strong));
            if (lock($view)!==$strong) return 4;
            $strong=null;
            if ($view->is_empty() || lock($view)!==null) return 5;
            callback_void(callback_print(...));
        """
        report = check(source, out='CD7DV4D', name='synchronous_named_callbacks')
        for args, output, failure in [
            (['argument'], b'FDS', b'later argument failed\n'),
            (['target', 'throw'], b'TDZ', b'target failure\n'),
        ]:
            run = subprocess.run([report['executable'], *args], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (1, output, failure), run
        folder = helper.parent.parent/'synchronous_named_callbacks/gen'
        ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
        assert 'call { i64, i64 } @fn_callback_forward(ptr @fn_callback_consume, ptr ' in ir
        assert 'call { i64, i64 } @fn_callback_relay(ptr %p0, ptr ' in ir
        assert 'call { i64, i64 } %p0(ptr ' in ir
        assert 'call i64 %p0(ptr %' in ir
        check('echo callback_word(fn(int $n):int=>$n);', out='4', name='typed_callback_lambda')
        build('callback_void(fn(int $n):void=>callback_print($n));', 'typed_callback_void_lambda_denied',
              reject='Runtime 2 typed callbacks require a named synchronous target')
        build('function &relay_slot(callback<int&,int&> $cb,int &$n):int {return $cb($n);}',
              'typed_callback_reference_denied', reject='extended-signature (relay_slot)')
    finally:
        helper.write_text(original)


def synchronous_unique_reference_callbacks(check, build, helper):
    """Return the caller's original unique storage through a named callback."""
    original = helper.read_text()
    try:
        helper.write_text("""
            struct PresenceProbe {
                public int $n=7;
                public function __destruct() {echo "D",$this->n;}
            }
            function &probe_slot(unique<PresenceProbe> &$input):unique<PresenceProbe> {
                echo "P";
                return $input;
            }
            function &relay_slot(callback<unique<PresenceProbe>&,unique<PresenceProbe>&> $op,
                unique<PresenceProbe> &$input):unique<PresenceProbe> {
                echo "R";
                return $op($input);
            }
            function &fail_slot(unique<PresenceProbe> &$input):unique<PresenceProbe> {
                echo "F";
                throw new Exception("callback failure");
            }
        """)
        source = """
            $owner unique<PresenceProbe>=new PresenceProbe();
            if (cli_argc() === 2) {
                try {
                    $never =& relay_slot(fail_slot(...),$owner);
                    echo "unexpected";
                } catch (Exception $failure) {echo $failure->get_message(),$owner->n;}
                finally {echo "Z";}
                return 0;
            }
            $alias =& relay_slot(probe_slot(...),$owner);
            $alias->n=31;
            echo $owner->n;
            $alias=new PresenceProbe();
            echo $owner->n;
            $moved=move($alias);
            if ($owner!==null || $moved->n!==7) return 2;
            echo "X";
        """
        report = check(source, out='RP31D317XD7', name='synchronous_unique_reference_callbacks')
        run = subprocess.run([report['executable'], 'fail'], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'RFcallback failure7ZD7', b''), run
        folder = helper.parent.parent/'synchronous_unique_reference_callbacks/gen'
        ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
        assert 'define { ptr, i64 } @fn_relay_slot(ptr %p0, ptr %p1)' in ir
        assert 'call { ptr, i64 } %p0(ptr %p1)' in ir
        assert 'call { ptr, i64 } @fn_relay_slot(ptr @fn_probe_slot, ptr %s0)' in ir
        relay = ir.split('define { ptr, i64 } @fn_relay_slot(', 1)[1].split('\n}', 1)[0]
        assert '@retain(' not in relay and '@release(' not in relay
        assert 'dispose.unique.' not in ir
        build('''
            function &bad_slot(unique<PresenceProbe> &$input):unique<PresenceProbe> {
                $local unique<PresenceProbe>=new PresenceProbe();
                return $local;
            }
        ''', 'typed_callback_foreign_origin_denied', reject='Reference return must originate in its writable parameter')
    finally:
        helper.write_text(original)


def lexical_object_defaults(check, build, helper):
    """Select the direct lexical entry for shared returns and mixed owner inputs."""
    original = helper.read_text()
    try:
        helper.write_text("""
            struct TrackedArgument {
                public function __destruct() {echo "D";}
            }
            class CallableDefaultBase {public int $n=9;}
            class CallableDefaultObject extends CallableDefaultBase {
                public static bool $fail=false;
                public function __construct() {
                    echo "N";
                    if (self::$fail) throw new Exception("callable default failure");
                }
                public function __destruct() {echo "O";}
            }
            function mark_callable_argument():int {echo "K";return 3;}
        """)
        source = """
            $make=fn(CallableDefaultBase $owner=new CallableDefaultObject()):CallableDefaultBase=>$owner;
            $first=$make();
            $second=$make();
            if ($first===$second || $make($first)!==$first) return 1;
            $run=function(int $marker, unique<TrackedArgument> $unique,
                CallableDefaultBase $owner=new CallableDefaultObject()):int {
                echo "B";
                return $marker+$owner->n;
            };
            $unique unique<TrackedArgument>=new TrackedArgument();
            if ($run(unique:move($unique),marker:mark_callable_argument())!==12 || $unique!==null) return 2;
            $unique=new TrackedArgument();
            CallableDefaultObject::$fail=true;
            try {
                $run(unique:move($unique),marker:mark_callable_argument());
                return 3;
            } catch (Exception $failure) {
                if ($failure->get_message()!=="callable default failure" || $unique!==null) return 4;
                echo "H";
            }
        """
        check(source, out='NNKNBODKNDHOO', name='lexical_object_defaults')
        folder = helper.parent.parent/'lexical_object_defaults/gen'
        ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
        assert 'define internal i64 @fn_Q_lambda_' in ir
        assert 'define internal { i64, i64 } @fn_Q_lambda_' in ir
        assert 'call { i64, i64 } @fn_Q_lambda_' in ir
        assert '_env = type' not in ir
        build('''
            function snapshot():function<CallableDefaultBase(CallableDefaultBase)> {
                return fn(CallableDefaultBase $owner):CallableDefaultBase=>$owner;
            }
        ''', 'escaping_owner_lambda_denied', reject='Unavailable runtime service: closures')
        build('''
            $n=1;
            $apply=function(int $marker, CallableDefaultBase $owner) use ($n):int {
                return $n+$marker+$owner->n;
            };
            echo $apply(4,new CallableDefaultObject());
        ''', 'capturing_owner_inputs_denied', reject='Unavailable in runtime_2: closures')
    finally:
        helper.write_text(original)


def lexical_owner_reference_returns(check, build, helper):
    """Use the caller's owner slot for a capture-free same-origin result."""
    original = helper.read_text()
    try:
        helper.write_text("""
            class ArgumentRecord {public int $value=7;}
            struct TrackedArgument {public function __destruct() {echo "D";}}
            struct TrackedWrite {
                public int $value=7;
                public function __destruct() {echo "M";}
            }
            function &forward_unique_slot(unique<TrackedArgument> &$slot):unique<TrackedArgument> {return $slot;}
        """)
        source = """
            $target ?ArgumentRecord = new ArgumentRecord();
            $watch=weak($target);
            if (cli_argc() === 2) {
                $cancel=function &(weak<ArgumentRecord> &$slot):weak<ArgumentRecord> {
                    if ($slot->is_empty()) return $slot;
                    echo "C";
                    throw new Exception("cancel");
                };
                try {
                    $missing =& $cancel($watch);
                    echo "unexpected";
                } catch (Exception $failure) {echo $failure->get_message(),lock($watch)->value;}
                finally {echo "Z";}
                return 0;
            }
            $weak_slot=fn&(weak<ArgumentRecord> &$slot):weak<ArgumentRecord> => $slot;
            $weak_copy=$weak_slot($watch);
            $weak_alias =& $weak_slot($watch);
            $empty weak<ArgumentRecord>;
            $weak_alias=$empty;
            if (!$watch->is_empty() || lock($weak_copy)!==$target) return 1;
            $target=null;
            if ($weak_copy->is_empty() || lock($weak_copy)!==null) return 2;

            $owner shared<TrackedWrite>=new TrackedWrite();
            $shared_slot=function &(shared<TrackedWrite> &$source):shared<TrackedWrite> {
                $result =& $source;
                return $result;
            };
            $shared_copy=$shared_slot($owner);
            $shared_alias =& $shared_slot($owner);
            $shared_alias=new TrackedWrite();
            $shared_alias->value=8;
            if ($owner->value!==8 || $shared_copy->value!==7) return 3;

            $unique unique<TrackedArgument>=new TrackedArgument();
            $unique_slot=fn&(unique<TrackedArgument> &$slot):unique<TrackedArgument> => forward_unique_slot($slot);
            $unique_alias =& $unique_slot($unique);
            $moved=move($unique_alias);
            if ($unique!==null || $moved===null) return 4;
        """
        report = check(source, out='DMM', name='lexical_owner_reference_returns')
        run = subprocess.run([report['executable'], 'fail'], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'Ccancel7Z', b''), run
        folder = helper.parent.parent/'lexical_owner_reference_returns/gen'
        ir = '\n'.join(file.read_text() for file in folder.glob('llvm-*.ll'))
        assert ir.count('define internal { ptr, i64 } @fn_Q_lambda_') == 4
        assert 'call { ptr, i64 } @fn_forward_unique_slot(ptr %p0)' in ir
        assert 'dispose.unique.' not in ir and '_env = type' not in ir
        build('''
            $target=new ArgumentRecord();
            $watch=weak($target);
            $bad=fn&(weak<ArgumentRecord> &$slot):weak<ArgumentRecord> => $watch;
        ''', 'lexical_reference_origin_denied', reject='Reference return must originate in its writable parameter')
        build('''
            $target=new ArgumentRecord();
            $watch=weak($target);
            $count=0;
            $capture=function &(weak<ArgumentRecord> &$slot) use (&$count):weak<ArgumentRecord> {
                ++$count;
                return $slot;
            };
            $alias =& $capture($watch);
        ''', 'lexical_reference_capture_denied', reject='Unavailable in runtime_2: closures')
    finally:
        helper.write_text(original)


def unsigned_word_fingerprint(check, build, module, helper):
    """Preserve the opt-in fingerprint and its high bit across authored units."""
    check('''
        $a int8 = -8;
        $b int16 = -32768;
        $c uint16 = 65535;
        $d int32 = 123456;
        $e uint32 = 4294967295;
        $f uint64 = stable_hash_string_u64("abc");
        echo $a, " ", $b, " ", $c, " ", $d, " ", $e, " ", $f;
    ''', out='-8 -32768 65535 123456 4294967295 16654208175385433931', name='numeric_module')
    original = helper.read_text()
    try:
        helper.write_text('function echo_word(uint64 $x):uint64 { return $x; }')
        check(r'''echo echo_word(stable_hash_string_u64("A\0B")),":",
                       stable_hash_string_u64(""),":",stable_hash_string_u64("abcdefghijklmnopqrstuvwxyz");''',
              out='18087187388830272498:14695981039346656037:9534365266386059938', name='unsigned_word')
    finally:
        helper.write_text(original)
    build('echo stable_hash_string_u64("abc") + stable_hash_string_u64("");', 'unsigned_no_arithmetic',
          reject='Unsupported binary operands or operator')
    dependency = module.pop('dependencies')
    try:
        build('echo stable_hash_string_u64("abc");', 'unsigned_no_import',
              reject='Function stable_hash_string_u64 requires module runtime-numeric')
        build('function select_word(uint64 $x):uint64 {return $x;}', 'unsigned_type_no_import',
              reject='Type uint64 requires module runtime-numeric')
    finally:
        module['dependencies'] = dependency


def integer_widening(check, build, module, helper):
    """Keep the caller's exact Integer domain through a shared forwarding call."""
    import re

    widen = helper.with_name('integer_widen.phs')
    original = helper.read_text()
    before = module.copy()
    module.update(
        dependencies=dict(runtime=dict(modules=['numeric'])),
        sources=['main.phs', helper.name, widen.name],
    )
    kinds = [
        ('int8', -1, 1, -128, 127), ('byte', 255, 1, 0, 255),
        ('int16', -32768, 2, -32768, 32767), ('uint16', 65535, 2, 0, 65535),
        ('int32', -2147483648, 4, -2147483648, 2147483647), ('uint32', 4294967295, 4, 0, 4294967295),
        ('int', -9223372036854775808, 8, -9223372036854775808, 9223372036854775807),
    ]
    source = 'function widen<T>(T $x):int where T:Integer{return (int)$x;}'
    helper.write_text('function relay<T>(T $x):int where T:Integer{return widen<T>($x);}')
    calls = ''.join(f'echo relay<{kind}>(({kind})({value}));' for kind, value, *_ in kinds)
    calls += 'echo widen<int8>((int8)-1),widen<byte>((byte)255);'
    values = [value for _, value, *_ in kinds] + [-1, 255]
    work = helper.parent.parent

    def run(offset, name='integer_widen'):
        return check(calls, out=''.join(str(value + offset) for value in values), name=name)

    def units(name):
        return sorted(path.read_bytes() for path in (work/name/'gen').glob('llvm-*.ll'))

    try:
        widen.write_text(source)
        run(0)
        assert not run(0)['linked']
        ir = b''.join(units('integer_widen'))
        assert sorted(re.findall(rb'^define i64 @fn_g\.(\w+)\(', ir, re.M)) == [b'relay', b'widen']
        assert not re.search(rb'^define [^@\n]+@fn_Q_0__internal_7_generic_internal_', ir, re.M)
        for _, _, width, low, high in kinds:
            descriptor = f'@physical.integer.{width}.{width}.{low}.{high}'.encode()
            assert ir.count(descriptor + b' = private constant {%physical, i64, i64}') == 1
            assert b'ptr ' + descriptor in ir
        assert ir.count(b'define internal i1 @trivial.1.acquire(') == 1

        widen.write_text(source.replace('return (int)$x;', 'return (int)$x+1;'))
        assert run(1)['linked']
        run(1, 'integer_widen_clean')
        assert units('integer_widen') == units('integer_widen_clean')
        widen.write_text(source.replace('(int)$x', '(int)$missing'))
        build(calls, 'integer_widen', reject='missing')
        widen.write_text(source)
        run(0)
        run(0, 'integer_widen_recovered')
        assert units('integer_widen') == units('integer_widen_recovered')
        assert not run(0)['linked']
    finally:
        module.clear()
        module.update(before)
        helper.write_text(original)
        widen.unlink()


def integer_narrowing(check, build, module, helper):
    """Check domains and commit through retained destinations across source units."""
    import re

    narrow = helper.with_name('integer_narrow.phs')
    original = helper.read_text()
    before = module.copy()
    module.update(
        dependencies=dict(runtime=dict(modules=['numeric'])),
        sources=['main.phs', helper.name, narrow.name],
    )
    kinds = [
        ('int8', -128, 127), ('byte', 0, 255),
        ('int16', -32768, 32767), ('uint16', 0, 65535),
        ('int32', -2147483648, 2147483647), ('uint32', 0, 4294967295),
        ('int', -9223372036854775808, 9223372036854775807),
    ]
    source = '''
        function narrow<T>(int $v):T where T:Integer{return (T)$v;}
        function setv<T>(T &$to,int $v):void where T:Integer{$to=(T)$v;}
    '''
    helper.write_text('''
        function relay<T>(int $v):T where T:Integer{return narrow<T>($v);}
        function store_relay<T>(T &$to,int $v):void where T:Integer{setv<T>($to,$v);}
    ''')
    main = '''
        class Guard{public function __destruct(){echo 8;}}
        function operand(int $v):int{echo 9;return $v;}
    '''
    failures = []
    for kind, low, high in kinds[:-1]:
        for value, update in [
                (low - 1, f'$old=relay<{kind}>(operand({low - 1}));'),
                (high + 1, f'store_relay<{kind}>($old,operand({high + 1}));')]:
            argc = len(failures) + 2
            main += f'''
                if(cli_argc()==={argc}){{
                    $old {kind}=7;
                    $neighbor byte=19;
                    try{{$guard=new Guard();{update}echo 1;}}finally{{echo (int)$old,(int)$neighbor;}}
                    return 3;
                }}
            '''
            failures.append((kind, value, argc))
    expected = ''
    for kind, low, high in kinds:
        item = '$item_' + kind
        main += f'''
            {item} {kind}=7;
            store_relay<{kind}>({item},{low});
            echo (int){item},(int)relay<{kind}>({high});
        '''
        expected += str(low) + str(high)
    main += 'echo (int)relay<int8>(-1),(int)relay<byte>(255),(int)relay<int>(11);'
    expected += '-1255'
    work = helper.parent.parent

    def run(tail, name='integer_narrow'):
        return check(main, out=expected+tail, name=name)

    def units(name):
        return sorted(path.read_bytes() for path in (work/name/'gen').glob('llvm-*.ll'))

    try:
        narrow.write_text(source)
        native = run('11')
        ir = b''.join(units('integer_narrow'))
        assert sorted(re.findall(rb'^define i64 @fn_g\.(\w+)\(', ir, re.M)) == [b'narrow', b'relay', b'setv', b'store_relay']
        assert not re.search(rb'^define [^@\n]+@fn_Q_0__internal_7_generic_internal_', ir, re.M)
        setter = re.search(rb'^define i64 @fn_g\.setv\([^\n]*\).*?^\}', ir, re.M|re.S).group()
        assert b'ptr %slot0' in setter and b'load i64, ptr %slot0' in setter
        assert b'alloca [' not in setter and b'alloca i8,' not in setter
        for kind, value, argc in failures:
            process = subprocess.run([native['executable'], *['x']*(argc - 1)], capture_output=True, timeout=5)
            assert (process.returncode, process.stdout, process.stderr) == (
                1, b'98719', b'integer_cast_out_of_range\n'), (kind, value, process)
        assert not run('11')['linked']

        narrow.write_text(source.replace('return (T)$v;', 'if($v===11)return (T)12;return (T)$v;'))
        assert run('12')['linked']
        run('12', 'integer_narrow_clean')
        assert units('integer_narrow') == units('integer_narrow_clean')
        narrow.write_text(source.replace('(T)$v', '(T)$missing'))
        build(main, 'integer_narrow', reject='missing')
        narrow.write_text(source)
        run('11')
        run('11', 'integer_narrow_recovered')
        assert units('integer_narrow') == units('integer_narrow_recovered')
        assert not run('11')['linked']
    finally:
        module.clear()
        module.update(before)
        helper.write_text(original)
        narrow.unlink()


def verify(case):
    fixed_bytes(case)
    power = 'function power(int $a,int $b):int{return $a**$b;} '
    case('powers', power+'''
        $n byte = 3; $n **= 4;
        echo power(-2,63),power(0,0),(int)$n,power(9223372036854775807,1);
    ''', out='-92233720368547758081819223372036854775807')
    for name, exponent, error in [('power_square',64,'power_overflow'),
                                  ('power_accumulate',63,'power_overflow'),
                                  ('power_negative',-1,'power_negative_exponent')]:
        case(name, power+'''
            function side(int $v):int{echo $v;return $v;}
            try{echo power(side(2),side(%d));}finally{echo 9;}
        ''' % exponent, 1, f'2{exponent}9', error+'\n')
    case('divide_float', '''
        function divide(float $b):int{return (int)(3.0/$b);}
        try{echo divide(0.5),divide(-0.0);}finally{echo 9;}
    ''',1,'69','division_by_zero\n')
    case('order_float','''
        function order(float $a):int{return $a <=> 0.0;}
        function bad(float $a):int{return order($a*$a-$a*$a);}
        echo null,order(-0.0),order(-1.0),order(1.0),bad(1e300);
    ''',1,'null0-11','unordered_comparison\n')
    case('float_truth', '''
        function seen(float $value):float {echo "S";return $value;}
        function test(float $value):int {if (seen($value)) {return 1;}return 0;}
        $large=1e300;$infinity=$large*$large;$nan=$infinity-$infinity;
        echo test(0.0),test(-0.0),test(-2.0),test($infinity),test($nan);
        if (seen(-0.0) && seen(1.0)) {echo "bad";}
        if (seen($nan) || seen(1.0)) {echo "Y";}
    ''',out='S0S0S1S1S1SSY')
    case('byte_neighbors','''
        struct Fields {public byte $a;public byte $b;public int $x;public byte $c;}
        $s Fields; $s->x=777; $s->c=(byte)255; $s->b=(byte)9; $s->a=(byte)1;
        echo (int)$s->a,(int)$s->b,$s->x,(int)$s->c;
    ''',out='19777255')
    case('enum_widths','''
        enum State:int{case Low=-129;case High=256;}
        struct Pair{public State $a=State::Low;public State $b=State::High;}
        $s Pair;
        echo layout_sizeof(Pair),layout_alignof(Pair),layout_offsetof(Pair,b),layout_field_sizeof(Pair,a);
        try{$s->b=enum_from_value(State::class,65792);}
        finally{echo enum_name($s->a),enum_name($s->b);}
    ''',1,'4222LowHigh','Invalid value for enum helper\n')


def dense_widths(case, module, work):
    """The numeric catalog grants source names. Descriptors retain the exact stored width."""
    import json
    from generic_checks import bodies
    config = work/'config.json'
    old = config.read_bytes()
    options = json.loads(old)
    options['runtime_sources'] = ['collections']
    previous = module.get('dependencies')
    module['dependencies'] = dict(runtime=dict(modules=['numeric']))
    try:
        config.write_text(json.dumps(options))
        source = 'function first<T>(const vector<T> &$v):T{return $v[0];}'
        expected = ''
        for kind, low, high in [('int8',-128,127),('int16',-32768,32767),('uint16',0,65535),
                                ('int32',-2147483648,2147483647),('uint32',0,4294967295)]:
            source += f'''
                ${kind} vector<{kind}>;${kind}[]=({kind})({low});${kind}[]=({kind})({high});
                echo (int)first<{kind}>(${kind}), (int)${kind}[1];
                foreach(${kind} as $n{kind}){{echo (int)$n{kind};}}
            '''
            expected += (str(low)+str(high))*2
        case('dense_widths',source,out=expected)
        bodies(work,'dense_widths',4)
        snapshots = 'function give<T>(T $x,T $z):T where T:Integer{$z=$x;return $z;}'
        for kind,n in [('int8',-128),('byte',255),('int16',-32768),('uint16',65535),
                       ('int32',-2147483648),('uint32',4294967295),('int',-1)]:
            snapshots += f'echo (int)give<{kind}>(({kind})({n}),({kind})0);'
        case('integer_snapshots',snapshots,out='-128255-3276865535-21474836484294967295-1')
        bodies(work,'integer_snapshots',1)
        case('dense_width_failure','''
            $v vector<int8>;$v[]=(int8)127;$v[]=(int8)-128;
            try{$v[0]+=1;}finally{echo (int)$v[0],(int)$v[1];}
        ''',1,'127-128','integer_cast_out_of_range\n')
        case('mixed_widths','''
            struct W{public int8 $n;}
            $v vector<W>;$w W;$w->n=(int8)-128;$v[]=$w;$w->n=(int8)127;$v[]=$w;
            echo (int)$v[0]->n,(int)$v[1]->n;
            $b hash<int16,int>;$b[3]=(int16)-22;echo (int)$b[3];$b[3]++;echo (int)$b[3];
            $m buffer<uint32,3>;$m->construct_next((uint32)4294967295);echo (int)$m->read_initialized(0);
        ''',out='-128127-22-214294967295')
    finally:
        if previous is None:
            module.pop('dependencies')
        else:
            module['dependencies'] = previous
        config.write_bytes(old)


def divisions(case, module, app):
    """Cover both remainder policies and exact int/int rounding across a unit boundary."""
    path = app/'division.py'
    path.write_text('''
def ratio(a: int,b: int) -> float:
    return a / b

def quotient(a: int,b: int) -> int:
    return a // b

def residue(a: int,b: int) -> int:
    return a % b

def floor_mod(a: float,b: float) -> float:
    return a % b
''')
    old = module.copy()
    try:
        module.update(entry='main.phs',sources=['main.phs',path.name])
        case('division_words','''
            function trunc_mod(float $x,float $y):float{return $x%$y;}
            echo quotient(-7,3),residue(-7,3),quotient(7,-3),residue(7,-3);
            echo ratio(9007199254740993,3),ratio(0,-1),residue(-9223372036854775808,-1);
            echo floor_mod(-7.5,3.0),floor_mod(7.5,-3.0),floor_mod(4.0,-2.0);
            echo trunc_mod(-7.5,3.0),trunc_mod(7.5,-3.0),trunc_mod(-4.0,2.0);
        ''',out='-32-3-23002399751580331-001.5-1.5-0-1.51.5-0')
        case('floor_overflow','echo quotient(-9223372036854775808,-1);',1,'','division_overflow\n')
        case('floor_zero','echo residue(5,0);',1,'','modulo_by_zero\n')
        case('ratio_zero','echo ratio(5,0);',1,'','division_by_zero\n')
        case('float_remainder_zero','''
            function zero():float{echo 9;return -0.0;}
            $a float=7.5;try{$a%=zero();}finally{echo $a;}
        ''',1,'97.5','division_by_zero\n')
    finally:
        module.clear()
        module.update(old)
        path.unlink()


def split_words(case, module, app):
    # Exercise exact storage widths at both sides of the unit boundary.
    values = [('int8',-128),('int16',-32768),('int32',-2147483648),('int',-9223372036854775808),
              ('byte',255),('uint16',65535),('uint32',4294967295),('float',2.5),('bool','false')]
    definitions = app/'width_slots.phs'
    fields, functions, uses = [], [], []
    for i, (t,n) in enumerate(values):
        fields.append(f'public ?{t} $v{i};')
        functions.append(f'function pass{i}(?{t} $x):?{t}{{return $x;}}')
        uses.append(f'$s{i} {t}={n};$p->v{i}=pass{i}($s{i});echo $p->v{i},"|";')
    definitions.write_text('struct WidthSlots{'+''.join(fields)+'}'+''.join(functions))
    old = module.copy()
    try:
        module.update(entry='main.phs',sources=['main.phs',definitions.name],
                      dependencies=dict(runtime=dict(modules=['numeric'])))
        case('split_slots','$p WidthSlots;'+''.join(uses),out=''.join(f'{n}|' for t,n in values))
        case('split_narrow','''
            $x ?int8=7;echo $x;$x+=120;try{$x+=1;}finally{echo $x;}
        ''',1,'7127','integer_cast_out_of_range\n')
    finally:
        module.clear()
        module.update(old)
        definitions.unlink()
    case('split_states','''
        function fill(?int &$x):void{$x ??= 7;}
        $x ?int=null;$y ?int=null;echo $x===$y,$x===null;
        $x=7;echo $x===$y;fill($y);echo $x===$y;
        $z ?bool=true;echo $z;$z=false;echo $z;$z=null;echo $z,"!";
        $x=null;try{echo $x+1;}finally{echo "F";}
    ''',1,'truetruefalsetruetruefalse!F','carrier_no_value\n')


def sentinels(case, build, module, app):
    api = app/'maybe.phs'
    api.write_text('''
        function maybe(int $v):result_or_false<int>{
            if($v<0)return false_sentinel;return $v;
        }
        function flag(int $v):result_or_bool<int>{
            if($v==0)return 0;if($v==1)return true_sentinel;return false_sentinel;
        }
        function checked(int $v):result_or_false<int>{return 7/$v;}
        function float_reply(bool $present,float $value):result_or_false<float> {
            if (!$present) return false_sentinel;
            return $value;
        }
        function relay_float(bool $present,float $value):result_or_false<float> {
            try{return float_reply($present,$value);}
            finally{echo "F";}
        }
        function guard_float(int $divisor):result_or_false<float> {
            try{return 2/$divisor;}
            finally{echo "G";}
        }
    ''')
    old = module.copy()
    try:
        module.update(entry='main.phs',sources=['main.phs',api.name])
        case('sentinel_slots','''
            function forward(int $n):result_or_false<int>{return maybe($n);}
            $v int=6;$a=take($v)=forward(-1);echo $a,$v;
            $b=take($v)=forward(0);echo $b,$v;
            $r=forward(-1);echo is_success($r),(int)$r;
            $s=forward(7);echo is_success($s),(int)$s;
        ''',out='false6true0false0true7')
        case('sentinel_states','''
            echo flag(0),flag(1),flag(2);
            echo flag(1)===true,flag(0)===true,flag(2)===false,flag(0)===false;
            if(!flag(2))echo "F";if(flag(1))echo "T";
            try{echo is_success(checked(0));}finally{echo "!";}
        ''',1,'0truefalsetruefalsetruefalseFT!','division_by_zero\n')
        case('sentinel_integer_casts', '''
            function mark(int $value):int {echo "M";return $value;}
            $yes=flag(mark(1));$no=maybe(mark(-1));$zero=flag(mark(0));$seven=maybe(mark(7));
            echo (bool)$yes,"|",(bool)$no,"|",(bool)$zero,"|",(bool)$seven,"|";
            echo (string)$yes,"|",(string)$no,"|",(string)$zero,"|",(string)$seven,"|";
            echo (string)maybe(mark(-1));
        ''',out='MMMMtrue|false|false|true|true|false|0|7|Mfalse')
        case('sentinel_text_return', '''
            function reply():result_or_false<string>{return "x";}
            $value=reply();echo is_success($value),"|",$value;
        ''',out='true|x')
        case('sentinel_float_values', '''
            function later():bool {echo "late";return true;}
            $kept float=1.5;
            $none=relay_float(false,-0.0);
            take($kept,$ok)=$none;
            if ($ok || $kept !== 1.5 || $none !== false || is_success($none)) return 1;
            $zero=relay_float(true,-0.0);
            take($kept,$ok2)=$zero;
            if (!$ok2 || $zero === false || $kept !== 0.0 || !is_success($zero)) return 2;
            if ($none || $zero && later()) return 3;
            echo $kept,"|";
            $inf float=1e300*1e300;
            $nan=relay_float(true,$inf-$inf);
            take($kept,$ok3)=$nan;
            if (!$ok3 || !is_success($nan) || $nan === false || $nan === $nan || $kept === $kept) return 4;
            if (!$nan || (bool)$none || (bool)$zero || !(bool)$nan) return 5;
            echo $kept,"|",(float)$none,"|",(string)$none,"|",(string)$zero;
        ''',out='FF-0|Fnan|0|false|-0')
        case('sentinel_float_peers', '''
            function replace_peer(?int &$left):result_or_false<float> {
                $left=8;echo "R";return 7.0;
            }
            $first ?int=7;
            if ($first != replace_peer($first) || $first !== 8) return 1;
            $zero result_or_false<float> = 0.0;
            $none result_or_false<float> = false_sentinel;
            $zero_int result_or_bool<int> = 0;
            $false_case result_or_false<int> = false_sentinel;
            $true_case result_or_bool<int> = true_sentinel;
            if ($zero != $zero_int || $zero_int != $zero || $zero === $zero_int || $zero_int === $zero) return 6;
            if ($none != $false_case || $true_case == $none || $none == $zero_int || $zero_int == $none) return 7;
            echo "ok";
        ''',out='Rok')
        case('sentinel_float_rhs', '''
            function right_float():float {echo "R";return 2.0;}
            $missing result_or_false<float> = false_sentinel;
            echo "L"; echo $missing + right_float();
        ''',1,'L','carrier_no_value\n')
        case('sentinel_float_failure', '''
            $held float=1.25;
            try {take($held)=guard_float(0);}
            finally {echo $held;}
        ''',1,'G1.25','division_by_zero\n')
        ir = ''.join(path.read_text() for path in (app.parent/'sentinel_float_values/gen').glob('llvm-*.ll'))
        assert '%ir_false_float64 = type { i64, i64 }' in ir
        assert 'define { %ir_false_float64, i64 } @fn_relay_float(i64 %p0, i64 %p1)' in ir
        assert 'call { %ir_false_float64, i64 } @fn_relay_float(i64 1, i64 -9223372036854775808)' in ir
        build('function bad(result_or_false<float> $n):int{return 0;}',reject='Result parameters are unavailable')
        build('function bad():result_or_false<bool>{return false;}',reject='Boolean payload overlaps')
        build('function bad(result_or_false<int> $n):int{return 0;}',reject='Result parameters are unavailable')
    finally:
        module.clear()
        module.update(old)
        api.unlink()

    widths = app/'sentinel_width_api.phs'
    widths.write_text('''
        function float_state(int $mode):result_or_bool<float> {
            if ($mode === 0) return false_sentinel;
            if ($mode === 1) return true_sentinel;
            return -0.0;
        }
        function narrow_state(bool $miss, int32 $value):result_or_false<int32> {
            if ($miss) return false_sentinel;
            return $value;
        }
    ''')
    try:
        module.update(entry='main.phs', sources=['main.phs', widths.name],
                      dependencies={'runtime': {'modules': ['numeric']}})
        case('sentinel_float_and_int32_widths', '''
            function plain_failure():result_or_false<int>{return false_sentinel;}
            $f=float_state(0); $t=float_state(1); $z=float_state(2);
            if ($f !== false || $t !== true || $z !== 0.0) return 1;
            echo $f,"|",$t,"|",$z,"|";
            $a=narrow_state(false,-2147483648);
            $b=narrow_state(true,2147483647);
            if ($b !== plain_failure() || $a === -2147483648 || $a !== (int32)-2147483648) return 2;
            $kept int32=7;
            take($kept,$ok)=$b;
            if ($ok || $kept !== (int32)7) return 3;
            take($kept,$ok)=$a;
            if (!$ok) return 4;
            echo $kept;
        ''', out='false|true|-0|-2147483648')
        case('sentinel_int32_argument_range', '''
            $wide=2147483647+cli_argc();
            try {echo narrow_state(false,(int32)$wide);}
            finally {echo "F";}
        ''', 1, 'F', 'integer_cast_out_of_range\n')
    finally:
        module.clear()
        module.update(old)
        widths.unlink()


def fixed_bytes(case):
    case('fixed_storage', '''
        struct Frame {public fixed_array<byte,17> $a; public int $b;}
        $s Frame; $s->a[0]=1; $s->a[16]=8; $s->b=97; $b=$s; $s->a[16]=7;
        echo (int)$b->a[0],(int)$b->a[16],$b->b,layout_field_sizeof(Frame,a);
        $a fixed_array<fixed_array<byte,2>,2>=[[1,2],[3,4]]; $copy=$a; $a[0][1]=9;
        foreach($copy as $row){[$x,$y]=$row; echo (int)$x,(int)$y;}
        echo (int)$a[0][1];
        $empty fixed_array<fixed_array<byte,0>,2>=[[],[]];
        foreach($empty as $k=>$v){echo $k,count($v);}
    ''',0,'189717123490010','')
    case('fixed_negative', '''
        function ix():int{echo 1;return -1;} $a fixed_array<byte,2>=[3,4];
        try {echo (int)$a[ix()];} finally {echo 5;}
    ''',1,'15','sequence_index_out_of_range\n')
    case('fixed_extent', '''
        $a fixed_array<fixed_array<byte,2>,2>=[[1,2],[3,4]];
        $a[0][2]=7;
    ''',1,'','sequence_index_out_of_range\n')
    case('fixed_empty','$a fixed_array<byte,0>=[]; echo (int)$a[0];',1,'','sequence_index_out_of_range\n')
