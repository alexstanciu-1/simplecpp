"""Run the public writer catalog against the compiled (recursive) Hotel model."""
from pathlib import Path
import json
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
hotel = repo / 'compiler/examples/json_selector/hotel'
sys.path.insert(0, str(hotel))
from check import catalog, fields, root, schema, short
from oracle import expected

cc, build = sys.argv[1], Path(sys.argv[2]).resolve()
facts = build/'native-layout/facts.json'
cli = ['php', repo/'compiler/main.php']

def run(args):
    return subprocess.check_output(args, text=True)

with tempfile.TemporaryDirectory() as temp:
    work = Path(temp)
    model = work/'hotel.js'
    factories = [f'function make{short(c)}():{short(c)} {{ return new {short(c)}(); }}' for c in fields]
    model.write_text('\n'.join(schema + factories + ['return 0;']).replace('  Stars: int;', '  Stars: nullable<int>;'))
    cases = catalog()
    paths = []
    for i,case in enumerate(cases):
        p = work/f'case{i}.phs'
        p.write_text('return Hotel::{'+','.join(case)+'};')
        paths.append(p)
    cmd = cli+['selector-writer','js',model,facts,'hotels']
    header = run(cmd+paths)
    assert header == run(cmd+paths[::-1])
    assert header.count('    out.begin_object(at,') == len(fields)
    paths[1].write_text('return Hotel::{'+','.join(reversed(cases[1]))+',Name};')
    assert run(cmd+paths) == header
    invalid = work/'invalid.phs'
    invalid.write_text('return Hotel::{Master.Missing};')
    bad = subprocess.run(cmd+[invalid],capture_output=True,text=True)
    assert bad.returncode and 'No selectable public field Missing' in bad.stderr and not bad.stdout
    (work/'selected.hpp').write_text(header)
    (work/'module.json').write_text(json.dumps({'entry': model.name, 'sources': [model.name]}))
    exports = [name for c in fields for name in (short(c), f'make{short(c)}()')]
    run(cli+['project',work,facts,work/'out','--ir-cpp',*(f'--native-model={name}' for name in exports)])
    manifest=json.loads((work/'out/manifest.json').read_text())
    models=work/'out'/manifest['artifact_names']['units/native_models.hpp']
    units=[work/'out'/path for path in manifest['translation_units'] if path != 'entry.cpp']
    setup = ['#include "selected.hpp"','#include <iostream>',
             'namespace h=App::selectors::catalog_hotels;', 'using namespace App::selected;',
             'int main(){ std::unordered_map<const void*,::scpp::int64> ids_by_object;']
    for c in fields:
        m=short(c)
        setup.append(f'auto {m}=std::array{{App::make{m}_(),App::make{m}_(),App::make{m}_()}};')
    clear=[]
    for number,(c,props) in enumerate(fields.items(),1):
        m=short(c)
        setup.append(f'for(int j=0;j<3;++j) ids_by_object[{m}[j].operator->()]={number}*10+j;')
        for name,prop in props.items():
            n=number*200+int(prop['ordinal'])
            t=prop['type']
            lhs=f'{m}[j]->{name}'
            if prop['collection']=='1':
                values=[short(t)+'[0]',short(t)+'[1]',short(t)+'[0]'] if t in fields else ['0',str(n)]
                body='if(j!=1){'+''.join(f'{lhs}.append({v});' for v in values)+'}'
                clear.append(f'for(int j=0;j<3;++j) {lhs}.clear();')
            elif t in fields:
                body=f'if(j!=1) {lhs}={short(t)}[0];'
                clear.append(f'for(int j=0;j<3;++j) {lhs}={{}};')
            else:
                value={'boolean':f'bool(({n}+j)%2)','int':f'::scpp::int64({n}*j)',
                       'integer':f'::scpp::int64({n}*j)','float':f'({n}*j+0.5)'}.get(t,f'::scpp::string{{"v{n}",{len(str(n))+1}}}')
                body=(f'if(j!=1) {lhs}=::scpp::nullable_int64({value});' if c==root and name=='Stars' else f'{lhs}={value};')
            setup.append('for(int j=0;j<3;++j){'+body+'}')
    setup.append('h::selection choices[]={'+','.join(f'h::selection::use_case{i}' for i in range(len(paths)))+'};')
    setup.append('identity_reader identity{&ids_by_object,[](void* ctx,std::string_view,const void* ptr)->std::optional<::scpp::int64>{return static_cast<decltype(ids_by_object)*>(ctx)->at(ptr);}};')
    setup.append('row_batch batch; int ids[]={317,83,901}; for(auto s:choices){batch={}; for(int j=0;j<3;++j){'
                 'auto& x=*Hotel[j].operator->(); h::bind_rows(x,s,ids[j],batch,identity); auto text=h::encode_selected(x,s).value();'
                 'std::cout<<"J ";std::cout.write(text.data(),text.size());std::cout<<"\\n";}'
                 'for(auto& r:batch.rows) std::cout<<"R "<<r.root_id<<" "<<r.parent<<" "<<r.index<<" "<<*r.source_id<<" "<<(r.relationship.empty()?"root":r.relationship)<<" "<<r.model<<"\\n";'
                 'for(auto& a:batch.sequences) std::cout<<"A "<<a.row<<" "<<a.field<<" "<<a.size<<"\\n";'
                 'for(auto& c:batch.cells){std::cout<<"C "<<c.row<<" "<<c.field<<" "<<c.index<<" ";'
                 'std::visit([](const auto& v){using T=std::decay_t<decltype(v)>;if constexpr(std::is_same_v<T,::scpp::string>)std::cout.write(v.data(),v.size());'
                 'else if constexpr(std::is_same_v<T,std::nullptr_t>)std::cout<<"null";else std::cout<<v;},c.value);std::cout<<"\\n";}std::cout<<"END\\n";}')
    rollback = r'''
    const auto rows = batch.rows.size(), cells = batch.cells.size(), sequences = batch.sequences.size();
    int calls = 0;
    identity_reader fail{&calls, [](void* context, std::string_view, const void*) -> std::optional<scpp::int64> {
        if (++*static_cast<int*>(context) == 3) throw std::runtime_error("identity unavailable");
        return 17;
    }};
    try { h::bind_rows(*Hotel[0].operator->(), choices[1], 123, batch, fail); return 1; }
    catch (const std::runtime_error& error) {
        if (std::string_view(error.what()) != "identity unavailable") return 2;
    }
    if (calls != 3 || batch.rows.size() != rows || batch.cells.size() != cells || batch.sequences.size() != sequences) return 3;
    '''
    (work/'test.cpp').write_text('#include <array>\n#include <unordered_map>\n'+'\n'.join(setup+[rollback]+clear+['}']))
    exe=work/'test'
    run([cc,'-std=c++23','-stdlib=libc++','-fuse-ld=mold','-O2','-I',repo/'runtime/generated/public',
         '-I',models.parent,work/'test.cpp',*units,build/'libscpp_json.a',build/'libscpp_runtime.a','-o',exe])
    output=run([exe]).split('END\n')
    assert output.pop()==''
    for case,block in zip(cases,output,strict=True):
        docs,events=expected(case)
        lines=block.splitlines()
        assert [json.loads(s[2:]) for s in lines[:3]]==docs
        rows,seq,cells=[],[],[]
        for event in events:
            parts=event.split()
            if parts[0]=='R':
                rows.append(event)
            elif parts[3]=='-2':
                seq.append(' '.join(['A',*parts[1:3],parts[4]]))
            else:
                cells.append(event)
        assert lines[3:]==rows+seq+cells
    print('40 native Hotel selections matched JSON, db_save rows, sequence sizes and owned cells.')
