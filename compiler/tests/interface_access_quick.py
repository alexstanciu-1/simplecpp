"""Sibling interface views share an object and reject an incompatible receiver."""
from pathlib import Path
import tempfile

from collection_goal_native import guard, revisions


TYPES = """
interface Left { public function readValue():int; }
interface Right { public function writeValue(int $n):int; }
class Both implements Left, Right {
    public int $x=1;
    public override function readValue():int { return $this->x; }
    public override function writeValue(int $n):int { $this->x=$n; return $n; }
}
class Single implements Left { public override function readValue():int { return 0; } }
function right(Left $left):Right { return object_cast($left, Right::class); }
function supports(?Left $left):bool { return $left instanceof Right; }
"""
ENTRY = """
$both = new Both();
$right = right($both);
echo (int)supports($both), (int)supports(new Single()), (int)supports(null);
echo $right->writeValue(7), $both->readValue();
return 8;
"""

RESULT_TYPES = r"""
class Payload { public int $n=7; }
interface Named {
    public function operand_name():string;
    public function selected():?Payload;
}
class Filled implements Named {
    private string $text = "A\0B";
    public override function operand_name():string { return $this->text; }
    public override function selected():?Payload { return new Payload(); }
}
class Empty implements Named {
    public override function operand_name():string { return "empty"; }
    public override function selected():?Payload { return null; }
}
function inspect(Named $operand):void {
    echo $operand->operand_name();
    $selected = $operand->selected();
    if ($selected !== null) echo $selected->n;
    else echo "-";
}
"""
RESULT_ENTRY = "inspect(new Filled()); inspect(new Empty()); return 8;"


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-interface-access-') as tmp:
        work = Path(tmp)
        revisions(work, 'php', dict(main=ENTRY, types=TYPES), [(None, None, b'10077')])
        guard(work, 'php', 'mismatch', TYPES + 'right(new Single()); return 8;', 'invalid_object_cast')
        returns = work / 'returns'
        returns.mkdir()
        revisions(returns, 'php', dict(main=RESULT_ENTRY, types=RESULT_TYPES), [
            (None, None, b'A\0B7empty-'),
            ('types', RESULT_TYPES.replace('return $this->text;', r'return "C\0D";'), b'C\0D7empty-'),
        ])
