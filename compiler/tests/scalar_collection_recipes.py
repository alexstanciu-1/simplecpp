"""Cross-file copies and indexed writes for admitted numeric application storage."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = ''
main = '$id uint32=4294967295;'
observed = b''
for index, (kind, initial, changed) in enumerate([
    ('int32', '-2147483648', '2147483647'), ('uint32', '4294967295', '0'),
    ('bool', 'false', 'true'), ('string', '"A\\0B"', '"Z"'),
]):
    for key, literal in [('int', '-1'), ('uint32', '$id'), ('string', '"k\\0x"')]:
        shape = f'hash<{kind},{key}>'
        name = f'copy{index}{key}'
        api += f'function {name}({shape} $rows):{shape} {{return $rows;}}'
        tag = f'h{index}{key}'
        main += f'${tag} {shape}=[{literal}=>{initial}];$copy{tag}={name}(${tag});'
        main += f'$copy{tag}[{literal}]={changed};echo ${tag}[{literal}],$copy{tag}[{literal}],";";'
        observed += [b'-21474836482147483647;', b'42949672950;', b'1;', b'A\0BZ;'][index]
main += """
    $signed vector<int32>=[-7,1];$unsigned vector<uint32>=[4294967295,2];
    foreach ($signed as &$item) {$item=(int32)9;}
    $unsigned[1]=(uint32)4;
    echo $signed[0],$signed[1],$unsigned[0],$unsigned[1];
    if (!isset($h3uint32[$id]) || isset($h3uint32[(uint32)1])) {return 93;}
"""
observed += b'9942949672954'
main += 'echo stamp();return 8;'
api += 'function stamp():int {return 1;}'
manifest = {'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'}
checks = {'rebuilt': {1: ['api'], 2: []}} if '--llvm' in sys.argv else {}
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': main, 'api': api}, [(None, None, observed + b'1'),
        ('api', api.replace('return 1;', 'return 2;'), observed + b'2'), (None, None, observed + b'2')],
        support_sources=manifest, **checks)
