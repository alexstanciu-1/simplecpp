"""Run the translated stdin frontend through LLVM, then audit its resident publications."""
import json
from pathlib import Path
import sys
import tempfile

from retained_edit_sequences import verify as edit_sequence
from retained_parameter_incremental import verify_call_retargeting, verify_default_rebinding, verify_missing_call_repair
from translated_retained_frontend import frontend_project, service
from translated_vector_recipe import build_llvm

cxx, linker, adapter, filesystem, io, *options = sys.argv[1:]
with tempfile.TemporaryDirectory(prefix='scpp-llvm-retained-edits-') as tmp:
    work = Path(tmp)
    tool = frontend_project(work)
    config = tool/'module.json'
    module = json.loads(config.read_text())
    module['dependencies']['compiler-private-frontend'] = {'path': adapter}
    config.write_text(json.dumps(module))
    decimal = json.loads((Path(adapter)/'module.json').read_text())['artifacts']
    exe = build_llvm(work, tool, cxx, linker, [filesystem, io, *decimal])
    # Eight service scenarios also compile independent retained and production publications.
    # The full set took 7.87 s isolated on dev002; the single resident edit below took 1.11 s.
    if '--full' in options:
        for sequence in ('shared', 'zero', 'ownership', 'publication', 'entry'):
            directory = work/sequence
            directory.mkdir()
            edit_sequence(directory, exe, cxx, linker, adapter, service, sequence)
        for check in (verify_default_rebinding, verify_call_retargeting, verify_missing_call_repair):
            directory = work/check.__name__
            directory.mkdir()
            check(directory, exe, cxx, linker, adapter, service)
    else:
        app = work/'app'
        app.mkdir()
        (app/'module.json').write_text('{}')
        source = app/'price.phs'
        source.write_text('function price(): int { return 7; }')
        (app/'main.phs').write_text('return price();')
        with service(exe, app) as request:
            first = request('lower').split('|')
            assert first[0] == 'ok' and len(first[3].rstrip(',').split(',')) == 3, first
            generated = app/'generated'/'definition.cpp'
            previous = generated.read_bytes()
            source.write_text('function price(): int { return 11; }')
            second = request('lower').split('|')
            assert second[0] == 'ok' and second[2:] == ['price.phs,', 'definition.cpp,'], second
            current = generated.read_bytes()
            assert current != previous and b'11' in current
            assert request('lower') == 'ok|||'
        with service(exe, app) as cold:
            result = cold('lower').split('|')
            assert result[0] == 'ok' and result[3] == '', result
            assert generated.read_bytes() == current
