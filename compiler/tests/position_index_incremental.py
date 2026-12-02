"""Reprepare a fixed-batch index after a strategy edit and a rejected write."""
from pathlib import Path
import tempfile

from app_namespace_native import artifacts, invoke, service


def stop(process):
    process.stdin.close()
    process.wait()


with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    for ext in ('phs', 'cpp'):
        app, out = work/ext, work/(ext + '-out')
        app.mkdir()
        (app/'module.json').write_text('{"dependencies":{"runtime":{"modules":["numeric"]}}}')
        source = app/f'main.{ext}'
        decl, ids, local = ('$ids vector<uint32>', '$ids', '$lookup') if ext == 'phs' else (
            'vector<uint32> ids', 'ids', 'auto lookup')
        name = local.removeprefix('auto ')
        def program(mode, mutate=''):
            return (f'{decl} = [4294967295]; {local} = index_positions({ids}, index_strategy::{mode}); '
                    f'{mutate}return {name}->find((uint32)4294967295) ?? 19;')
        source.write_text(program('direct'))
        worker = service(app, out)
        try:
            result = invoke(worker)
            assert 'error' not in result, result
            source.write_text(program('hash', f'{ids}->clear();'))
            assert 'stable ID storage' in invoke(worker).get('error', '')
            source.write_text(program('hash'))
            result = invoke(worker)
            assert 'error' not in result, result
            fresh = work/(ext + '-fresh')
            other = service(app, fresh)
            try:
                result = invoke(other)
                assert 'error' not in result, result
                assert artifacts(fresh) == artifacts(out)
            finally:
                stop(other)
        finally:
            stop(worker)
