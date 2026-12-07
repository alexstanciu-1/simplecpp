"""Compare the compiled PHP-flavor expander with the inspection emitter byte for byte."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from translated_preparation_recovery import ROOT, fresh_build, measure


def verify(work):
    files = {
        'units/a.hpp': '#pragma once\n#include "b.hpp"\n#include "shared-0.hpp"\nA',
        'units/b.hpp': '#include "a.hpp"\nB\n',
        'units/shared-0.hpp': 'S\n',
        'units/empty.hpp': '',
        'units/odd.hpp': 'pre#pragma once\npost\n#pragma once\r\n',
        'units/.hpp': 'invalid empty stem',
    }
    roots = [
        '#include "a.hpp"\n#include "shared-0.hpp"\n#include "a.hpp"\n',
        '#pragma once\n#include "unknown.hpp"\n#include "empty.hpp"',
        '#include "b.hpp"\n#include "odd.hpp"',
        ' #include "a.hpp"\n#include "a.hpp" \n#include "a.hpp"\r\n#include "sub/a.hpp"\n#include ".hpp"\n',
        '', 'plain\n', '#include "a.hpp"',
    ]
    oracle = r'''
require 'compiler/boot.php';
$inline = new ReflectionMethod(scpp\compiler\Cpp_Emitter::class, 'inline_headers');
[$files, $roots] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($roots as $root) { $text = $inline->invoke(null, $root, $files); echo strlen($text), "\n", $text; }
'''
    expected = subprocess.run(['php', '-r', oracle], cwd=ROOT, input=json.dumps([files, roots]).encode(),
                              stdout=subprocess.PIPE, check=True).stdout
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    shutil.copy(ROOT/'compiler/examples/header_expansion/inline_headers.phs', app)
    source = ['$files hash<string,string> = [];']
    for path, body in files.items():
        source.append(f'$files[{json.dumps(path)}] = {json.dumps(body)};')
    for i, root in enumerate(roots):
        source.append(f'$root{i} = {json.dumps(root)}; $out{i} = inline_headers($root{i}, $files);')
        source.append(f'echo strlen($out{i}), "\\n", $out{i};')
    (app/'main.phs').write_text('\n'.join(source + ['return 8;']))
    generated = work/'generated'
    result = fresh_build(app, generated)
    assert 'error' not in result, result
    measure(generated, work/'native', expected)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-header-expansion-') as directory:
        verify(Path(directory))
