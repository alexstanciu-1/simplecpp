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
class source_file {}
enum token_kind:uint8 { case minus=1; case digits=2; }
class token { public token_kind $kind; public uint32 $offset; public function __construct(set:$kind,set:$offset) {} }
class token_list {
    public source_file $source;
    public vector<token> $tokens;
    private string $text;
    public function __construct(set:$text,bool $negative) {
        $this->source = new source_file();
        $this->tokens = [];
        if ($negative) {$this->tokens[]=new token(token_kind::minus,(uint32)23);}
        $this->tokens[]=new token(token_kind::digits,(uint32)25);
    }
    public function text_at(int $position):string {return $this->text;}
}
abstract class type_definition {
    public string $name;
    protected function __construct(set:$name) {}
    abstract public function cpp_type():string;
    public virtual function cpp_headers():vector<string> { return []; }
}
'''
diagnostics = (repo / 'compiler-scpp/compiler/diagnostics.phs').read_text()
model += diagnostics.split('namespace scpp\\compiler;', 1)[1].split('/** Preserve point diagnostics', 1)[0] + '}'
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
extents = (repo / 'compiler-scpp/03_parse/structures/types.phs').read_text()
model += """
class ast_extent_reference {
    public uint32 $start; public uint32 $end; public string $text;
    public function __construct(set:$start,set:$end,set:$text) {}
}
""" + 'final class ast_extent_literal' + extents.split('final class ast_extent_literal', 1)[1].split('/** Infix', 1)[0]
checks.append("""
    $extent = new ast_extent_literal(new token_list("0X00F",false),(uint32)0);
    if ($extent->extent !== 15 || (int)$extent->end !== 1 || $extent->text !== "0X00F") {return 5;}
""")
for radix, prefix, fmt in [(10, '', 'd'), (8, '0O', 'o'), (16, '0X', 'X')]:
    for negative in [False, True]:
        maximum = 2**63 if negative else 2**63 - 1
        for magnitude in [0, 25, maximum, maximum + 1]:
            literal = prefix + '00' + format(magnitude, fmt)
            setup = f'$tokens = new token_list("{literal}", {str(negative).lower()});'
            call = f'type_int64::instance()->literal_value($tokens,(uint32)0,(uint32){int(negative)})'
            if magnitude > maximum:
                offset = 23 if negative else 25
                checks.append(setup + f'try {{ {call}; return 2; }} catch (diagnostic $e) {{'
                              f'if ((int)$e->offset !== {offset} || $e->message_text !== "Integer literal is outside int64 range") {{return 3;}} }}')
            else:
                value = (-magnitude if negative else magnitude)
                if value == -(2**63): value = '(-9223372036854775807 - 1)'
                checks.append(setup + f'if ({call} !== {value}) {{return 4;}}')
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': ''.join(checks) + 'return 8;'}, [(None, None, b'')],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
