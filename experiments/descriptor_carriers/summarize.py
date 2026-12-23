"""Render median ns/kernel for the main comparisons from measure.py output."""
import csv
rows = list(csv.DictReader(open('medians.csv')))
arms = ['current-cpp','current-ir','current-visible','desc-cpp-visible','desc-ll-visible',
        'current-cpp-runtime','current-ir-runtime','desc-ll-runtime']
values = {(r['arm'],r['work']):float(r['ns']) for r in rows}
print('| Probe | C++ | LLVM | LLVM + helpers | Model C++ | Model IR | C++ + runtime | LLVM + runtime | Model IR + runtime |')
print('|---|'+'---:|'*len(arms))
for work in ('inline_box','nullable','optional_record','fallback','sentinel','success','errors','nested',
             'text_len','strong','implicit_box','observe','expire','shared_result','exclusive','consume'):
    print('|',work,'|', ' | '.join(f'{values[a,work]:.2f}' for a in arms),'|')
