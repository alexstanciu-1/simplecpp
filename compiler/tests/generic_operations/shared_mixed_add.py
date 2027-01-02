"""Check word addition followed by a checked return to the bound Integer type."""
from shared_cases import Case
from shared_comparisons import main


def cases():
    ordinary = '''
        function add_mixed(int $x,int $y):int {return $x+$y;}
        function add_narrow(int8 $x,int $y):int8 {return $x+$y;}
    '''
    generic = 'function add_mixed<T>(T $x,int $y):T where T:Integer {return $x+$y;}'
    for mode, declaration in [('ordinary', ordinary), ('shared', generic),
                              ('explicit', '#[Specialize]\n' + generic)]:
        wide = 'add_mixed' if mode == 'ordinary' else 'add_mixed<int>'
        narrow = 'add_narrow' if mode == 'ordinary' else 'add_mixed<int8>'
        # The second argument need not fit int8. Only the sum is narrowed.
        prefix = f'echo {wide}(125,3),"|",{narrow}((int8)-1,128),"|";'
        for name, tail, fault in [
            ('success', '', None),
            ('overflow', f'echo {narrow}((int8)125,3);', 'integer_cast_out_of_range'),
        ]:
            yield Case('mixed_add', name, mode, declaration + prefix + tail + 'return 8;', '128|127|',
                       extra_module='runtime-numeric', function='add_mixed', specializations=2,
                       runtime_fault=fault)


if __name__ == '__main__':
    main(tuple(cases()), probe_only=True)
