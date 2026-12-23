"""Exercise a metadata-only source family with and without its callable element grant."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from collection_arguments import GENERATOR, METADATA, ROOT

sys.path.insert(0, str(ROOT / 'compiler/tests'))
from application_vectors_native import measure


def prove(work):
    layout = ROOT / 'build/clang/native-layout'
    metadata = json.loads(METADATA.read_text())
    generated = work / 'generated'
    boot = work / 'boot.php'
    source_boot = (ROOT / 'compiler/boot.php').read_text().replace(
        "__DIR__ . '/generated/", repr(str(generated) + '/') + " . '")
    boot.write_text(source_boot.replace('__DIR__', repr(str(ROOT / 'compiler'))))
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    compile_project = r'''
        require $argv[1];
        (new \scpp\compiler\Incremental_Project($argv[2], $argv[3], new \scpp\compiler\entry_target(31)))->run();
    '''

    def compile_source(source, error=None):
        (app / 'main.phs').write_text(source)
        out = work / 'out'
        run = subprocess.run(['php', '-r', compile_project, boot, app, out], text=True, capture_output=True)
        if error:
            assert run.returncode and error in run.stderr, run.stderr
        else:
            assert run.returncode == 0, run.stderr
        return out

    # Both spellings select the same keyed storage; each spelling owns its grant.
    grants = metadata['hash']['source_families']
    grants['dispatch_table'] = []
    ordinary = '$t dispatch_table<int,string>=["run"=>8];return $t["run"];'
    callable_table = '$t dispatch_table<function<int(int)>,string>=["run"=>fn($x)=>$x+1];return $t["run"](7);'
    callable_key = '$t dispatch_table<int,function<int(int)>>=[];return 8;'
    buffer_grants = metadata['buffer']['source_families']
    assert buffer_grants['buffer'] == ['owned_callable_element']
    for enabled in (False, True):
        buffer_grants['buffer'] = ['owned_callable_element'] if enabled else []
        if enabled:
            grants['dispatch_table'].append('owned_callable_element')
            grants['hash'] = []
        fixture = work / 'metadata.json'
        fixture.write_text(json.dumps(metadata))
        subprocess.run(['php', GENERATOR, 'emit-compiler', fixture, ROOT / 'runtime/metadata/publication.json',
                        layout / 'facts.json', layout / 'context.json', generated], check=True)
        compile_source(ordinary)
        compile_source('$b buffer<function<int()>>;return 0;',
                       None if enabled else 'Type does not accept arguments: function')
        compile_source(callable_key, 'Type does not accept arguments: function')
        compile_source(callable_key.replace('dispatch_table', 'hash'), 'Type does not accept arguments: function')
        if enabled:
            compile_source(callable_table.replace('dispatch_table', 'hash'), 'Type does not accept arguments: function')
            measure(compile_source(callable_table), work / 'native', b'')
        else:
            compile_source(callable_table, 'Type does not accept arguments: function')


if __name__ == '__main__':
    with TemporaryDirectory(prefix='scpp-owned-elements-') as directory:
        prove(Path(directory))
