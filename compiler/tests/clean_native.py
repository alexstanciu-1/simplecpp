"""Whole-variable clean preserves copies, writes through references and recovers after type edits."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

from application_vectors_native import measure
if '--llvm' in sys.argv:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions
from entry_probe import raw_entry


def slots(work):
    llvm = '--llvm' in sys.argv
    checked = memcheck_prefix(work) if llvm else ()
    provider = '''class Mark {public function __destruct(){echo "D";}}
    struct Rate {public int $price=3;}
    struct Bytes {public byte $first=1;public byte $second=2;public int $code=3;public byte $third=4;public int $wide=5;}
    function narrow(int $value):byte {return (byte)$value;}
    function poke(byte &$slot,byte $value):void {$slot=$value;}
    function resetText(string &$s):void {clean($s);}
    function resetBox(mixed &$v):void {clean($v);}
    function run():void {
        $rate Rate;$list vector<Rate>=[$rate];$old=$list;$map hash<Rate,string>=["r"=>$rate];
        clean($list);clean($map);$rate->price=5;$list[]=$rate;$map["r"]=$rate;
        echo $old[0]->price,$list[0]->price,$map["r"]->price;
        $n int=7;$alias =& $n;clean($alias);$f float=2.5;clean($f);$b=true;clean($b);
        if ($n===0 && $f===0.0 && !$b) {echo "S";}
        $s string="a heap backed string";$copy=$s;resetText($s);echo $s,$copy;
        $box mixed=["x"=>7];$saved=$box;resetBox($box);
        if (is_null($box)) {echo (int)$saved["x"];}
        $x ?int=42;unset($x);if ($x===null) {echo "N";}
        $p ?Mark=new Mark();$a =& $p;$q=$p;$w=weak($p);$w2=$w;
        unset($w);unset($p);unset($p);
        if ($a===null && $w->is_empty() && lock($w2)===$q) {echo "A";}
        unset($q);if (lock($w2)===null) {echo "E";}
    }'''
    expected = b'125534501355Sa heap backed string7NADE'
    revisions(work, 'php', dict(main='''$r Bytes;$n byte=0;poke($n,narrow(255));$r->second=$n;$rows vector<Bytes>=[$r];
        $r->second=narrow(0);$before=$rows[0];echo (int)$before->first,(int)$before->second,(int)$before->code,
        (int)$before->third,$before->wide,(int)$r->second,(int)$r->first;run();return 8;''', provider=provider), [
        (None, None, expected), ('provider', provider.replace('"D"', '"X"'), expected.replace(b'D', b'X')),
        ('provider', provider, expected), (None, None, expected),
    ], **({'restart_before': (2,), 'rebuilt': {1: ['provider'], 2: ['provider'], 3: []},
           'executable_prefix': checked} if llvm else {}))

    failure = ('''class Witness {public byte $value=255;
        public function __destruct(){echo (int)$this->value;}}
        function narrow(int $value):byte {return (byte)$value;}
        $w=new Witness();$w->value=narrow(INPUT);return 8;''')
    for label, number in [('below', '-1'), ('above', '256')]:
        case = failure.replace('INPUT', number)
        if llvm:
            directory = work / label
            directory.mkdir()
            revisions(directory, 'php', {'main': case}, [
                (None, None, (1, b'255', b'integer_cast_out_of_range\n')),
            ], executable_prefix=checked)
        else:
            from collection_goal_native import guard
            guard(work, 'php', label, case, 'integer_cast_out_of_range',
                  exception_type='std::out_of_range', expected_stdout=b'255')


def prove(work):
    provider = 'function number(): int { return 19; }'
    main = """
        function resetMixed(mixed &$slot): void { clean($slot); }
        function resetDynamic(dynamic &$slot): void { clean($slot); }
        function cleanCopy(vector<int> $items): int { clean($items); return count($items); }
        $n = number();
        clean($n);
        if ($n !== 0) { return 1; }
        $small byte = 4;
        $alias =& $small;
        clean($alias);
        $flag = true;
        clean($flag);
        $f = 2.5;
        clean($f);
        $text = "saved";
        $oldText = $text;
        clean($text);
        if ((int)$small !== 0 || $flag || $f !== 0.0 || $text !== "" || $oldText !== "saved") { return 2; }
        $items vector<int> = [4];
        if (cleanCopy($items) !== 0) { return 3; }
        $oldItems = $items;
        $itemsAlias =& $items;
        clean($itemsAlias);
        $itemsAlias[] = 9;
        if ($items[0] !== 9 || $oldItems[0] !== 4) { return 4; }
        $map hash<int,string> = ["key" => 7];
        $oldMap = $map;
        clean($map);
        if (count($map) !== 0 || $oldMap["key"] !== 7) { return 5; }
        $m mixed = ["key" => 3];
        $oldMixed = $m;
        resetMixed($m);
        if ((int)$oldMixed["key"] !== 3) { return 6; }
        $d dynamic = {name: "Alex"};
        $oldDynamic = $d;
        $r =& $d;
        resetDynamic($r);
        clean($r);
        if ((string)$oldDynamic["name"] !== "Alex") { return 7; }
        $r = {name: "new"};
        if ((string)$d["name"] !== "new") { return 1; }
        return 8;
    """
    edits = [(None, None, b''), (None, None, b''),
             ('provider', provider.replace(': int', ': ?int'), 'Cannot clean storage of type'),
             ('provider', None, 'Unknown function'), ('provider', provider, b'')]
    for declaration in ['$x ?int = 7;', '$x result<int> = 7;', 'struct Box { public int $n; } $x Box;',
                        'class Node {} $x = new Node();', 'class Node {} $x ?Node = null;',
                        'class Node {} $n ?Node = new Node(); $x = weak($n);',
                        '$x = function (int $n): int { return $n; };']:
        edits.append(('main', declaration + ' clean($x); return 8;', 'Cannot clean storage of type'))
    edits.extend([('main', '$v vector<int> = [1]; clean($v[0]); return 8;', 'single whole-variable clean operand'),
                  ('main', 'clean($missing); return 8;', 'requires an existing local'),
                  ('main', main, b'')])
    # The reference follows the reset slot. The copied handle keeps the old collection alive.
    alias_reset = """
        $a dynamic=["key"=>7]; $copy=$a; $alias =& $a;
        clean($a);
        if (!is_null($alias) || (int)$copy["key"]!==7) {return 1;}
        struct Point {public int $n=7;}
        $p Point; $list vector<Point>=[$p]; $table hash<Point,string>=["p"=>$p];
        clean($list); clean($table);
        if (count($list)!==0 || count($table)!==0) {return 3;}
        function identity(int $n):int {return $n;}
        $cb function<int(int)>=identity(...); clean($cb);
        if (isset($cb)) {return 4;}
        $values vector<int>=[3]; foreach ($values as &$v) {clean($v);}
        return $values[0]===0 ? 8 : 2;
    """
    edits.extend([('main', alias_reset, b''), ('main', main, b'')])
    nested = """
        class Tracked {public function __destruct(){echo "D";}}
        function makeRows():hash<vector<Tracked>,string> {
            $row vector<Tracked>=[new Tracked()];return ["a"=>$row];
        }
        $rows=makeRows();$snapshot=$rows;$ref =& $rows;
        clean($ref);echo count($rows),count($snapshot);
        clean($snapshot);echo "end";return 8;
    """
    edits.append(('main', nested, b'01Dend'))
    edits.append(('main', main, b''))
    # Full C++ qualification builds fresh and incremental executables for each valid edit
    # and checks the native boxed tags. It took 4.28 s in isolation on dev002.
    if '--quick' in sys.argv:
        revisions(work, 'php', {'main': main, 'provider': provider},
                  [(None, None, b''), ('main', alias_reset, b''), ('main', nested, b'01Dend')])
        return
    revisions(work, 'php', {'main': main, 'provider': provider}, edits)

    if '--llvm' in sys.argv:
        return

    # Observe the exact boxed tag through the native API.
    output = work / 'php-out'
    entry = output / 'entry.cpp'
    entry.write_text(raw_entry(entry.read_text()) + """
#include "scpp/dynamic.hpp"
#include "scpp/mixed.hpp"
namespace App { void resetMixed_(scpp::mixed&); void resetDynamic_(scpp::dynamic&); }
int main() {
    auto m = scpp::mixed::from_boolean(false);
    auto d = scpp::dynamic::container();
    App::resetMixed_(m);
    App::resetDynamic_(d);
    return m.kind() == scpp::boxed_kind::null && d.kind() == scpp::boxed_kind::null ? 8 : 1;
}
""")
    measure(output, work / 'boxed-tags', b'')


if __name__ == '__main__':
    with TemporaryDirectory(prefix='scpp-clean-') as directory:
        if '--slots' in sys.argv:
            sys.argv.remove('--slots')
            slots(Path(directory))
        else:
            prove(Path(directory))
