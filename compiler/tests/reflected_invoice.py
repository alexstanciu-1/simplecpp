"""Check the explicit invoice projection and rejection of the frozen metadata export."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
invoice = repo/'compiler/examples/json_selector/invoice'
fixture = invoice/'db_save'
cli = ['php', repo/'compiler/main.php']
cc, build = sys.argv[1], Path(sys.argv[2]).resolve()
facts = build/'native-layout/facts.json'

with tempfile.TemporaryDirectory() as temp:
    w = Path(temp)
    for path in [fixture/'invoice.phs', fixture/'definitions.phs', fixture/'items.phs']:
        shutil.copy(path,w/path.name)
    (w/'module.json').write_text(json.dumps({'entry':'invoice.phs','sources':['invoice.phs','definitions.phs']}))
    catalog = cli+['selector-writer','project',w,facts,'invoice',w/'items.phs']
    standalone = cli+['reflection','project',w,facts,'billing','orm']
    entry = standalone + ['--require-one=orm.entry']
    for command in [standalone, entry]:
        result = subprocess.run(command, capture_output=True)
        assert result.returncode and not result.stdout and b'Generated reflection is disabled' in result.stderr
    output = subprocess.check_output(catalog)
    assert b'reflection<' not in output and b'orm.column' not in output
    assert b'property_Items' in output
