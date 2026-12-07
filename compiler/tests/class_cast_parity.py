"""Reparent a concrete allocation across files while keeping both candidate base layouts equal."""
from pathlib import Path
import re
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

bases = '''class Asset {public virtual function price():int {return 1;}}
class Room extends Asset {} class Meal extends Asset {}'''
leaf = 'class Booking extends Room {public function __destruct(){echo "D";}}'
factory = 'function make_asset():Asset {echo "A";return new Booking();}'
entry = '''$item=make_asset();$same=object_cast($item,Booking::class);
echo (int)($item===$same),(int)($item instanceof Room),(int)($item instanceof Meal);
$other=object_cast(make_asset(),Booking::class);echo (int)($other instanceof Booking);return 8;'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    options = dict(executable_prefix=memcheck_prefix(work), restart_before=(2,), rebuilt={1: ['factory'], 2: ['factory'], 3: []}) if llvm else {}
    revisions(work, 'php', dict(bases=bases, leaf=leaf, factory=factory, main=entry),
              [(None, None, b'A110A1DD'), ('leaf', leaf.replace('extends Room', 'extends Meal'), b'A101A1DD'),
               ('leaf', leaf, b'A110A1DD'), (None, None, b'A110A1DD')], **options)
    if llvm:
        # The local cast acquires; the factory temporary transfers after the check.
        ir = ''.join(path.read_text() for path in (work / 'php-ir').glob('*.ll'))
        modes = re.findall(r'(?:call|invoke) ptr @fresh_record_cast\([^\n)]*, i64 ([01])\)', ir)
        assert sorted(modes) == ['0', '1'], modes
    guard(work, 'php', 'wrong_class', bases + leaf + factory + '$unused=object_cast(make_asset(),Meal::class);return 8;',
          'invalid_object_cast', expected_stdout=b'AD', **(dict(executable_prefix=options['executable_prefix']) if llvm else {}))
