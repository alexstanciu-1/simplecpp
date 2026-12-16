"""Retained joined-worker admission versus full program preparation on the same files."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import ROOT, artifacts, invoke, service
from extends_native import source_edit
from application_vectors_native import measure

SAFE = 'function leaf():int {return 7;}'
UNSAFE = 'function leaf():int {return $counter;}'
DIRECT = 'function worker(segment<int> $s):int {return relay();}'
NAMED = 'function batch(vector<int> &$v):vector<int> {return mt_join(worker(segment($v,0,1)));}'
INLINE = '''function batch(vector<int> &$v):vector<int> {
    return parallel { job(each: $i in 0 ..< 1, write: $s=segment($v,$i,1), value: $n=$i) {return relay();} };
}'''


def verify(work, facts, native):
    app, out = work/'app', work/'resident'
    app.mkdir()
    (app/'module.json').write_text('{}')
    for name, text in [('main', 'return 0;'), ('counter', 'global $counter int=2;'), ('leaf', SAFE),
                       ('relay', 'function relay():int {return leaf();}'), ('worker', DIRECT)]:
        source_edit(app/(name+'.phs'), text)
    resident = service(app, out)

    # Keep PHP startup outside the matrix; every oracle request uses full program preparation.
    oracle = subprocess.Popen(['php', '-r', r'''
require 'compiler/boot.php';
while (fgets(STDIN) !== false) {
    try {
        (new scpp\compiler\Project_Compiler())->run($argv[1], $argv[2], $argv[3], true);
        echo "null\n";
    } catch (scpp\compiler\diagnostic|scpp\compiler\diagnostic_group $error) {
        echo json_encode($error->getMessage(), JSON_THROW_ON_ERROR), "\n";
    }
    fflush(STDOUT);
}
''', app, facts, work/'fresh'], cwd=ROOT, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)

    def check(name=None, source=None, error=None, noop=False):
        if name:
            path = app/(name if '.' in name else name+'.phs')
            if source is None:
                path.unlink()
            else:
                source_edit(path, source)
        before = artifacts(out)
        manifest = out/'manifest.json'
        previous = manifest.read_bytes() if manifest.exists() else None
        actual = invoke(resident)
        fresh = work/'fresh'
        oracle.stdin.write('run\n')
        oracle.stdin.flush()
        diagnostic = json.loads(oracle.stdout.readline())
        if error:
            assert error in actual.get('error', '') and diagnostic == actual['error'], (actual, diagnostic)
            assert artifacts(out) == before and manifest.read_bytes() == previous
        else:
            assert 'error' not in actual and diagnostic is None, (actual, diagnostic)
            assert artifacts(out) == artifacts(fresh)
            if noop:
                assert actual['preparation']['prepared'] == 0 and not actual['emitted_sources'], actual

    try:
        # Keep the launch and worker unchanged. Change only a helper two calls below the worker.
        for batch in (NAMED, INLINE):
            check('batch', batch)
            check(noop=True)
            reason = 'MT safety: worker cannot access global or static storage'
            name, body = ('batch', INLINE) if batch == INLINE else ('worker', DIRECT)
            check(name, body.replace('return relay();', r'\$counter = 3; return relay();'), reason)
            check(name, body)
            for write in (r'\$counter = 3;', r'\$counter += 1;'):
                check('leaf', SAFE.replace('return', write + ' return'), reason)
            # Property updates are outside the worker traversal allowlist.
            check('leaf', SAFE.replace('return', r'++\$counter; return'), 'MT safety:')
            check('leaf', UNSAFE, reason)
            check(error=reason)
            check('leaf', SAFE)
            check(noop=True)
        check('batch', INLINE.replace('value: $n=$i', 'value: $n=$v'),
              'Inline job value binding requires a numeric or boolean scalar')
        check('batch', INLINE)
        # Replacing a named worker with the same signature must resolve its current body.
        check('batch', NAMED)
        check('worker', DIRECT.replace('relay()', '$counter'), reason)
        check('worker', DIRECT)
        check('leaf', UNSAFE, reason)
        check('batch')  # Last launch retired; ordinary calls may now read the global.
        check(noop=True)
        check('batch', INLINE, reason)
        check('leaf', SAFE)
        check('second', NAMED.replace('batch(', 'anotherBatch('))
        check('worker', DIRECT.replace('relay()', '$counter'), reason)
        check('leaf', UNSAFE, reason)
        check('batch', INLINE + ' ', reason)  # Swap root registration order while both are unsafe.
        check('worker', DIRECT, reason)
        check('leaf', SAFE)
        check('main', '$v vector<int> = [2]; $a=batch($v); $b=anotherBatch($v); echo $a[0], $b[0]; return 8;')
        if native:
            measure(out, work/'native', b'77')
        for path, template in [('extra.cpp', 'int extra() {return VALUE;}'),
                               ('extra.js', 'function extra():int {return VALUE;}'),
                               ('extra.py', 'def extra() -> int:\n    return VALUE\n')]:
            check(path, template.replace('VALUE', '1'))
            check('leaf', 'function leaf():int {return extra();}')
            check(path, template.replace('VALUE', 'counter'), reason)
            check(path, template.replace('VALUE', '2'))
            check('leaf', SAFE)
            check(path)
    finally:
        resident.stdin.close()
        resident.wait()
        oracle.stdin.close()
        assert oracle.wait() == 0


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-resident-mt-') as directory:
        verify(Path(directory), Path(sys.argv[1]).resolve(), '--native' in sys.argv[2:])
