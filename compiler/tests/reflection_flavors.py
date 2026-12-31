"""All source flavors reject reflection and publish equivalent explicit selectors."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
facts = Path(sys.argv[1]).resolve() / 'native-layout/facts.json'
cli = ['php', repo/'compiler/main.php']
definitions = {
    'phs': '''#[reflection.attribute(name: "orm.entry", target: "model")] data struct Entry {}
#[reflection.attribute(name: "orm.column", target: "property")]
data struct Column {public string $name; public int $width; public bool $indexed;}''',
    'js': '''@reflection.attribute({name: "orm.entry", target: "model"}) data struct Entry {}
@reflection.attribute({name: "orm.column", target: "property"})
data struct Column {name:string; width:int; indexed:bool;}''',
}
models = {
    'phs': '''#[orm.entry()] data class Invoice {
#[orm.column(name: "number", width: 18, indexed: true)] public string $Number;}''',
    'js': '''@orm.entry() data class Invoice {
@orm.column({name: "number", width: 18, indexed: true}) Number:string;}''',
}

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    selector = root/'number.phs'
    selector.write_text('return Invoice::{Number};')
    baseline = None
    for registration, source in definitions.items():
        defs = root/f'defs.{registration}'
        defs.write_text(source)
        for flavor, model in models.items():
            path = root/f'model.{flavor}'
            path.write_text(model+'\nreturn 0;')
            (root/'module.json').write_text(json.dumps({'entry':path.name,'sources':[path.name,defs.name]}))
            reflection = cli+['reflection','project',root,facts,'billing','orm','--require-one=orm.entry']
            catalog = cli+['selector-writer','project',root,facts,'billing',selector]
            rejected = subprocess.run(reflection, capture_output=True)
            assert rejected.returncode and not rejected.stdout and b'Generated reflection is disabled' in rejected.stderr
            output = subprocess.check_output(catalog)
            assert b'property_Number' in output and b'reflection<' not in output and b'orm.column' not in output
            if baseline is None:
                baseline = output
            assert output == baseline, (registration, flavor)
    # Ordinary compilation parses attribute syntax. A reflection request is rejected before binding.
    path.write_text('@unknown.column({}) data class Invoice { Number:string; } return 0;')
    manifest = root/'module.json'
    for options, succeeds in [({}, True), ({'reflection': True}, False), ({'reflection': 'yes'}, False)]:
        manifest.write_text(json.dumps({'entry':path.name, 'sources':[path.name], **options}))
        result = subprocess.run(cli+['project', root, facts, root/'out'], capture_output=True, text=True)
        assert (result.returncode == 0) == succeeds, result
        if not succeeds:
            diagnostic = 'reflection must be a boolean' if options['reflection'] == 'yes' else 'Generated reflection is disabled'
            assert diagnostic in result.stderr, result

    # Exercise generation ownership at the internal binding boundary. The public
    # manifest rejects generated reflection before reaching this pass.
    defs.write_text(definitions['js'])
    path.write_text(models['js'] + '\nreturn 0;')
    manifest.write_text(json.dumps({'entry':path.name,'sources':[path.name,defs.name]}))
    bind_probe = r"""
use scpp\compiler\{Incremental_Project, Reflection_Preparation, diagnostic, entry_target};
require $argv[1];
require_once dirname($argv[1]) . '/04_analyze/prepare/reflection.php';
$p = new Incremental_Project($argv[2], $argv[3], new entry_target(31));
$registration = file_get_contents($argv[4]);
$bind = function ($project) {
    $project->run();
    $files = $project->session()->files();
    Reflection_Preparation::bind($files);
    foreach ($files as $file) foreach ($file->reflection_attributes as $entry) {
        foreach ($entry->bindings as $binding) if (isset($binding->values['width'])) return $binding;
    }
    throw new Exception('Missing bound column');
};
$old = $bind($p);
file_put_contents($argv[4], str_replace('width:int', 'width:string', $registration));
try {
    $bind($p);
    throw new Exception('Invalid attribute width accepted');
} catch (diagnostic $e) {
    if (!str_contains($e->getMessage(), 'Wrong attribute argument type for orm.column.width')) throw $e;
}
file_put_contents($argv[4], str_replace('width:int', 'width:byte', $registration));
try {
    $bind($p);
    throw new Exception('Noncanonical attribute width accepted');
} catch (diagnostic $e) {
    if (!str_contains($e->getMessage(), 'Attribute fields require string, int or bool')) throw $e;
}
file_put_contents($argv[4], $registration);
$current = $bind($p);
$fresh = $bind(new Incremental_Project($argv[2], $argv[5], new entry_target(31)));
if ($old->declaration === $current->declaration || $current->declaration === $fresh->declaration)
    throw new Exception('Reused a retired registration');
foreach ([$old, $current, $fresh] as $binding) {
    if ($binding->declaration->name() !== 'Column' || $binding->values['width']->integer !== 18)
        throw new Exception('Recovered registration differs');
}
"""
    subprocess.run(['php','-r',bind_probe,repo/'compiler/boot.php',root,root/'resident',defs,root/'fresh'], check=True)
