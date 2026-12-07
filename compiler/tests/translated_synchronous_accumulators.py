"""Qualify the native accumulators against PHP emission and worker preparation."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from app_namespace_native import ROOT
from application_vectors_native import measure
from exceptions_native import fresh_build

MODEL = 'class Box {public int $id=1;}'
STREAM = ('function stream(vector<Box> $items):Iterator<Box> {$a=1; '
          'foreach ($items as $x) {$b=2; yield $x;} }')
ENTRY = '$v vector<Box> = []; foreach(stream($v) as $n) {echo $n->id;} return 8;'
WORKER = '''function batch(vector<int> &$cells):vector<int> {
    return parallel { job (each: $part in 0 ..< 1, write: $a = segment($cells,$part,1),
        value: $v = $part) { $a[0] = $v; return $part; } };
}'''
MARKERS = 'x\0L007\0\0L007\0y\0L\0\0L9\0z\0L1'


def quote(text):
    return json.dumps(text).replace('\\u0000', '\\0')


def section(text, start, end):
    return text.split(start, 1)[1].split(end, 1)[0]


def verify(work):
    app = work/'oracle'
    app.mkdir()
    for path, text in [('module.json', '{}'), ('main.phs', ENTRY), ('model.phs', MODEL), ('stream.phs', STREAM)]:
        (app/path).write_text(text)
    out = work/'oracle-out'
    result = fresh_build(app, out)
    assert 'error' not in result, result
    header = next(out.rglob('stream.hpp')).read_text()
    unit = next(out.rglob('stream.cpp')).read_text()
    bindings, layout, table, partition, locations = json.loads(subprocess.run(
        ['php', Path(__file__).with_name('synchronous_accumulator_oracle.php')],
        input=json.dumps([MODEL + STREAM + ENTRY, MARKERS, WORKER]), text=True, capture_output=True, check=True).stdout)
    source = ['$frame = new Generator_Frame();']
    for kind, storage_id, decl in bindings:
        source.append(f'$frame->{kind}({json.dumps(storage_id)}, {quote(decl)});')
    source += [
        'echo $frame->layout("stream_cursor", "scpp_vector_Box var_items;", "scpp_vector_Box&& var_items", '
        '"static_cast<scpp_vector_Box&&>(var_items)", "[[maybe_unused]] owner_Box& yield_value");',
        '$deps vector<string> = ["new","scpp/core/scalars.hpp"];',
        '$frame->use_type("Box",$deps,true); $frame->use_type("Box",$deps,true);',
        'if (count($frame->headers)!==2 || implode(",",$frame->types)!=="Box,Box") return 1;',
        '$headers = new Signature_Headers();',
        '$headers->collection("BoxList","class BoxList;",false,"");',
        'if ($headers->owners["BoxList"]!=="class BoxList;") return 2;',
        '$headers->collection("BoxList","",true,"../support/scpp_vector_Box.hpp");',
        '$headers->handle("Box","forward","result_Box",true,"../support/record_Box.hpp","../support/handle_Box.hpp","methods");',
        '$headers->unit_collection("../support/scpp_vector_Box.hpp"); $headers->unit_collection("../support/scpp_vector_Box.hpp");',
        'if ($headers->owners["Box"]!=="methods" || $headers->owners["result_Box"]!=="struct result_Box;") return 3;',
        'foreach ($frame->headers as $key => $present) {$headers->includes[$key]=true;}',
        'echo $headers->include_block("../support/application_handles.hpp"), header_includes($headers->unit_headers,false);',
        '$lines vector<string> = [];',
        f'$text = partition_line_slots({quote(MARKERS)}, {quote(table)}, $lines);',
        f'echo $text, "\\nextern const unsigned {table}[] = {{", implode(", ",$lines), "}};\\n";',
        'worker_revisions(); return 8;',
    ]
    expected = layout
    expected += section(header, '#pragma once\n', 'namespace App {')
    unit_include = '#include "../support/scpp_vector_Box.hpp"'
    assert unit_include in unit.splitlines()
    expected += unit_include + '\n'
    expected += partition.split('[];\n\n', 1)[1] + locations
    native = work/'native-app'
    shutil.copytree(ROOT/'compiler/examples/synchronous_accumulators', native)
    shutil.copy(ROOT/'compiler/examples/translated_path/ordered_paths.phs', native)
    shutil.copy(Path(__file__).with_name('synchronous_worker_fixture.phs'), native)
    (native/'module.json').write_text('{}')
    (native/'main.phs').write_text('\n'.join(source))
    generated = work/'generated'
    result = fresh_build(native, generated)
    assert 'error' not in result, result
    measure(generated, work/'binary', expected.encode())


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-sync-accumulators-') as temp:
        verify(Path(temp))
