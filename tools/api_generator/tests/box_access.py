"""Publish native and inline box policies independently after the Clang layout probe."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from collection_arguments import GENERATOR, METADATA, ROOT

PHP = os.environ.get('PHP_EXECUTABLE', 'php')
PROBE = r'''
namespace scpp\compiler;
require $argv[1];
$impostor = new class extends type_definition {
    public function __construct() {parent::__construct('string');}
    public function cpp_type(): string {return 'scpp::string';}
};
foreach ([type_mixed::instance(), type_dynamic::instance()] as $box) {
    if (!$box instanceof inline_box_type_definition) {
        $actual = type_registry::string();
        if (!$box->accepts_scalar($actual) || !$box->admits_extraction($actual, conversion_context::assignment)
            || !$box->exports_scalar($actual) || $box->accepts_scalar($impostor)
            || $box->admits_extraction($impostor, conversion_context::assignment) || $box->exports_scalar($impostor)) {
            throw new \RuntimeException('Expected an exact scalar binding');
        }
        $value = new ast_collection_position(0, 1, saved_type: $impostor);
        $value->prepare_position();
        try {
            $box->box_cpp($value, 'source');
            throw new \RuntimeException('Unpublished scalar factory accepted');
        } catch (\LogicException $error) {
            if ($error->getMessage() !== 'Unprepared boxing operation') throw $error;
        }
    }
    $rows[$box->name] = [
        $box->supports_box_interpolation(flavor::php), $box instanceof literal_key_interpolation_type,
        $box instanceof named_key_access_type, $box->mutates_referenced_value(), $box->supports_default_static_property(),
        $box->supports_value_move(), $box->text_output(flavor::php) === text_output_transport::tagged,
    ];
}
echo json_encode($rows, JSON_THROW_ON_ERROR);
'''


def verify(work):
    compiler = work / 'compiler'
    shutil.copytree(ROOT / 'compiler', compiler, ignore=shutil.ignore_patterns('tests', 'generated', '__pycache__'))
    (work / 'tools').symlink_to(ROOT / 'tools', target_is_directory=True)
    build = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else ROOT / 'build/clang'
    layout = build / 'native-layout'
    fixture = work / 'runtime.json'
    target = compiler / 'metadata/linux-x86_64.json'
    facts = json.loads(target.read_text())
    metadata = json.loads(METADATA.read_text())
    native = [GENERATOR, 'emit-compiler', fixture, ROOT / 'runtime/metadata/publication.json',
              layout / 'facts.json', layout / 'context.json', compiler / 'generated']
    packed = [compiler / 'metadata/publish.php', compiler / 'generated', '--profile=private-boxed-packed-history-proof-v1']

    def publish(command, error=None):
        fixture.write_text(json.dumps(metadata))
        target.write_text(json.dumps(facts))
        run = subprocess.run([PHP, *command], capture_output=True, text=True)
        if error:
            assert run.returncode and error in run.stderr, run
            return
        assert run.returncode == 0, run.stderr
        return json.loads(subprocess.check_output([PHP, '-r', PROBE, compiler / 'boot.php']))

    initial = publish(native)
    assert initial['mixed'][:5] == [True, True, False, False, False], initial
    assert initial['dynamic'][:5] == [False, False, True, True, True], initial
    metadata['boxed']['scalar_interpolation'] = []
    assert publish(native) == dict(initial, mixed=[False, *initial['mixed'][1:]])
    metadata['boxed']['scalar_interpolation'] = ['mixed']
    metadata['boxed']['family_access_contracts']['mixed'] = []
    assert publish(native) == dict(initial, mixed=[True, False, *initial['mixed'][2:]])
    metadata['boxed']['family_storage']['mixed']['copy'] = 'shared_container_identity'
    publish(native, 'Unqualified box storage')
    shutil.rmtree(compiler / 'generated')
    scalar = publish([*packed[:2], '--profile=inline-boxed-scalars-v1'])
    assert scalar == {'mixed': [True, False, False, False, False, True, True],
                      'dynamic': [False, False, False, False, False, False, True]}, scalar
    active = publish(packed)
    assert active == {'mixed': [True, True, False, False, False, True, True],
                      'dynamic': [False, False, True, True, True, True, True]}, active
    policy = facts['inline_boxed_scalars']['families']['mixed']
    policy['access_contracts'] = []
    assert publish(packed) == dict(active, mixed=[True, False, *active['mixed'][2:]])
    policy['access_contracts'] = ['unknown']
    publish(packed, 'Unqualified inline box access')
    policy['access_contracts'] = ['literal_key_interpolation']
    assert publish(packed) == active


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-box-access-') as directory:
        verify(Path(directory))
    print('Box publication, grant removal and recovery passed')
