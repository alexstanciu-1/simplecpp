"""Whole-variable clean preserves copies, writes through references and recovers after type edits."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

from application_vectors_native import measure
if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions
from entry_probe import raw_entry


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
        prove(Path(directory))
