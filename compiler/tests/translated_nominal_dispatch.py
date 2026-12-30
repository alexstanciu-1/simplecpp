"""Compare native binding objects and factory tags with the PHP compiler's published names."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from translated_preparation_recovery import ROOT, fresh_build, measure


def verify(work):
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"general_api":true}')
    shutil.copy(ROOT / 'compiler/examples/nominal_dispatch/bindings.phs', app)
    source = app / 'main.phs'
    source.write_text('echo __file__, __DiR__; return 8;')
    php = os.getenv('PHP_EXECUTABLE', 'php')
    command = [php, ROOT / 'compiler/main.php', 'prepare', 'php', source,
               ROOT / 'build/clang/native-layout/facts.json']
    inspection = json.loads(subprocess.check_output(command))
    values = inspection['statements'][0]['values']
    assert all(v['type'] == 'string' and not v['constant_known'] for v in values)
    keys = [v['binding'] for v in values]
    assert keys == ['const:__FILE__', 'const:__DIR__'], keys

    oracle = r'''
require 'compiler/boot.php';
use scpp\compiler\{callback_type_definition, collection_transform_function, flavor, runtime_factory, type_availability,
    type_int64, type_vector_int64};
$published = new type_availability([], true);
foreach (runtime_factory::cases() as $op) {
    if ($op === runtime_factory::entry_arguments || $op === runtime_factory::entry_mixed_arguments) continue;
    if ($published->runtime_function('func:' . $op->name, flavor::php) !== $op) {
        throw new RuntimeException("Collection factory is not published: $op->name");
    }
    $position = -1;
    if ($op !== runtime_factory::in_array) {
        $collection = type_vector_int64::instance();
        $callback = new callback_type_definition(type_int64::instance(), [type_int64::instance()]);
        $binding = new collection_transform_function($op, $collection, $callback, $collection, false);
        $position = array_search($callback, $binding->parameters, true);
    }
    echo $op->name, ':', $position, "\n";
}
'''
    rows = subprocess.check_output([php, '-r', oracle], cwd=ROOT, text=True)
    names = [row.split(':')[0] for row in rows.splitlines()]
    assert len(names) == 9
    for name in [*names, 'vector_filled']:
        source.write_text(f'{name}(); return 8;')
        message = fresh_build(app, work / 'invalid').get('error', '')
        requirement = {'in_array': 'a needle, a collection and an optional strict flag',
                       'vector_filled': 'a count and fill value'}.get(name, 'a collection and a callback')
        assert message.endswith(f'{name} requires {requirement}'), message

    registration = '\n'.join(
        f'${name}_descriptor FactoryDescriptor = {{kind: FactoryKind::{name}}};\n'
        f'$registry["{name}"] = ${name}_descriptor;' for name in names)
    lookup = '\n'.join(f'report($registry["{name}"]);' for name in names)
    source.write_text('''
function report(FactoryDescriptor $descriptor):void {
    echo $descriptor->operation_name(),":",$descriptor->callback_position(),"\\n";
}
function inspect_path(NameBinding $binding):string {
    $again=direct_target($binding);
    if ($again !== $binding) {return "wrong identity";}
    return $again->symbol_key();
}
$file=new PathBinding(PathKind::File);
$dir=new PathBinding(PathKind::Directory);
echo inspect_path($file),"\\n",inspect_path($dir),"\\n";
$registry hash<FactoryDescriptor,string> = [];
''' + registration + '\n' + lookup + '\nreturn 8;')
    generated = work / 'generated'
    result = fresh_build(app, generated)
    assert 'error' not in result, result
    measure(generated, work / 'native', ('\n'.join(keys) + '\n' + rows).encode())


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-nominal-dispatch-') as temporary:
        verify(Path(temporary))
