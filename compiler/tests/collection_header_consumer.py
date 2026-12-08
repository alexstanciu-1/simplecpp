"""Consume each public header from a translation unit with no other application includes."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
php, clang, runtime_headers, runtime = sys.argv[1:]
publish = r'''
use scpp\compiler\{Cpp_Headers, Cpp_Emitter, Incremental_Project, entry_target, ast_function_declaration};
require 'compiler/boot.php';
require_once 'compiler/host/compilation.php';
$project = new Incremental_Project($argv[1], $argv[2], new entry_target(31));
$project->run();
$session = $project->session();
foreach ($session->files() as $file) foreach ($file->declaration_nodes as $fn) {
    if (!$fn instanceof ast_function_declaration || !in_array($fn->name(), ['point', 'invoices'], true)) continue;
    $headers = new Cpp_Headers();
    $emitter = new Cpp_Emitter($headers, $session->cpp_namespace);
    $type = $fn->return_type_def();
    $public = $fn->name() === 'point'
        ? $headers->publish_record($type->declaration, $emitter, $session->cpp_namespace)
        : $headers->publish_collection_header($type, $emitter, $session->cpp_namespace);
    $outputs[$fn->name()] = [$public, $headers->files()];
}
echo json_encode($outputs, JSON_THROW_ON_ERROR);
'''
consumers = {
    'point': 'int point() { App::scpp_records::Point p; p.x = 7; return p.x; }',
    'invoices': '''
int invoices() {
    App::scpp_vector_Invoice rows;
    {
        auto invoice = App::owner_Invoice::make();
        invoice->total = 31;
        rows.append(invoice);
    }
    return rows.at(0)->total;
}'''
}
with tempfile.TemporaryDirectory() as work:
    work = Path(work)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{"entry":"main.phs"}')
    (app/'main.phs').write_text('''
struct Point {public int $x;}
class Invoice {public int $total;}
function point():Point {$p Point; $p->x=7; return $p;}
function invoices():vector<Invoice> {$items vector<Invoice> = []; return $items;}
return 8;''')
    outputs = json.loads(subprocess.check_output([php, '-r', publish, app, work/'bundle'], cwd=root))
    flags = [clang, '-std=c++23', '-stdlib=libc++']
    objects = []
    for name, consumer in consumers.items():
        public, files = outputs[name]
        dest = work/name
        for relative, content in files.items():
            path = dest/relative
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(content)
        source = dest/'consumer.cpp'
        source.write_text(f'#include "{public}"\n' + consumer)
        obj = dest/'consumer.o'
        subprocess.run([*flags, '-I', runtime_headers, '-I', dest/'units', '-c', source, '-o', obj], check=True)
        objects.append(obj)
    main = work/'main.cpp'
    main.write_text('int point(); int invoices(); int main() {return point() == 7 && invoices() == 31 ? 0 : 1;}')
    subprocess.run([*flags, main, *objects, runtime, '-o', work/'consume'], check=True)
    subprocess.run([work/'consume'], check=True)
