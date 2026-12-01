"""Public multifile selector and reflection API, exercised by an independent SQL consumer."""
import json
from pathlib import Path
import shutil
import sqlite3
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
    standalone = cli+['reflection','project',w,facts]
    (w/'reflection.hpp').write_bytes(subprocess.check_output(standalone))
    (w/'identity.cpp').write_text('#include "reflection.hpp"\n'
        'const App::selected::property* other_items() { return '
        '&App::selected::reflect<App::scpp_records::InvoiceData>().property_Items; }')
    (w/'invoice_catalog.hpp').write_bytes(subprocess.check_output(catalog))
    subprocess.run(cli+['project',w,facts,w/'out'],check=True)
    units={Path(k).name:v for k,v in json.loads((w/'out/manifest.json').read_text())['sources'].items()}
    (w/'model.cpp').write_text(f'#include "{w/"out"/units["invoice.phs"]}"\n')
    subprocess.run([cc,'-std=c++23','-stdlib=libc++','-fuse-ld=mold','-I',w,'-I',repo/'runtime/generated/public',
                    invoice/'db_save/save.cpp',w/'identity.cpp',w/'out'/units['definitions.phs'],build/'libscpp_json.a',
                    build/'libscpp_runtime.a','-lsqlite3','-o',w/'save'],check=True)
    with sqlite3.connect(w/'items.db') as db:
        db.execute('create table invoice_items(invoice_id integer not null, description text not null, quantity integer not null)')
    subprocess.run([w/'save',w/'items.db'],check=True)
    with sqlite3.connect(w/'items.db') as db:
        rows=db.execute('select * from invoice_items order by rowid').fetchall()
    assert rows == [(101,'Paper "A" pack 0',1),(101,'Paper "A" pack 1',2),
                    (303,'Paper "A" pack 0',1),(303,'Paper "A" pack 1',2)], rows
    print(rows)

    # An annotation-only edit must update both publication commands.
    source = w/'invoice.phs'
    original = source.read_text()
    edited = original.replace('orm.column(name: "description")', 'orm.column(name: "item_text")')
    assert edited != original
    source.write_text(edited)
    for command, published in [(standalone, w/'reflection.hpp'), (catalog, w/'invoice_catalog.hpp')]:
        changed = subprocess.check_output(command)
        assert b'"item_text"' in changed and changed != published.read_bytes()
    source.write_text(original)
    assert subprocess.check_output(standalone) == (w/'reflection.hpp').read_bytes()
    assert subprocess.check_output(catalog) == (w/'invoice_catalog.hpp').read_bytes()

    for written,message in [('orm.bad(name: "x")','Unknown reflection attribute'),
                            ('orm.column(name: "x")','Wrong attribute target'),
                            ('orm.table(other: "x")','Wrong attribute arguments'),
                            ('orm.table(name: 3)','Wrong attribute argument type')]:
        (w/'invoice.phs').write_text(f'#[{written}] data struct Example {{public int $x;}}')
        bad=subprocess.run(standalone,capture_output=True,text=True)
        assert bad.returncode and message in bad.stderr and not bad.stdout,bad
    (w/'invoice.phs').write_text('#[orm.table(name: "points")] data struct Point {'
        '#[orm.column(name: "pos")] public int $x;} class Plain {public int $x;} struct Other {}')
    standalone_text=subprocess.check_output(standalone,text=True)
    assert 'property_x' in standalone_text and 'points' in standalone_text
    assert 'struct Plain;' not in standalone_text and 'struct Other;' not in standalone_text
