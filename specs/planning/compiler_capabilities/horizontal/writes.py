"""Hold operation and payload constant while moving the destination."""
import sys
from audit import observe, write
from collections import Counter

numbers = ['=', '+=', '-=', '*=', '/=', '%=', '**=', '&=', '|=', '^=', '<<=', '>>=', '++', '--']
cases = []
for typ, initial, operators in [('int','4',numbers), ('?int','4',numbers), ('?byte','(byte)4',numbers),
                               ('float','4.0',numbers[:7]+numbers[-2:]), ('?float','4.0',numbers[:7]+numbers[-2:]),
                               ('string','"x"',['=','.=']), ('?string','"x"',['=','.='])]:
    extra = ['pre++','pre--'] if '++' in operators else []
    if typ.startswith('?'):
        extra.append('??=')
    for op in operators+extra:
        rhs = initial if op in ('=','??=') else ('"y"' if 'string' in typ else '2')
        for place in ['local','ref','inline','value','class','shared','unique','static','global']:
            slot = '$v' if place in ('local','ref') else 'A::$v' if place=='static' else '$a->v'
            if place == 'global':
                namespace = f'GlobalWrite{len(cases)}'
                slot = f'\\{namespace}\\$v'
            update = f'{slot}{op};' if op in ('++','--') else f'{slot} {op} {rhs};'
            if op.startswith('pre'):
                update = f'{op[3:]}{slot};'
            init = f'$v {typ} = {initial};'
            if place=='local':
                source = init+update
            elif place=='ref':
                source = f'function change({typ} &$v):void {{ {update} }} '+init+' change($v);'
            elif place in ('global', 'static'):
                initial_literal = '4' if typ == '?byte' else initial
                if place == 'global':
                    source = f'namespace {namespace}; global $v {typ} = {initial_literal}; '+update
                else:
                    source = f'class A {{ public static {typ} $v = {initial_literal}; }} '+update
            else:
                kind = 'class' if place in ('class','value') else 'struct'
                owner = 'A' if place in ('inline','class') else place+'<A>'
                source = f'{kind} A {{ public {typ} $v; }} $a {owner} = new A(); {slot} = {initial}; '+update
            cases.append(dict(case_id=f'{typ}.{place}.{op}', source=source, slot=slot, inspect='', place=place, typ=typ, op=op))
rows = []
for c, obs in zip(cases,observe(cases),strict=True):
    stage = next((k for k in ('parse','symbols','prepare','lower','cpp','llvm')
                  if obs.get(k) not in ('ok','emitted')), 'emitted')
    rows.append(dict(payload=c['typ'],place=c['place'],op=c['op'],stage=stage,
                     message=obs.get('message') or obs.get('cpp_message') or obs.get('llvm_message',''),
                     case_id=c['case_id']))
write('writes.tsv',rows)
print(Counter((r['payload'],r['stage']) for r in rows))

# Execute the admitted programs with one additional observation of the destination.
if __name__ == '__main__' and '--native' in sys.argv:
    from native import execute, oracle
    numbers_after = {'=':4, '??=':4, '+=':6, '-=':2, '*=':8, '/=':2, '%=':0, '**=':16,
                     '&=':0, '|=':6, '^=':6, '<<=':16, '>>=':1, '++':5, '--':3, 'pre++':5, 'pre--':3}
    live = []
    for c, row in zip(cases,rows,strict=True):
        if row['stage'] != 'emitted':
            continue
        slot, op, typ = c['slot'], c['op'], c['typ']
        expr = slot
        if typ.startswith('?'):
            missing = '"missing"' if typ=='?string' else '(byte)99' if typ=='?byte' else '99.0' if typ=='?float' else '99'
            expr = f'({slot} ?? {missing})'
        if typ=='?byte':
            expr = '(int)'+expr
        expected = ('xy' if op=='.=' else 'x') if 'string' in typ else str(numbers_after[op])
        live.append(dict(source=c['source']+f' echo {expr};', **oracle(c['case_id'],expected)))
    execute(live,'writes-native.tsv')
