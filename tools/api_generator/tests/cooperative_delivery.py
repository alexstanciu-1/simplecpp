"""Publish isolated cooperative grants and verify task selection through ordinary source preparation."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]
PHP = os.environ.get('PHP_EXECUTABLE', 'php')
PROBE = r'''
namespace scpp\compiler;
require $argv[1];
$results = [];
foreach (get_declared_classes() as $class) {
    if (!is_subclass_of($class, type_definition::class) || !method_exists($class, 'instance')) continue;
    $factory = new \ReflectionMethod($class, 'instance');
    if (!$factory->isPublic() || !$factory->isStatic() || $factory->getNumberOfRequiredParameters()) continue;
    $type = $class::instance();
    if (!type_registry::async_value($type) || !($binding = $type->async_task())) continue;
    $results[$type->name] = $binding->cooperative_split_scalar ? 'split_scalar' : 'direct';
}
$prepared = [];
foreach (['int' => '42', 'bool' => 'true'] as $name => $literal) {
    $text = "async function child(): $name {return $literal;} return 0;";
    try {
        (new Source_Frontend())->prepare(new source_file('delivery', $text, flavor::php), new entry_target(31));
        $prepared[$name] = true;
    } catch (diagnostic|diagnostic_group $error) {
        if (!str_contains($error->getMessage(), 'Unpublished async result:')) throw $error;
        $prepared[$name] = false;
    }
}
$params = [];
if (async_task_binding::cooperative_words()) {
    foreach (['int', 'byte', 'int16', '?int', '?byte', '?int16', '?bool', '?float', '?string', 'Number', 'Text'] as $name) {
        $text = 'enum Number:int { case A = 1; } enum Text:string { case A = "A"; } '
            . "async function use_input($name \$input): bool {return true;} return 0;";
        try {
            $publication = new Symbol_Publication();
            $file = (new Source_Frontend())->collect(new source_file('parameter', $text, flavor::php),
                $publication, new type_availability(['runtime-numeric']));
            $files = ['entry' => $file];
            Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
            $params[$name] = true;
        } catch (diagnostic|diagnostic_group $error) {
            if (!str_contains($error->getMessage(), 'Cooperative frames require')) throw $error;
            $params[$name] = false;
        }
    }
}
echo json_encode([(object)$results, $prepared, (object)$params], JSON_THROW_ON_ERROR);
'''


def prove(work):
    compiler = work / 'compiler'
    generator = work / 'tools/api_generator'
    for folder in ('php', 'templates'):
        shutil.copytree(ROOT / 'tools/api_generator' / folder, generator / folder)
    shutil.copytree(ROOT / 'compiler', compiler, ignore=shutil.ignore_patterns('tests', 'generated', '__pycache__', 'examples'))
    catalog = compiler / 'types/sdk_roles.json'
    roles = json.loads(catalog.read_text())
    delivery = roles['cooperative-delivery-v1']
    generated = compiler / 'generated'

    def publish(*profile, error=None):
        catalog.write_text(json.dumps(roles))
        run = subprocess.run([PHP, compiler / 'metadata/publish.php', generated, *profile], capture_output=True, text=True)
        if error is not None:
            assert run.returncode and error in run.stderr, run
            return
        assert run.returncode == 0, run.stderr
        data = subprocess.check_output([PHP, '-r', PROBE, compiler / 'boot.php'], text=True)
        return json.loads(data)

    profile = '--profile=cooperative-word-v1'
    expected = {name: 'direct' for name in ('void', 'int64', 'bool_t', 'float64', 'string', 'nullable<string>',
                                            'result<int64>', 'result<string>')}
    expected.update({name: 'split_scalar' for name in ('nullable<int64>', 'result_or_false<int64>', 'result_or_bool<int64>')})
    assert publish() == [{}, {'int': False, 'bool': False}, {}]
    params = {name: True for name in ('int', 'byte', '?int', '?int16', '?bool', '?float', '?string', 'Number', 'Text')}
    params.update({'int16': False, '?byte': False})
    initial = publish(profile)
    assert initial == [expected, {'int': True, 'bool': True}, params], initial
    registry = generated / 'types/registry.php'
    before = registry.read_bytes()
    grants = roles['collection-transport-v1']['cooperative']
    for role, name, affected in [('parameter_scalars', 'int', 'int'), ('parameter_nullable', 'int', '?int'),
                                 ('parameter_enums', 'int', 'Number')]:
        rows = grants[role]
        index = rows.index(name)
        rows.pop(index)
        assert publish(profile) == [expected, initial[1], {**params, affected: False}]
        rows.insert(index, name)
    for role, invalid in [('parameter_scalars', 'int16'), ('parameter_nullable', 'byte'), ('parameter_enums', 'byte')]:
        grants[role].append(invalid)
        publish(profile, error='Unsupported cooperative parameter lane')
        grants[role].pop()
    delivery['direct'].remove('int64')
    assert publish(profile) == [{k: v for k, v in expected.items() if k != 'int64'}, {'int': False, 'bool': True}, params]
    withdrawn = registry.read_bytes()
    delivery['direct'].append('int64')
    for fault, error in [('nullable<int64>', 'Unsupported cooperative carrier'), ('int64', 'Duplicate cooperative delivery'),
                         ('result<typo>', 'Unknown cooperative delivery'), ('uint8', 'Unsupported cooperative scalar')]:
        delivery['direct'].append(fault)
        publish(profile, error=error)
        assert registry.read_bytes() == withdrawn
        delivery['direct'].pop()
    assert publish(profile) == initial and registry.read_bytes() == before


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        prove(Path(directory))
    print('Cooperative async provider selection, rejection and recovery passed')
