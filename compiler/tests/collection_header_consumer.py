"""Consume the published record and owner-vector layouts from separate translation units."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
php, clang, runtime_headers, runtime = sys.argv[1:]
with tempfile.TemporaryDirectory() as work:
    work = Path(work)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{"entry":"main.phs"}')
    (app/'main.phs').write_text("""
struct Point {public int $x;}
class Invoice {public int $total;}
class Rows {public vector<Invoice> $items;}
function makeInvoice(): Invoice {return new Invoice();}
return 8;""")
    out = work/'bundle'
    publish = r"""
require $argv[1];
$p = new scpp\compiler\Incremental_Project($argv[2], $argv[3], new scpp\compiler\entry_target(31),
    native_models: ['Point','Invoice','Rows','makeInvoice()']);
$p->run();
"""
    subprocess.run([php,'-r',publish,root/'compiler/boot.php',app,out], check=True)
    bundle = json.loads((out/'manifest.json').read_text())
    header = out/bundle['artifact_names']['units/native_models.hpp']
    units = [out/path for path in bundle['translation_units'] if path != 'entry.cpp']
    consumers = {
        'point': 'int point() { App::scpp_records::Point p; p.x = 7; return p.x; }',
        'invoices': """
int invoices() {
    decltype(App::scpp_records::Rows::items) rows;
    {
        auto invoice = App::makeInvoice_();
        invoice->total = 31;
        rows.append(invoice);
    }
    return rows.at(0)->total;
}"""
    }
    flags = [clang,'-std=c++23','-stdlib=libc++','-I',runtime_headers,'-I',header.parent]
    objects = []
    for name, consumer in consumers.items():
        source = work/(name+'.cpp')
        source.write_text('#include "native_models.hpp"\n' + consumer)
        obj = source.with_suffix('.o')
        subprocess.run([*flags,'-c',source,'-o',obj], check=True)
        objects.append(obj)
    main = work/'main.cpp'
    main.write_text('int point(); int invoices(); int main() {return point() == 7 && invoices() == 31 ? 0 : 1;}')
    subprocess.run([*flags,main,*objects,*units,runtime,'-o',work/'consume'], check=True)
    subprocess.run([work/'consume'], check=True)
