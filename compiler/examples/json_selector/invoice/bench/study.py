"""Compare the production invoice selector with direct C++, Node and PHP on dev002."""
import csv
import json
import subprocess
import sys
import tempfile
from pathlib import Path

here = Path(__file__).resolve().parent
repo = here.parents[3].parent
names = ['id','shallow','recursive']
actors = ['catalog','direct','node','php']
widths = (8,64)
build = repo/'build/clang'
facts = build/'native-layout/facts.json'


def invoices(width):
    for i in range(256):
        items = [dict(Description=f'Paper "A" pack {j}', Quantity=j+1, UnitPrice='12.95',
                      SKU=f'SKU-{j}', Warehouse='North depot') for j in range(width if i%16 else 0)]
        yield dict(Id=i, Number=f'INV-{i}', CustomerName='Ada Logistics', Currency='EUR',
                   BillingEmail='billing@example.com', PaymentTerms='Net 30', Paid=i%2==0,
                   RecipientIds=[i,i+1], DeliveryNote=dict(Text='Front desk', Carrier='Parcel Express')
                   if i%3 else None, Items=items)


def run(args):
    return subprocess.check_output(args, text=True)


def compile_actors(w):
    fixture=here.parent/'db_save'
    # The serialization benchmark uses only projected fields. Omit the ORM backlink
    # in the copied model so both actors use the supported native model export.
    invoice = (fixture/'invoice.phs').read_text()
    for line in ('    public weak<InvoiceData> $Owner;\n', '        $item->Owner = weak($v);\n'):
        assert line in invoice
        invoice = invoice.replace(line, '', 1)
    (w/'invoice.phs').write_text(invoice)
    (w/'definitions.phs').write_bytes((fixture/'definitions.phs').read_bytes())
    (w/'module.json').write_text(json.dumps({'entry':'invoice.phs','sources':['invoice.phs','definitions.phs']}))
    cli=['php',repo/'compiler/main.php']
    selectors=[]
    for name,selection in zip(names,['Id','*','**']):
        path=w/(name+'.phs')
        path.write_text('return InvoiceData::{'+selection+'};')
        selectors.append(path)
    (w/'catalog.hpp').write_text(run(cli+['selector-writer','project',w,facts,'invoice',*selectors]))
    exports = ('InvoiceData', 'DeliveryNoteData', 'InvoiceItemData', 'make_invoice()')
    run(cli+['project',w,facts,w/'out',*(f'--native-model={name}' for name in exports)])
    manifest = json.loads((w/'out/manifest.json').read_text())
    models = w/'out'/manifest['artifact_names']['units/native_models.hpp']
    units = [w/'out'/path for path in manifest['translation_units'] if path != 'entry.cpp']
    flags=['clang++','-std=c++23','-stdlib=libc++','-O3','-g0','-I',w,'-I',models.parent,
           '-I',repo/'runtime/generated/public']
    for actor in actors[:2]:
        run(flags+(['-DDIRECT'] if actor=='direct' else [])+['-fuse-ld=mold',here/'driver.cpp',
            *units,build/'libscpp_json.a',build/'libscpp_runtime.a','-o',w/actor])


def benchmark(w, output):
    jobs = []
    for width in widths:
        data = list(invoices(width))
        inputs = w/f'invoices-{width}.json'
        inputs.write_text(json.dumps(data))
        for index,name in enumerate(names):
            docs = [({'Id':d['Id']} if index==0 else {k:v for k,v in d.items()
                     if index==2 or k not in ('Items','RecipientIds')}) for d in data]
            if name == 'shallow':
                for doc in docs:
                    if doc['DeliveryNote'] is not None:
                        doc['DeliveryNote'] = {}
            lines = [json.dumps(d,separators=(',',':')) for d in docs]
            size = sum(len(s.encode()) for s in lines)
            expected = '\n'.join(lines)+'\n'
            for actor in actors:
                cmd = ([actor,here/('other.js' if actor=='node' else 'other.php'),inputs,str(index)]
                       if actor in ('node','php') else [w/actor,str(index),str(width)])
                if run(cmd+['0']) != expected:
                    raise ValueError(f'byte mismatch: {width} {name} {actor}')
                repeats = min(256,max(8,8_000_000//size))
                jobs.append((cmd,width,name,actor,size,repeats))
    print('All documents matched for every shape, width and encoder.',flush=True)
    with output.open('w') as stream:
        writer = csv.writer(stream,lineterminator='\n')
        writer.writerow(['round','items','selector','actor','invoices','bytes','seconds','MB_s'])
        for trial in range(7):
            offset = trial*11 % len(jobs)
            for cmd,width,name,actor,size,repeats in jobs[offset:]+jobs[:offset]:
                seconds, count = run(cmd+[str(repeats)]).split()
                assert int(count) == repeats*size
                writer.writerow([trial+1,width,name,actor,256*repeats,count,seconds,
                                 round(int(count)/float(seconds)/1e6,3)])
            stream.flush()
            print('round',trial+1,flush=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        work = Path(tmp)
        compile_actors(work)
        benchmark(work,Path(sys.argv[1]))
