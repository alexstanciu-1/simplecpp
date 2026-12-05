"""Static callable properties share one slot across files and snapshot the target before arguments."""
import argparse
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, revisions
else:
    from collection_goal_native import guard, revisions


HOLDER = """
        class Handler {
            public static function<int(int)> $run;
            public static function install(int $offset):void {self::$run=fn($n)=>$n+$offset;}
            public static function current(int $n):int {return (self::$run)($n);}
        }
    """


def prove(work, quick=False):
    holder = HOLDER
    writer = 'function replaceTarget():int {Handler::$run=fn($n)=>$n+10;return 2;}'
    reader = 'function first():int {return (Handler::$run)(replaceTarget());}'
    main = """
        Slot::$make=fn()=>new Payload();
        $p=(Slot::$make)();echo $p->id,":";
        Handler::install(3);echo first(),":",Handler::current(2);
        return 8;
    """
    slot = 'struct Slot {public static function<Payload()> $make;}'
    payload = 'class Payload {public int $id=7;}'
    derived = """
        class Derived extends Handler {
            public static function inherited():int {return (parent::$run)(2);}
        }
    """
    trace = b'7:5:12'
    if quick:
        source = payload + slot + holder + derived + reader + main.replace(
            'return 8;', 'echo ":",Derived::inherited();return 8;')
        borrowed = source.replace('fn($n)=>$n+$offset',
                                  'function(int $n) use (&$offset):int {return $n+$offset;}')
        revisions(work, 'php', dict(main=borrowed, writer=writer), [
            (None, None, 'cannot erase a borrowed environment'),
            ('main', source, trace + b':12'),
        ])
        return
    revisions(work, 'php', dict(main=main, holder=holder, writer=writer, reader=reader, slot=slot, payload=payload, derived=derived), [
        (None, None, trace), (None, None, trace),
        ('holder', holder.replace('fn($n)=>$n+$offset',
                                  'function(int $n) use (&$offset):int {return $n+$offset;}'),
         'cannot erase a borrowed environment'),
        ('holder', holder, trace),
        ('holder', holder.replace('function<int(int)>', 'function<int()>')
                         .replace('fn($n)=>$n+$offset', 'fn()=>$offset')
                         .replace('(self::$run)($n)', '(self::$run)()'), 'Argument count mismatch for function: Handler::run'),
        ('holder', holder, trace),
        ('payload', None, 'Unsupported callback signature component: Payload'),
        ('payload', payload, trace),
        ('main', 'Derived::install(7);echo Derived::inherited(),(Derived::$run)(2);return 8;', b'99'),
        ('holder', holder.replace('$run;', '$run=fn($n)=>$n;'), 'Static callable property starts absent'),
        ('holder', holder, b'99'),
    ])
    prove_absent(work)


def prove_absent(work):
    source = HOLDER + """
        function install():int {echo "A";Handler::install(9);return 2;}
        (Handler::$run)(install());return 8;
    """
    if llvm:
        guard(work, 'php', 'absent', source, 'std::exception', expected_stdout=b'A')
    else:
        guard(work, 'php', 'absent', source, expected_stdout=b'A', exception_type='std::bad_function_call', exception_header='functional')


if __name__ == '__main__':
    if llvm:
        with TemporaryDirectory() as directory:
            prove(Path(directory))
        sys.exit(0)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--quick', action='store_true')
    parser.add_argument('--absent', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='scpp-static-callable-properties-') as directory:
        if args.absent:
            prove_absent(Path(directory))
        else:
            prove(Path(directory), args.quick)
