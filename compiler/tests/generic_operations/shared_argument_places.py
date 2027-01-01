"""Check fixed scalar snapshots and aliasing at a shared function boundary."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


def arguments(kind, initial, changed):
    module = 'runtime-numeric' if kind == 'int16' else ''
    setup = f'$n {kind}={initial};'
    yield from comparisons('value', '', [
        Probe('value_' + kind, '$x+=1; return $x;', f'{changed}|{initial}', extra_module=module),
    ], parameters=f'T $z,{kind} $x', result=kind,
       main=setup + 'echo probe<int>(2,$n),"|",$n;')
    # The value argument freezes the old scalar; both references must see the write.
    yield from comparisons('alias', '', [
        Probe('alias_' + kind, '$write+=1; echo $copy,"|"; return $read;',
              f'{initial}|{changed}|{changed}', extra_module=module),
    ], parameters=f'T $z,{kind} $copy,const {kind} &$read,{kind} &$write', result=kind,
       main=setup + 'echo probe<int>(2,$n,$n,$n),"|",$n;')
    # Matching concrete types must keep a live alias across the symbolic boundary.
    if kind != 'float':
        for name, parameters in [
            ('symbolic_writer', f'T &$write,const {kind} &$read'),
            ('fixed_writer', f'{kind} &$write,const T &$read'),
        ]:
            yield from comparisons('mixed', '', [
                Probe(name + '_' + kind, '$write+=1; return (int)$read;',
                      f'{changed}|{changed}', extra_module=module),
            ], parameters=parameters, type_arguments=(kind,),
               main=setup + f'echo probe<{kind}>($n,$n),"|",$n;')
    yield from comparisons('temporary', f'function make():{kind} {{echo "M"; return {initial};}} ', [
        Probe('temporary_' + kind, 'return $read;', '', extra_module=module,
              source_error='Reference argument requires stable variable storage'),
    ], parameters=f'T $z,const {kind} &$read', result=kind, arguments='2,make()')


CASES = tuple(case for kind, initial, changed in [
    ('int', 41, 42), ('byte', 240, 241), ('int16', -1, 0), ('float', 3.5, 4.5),
] for case in arguments(kind, initial, changed) if case.mode != 'explicit')


if __name__ == '__main__':
    main(CASES, probe_only=True)
