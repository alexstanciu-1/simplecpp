"""Shared form parser inputs and ordered mixed-table observation."""

import json


walk = """
function dump_query(mixed $table): void {
    echo "[";
    foreach ($table as $key => $value) {
        if (is_int($key)) {echo "i",(int)$key;} else {echo "s",bin2hex((string)$key);}
        echo ":";
        if (is_array($value)) {dump_query($value);} else {echo bin2hex((string)$value);}
        echo ";";
    }
    echo "]";
}
"""
queries = [
    '', 'a=1&b=2&a=3', 'a[]=1&a[]=2', 'a=one&a[]=two', 'a[]=one&a=two',
    'a[x]=1&a[x][]=2&a[y]=3', 'a[4]=v&a[]=w&a[k]=s&a[0]=z',
    '+a.b=1&a+b=2&a_b=3&a[b.c]=2&a[d+e]=3', 'a%5Bx%5D=v&a[b]tail=w&bad[k=x',
    'n%00foo=hi&v=a%00b&=gone&bare&bad=%2g%&v2=a+b%2B', 'a=1\0&b=2',
    '0=a&01=b&%2B1=c&-0=d&9223372036854775808=e&2147483647=f',
    'a[ ]=v&a[  ]=w&a[0][bad=y&[]ignored=1',
    '..Host-x=no&__Host-x=yes&a[__Secure-x]=no',
]
queries += ['keep=ok&a[old]=1&a' + '[x]' * depth + '=v&tail=yes' for depth in (63, 64, 65)]
queries += ['a=old&a' + '[]' * 65 + '=v&a[new]=ok']
queries += ['&&'.join(['a=1'] * n + ['b=last']) for n in (999, 1000)]
queries += ['&'.join(['=ignored'] * 1000 + ['later=omitted'])]
body = '$out=["before"=>"original"];\n'
for q in queries:
    body += 'parse_str(' + json.dumps(q).replace(r'\u0000', r'\0') + ',$out); dump_query($out); echo "\\n";\n'
