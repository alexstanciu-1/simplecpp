"""Owned callable instance fields select their target before argument evaluation."""
import argparse
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, revisions
else:
    from collection_goal_native import guard, revisions


def prove(work, quick=False):
    holder = """
        class Handler {
            public function<int(int)> $run;
            public function<Payload()> $create;
            public function run(int $n):int {return $n+100;}
        }
    """
    main = """
        function replaceHandler(Handler $h):int {$h->run=fn($n)=>$n+10;return 2;}
        function selectHandler(Handler $h):Handler {echo "S";return $h;}
        $slot Slot;$slot->read=fn()=>6;echo ($slot->read)(),":";
        $h=new Handler();$h->create=fn()=>new Payload();echo readCreated($h),":";
        $offset=3;$h->run=fn($n)=>$n+$offset;
        echo (selectHandler($h)->run)(replaceHandler($h)),":",runAt($h),":",$h->run(2);
        return 8;
    """
    payload = 'class Payload {public int $id=7;}'
    reader = """
        function readCreated(Handler $h):int {$p=($h->create)();return $p->id;}
        function runAt(Handler $h):int {return ($h->run)(2);}
    """
    slot = 'struct Slot {public function<int()> $read;}'
    trace = b'6:7:S5:12:102'
    if quick:
        source = payload + slot + holder + reader + main
        borrowed = source.replace('fn($n)=>$n+$offset',
                                  'function(int $n) use (&$offset):int {return $n+$offset;}')
        revisions(work, 'php', dict(main=borrowed), [
            (None, None, 'cannot erase a borrowed environment'),
            ('main', source, trace),
        ])
        return
    revisions(work, 'php', dict(main=main, holder=holder, payload=payload, reader=reader, slot=slot), [
        (None, None, trace), (None, None, trace),
        ('main', main.replace('fn($n)=>$n+$offset', 'function(int $n) use (&$offset):int {return $n+$offset;}'),
         'cannot erase a borrowed environment'),
        ('main', main, trace),
        ('holder', holder.replace('function<int(int)>', 'function<int()>'), 'Argument count mismatch for function: run'),
        ('holder', holder, trace),
        ('payload', None, 'Unsupported callback signature component: Payload'),
        ('payload', payload, trace),
        ('main', """
            async function leaf():int {await async_sleep_ms(1);return 2;}
            async function invoke():int {
                $h=new Handler();$h->run=fn($n)=>$n+3;return ($h->run)(await leaf());
            }
            echo await invoke();return 8;
        """, b'5'),
        ('main', """
            async function change(Handler $h,bool $fail):int {
                await async_sleep_ms(1);$h->run=fn($n)=>$n+20;echo "R";
                if($fail){throw new Exception("stop");}return 2;
            }
            async function invoke():int {
                $h=new Handler();$h->run=fn($n)=>$n+3;
                echo ($h->run)(await change($h,false)),":",($h->run)(2);
                try{echo ($h->run)(await change($h,true));}catch(Exception $e){echo $e->get_message();}
                return 8;
            }
            return await invoke();
        """, b'R5:22Rstop'),
    ])
    absent = payload + holder + """
        function install(Handler $h):int {echo "A";$h->run=fn($n)=>$n;return 2;}
        $h=new Handler();($h->run)(install($h));return 8;
    """
    if llvm:
        guard(work, 'php', 'absent', absent, 'std::exception', expected_stdout=b'A')
    else:
        guard(work, 'php', 'absent', absent, expected_stdout=b'A', exception_type='std::bad_function_call', exception_header='functional')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--quick', action='store_true')
    quick = False if llvm else parser.parse_args().quick
    with TemporaryDirectory(prefix='scpp-owned-callable-fields-') as directory:
        prove(Path(directory), quick)
