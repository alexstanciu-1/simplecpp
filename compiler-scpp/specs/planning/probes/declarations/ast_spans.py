"""Run the mirror's span methods on lexical inputs from the PHP parser."""
from pathlib import Path
import json
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

fixture = json.loads(subprocess.check_output(['php', Path(__file__).with_suffix('.php')], cwd=repo))
model = '''
class Token { public uint32 $offset; public uint32 $length; public function __construct(set:$offset,set:$length) {} }
class Source { public string $content; public function __construct(set:$content) {} }
class Tokens { public Source $source; public vector<Token> $tokens; public function __construct(set:$source) {} }
class Root { public Tokens $tokens; public function __construct(set:$tokens) {}
    public function byte_at(int $pos):uint32 {return $this->tokens->tokens[$pos]->offset;} }
'''
def declaration(file, kind):
    text = (repo / f'compiler-scpp/03_parse/structures/{file}.phs').read_text()
    return re.search(r'^(?:final |abstract )?(?:class|trait) '+kind+r'\b.*?^}', text, re.S | re.M)[0]

def methods(file, kind):
    return '\n'.join(re.findall(r'^\tpublic (?:virtual |override )?function (?:byte_start|byte_end|source_text)\(\).*?^\t}', declaration(file, kind), re.S | re.M))

model += '''class ast_node {
    public ?Root $root; public uint32 $start; public uint32 $end;
    public function lexical_root():Root {if ($this->root === null) throw new Exception("missing root"); return $this->root;}
    public function source():Source {return $this->root->tokens->source;}
''' + methods('abstract', 'ast_node') + '}\n'
model += declaration('strings', 'ast_string_part_range')
for kind in ['ast_string_token_slice', 'ast_interpolation_name']:
    use = re.search(r'use ast_string_part_range \{.*?\}', declaration('strings', kind), re.S)[0]
    model += f'class {kind} extends ast_node {{ {use}\n public function __construct(set:$offset,set:$length) {{}}\n' + methods('strings', kind) + '}\n'
for kind in ['ast_interpolation_text', 'ast_interpolation_key']:
    model += f'class {kind} extends ast_string_token_slice {{ public function __construct(uint32 $a,uint32 $b) {{ parent::__construct($a,$b); }} }}\n'
for kind, fields in [('ast_interpolation_index','public ?ast_node $receiver; public ?ast_node $index;'),
                     ('ast_interpolation_field','public ?ast_node $receiver; public string $field;'),
                     ('ast_joined_type_reference','public uint32 $closing_end;')]:
    model += f'class {kind} extends ast_node {{ {fields}\n' + methods('types' if 'joined' in kind else 'strings', kind) + '}\n'

def literal(s):
    return json.dumps(s, ensure_ascii=False).replace('$', r'\$')

main = '''function observe(ast_node $node):void {
    echo $node->byte_start(), "|", $node->byte_end(), "|", $node->source_text(), "\n";
}
''' + f'$source = new Source({literal(fixture["source"])}); $tokens = new Tokens($source);\n'
for start, length in fixture['tokens']:
    main += f'$tokens->tokens[] = new Token((uint32){start},(uint32){length});\n'
main += '$root = new Root($tokens);\n'
expected = bytearray()
for i, row in enumerate(fixture['nodes']):
    args = f'(uint32){row["offset"]},(uint32){row["length"]}' if 'offset' in row else ''
    kind = row["kind"] if row["kind"] != "ast_echo_statement" else "ast_node"
    var = f'$n{i}'
    main += f'{var} = new {kind}({args}); {var}->root = $root; {var}->start = (uint32){row["start"]}; {var}->end = (uint32){row["end"]};\n'
    for field in ('receiver', 'index'):
        if field in row:
            main += f'{var}->{field} = $n{row[field]};\n'
    if 'field' in row:
        main += f'{var}->field = {literal(row["field"])};\n'
    if row['kind'] == 'ast_joined_type_reference':
        closing = fixture['source'].encode().index(b'>=') + 1
        main += f'{var}->closing_end = (uint32){closing};\n'
    main += f'observe({var});\n'
    expected.extend(('|'.join(map(str, row['expected']))+'\n').encode())
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main+'return 8;'}, [(None,None,bytes(expected))], support_sources={'module.json':json.dumps({'entry':'main.phs','dependencies':{'runtime':{'modules':['numeric']}}})})
