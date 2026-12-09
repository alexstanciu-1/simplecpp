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
        for flags in ([], ['--current-cpp']):
            result = subprocess.run(cli+['project', root, facts, root/'out', *flags], capture_output=True, text=True)
            assert (result.returncode == 0) == succeeds, result
            if not succeeds:
                diagnostic = 'reflection must be a boolean' if options['reflection'] == 'yes' else 'Generated reflection is disabled'
                assert diagnostic in result.stderr, result
