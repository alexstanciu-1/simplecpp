"""Probe control transfers, short circuit effects and primitive owner lifetimes on both backends."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, runtime = sys.argv[1:]
root = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    counter = work / 'release-count'
    subprocess.run([clang, '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    root / 'compiler/tests/llvm_integer_owner_lifetime.cpp', runtime, '-o', counter], check=True)
    subprocess.run([counter], check=True)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}}}))
    main = app / 'main.phs'
    main.write_text('''$original shared<int> = make_shared(5);
$watch weak<int> = weak($original);
$original = null;
echo visit($watch, 0), visit($watch, 2), visit($watch, 3), visit($watch, 4);
$remaining shared<int> = lock($watch);
if (isset($remaining)) { return 94; }
if (false && side(1)) { return 95; }
if (true || side(2)) { echo "a"; }
if (true && side(3)) { echo "b"; }
if (false || side(4)) { echo "c"; }
return 0;
''')
    (app / 'provider.phs').write_text('''function side(int $id): int { echo $id; return 1; }
function visit(weak<int> &$watch, int $stop): int {
    $i int = 0;
    while ($i < $stop) {
        $prior shared<int> = lock($watch);
        if (isset($prior)) { return 93; }
        $reservation shared<int> = make_shared($i);
        $watch = weak($reservation);
        $i = $i + 1;
        if ($i === 1) { continue; }
        elseif ($i === 3 && $stop === 3) { break; }
        elseif ($i === 4) { return 4; }
    }
    return $i;
}
''')
    def both(expected, error=b'', status=0):
        ir = work / 'ir'
        cpp = work / 'cpp'
        for backend in ['llvm', 'cpp']:
            if backend == 'llvm':
                command = ['llvm', 'project', app, facts, ir]
            else:
                command = ['project', app, facts, cpp, '--force']
            subprocess.run([php, root / 'compiler/main.php', *command], check=True, stdout=subprocess.DEVNULL)
            if backend == 'llvm':
                inputs = list(ir.glob('*.ll'))
            else:
                manifest = json.loads((cpp / 'manifest.json').read_text())
                inputs = [cpp / unit for unit in manifest['translation_units']]
            exe = work / backend / 'probe' if backend == 'cpp' else work / 'llvm-probe'
            subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-I', root / 'runtime/generated/public',
                            *inputs, runtime, '-o', exe], check=True)
            result = subprocess.run([exe], capture_output=True)
            assert (result.stdout, result.stderr, result.returncode) == (expected, error, status), result
    both(b'0234a3b4c')
    # Stay inside the signed arithmetic domain at both boundaries.
    main.write_text('echo 9223372036854775806 + 1, ",", (0 - 9223372036854775807) - 1; return 0;')
    both(b'9223372036854775807,-9223372036854775808')
    tables = []
    for key_type, key in [('string', '"01"'), ('int64', '0 - 7'), ('uint32', '4294967295')]:
        table = f'$rates_{key_type}'
        index = f'$index_{key_type}'
        tables.append(f"""{index} {key_type} = {key};
{table} hash<int,{key_type}> = [];
if ({table}->has({index})) {{ return 1; }}
{table}[{index}] = 55;
{table}[{index}] = 0;
if (!{table}->has({index}) || count({table}) !== 1) {{ return 2; }}
echo {table}[{index}];
{table}->remove({index});
if ({table}->has({index}) || count({table}) !== 0) {{ return 3; }}
""")
    main.write_text('\n'.join(tables) + 'return 0;')
    both(b'000')
    # Exercise every published integer width through checked access and an empty default handle.
    checks = []
    for width in ['int8', 'uint8', 'int16', 'uint16', 'int32', 'uint32', 'int64', 'uint64']:
        initializer = 'stable_hash_string_u64("")' if width == 'uint64' else '7'
        checks.append(f"""$n_{width} {width} = {initializer};
$p_{width} unique<{width}> = make_unique($n_{width});
$q_{width} unique<{width}> = move($p_{width});
if ($p_{width} !== null) {{ return 90; }}
$s_{width} shared<{width}> = make_shared($q_{width}->get());
$s_{width}->set($n_{width});
echo $s_{width}->get();
""")
    main.write_text('$empty unique<int>; if (isset($empty)) { return 92; }' + '\n'.join(checks) + 'return 0;')
    both(b'7777777' + b'14695981039346656037')
    (app / 'transfer.phs').write_text('function transfer(unique<int> $p): unique<int> { return move($p); }')
    main.write_text('$u unique<int> = make_unique(7); $v unique<int> = transfer(move($u)); echo $v->get(); return 0;')
    both(b'7')
    for operation in ['get()', 'set(3)']:
        main.write_text(f'$u unique<int> = make_unique(1); $v unique<int> = move($u); $u->{operation}; return 0;')
        both(b'', b'ownership_empty_access\n', 1)
    main.write_text('$u unique<int> = make_unique(0); $v unique<int> = $u; return 0;')
    diagnostic = subprocess.run([php, root/'compiler/main.php', 'llvm', 'project', app, facts, work/'ir'], capture_output=True)
    assert diagnostic.returncode == 1 and b'move()' in diagnostic.stderr, diagnostic
