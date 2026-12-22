"""Production-positive boxed conversion, typed export and structural dump corpus."""


def corpus():
    inputs = {
        'integer': ('$v int=42;', '(int)$x'),
        'string': (r'$v string="a\0b";', '(string)$x'),
        'ints': ('$v vector<int> = [2,3];', '(int)$x[1]'),
        'strings': ('$v vector<string> = ["a","b"];', '(string)$x[1]'),
        'row': ('data struct Row { public int $n; } $v Row={n:42};', '(int)$x["n"]'),
        'packet': ('data struct Row { public vector<int> $n; } $v Row={n:[2,3]};', '(int)$x["n"][1]'),
    }
    for kind in ('mixed', 'dynamic'):
        for name, (source, read) in inputs.items():
            yield f'{kind}.{name}', source + f'$x {kind}=({kind})$v; echo {read};'
        yield kind+'.assign', f'$v {kind}=[1,2,3]; $x {kind}=({kind})$v; echo (int)$x[1];'
        yield kind+'.str', f'$v {kind}="hello"; $s string=$v; echo $s;'
        yield kind+'.dump', f'$v {kind}="hello"; var_dump($v);'
        yield f'json.{kind}.encode', f'$v {kind}=["n"=>42]; $s string=json_encode($v); echo $s;'
        decode = 'json_decode_mixed' if kind == 'mixed' else 'json_decode'
        yield f'json.{kind}.decode', f'$v {kind}={decode}(\'{{"n":42}}\'); echo (int)$v["n"];'
    for name in ('integer', 'string', 'ints', 'row', 'packet'):
        yield 'dump.'+name, inputs[name][0]+'var_dump($v);'
    yield 'dump.map', '$v hash<int,string> = ["x"=>3]; var_dump($v);'
