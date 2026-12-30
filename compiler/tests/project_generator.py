"""One project build discovers fresh model output and fingerprints its provider metadata."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
cli = ['php', root/'compiler/main.php']
facts = Path(sys.argv[1]).resolve()

with tempfile.TemporaryDirectory() as tmp:
    app = Path(tmp)/'billing'
    shutil.copytree(root/'compiler/examples/query_companion', app)
    gen = app/'gen.py'
    gen.write_text('''#!/usr/bin/env python3
from pathlib import Path
import json, sys
files, out = Path(sys.argv[1]), Path(sys.argv[2])
for name in json.loads(files.read_text()):
    model = Path(name)
    (out/(model.stem+".phs")).write_text("data class Generated"+model.stem+" {}")
    if model.read_text() == "fail": sys.exit(7)
(out/"meta").write_text(Path("models/invoice.model").read_text())
''')
    gen.chmod(0o755)
    models = app/'models'
    models.mkdir()
    invoice = models/'invoice.model'
    invoice.write_text('one')
    emulator = app/'emulator.py'
    emulator.write_text(emulator.read_text().replace("param, = request['parameters']", """
        from pathlib import Path
        meta = (Path(__file__).parent/'generated/meta').read_text()
        with (Path(__file__).parent.parent/'seen').open('a') as log: print(meta, file=log)
        param, = request['parameters']"""))
    cfg = json.loads((app/'module.json').read_text())
    cfg['generator'] = dict(executable='models',inputs=['models/*.model'],output_dir='generated',outputs=['*.phs','meta'])
    cfg['expression_providers']['query']['inputs'] = ['generated/meta']
    (app/'module.json').write_text(json.dumps(cfg))
    out = Path(tmp)/'cpp'
    env = dict(os.environ, SCPP_SOURCE_GENERATORS=json.dumps({'models':str(gen)}),
               SCPP_EXPRESSION_PROVIDERS=json.dumps({'example.openm3':{'executable':str(emulator)}}))
    def build(ok=True):
        p = subprocess.run(cli+['project',app,facts,out,'--ir-cpp'],env=env,capture_output=True,text=True)
        assert (p.returncode == 0) == ok, (p.stdout,p.stderr)
        if ok: return json.loads(p.stdout)

    assert build()['rebuilt']
    link = app/'generated'
    old = link.resolve()
    assert not build()['rebuilt'] and link.resolve() == old
    model = models/'CreditNote.model'
    model.write_text('credit')
    assert build()['rebuilt'] and 'billing/generated/CreditNote.phs' in json.loads((out/'manifest.json').read_text())['sources']
    invoice.write_text('two')
    build()
    assert (app.parent/'seen').read_text().splitlines()[-1] == 'two'
    old = link.resolve()
    model.write_text('fail')
    build(False)
    assert link.resolve() == old and (link/'meta').read_text() == 'two'
    model.unlink()
    build()
    assert not (link/'CreditNote.phs').exists()
    assert 'billing/generated/CreditNote.phs' not in json.loads((out/'manifest.json').read_text())['sources']
    old = link.resolve()
    gen.write_text(gen.read_text()+'\n# generator revision\n')
    build()
    assert link.resolve() != old

    # The model generator projects the embedded body into an ordinary generated function.
    host = app/'main.phs'
    host.write_text(host.read_text().replace('public int $Id;', 'public int $Id; public int $IssueDate;'))
    invoice.write_bytes('// 水\r\nrule: fn(invoice) { return invoice.IssuDate; }@next'.encode())
    gen.write_text(gen.read_text() + """
data = Path('models/invoice.model').read_bytes()
body = data[data.index(b'{'):data.index(b'}')+1]
(out/'rule.js').write_bytes('// é水\\r\\nfunction due(invoice: Invoice): int '.encode() + body)
""")
    cfg['generator']['outputs'].append('rule.js')
    (app/'module.json').write_text(json.dumps(cfg))
    p = subprocess.run(cli+['project',app,facts,out,'--ir-cpp','--diagnostics=json'],env=env,capture_output=True)
    assert p.returncode and (d := json.loads(p.stderr)['diagnostics'][0])
    assert d['path'] == 'billing/generated/rule.js' and d['severity'] == 'error', d
    generated = (link/'rule.js').read_bytes()
    typo = b'IssuDate'
    assert generated[d['start']:d['end']] == typo
    model_start = invoice.read_bytes().index(b'{') + d['start'] - generated.index(b'{')
    assert invoice.read_bytes()[model_start:model_start+len(typo)] == typo
    # Ask the compiler for the same geometry after a clean regeneration.
    invoice.write_bytes(invoice.read_bytes().replace(typo,b'IssueDate'))
    assert build()['rebuilt']

    catalog = root/'compiler/examples/json_selector/invoice/selection.phs'
    wild = app/'wild.phs'
    wild.write_text('return Invoice::{Items.{Quantity,*},**};')
    broken = app/'bad.phs'
    broken.write_text('return Invoice::{Items.};')
    group = subprocess.run(cli+['selector-tree',catalog,broken,wild],capture_output=True)
    rows = json.loads(group.stdout)['files']
    assert group.returncode == 1 and rows[1]['diagnostics']
    for path, row in [(catalog,rows[0]),(wild,rows[2])]:
        assert row == json.loads(subprocess.check_output(cli+['selector-tree',path]))['files'][0]
        for node in row['tree']['nodes']:
            assert path.read_bytes()[node['start']:node['end']].decode() == node['name']
    assert [(n['name'], n['parent']) for n in rows[2]['tree']['nodes']] == [('Items',-1),('Quantity',0),('*',0),('**',-1)]
