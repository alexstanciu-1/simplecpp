"""Compare the eight child-free mirror constructors with live PHP AST nodes."""
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'
# ast_node is still a throwing stub in the mirror. Record the span passed to it.
model = '''
class ast_node {
    public readonly int $start; public readonly int $end;
    public function __construct(set:$start, set:$end) {}
}
'''
model += re.search(r'enum import_kind:.*?^}', (structures / 'abstract.phs').read_text(), re.M | re.S)[0]
model += re.search(r'final class selector_occurrence.*?^}', (structures / 'selector.phs').read_text(), re.M | re.S)[0]
cases = [
    ('blocks', 'ast_produced_binding', 'string $short_name; ?string $namespace; uint32 $id;', '"row", 13, 27', '$n->short_name, (int)($n->namespace === null), $n->id'),
    ('common', 'ast_destructure_position', 'uint32 $position;', '23, 6', '$n->position'),
    ('common', 'ast_keyword_expression', 'string $word;', '"false", 11, 19', '$n->word'),
    ('enums', 'ast_type_marker', 'string $name;', '"Invoice", 12, 14', '$n->name'),
    ('imports', 'ast_import', 'string $target; string $local_name; import_kind $kind;', '24, 31, "Lib", "Alias", import_kind::function_only', '$n->target, $n->local_name, enum_name($n->kind)'),
    ('loops', 'ast_loop_transfer', 'int $exit_depth;', '42, 45, 2', '$n->depth()'),
    ('selector', 'ast_field_selector', 'string $name; vector<selector_occurrence> $fields;', '"sel", [$first, $second], 52, 73', '$n->name, count($n->fields), (int)($n->fields[0] === $first), (int)($n->fields[1] === $second)'),
    ('strings', 'ast_string_token_slice', 'uint32 $offset; uint32 $length;', '75, 4, 12', '$n->offset, $n->length'),
]
setup = '$first = new selector_occurrence(55,-1,false); $second = new selector_occurrence(58,0,true);\n'
native = setup
php = '<?php namespace scpp\\compiler; require "compiler/boot.php";\n' + setup
for index, (file, name, fields, args, values) in enumerate(cases):
    source = (structures / (file + '.phs')).read_text().split('class ' + name + ' ', 1)[1]
    constructor = re.search(r'(?:public|private) function __construct\(.*?^\t}', source, re.M | re.S)[0]
    model += 'class ' + name + ' extends ast_node {\n'
    for field in fields.rstrip(';').split('; '):
        model += 'public readonly ' + field + ';\n'
    model += constructor + '\n'
    create = f'new {name}({args})'
    reference = create
    if name == 'ast_loop_transfer':
        model += 'public function depth():int {return $this->exit_depth;}\n'
        reference = create.replace(name, 'ast_break_statement')
    if name == 'ast_string_token_slice':
        reference = create.replace(name, 'ast_interpolation_text')
    if name == 'ast_field_selector':
        model += '''public static function fixture(string $name, vector<selector_occurrence> $fields, uint32 $start, uint32 $end):ast_field_selector {
            return new ast_field_selector($name, $fields, $start, $end);
        }\n'''
        create = f'{name}::fixture({args})'
        reference = f'\\Closure::bind(static fn() => {reference}, null, {name}::class)()'
    model += '}\n'
    values = values.replace(', ', ', "|", ')
    row = f'echo $n->start, ":", $n->end, "|", {values}, "\\n";\n'
    var = f'$node{index}'
    native += f'{var} = {create};\n' + row.replace('$n->', var + '->')
    php += f'$n = {reference};\n' + row.replace('enum_name($n->kind)', '$n->kind->name')
expected = subprocess.check_output(['php'], input=php.encode(), cwd=repo)
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': model + native + 'return 8;'}, [(None, None, expected)],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
