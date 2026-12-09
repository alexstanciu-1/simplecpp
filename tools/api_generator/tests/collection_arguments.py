"""Compile emitted collection calls against canonical-only bindings on two LP64 targets."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[3]
METADATA = ROOT / 'runtime/metadata/runtime.json'
GENERATOR = ROOT / 'tools/api_generator/generate.php'

EMIT = r'''
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file};
require $argv[1];
require $argv[4];
$file = new source_file('collections', $argv[3], flavor::from($argv[2]));
echo Lowered_Cpp_Program::standalone((new Source_Frontend())->prepare($file, new entry_target(31)));
'''

# Exercise the published factory ABI directly, using the transport chosen by preparation.
BULK_PROBE = r'''
use scpp\compiler\{Cpp_List_Initialization, Source_Frontend, ast_keyed_collection_expression, entry_target, flavor, source_file};
require $argv[1];
require_once dirname((new ReflectionClass(Source_Frontend::class))->getFileName(), 2) . '/05_backend/cpp/initialization.php';
$file = new source_file('collections', $argv[3], flavor::from($argv[2]));
$entry = (new Source_Frontend())->prepare($file, new entry_target(31));
$literal = $entry->body()->statements[0]->initializer;
$type = $literal->type_def();
$keyed = $literal instanceof ast_keyed_collection_expression;
$binding = $keyed ? $type->keyed_initialization() : $type->list_initialization();
foreach (array_unique(['scpp/core/scalars.hpp', ...$type->cpp_headers()]) as $header) {
    echo "#include <$header>\n";
}
if ($binding !== null) {
    $items = $keyed ? ['{scpp::int64{1}, scpp::int64{7}}', '{scpp::int64{2}, scpp::int64{9}}'] : ['scpp::int64{7}', 'scpp::int64{9}'];
    $init = Cpp_List_Initialization::expression($binding, $items);
    echo 'int main() { auto result = ' . $init . '; return result.at(scpp::int64{' . ($keyed ? 2 : 1) . '}); }';
} else {
    echo 'int main() { ' . $type->cpp_type() . ' result; result.append(scpp::int64{7}); result.append(scpp::int64{9}); return result.at(scpp::int64{1}); }';
}
'''


def program(flavor):
    declarations = {
        'cpp': 'vector<int> v = []; hash<int,int> h = []; int i = 0; int j = 1; mixed m = []; dynamic d = [];',
        'php': '$v vector<int> = []; $h hash<int,int> = []; $i int = 0; $j int = 1; $m mixed = []; $d dynamic = [];',
        'js': 'let v: vector<int> = []; let h: hash<int,int> = []; let i: int = 0; let j: int = 1; let m: mixed = []; let d: dynamic = [];',
    }
    prefix = '$' if flavor == 'php' else ''
    v, h, i, j = (prefix + name for name in ('v', 'h', 'i', 'j'))
    boxed = ''.join(f'{prefix}{box}[{i}] = 1; {prefix}{box}[{j}] = {i} + 1;' for box in ('m', 'd'))
    return (declarations[flavor] + boxed + f'{v}[] = 1; {v}[] = {j} <=> {i};'
            f'{v}[] = (int)4; {v}[] = (int)true; {h}[{i} + 1] = {v}[{j}]; {h}[0] = {v}[{i}] + 1; return {h}[0];')


def proof(work, native_facts, context):
    publication = json.loads((ROOT / 'runtime/metadata/publication.json').read_text())
    for vector in publication['vectors']['specializations']:
        vector.update(native_index=False, native_value='none')
    selection = work / 'publication.json'
    selection.write_text(json.dumps(publication))

    boot = work / 'boot.php'
    bootstrap = (ROOT / 'compiler/boot.php').read_text()
    bootstrap = bootstrap.replace("__DIR__ . '/generated/", repr(str(work / 'compiler') + '/') + " . '")
    boot.write_text(bootstrap.replace('__DIR__', repr(str(ROOT / 'compiler'))))

    for native, target in [('long', 'x86_64-unknown-linux-gnu'),
                           ('long long', 'x86_64-apple-darwin')]:
        facts = json.loads(native_facts.read_text())
        for kind, name in [('int64', native), ('uint64', 'unsigned ' + native)]:
            facts['fixed_integers'][kind]['native_name'] = name
        layout = work / 'facts.json'
        layout.write_text(json.dumps(facts))
        for product in ('runtime', 'compiler'):
            subprocess.run(['php', GENERATOR, 'emit-' + product, METADATA, selection, layout,
                            context, work / product], check=True)
        for flavor in ('cpp', 'php', 'js'):
            emitter = ROOT / 'compiler/05_backend/emit_cpp/program.php'
            cpp = subprocess.check_output(['php', '-r', EMIT, boot, flavor, program(flavor), emitter], text=True)
            for call in ('.append(', '.at(', '.set(', 'scpp::mixed::from_integer(', 'scpp::dynamic::from_integer('):
                assert call in cpp, (target, flavor, call, cpp)
            # Also check the modeled native identity against Clang's actual target type.
            unit = cpp + f'\nstatic_assert(__is_same(scpp::int64, {native}));\n'
            subprocess.run(['clang++', '-target', target, '-ffreestanding', '-std=c++23',
                            '-Wall', '-Wextra', '-Werror', '-I', work / 'runtime/public',
                            '-x', 'c++', '-fsyntax-only', '-'], input=unit, text=True, check=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-collection-targets-') as directory:
        proof(Path(directory), Path(sys.argv[1]), Path(sys.argv[2]))
