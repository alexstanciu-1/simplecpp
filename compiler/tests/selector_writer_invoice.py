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
    subprocess.run(cli+['project',w,facts,w/'out'],check=True)
    writer = cli + ['selector-writer', 'project', w, facts, 'invoice']
    bundle = f'--bundle={w}/out'
    header = subprocess.check_output(writer + [full, narrow, shallow, recursive, bundle])
    (w/'writer.hpp').write_bytes(header)
    manifest=json.loads((w/'out/manifest.json').read_text())
    root_only = subprocess.check_output(writer + [narrow, bundle])
    for name in ('InvoiceData', 'DeliveryNoteData', 'InvoiceItemData'):
        published = manifest['artifact_names'][f'units/record_{name}.hpp']
        include = f'#include "{published}"'.encode()
        assert header.splitlines().count(include) == 1
        assert (include in root_only.splitlines()) == (name == 'InvoiceData')
    units={Path(key).name: w/'out'/path for key,path in manifest['sources'].items()}
    unit=units[model.name]
    (w/'model.cpp').write_text(f'#include "{unit}"\n')
    subprocess.run([sys.argv[1],'-std=c++23','-stdlib=libc++','-fuse-ld=mold','-I',root/'runtime/generated/public',
                    '-I',w,'-I',w/'out',Path(__file__).with_suffix('.cpp'),units['children.phs'],build/'libscpp_json.a',build/'libscpp_runtime.a','-o',w/'test'],check=True)
    subprocess.run([w/'test'],check=True)
