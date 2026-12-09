"""Shared collection-goal proof runner: incremental/fresh equivalence and native stage timings."""
from source_suffix import source_suffix
import json
import subprocess
from pathlib import Path
from app_namespace_native import artifacts, invoke, service
from application_vectors_native import measure
from extends_native import source_edit
from entry_probe import raw_entry


def revisions(work,flavor,sources,edits, *, unaffected_source=None, unaffected_revisions=None, support_sources=None, compiler_options=()):
    app=work/flavor;app.mkdir();out=work/(flavor+'-out');rows=[]
    source_edit(app/'module.json',json.dumps({'entry':'main.'+source_suffix(flavor)}))
    for name,text in (support_sources or {}).items():source_edit(app/name,text)
    for name,text in sources.items():source_edit(app/(name+'.'+source_suffix(flavor)),text)
    proc=service(app,out,*compiler_options)
    try:
        for revision,(name,text,expected) in enumerate(edits):
            before=artifacts(out)
            if name:
                path=app/(name+'.'+source_suffix(flavor))
                if text is None:
                    if path.exists():path.unlink()
                else:source_edit(path,text)
            got=invoke(proc);fresh=work/f'{flavor}-fresh-{revision}';cleaner=service(app,fresh,*compiler_options)
            try:clean=invoke(cleaner)
            finally:cleaner.stdin.close();cleaner.wait()
            if expected is None or isinstance(expected, str):
                assert 'error' in got and got['error']==clean.get('error'),(flavor,revision,got,clean)
                if isinstance(expected, str):
                    assert expected in got['error'], (flavor, revision, got)
                assert artifacts(out)==before
                continue
            assert 'error' not in got and 'error' not in clean,(flavor,revision,got,clean)
            assert artifacts(out)==artifacts(fresh),(flavor,revision)
            if revision and unaffected_source and (unaffected_revisions is None or revision in unaffected_revisions):
                assert got['preparation']['reused'] and not any(p.endswith('/'+unaffected_source) for p in got['emitted_sources']), got
            row={'revision':revision,'php_ms':got['php_ms'],'prepared':got['preparation']['prepared']}
            if revision==1 and name is None:assert got['preparation']['prepared']==0
            else:row.update(measure(out,work/f'{flavor}-native-{revision}',expected))
            rows.append(row);print(flavor,revision,'passed',flush=True)
    finally:proc.stdin.close();proc.wait()
    (work/(flavor+'-timings.json')).write_text(json.dumps(rows,indent=2)+'\n')


def guard(work,flavor,label,source,error=None, *, retry_entry=False, expected_stdout=b'', exception_type='std::exception', exception_header='stdexcept', support_sources=None):
    app=work/(flavor+'-'+label);app.mkdir();out=work/(flavor+'-'+label+'-out')
    source_edit(app/'module.json',json.dumps({'entry':'main.'+source_suffix(flavor)}));source_edit(app/('main.'+source_suffix(flavor)),source)
    for name,text in (support_sources or {}).items():source_edit(app/name,text)
    p=service(app,out)
    try:got=invoke(p)
    finally:p.stdin.close();p.wait()
    assert 'error' not in got,got
    entry=out/'entry.cpp';text=raw_entry(entry.read_text())
    on_expected = 'tested_entry()' if retry_entry else '8'
    result = on_expected if error is None else f'std::string_view(e.what()) == {json.dumps(error)} ? {on_expected} : 91'
    handler = f'catch(const {exception_type}& e) {{ (void)e; return {result}; }}'
    entry.write_text(f'#include <{exception_header}>\n#include <string_view>\n' + text
                     + '\nint main() {try {tested_entry();} ' + handler + ' return 92;}\n')
    measure(out,work/(flavor+'-'+label+'-native'),expected_stdout)


def check_static_table(native, name):
    """Locate the table symbol even when the toolchain combines read-only sections."""
    found = False
    for obj in native.rglob('*.o'):
        symbols = subprocess.check_output(['objdump', '-tC', obj], text=True)
        for row in symbols.splitlines():
            if 'scpp_table_' not in row or name not in row:
                continue
            assert '.rodata' in row or '.data.rel.ro' in row, row
            sections = subprocess.check_output(['readelf', '-SW', obj], text=True)
            assert '.init_array' not in sections, obj
            found = True
    assert found, name
