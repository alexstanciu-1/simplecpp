"""Compile the port's actual nested task traits with observable identity policies."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo / 'compiler-scpp/types/async.phs').read_text()
traits = source[source.index('trait async_task_storage'):]
traits = traits.replace('return "";', 'return "concrete";', 1).replace('return "";', 'return "nominal";', 1)
traits = traits.replace('return null;', 'return new async_task_binding($this->async_task_identity());')
binding = 'class async_task_binding {public string $key; public function __construct(set:$key) {}}'
main = '''class First {use concrete_async_task;} class Second {use nominal_async_task;}
$a = new First(); $b = new Second();
echo $a->async_task()->key,":",$b->async_task()->key; return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'traits': traits, 'binding': binding, 'main': main}, [
        (None, None, b'concrete:nominal'),
        ('traits', traits.replace('"nominal"', '"edited"'), b'concrete:edited'),
        ('traits', traits, b'concrete:nominal'),
    ])
