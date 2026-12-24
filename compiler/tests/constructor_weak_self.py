"""Cross-file constructor demand changes, native failure cleanup and ordinary-factory reuse."""
from pathlib import Path
from tempfile import TemporaryDirectory
import subprocess
import sys

from app_namespace_native import artifacts, invoke, service
from extends_native import source_edit
from structs_native import build

BASE = '''
class Base {
    public function __construct(Observer $child, int $number = 7) {
        OBSERVE
        if (lock($child->parent) !== null) { throw new Exception("base lock"); }
    }
}
'''
DERIVED = '''
class Derived extends Middle {
    public function __construct(Observer $child, bool $fail) {
        parent::__construct(number: 7, child: $child);
        if (lock($child->parent) !== null) { throw new Exception("derived lock"); }
        if ($fail) { throw new Exception("construction failed"); }
    }
}
class Inherited extends Base {}
'''
MAIN = '''
$default = new ImplicitBaseCall();
if (lock($default->observer) !== $default) { return 5; }
$c = new Observer();
$p = new Derived($c, false);
if (lock($c->parent) === $p) { echo "live"; }
$i ?Inherited = new Inherited($c);
if (lock($c->parent) === $i) { echo " inherited"; }
$prior = $c->parent;
$old = $p;
try { $p = new Derived($c, true); return 1; }
catch (Exception $error) { if ($error->get_message() !== "construction failed") { throw $error; } }
if (lock($c->parent) !== null) { return 2; }
$empty weak<Base>; $c->parent = $empty;
if ($p !== $old) { return 3; }
unset($i);
if (lock($prior) !== null) { return 4; }
return 8;
'''
with TemporaryDirectory() as temp:
    root = Path(temp)
    app = root / 'app'
    app.mkdir()
    out = root / 'out'
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    source_edit(app / 'observer.phs', 'class Observer { public weak<Base> $parent; }')
    source_edit(app / 'plain.phs', 'class Plain { public int $n; public function __construct(set:$n) {} } '
                                   'function ordinary(int $n): Plain { return new Plain($n); }')
    source_edit(app / 'defaults.phs', '''
        class DefaultBase {
            public weak<DefaultBase> $observer;
            public function __construct(int $unused = 4) { $this->observer = weak($this); }
        }
        class ImplicitBaseCall extends DefaultBase {
            public function __construct() {}
        }
    ''')
    source_edit(app / 'middle.phs', 'class Middle extends Base {}')
    source_edit(app / 'derived.phs', DERIVED)
    source_edit(app / 'main.phs', MAIN)
    process = service(app, out)
    try:
        for i, enabled in enumerate((False, True, False)):
            source_edit(app / 'base.phs', BASE.replace('OBSERVE', '$child->parent = weak($this);' if enabled else ''))
            result = invoke(process)
            assert 'error' not in result, result
            fresh = root / f'fresh-{i}'
            clean = service(app, fresh)
            try:
                assert 'error' not in invoke(clean)
            finally:
                clean.stdin.close()
                clean.wait()
            published = artifacts(out)
            assert published == artifacts(fresh), [k for k in published if published[k] != artifacts(fresh).get(k)]
            if i == 0:
                baseline = published
            plain = Path('units/app/plain.cpp')
            assert published[plain] == baseline[plain]
            factory = published[plain].split(b' fn_ordinary(', 1)[-1]
            assert factory.count(b'scpp_ir::own_record<r_Plain, nullptr, members_Plain, nullptr>') == 1
            assert b'scpp_ir::identify(' not in factory and b'scpp_ir::begin_construction(' not in factory
            if enabled:
                for unit in ('base', 'derived'):
                    assert 'app/' + unit + '.phs' in result['emitted_sources'], result
            if i == 2:
                assert published == baseline
            try:
                build(out, root / f'native-{i}', b'live inherited' if enabled else b'')
                if enabled and '--memcheck' in sys.argv:
                    checked = subprocess.run(['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=definite,indirect,possible',
                                    '--error-exitcode=99', root / f'native-{i}' / 'program'], check=False,
                                   capture_output=True)
                    assert checked.returncode == 8 and not checked.stderr, checked
            except subprocess.CalledProcessError as e:
                raise RuntimeError(e.stdout.decode() + e.stderr.decode()) from e
        source_edit(app / 'base.phs', BASE.replace('OBSERVE', '$leaked = $this;'))
        assert 'Copying this during construction is deferred' in invoke(process).get('error', '')
        assert artifacts(out) == baseline
        source_edit(app / 'base.phs', BASE.replace('OBSERVE', ''))
        assert 'error' not in invoke(process) and artifacts(out) == baseline
    finally:
        process.stdin.close()
        process.wait()
