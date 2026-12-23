"""Small end-to-end CLI and native invoice writer regression."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

root=Path(__file__).resolve().parents[2]
build=Path(sys.argv[2]).resolve()
fixture=root/'compiler/examples/json_selector/invoice'
cli=['php',root/'compiler/main.php']
facts=build/'native-layout/facts.json'
with tempfile.TemporaryDirectory() as directory:
    w=Path(directory)
    model=w/'model.phs'
    children,parent=(fixture/'model.phs').read_text().replace('class ', 'data class ').split('data class InvoiceData {')
    (w/'children.phs').write_text(children)
    model.write_text('data class InvoiceData {'+parent)
    (w/'module.json').write_text(json.dumps(dict(entry=model.name,sources=[model.name,'children.phs'],cpp_namespace='sales::orm')))
    full=w/'full.phs'
    full.write_bytes((fixture/'selection.phs').read_bytes())
    narrow=w/'narrow.phs'
    narrow.write_text('return InvoiceData::{Number};')
    shallow=w/'shallow.phs'
    shallow.write_text('return InvoiceData::{*};')
    recursive=w/'recursive.phs'
    recursive.write_text('return InvoiceData::{**};')
    header=subprocess.check_output(cli+['selector-writer','project',w,facts,'invoice',full,narrow,shallow,recursive])
    (w/'writer.hpp').write_bytes(header)
    exports = ['InvoiceData', 'DeliveryNoteData', 'InvoiceItemData', 'sample_invoice()']
    subprocess.run(cli+['project',w,facts,w/'out', '--native-reference', '--ir-cpp',*(f'--native-model={name}' for name in exports)],check=True)
    manifest=json.loads((w/'out/manifest.json').read_text())
    models = w/'out'/manifest['artifact_names']['units/native_models.hpp']
    units = [w/'out'/path for path in manifest['translation_units'] if path != 'entry.cpp']
    subprocess.run([sys.argv[1],'-std=c++23','-stdlib=libc++','-fuse-ld=mold','-I',root/'runtime/generated/public',
                    '-I',w,'-I',models.parent,Path(__file__).with_suffix('.cpp'),*units,
                    build/'libscpp_json.a',build/'libscpp_runtime.a','-o',w/'test'],check=True)
    subprocess.run([w/'test'],check=True)
