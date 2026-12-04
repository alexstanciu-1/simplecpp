"""Generate self-contained LLVM modules from explicit function and layout dependencies."""
from dataclasses import dataclass
from collections import defaultdict
from pathlib import Path
import os

fields = 'id quantity price discount tax stock reserved reorder category status region day shipping credit weight flags'.split()
providers = 12
rules = 12


@dataclass
class Function:
    name: str
    unit: str
    arguments: str
    body: str
    dependencies: tuple = ()
    layout: bool = False

    def definition(self):
        return f'define i64 @{self.name}({self.arguments}) {{\n{self.body}\n}}\n'

    def declaration(self):
        types = ', '.join(part.split()[0] for part in self.arguments.split(', '))
        return f'declare i64 @{self.name}({types})\n'


def program(revision):
    # Revisions are cumulative. Signatures always come from the provider inventory.
    order = fields.copy()
    if revision >= 3:
        order.append('supplier_fee')
    if revision >= 4:
        order[1], order[5] = order[5], order[1]
    layout = '%InvoiceItem = type { ' + ', '.join('i64' for _ in order) + ' }\n'
    functions = {}
    def add(*args):
        f = Function(*args)
        functions[f.name] = f
    for channel in range(providers):
        unit = f'supplier_{channel}'
        for j in range(rules):
            name = f'{unit}_rule_{j}'
            changed = (channel == 0 and j == 0 and revision >= 1) or (1 <= channel <= 5 and j == 3 and revision >= 2)
            cap = 97 + 2*j
            body = f'  %tier = urem i64 %value, {cap}\n  %fee = mul i64 %tier, {2+channel}\n  %price = add i64 %fee, {17+j+int(changed)*11}'
            args = 'i64 %value'
            if revision >= 5 and channel == 0 and j == 0:
                args += ', i64 %extra'
                body += '\n  %adjusted = add i64 %price, %extra\n  ret i64 %adjusted'
            else:
                body += '\n  ret i64 %price'
            add(name, unit, args, body)
        # A method on InvoiceItem, with the receiver in the ordinary function ABI.
        fn = f'item_quote_{channel}'
        reads = [order.index(fields[(channel+i)%16]) for i in [0,1,7]]
        lines=[]
        for i,k in enumerate(reads):
            lines.extend([f'  %p{i} = getelementptr %InvoiceItem, ptr %item, i32 0, i32 {k}',
                          f'  %f{i} = load i64, ptr %p{i}'])
        lines.extend(['  %base = mul i64 %f0, %f1','  %start = add i64 %base, %f2','  ret i64 %start'])
        add(fn, unit, 'ptr %item', '\n'.join(lines), (), True)
        deps=[fn]+[f'{unit}_rule_{j}' for j in range(rules)]
        lines=[f'  %v0 = call i64 @{fn}(ptr %item)']
        for j,target in enumerate(deps[1:]):
            extra = ', i64 13' if (revision>=5 and channel==0 and j==0) else ''
            lines.extend([f'  %c{j} = call i64 @{target}(i64 %v{j}{extra})', f'  %v{j+1} = add i64 %v{j}, %c{j}'])
        lines.append(f'  ret i64 %v{rules}')
        add(unit+'_total',unit,'ptr %item','\n'.join(lines),tuple(deps))
    lines=['  %item = alloca %InvoiceItem, align 8','  %empty = icmp eq i64 %count, 0',
           '  br i1 %empty, label %zero, label %loop','zero:', '  ret i64 0','loop:',
           '  %i = phi i64 [0, %0], [%next, %loop]', '  %sum = phi i64 [0, %0], [%s12, %loop]']
    for k,name in enumerate(order):
        value=fields.index(name)+1 if name in fields else 101
        lines.extend([f'  %p{k} = getelementptr %InvoiceItem, ptr %item, i32 0, i32 {k}',
                      f'  %f{k} = add i64 %i, {value}',f'  store i64 %f{k}, ptr %p{k}'])
    prev='%sum'; deps=[]
    for j in range(providers):
        name=f'supplier_{j}_total';deps.append(name)
        lines.extend([f'  %c{j} = call i64 @{name}(ptr %item)',f'  %s{j+1} = add i64 {prev}, %c{j}']);prev=f'%s{j+1}'
    lines.extend(['  %next = add i64 %i, 1','  %end = icmp eq i64 %next, %count',
                  '  br i1 %end, label %done, label %loop','done:', '  ret i64 %s12'])
    add('invoice_batch','checkout','i64 %count','\n'.join(lines),tuple(deps),True)
    return functions,layout


def modules(revision, granularity):
    functions,layout=program(revision)
    groups=defaultdict(list)
    for f in functions.values():
        groups[f.unit if granularity=='unit' else f.name].append(f)
    for group,fs in groups.items():
        local={f.name for f in fs}
        imports=sorted({n for f in fs for n in f.dependencies} - local)
        sections=[layout] if any(f.layout for f in fs) else []
        sections.extend(functions[n].declaration() for n in imports)
        sections.extend(f.definition() for f in fs)
        yield group,'\n'.join(sections)


def oracle(revision,count):
    total=0
    for i in range(count):
        for ch in range(providers):
            val=(i+1+ch)*(i+1+(ch+1)%16)+i+1+(ch+7)%16
            for j in range(rules):
                change=(ch==0 and j==0 and revision>=1) or (1<=ch<=5 and j==3 and revision>=2)
                val+=val%(97+2*j)*(2+ch)+17+j+11*change+13*(revision>=5 and ch==0 and j==0)
            total+=val
    return total

def worker_limit():
    cpus = len(os.sched_getaffinity(0))
    quota = Path('/sys/fs/cgroup/cpu.max')
    if quota.exists():
        limit, period = quota.read_text().split()
        if limit != 'max':
            cpus = min(cpus, int(limit)//int(period))
    return max(1, 2*cpus//3)
