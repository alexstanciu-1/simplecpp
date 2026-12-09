"""Public nominal and selected codecs, canonical plans, diagnostics and owned results."""
from pathlib import Path
import json
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root/'compiler/examples/json_selector'
build = Path(sys.argv[2]).resolve()
facts = build/'native-layout/facts.json'
cli = ['php',root/'compiler/main.php']
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    model = work/'model.phs'
    model.write_bytes((fixture/'model.phs').read_bytes())
    (work/'module.json').write_text(json.dumps({'entry':'model.phs', 'sources':['model.phs'],
        'dependencies':{'runtime':{'modules':['json']}}}))
    selector=work/'picked.phs'
    selector.write_bytes((fixture/'selection.phs').read_bytes())
    command=cli+['selector-writer','project',work,facts,'customer',selector]
    header=subprocess.check_output(command)
    selector.write_text('return Customer::{Towns.{Name},Codes,Active,Address.City.Name,Id,Address.{City.{Name}},};')
    assert subprocess.check_output(command)==header
    exporter=['php',Path(__file__).with_suffix('.php'),model,facts,work,selector]
    subprocess.run(exporter,check=True)
    selected_header=(work/'picked.hpp').read_bytes()
    selector.write_bytes((fixture/'selection.phs').read_bytes())
    subprocess.run(exporter,check=True)
    assert (work/'picked.hpp').read_bytes()==selected_header
    selector.write_text('return Customer::{**};')
    subprocess.run(exporter,check=True)
    recursive = (work/'picked.hpp').read_bytes()
    selector.write_text('return Customer::{Towns.Name,**,Id,Address.City.Name,**};')
    subprocess.check_call(exporter)
    assert (work/'picked.hpp').read_bytes() == recursive
    selector.write_bytes((fixture/'selection.phs').read_bytes())
    subprocess.run(exporter,check=True)
    for fields,msg in [('Unknown','No selectable public field'),('Address','Select explicit fields'),
                       ('Address,Address.City.Name','Select explicit fields'),('','selector field'),
                       ('Address..Name','selector field'),('Id.Name','No selectable public field')]:
        selector.write_text('return Customer::{'+fields+'};')
        failure=subprocess.run(command,capture_output=True)
        assert failure.returncode and msg.encode() in failure.stderr, failure.stderr
    exe=work/'test'
    subprocess.run([sys.argv[1],'-std=c++23','-stdlib=libc++','-fuse-ld=mold','-Wl,--wrap=_Znwm',
                    '-I',root/'runtime/generated/public','-I',work,Path(__file__).parent/'fixtures/json_selector_ir.cpp',
                    build/'libscpp_json.a',build/'libscpp_runtime.a','-o',exe],check=True)
    subprocess.run([exe],check=True)
