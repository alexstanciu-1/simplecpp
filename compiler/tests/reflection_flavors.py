"""Equivalent JS and PHP declarations publish identical native reflection and selector catalogs."""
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
            outputs = tuple(subprocess.check_output(command) for command in (reflection, catalog))
            if baseline is None:
                baseline = outputs
            assert outputs == baseline, (registration, flavor)
    for member,message in [
            ('private Number:string;', 'public instance property'),
            ('static Number:string;', 'public instance property'),
            ('number():string {return "n";}', 'public instance property'),
            ('Number:string;', 'Wrong attribute argument type')]:
        width = '"18"' if member == 'Number:string;' else '18'
        path.write_text('@orm.entry() data class Invoice { @orm.column({name:"n",width:'
                        +width+',indexed:true}) '+member+' } return 0;')
        result = subprocess.run(reflection,capture_output=True,text=True)
        assert result.returncode and not result.stdout and message in result.stderr, result

    # Ordinary compilation parses attribute syntax. A reflection request binds its names.
    path.write_text('@unknown.column({}) data class Invoice { Number:string; } return 0;')
    manifest = root/'module.json'
    for options, succeeds in [({}, True), ({'reflection': True}, False), ({'reflection': 'yes'}, False)]:
        manifest.write_text(json.dumps({'entry':path.name, 'sources':[path.name], **options}))
        result = subprocess.run(cli+['project', root, facts, root/'out'], capture_output=True, text=True)
        assert (result.returncode == 0) == succeeds, result
        if not succeeds:
            diagnostic = 'reflection must be a boolean' if options['reflection'] == 'yes' else 'Unknown reflection attribute'
            assert diagnostic in result.stderr, result

    # Keep the annotated file alive while editing the registration in another file.
    from app_namespace_native import artifacts, invoke, service
    defs.write_text(definitions['js'])
    path.write_text(models['js'] + '\nreturn 0;')
    manifest.write_text(json.dumps({'entry':path.name,'sources':[path.name,defs.name],'reflection':True}))
    output = root/'resident'
    process = service(root, output)
    try:
        assert 'error' not in invoke(process)
        original = artifacts(output)
        assert original
        defs.write_text(definitions['js'].replace('width:int', 'width:string'))
        assert 'Wrong attribute argument type' in invoke(process)['error']
        assert artifacts(output) == original
        defs.write_text(definitions['js'])
        assert 'error' not in invoke(process)
        subprocess.run(cli+['project', root, facts, root/'fresh'], check=True, stdout=subprocess.DEVNULL)
        assert artifacts(output) == artifacts(root/'fresh') == original
    finally:
        process.stdin.close()
        process.wait()
