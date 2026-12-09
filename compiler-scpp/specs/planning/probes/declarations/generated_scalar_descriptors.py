"""Compare the generated PHS descriptor identities and ABI names with the PHP publication."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

names = ['string', 'bool', 'int64']
php = r'''
require 'compiler/boot.php';
foreach (array_slice($argv, 1) as $name) {
    $class = 'scpp\\compiler\\type_' . $name;
    $value = $class::instance();
    echo json_encode([$value->name, $value->cpp_type(), $value->cpp_headers()]), "\n";
}
'''
rows = subprocess.check_output(['php', '-r', php, *names], cwd=repo, text=True).splitlines()
model = '''
abstract class type_definition {
    public string $name;
    protected function __construct(set:$name) {}
    abstract public function cpp_type():string;
    public virtual function cpp_headers():vector<string> { return []; }
}
'''
checks = []
for name, row in zip(names, rows, strict=True):
    path = repo / f'compiler-scpp/generated/types/{name}.phs'
    model += path.read_text().split('namespace scpp\\compiler {', 1)[1].rsplit('}', 1)[0]
    identity, spelling, headers = json.loads(row)
    checks.append(f'''
    ${name} = type_{name}::instance();
    if (${name} !== type_{name}::instance() || ${name}->name !== {json.dumps(identity)}
        || ${name}->cpp_type() !== {json.dumps(spelling)}
        || count(${name}->cpp_headers()) !== {len(headers)}
        || ${name}->cpp_headers()[0] !== {json.dumps(headers[0])}) {{ return 1; }}
    ''')
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': ''.join(checks) + 'return 8;'}, [(None, None, b'')])
