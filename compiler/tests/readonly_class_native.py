"""PHP readonly classes retain constructor-only initialization through cross-file edits."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

BASE = """readonly class SyntaxBase {
    public int $end;
    public function __construct(int $end) { $this->end = $end; }
}"""
CHILD = """final readonly class PipeSyntax extends SyntaxBase {
    public int $opening;
    public function __construct(int $end, int $opening) {
        parent::__construct($end);
        $this->opening = $opening;
    }
}"""
MAIN = '$item = new PipeSyntax(7, 0); echo $item->end, $item->opening; return 8;'


def verify(work):
    revisions(work, 'php', {'base': BASE, 'child': CHILD, 'main': MAIN}, [
        (None, None, b'70'),
        ('base', BASE.replace('readonly class', 'class'), 'agree on readonly'),
        ('base', BASE, b'70'),
        ('child', CHILD.replace('final readonly', 'final'), 'agree on readonly'),
        ('child', CHILD.replace('$this->opening = $opening;', '$this->opening = 0; $this->opening = $opening;'), 'exactly once'),
        ('child', CHILD.replace('public int $opening;', 'public int $opening; public function late():void { $this->opening = 2; }'), 'Cannot modify readonly'),
        ('child', CHILD.replace('$this->opening = $opening;', ''), 'Readonly property is not initialized'),
        ('child', 'trait Extra { public int $other = 1; } ' + CHILD.replace('public int $opening;', 'use Extra; public int $opening;'), 'readonly trait field'),
        ('child', CHILD.replace('public int $opening;', 'public static int $counter=0; public int $opening;'), 'static properties'),
        ('child', CHILD, b'70'),
    ])


if __name__ == '__main__':
    with TemporaryDirectory() as directory:
        verify(Path(directory))
