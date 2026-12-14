"""WSL scalar parity check and optional paired backend-only benchmark."""
import argparse
import json
import os
from pathlib import Path
import statistics
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/total.phs'
driver = root / 'compiler/tools/lowered_ir.php'
native = root / 'compiler/05_backend/emit_llvm/native'
llvm_helpers = (native / 'entry.cpp', native / 'packs.cpp')
modes = ('cpp', 'llvm')
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--call-guards', action='store_true', help='check rejected borrows and pack bounds')
parser.add_argument('--record-edits', action='store_true', help='compare emitted units after independent declaration edits')
parser.add_argument('--flow', action='store_true', help='verify control-flow dumps and both executables')
parser.add_argument('--flow-pack', action='store_true', help='check repeated scoped pack allocation across continue')
parser.add_argument('--flow-exhaust', action='store_true', help='verify lexical while-else exhaustion and break')
parser.add_argument('--comparison-chain-return', action='store_true', help='verify Python comparison-chain return values and effects')
parser.add_argument('--comparison-chain-numeric', action='store_true', help='verify float and mixed Python comparison chains')
parser.add_argument('--flow-guards', action='store_true', help='check escaping loop transfers, shadowing and skipped failures')
parser.add_argument('--verify-flow-batch', action='store_true', help='execute the control-flow benchmark workload')
parser.add_argument('--native-flow', action='store_true', help='measure native compilation, linking and execution on the flow batch')
parser.add_argument('--measure-flow', action='store_true', help='measure small and 128-function control-flow projects')
parser.add_argument('--records', action='store_true', help='verify cross-file Category 3 layouts and storage')
parser.add_argument('--measure-records', action='store_true', help='measure small and 128-function Category 3 projects')
parser.add_argument('--verify-records-batch', action='store_true', help='execute the Category 3 measurement batch')
parser.add_argument('--function-calls', action='store_true', help='check the two-unit Category 2 fixture')
parser.add_argument('--verify-calls-batch', action='store_true', help='compile and execute the Category 2 measurement batch')
parser.add_argument('--measure-calls', action='store_true', help='measure prepared-to-output cost of a 128-function batch')
parser.add_argument('--cross-reference', action='store_true', help='link independently compiled reference caller and provider')
parser.add_argument('--reference-return', action='store_true', help='exercise writable i64 results')
parser.add_argument('--vector-reference-return', action='store_true', help='verify writable vector aliases and copy controls')
parser.add_argument('--reference', action='store_true', help='exercise writable i64 parameters')
parser.add_argument('--mutable', action='store_true', help='exercise scalar slot operations')
parser.add_argument('--minimum-int64', action='store_true', help='verify the signed int64 literal boundary')
parser.add_argument('--benchmark', action='store_true')
args = parser.parse_args()
env = {**os.environ, 'XDEBUG_MODE': 'off'}


def emit(mode, source, output):
    result = subprocess.run([args.php, driver, mode, source, output], capture_output=True, env=env)
    if result.returncode:
        raise RuntimeError(result.stderr.decode())
    return json.loads(result.stdout)


def compare(work, source, exits, native_helpers=llvm_helpers):
    for mode in modes:
        output = work / (mode + ('.ll' if mode == 'llvm' else '.cpp'))
        emit(mode, source, output)
        exe = work / mode
        subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++',
                        '-I', root / 'runtime/generated/public', output,
                        *(native_helpers if mode == 'llvm' else ()),
                        *(work.glob('llvm.ll.bindings.cpp') if mode == 'llvm' else []), args.archive, '-o', exe], check=True)
        for i, expected in enumerate(exits):
            run = subprocess.run([exe, *['arg'] * i], capture_output=True)
            observed = (run.returncode, run.stdout, run.stderr)
            assert observed == expected, (mode, observed, expected)


def compare_project(work, project, exits, stdout=b''):
    for mode in modes:
        out = work / mode
        emit(mode, project, out)
        if mode == 'llvm' and args.cross_reference:
            assert 'declare ptr @fn_select_slot(ptr' in (out / 'main.ll').read_text()
        sources = sorted(out.rglob('*.cpp')) if mode != 'llvm' else sorted(out.glob('*.ll'))
        assert len(sources) == len(list(project.glob('*.phs'))), sources
        if mode == 'llvm':
            if args.vector_reference_return:
                for unit in sources:
                    subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
                provider = (out / 'provider.ll').read_text()
                selector = provider.split('define ptr @fn_select_vector(ptr %p0) {', 1)[1].split('}', 1)[0].strip()
                assert selector == 'ret ptr %p0', selector
                main = (out / 'main.ll').read_text()
                alias = main.split('define i64 @fn_write_through(', 1)[1].split('}', 1)[0]
                assert 'call ptr @fn_select_vector(ptr %p0)' in alias and '@scpp_vec_copy' not in alias, alias
            sources.extend(llvm_helpers)
            if args.vector_reference_return:
                sources.append(native / 'cleanup.cpp')
        elif args.vector_reference_return:
            assert 'scpp::vector_int64& fn_select_vector(' in (out / 'provider.cpp').read_text()
        objects = []
        for i, unit in enumerate(sources):
            target = out / f'unit{i}.o'
            subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++',
                            '-I', root / 'runtime/generated/public', '-c', unit, '-o', target], check=True)
            objects.append(target)
        exe = out / 'app'
        subprocess.run([args.clang, '-stdlib=libc++', *objects, args.archive, '-o', exe], check=True)
        for i, expected in enumerate(exits):
            run = subprocess.run([exe, *['arg'] * i], capture_output=True)
            assert (run.returncode, run.stdout, run.stderr) == (expected, stdout, b''), (mode, run)


def benchmark(work, source):
    rows = {mode: [] for mode in modes}
    for i in range(10):
        for mode in modes if i % 2 == 0 else reversed(modes):
            row = emit(mode, source, work / ('measured-' + mode))
            if i:
                rows[mode].append(row)
    medians = {mode: {key: statistics.median(row[key] for row in samples)
                      for key in samples[0]} for mode, samples in rows.items()}
    print(source.name, json.dumps(medians))


with tempfile.TemporaryDirectory(prefix='scpp-lowered-ir-') as tmp:
    work = Path(tmp)
    if args.minimum_int64:
        compare(work, fixture.with_name('minimum_int64.phs'), [(0, b'', b'')])
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', work / 'llvm.ll'], check=True)
        invalid = work / 'overflow.phs'
        for expression in ('9223372036854775808', '+9223372036854775808', '-9223372036854775809',
                           '-(9223372036854775808)', '-9223372036854775808 ** 2'):
            invalid.write_text(f'echo {expression};\n')
            for mode in modes:
                rejected = subprocess.run([args.php, driver, mode, invalid, work / 'overflow.out'],
                                          capture_output=True, env=env)
                assert rejected.returncode == 1 and b'Integer literal is outside int64 range' in rejected.stderr, (
                    mode, expression, rejected)
        raise SystemExit(0)
    if args.flow_pack:
        source = fixture.with_name('flow_pack.phs')
        compare(work, source, [(17, b'', b'')])
        ir = (work / 'llvm.ll').read_text()
        assert ir.count('call ptr @llvm.stacksave()') == 1
        assert 'call void @llvm.stackrestore(ptr' in ir
        raise SystemExit(0)
    if args.flow_exhaust:
        compare(work, fixture.with_name('flow_exhaust.py'), [(25, b'', b'')])
        raise SystemExit(0)
    if args.comparison_chain_return or args.comparison_chain_numeric:
        source = 'comparison_chain_numeric.py' if args.comparison_chain_numeric else 'comparison_chain_return.py'
        compare(work, fixture.with_name(source), [(0, b'', b'')],
                (native / 'entry.cpp', native / 'owners.cpp'))
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', work / 'llvm.ll'], check=True)
        raise SystemExit(0)
    if args.flow_guards:
        compare(work, fixture.with_name('flow_guard.phs'),
                [(7, b'', b''), (7, b'', b''), (1, b'', b'sequence_index_out_of_range\n'), (8, b'', b'')])
        raise SystemExit(0)
    if args.flow or args.measure_flow or args.verify_flow_batch or args.native_flow:
        original = fixture.with_name('flow')
        if args.flow:
            dump = work / 'dump'
            emit('dump', original, dump)
            for name in ('main.ir', 'provider.ir'):
                assert (dump / name).read_bytes() == (original / name).read_bytes(), name
            compare_project(work, original, (12, 9, 19, 16, 21, 27, 27, 87))
            provider = (work / 'cpp/provider.cpp').read_text()
            assert 'p0 = (p0 + INT64_C(1));\n    return p0;' in provider
            assert 'if (s2 == INT64_C(1) || (s2 == INT64_C(3) && fn_step(p1) > INT64_C(0)))' in provider
            raise SystemExit(0)
        project = work / 'flow-128'
        project.mkdir()
        for unit in range(8):
            bodies = []
            for n in range(unit * 16, (unit + 1) * 16):
                tail = f'round{n + 1}($key,$sum)' if n < 127 else '$sum'
                bodies.append(f'function round{n}(int $key,int $sum):int {{'
                              'for ($i=0;$i<3;$i++) {if ($i===1 && $key>1) {continue;}'
                              'if ($key===3) {break;} $sum+=$i;}'
                              f'if ($sum>100) {{$sum=3;}} return {tail};}}')
            (project / f'batch{unit}.phs').write_text('\n'.join(bodies))
        (project / 'main.phs').write_text('return round0(cli_argc(),3);')
        if args.native_flow:
            from lowered_ir_native_phases import measure
            measure(project, work, modes, emit, args.clang, args.archive, root, llvm_helpers)
        elif args.measure_flow:
            benchmark(work, original)
            benchmark(work, project)
        else:
            compare_project(work, project, (90, 63, 3))
        raise SystemExit(0)
    if args.record_edits:
        original = fixture.with_name('records')
        project = work / 'source'
        project.mkdir()
        for path in original.glob('*.phs'):
            (project / path.name).write_bytes(path.read_bytes())
        model = project / 'model.phs'
        text = model.read_text()
        for mode, ext in [('cpp', '*.cpp'), ('llvm', '*.ll')]:
            out = work / mode
            model.write_text(text)
            emit(mode, project, out)
            baseline = {path.stem: path.read_bytes() for path in out.glob(ext)}
            for old, new, affected in [
                ('private int $hidden = 1;', 'public int $extra; private int $hidden = 1;', {'main', 'pricing'}),
                ('case Issued = 5;', 'case Issued = 6;', {'main'}),
                ('$seed int = 3;', '$seed int = 4;', {'model'}),
            ]:
                assert old in text
                model.write_text(text.replace(old, new))
                emit(mode, project, out)
                assert {p.stem for p in out.glob(ext) if baseline[p.stem] != p.read_bytes()} == affected, (mode, old)
            model.write_text(text)
            emit(mode, project, out)
            assert baseline == {p.stem: p.read_bytes() for p in out.glob(ext)}
        raise SystemExit(0)
    if args.records or args.measure_records or args.verify_records_batch:
        original = fixture.with_name('records')
        if args.records:
            dump = work / 'dump'
            emit('dump', original, dump)
            for path in original.glob('*.ir'):
                assert (dump / path.name).read_bytes() == path.read_bytes(), path
            compare_project(work, original, (180, 104, 28))
            raise SystemExit(0)
        project = work / 'records-128'
        project.mkdir()
        (project / 'model.phs').write_bytes((original / 'model.phs').read_bytes())
        imports = 'use Billing\\Invoice;use Billing\\Status;use const Billing\\RATE;'
        for unit in range(8):
            bodies = []
            for n in range(unit * 16, (unit + 1) * 16):
                tail = f'price{n + 1}($v)' if n < 127 else '$v'
                bodies.append(f'function price{n}(int $v):int {{'
                              '$invoice Invoice={line:{units:$v}};$copy Invoice=$invoice;'
                              '$copy->line->status=Status::Issued;'
                              'Invoice::$serial=enum_value($copy->line->status)*RATE;'
                              f'$v=$invoice->line->units;return {tail};}}')
            (project / f'batch{unit}.phs').write_text(imports + '\n'.join(bodies))
        (project / 'main.phs').write_text(imports + '$total=price0(cli_argc());return $total*Invoice::serial();')
        if args.measure_records:
            benchmark(work, original)
            benchmark(work, project)
        else:
            compare_project(work, project, (10, 20, 30))
        raise SystemExit(0)
    if args.call_guards:
        source = work / 'checked.phs'
        source.write_text('function first(int ...$xs):int {return $xs[cli_argc()];}return first(4,8);')
        compare(work, source, [(8, b'', b''), (1, b'', b'sequence_index_out_of_range\n')])
        for code, diagnostic in [
            ('function bad(const int &$v):void {$a =& $v;$a=2;}', b'read-only reference'),
            ('function &bad(const int &$v,int &$w):int {return $v;}', b'originate'),
            ('function bad(int &...$items):void {$items[0]=4;}', b'read-only variadic pack'),
            ('function f(const int &$v):int{return $v;} f(1);', b'stable variable storage'),
        ]:
            source.write_text(code + ' return 0;')
            for mode in modes:
                result = subprocess.run([args.php, driver, mode, source, work / 'invalid'], env=env, capture_output=True)
                assert result.returncode and diagnostic in result.stderr and not (work / 'invalid').exists(), result
        raise SystemExit(0)
    if args.measure_calls or args.verify_calls_batch:
        project = work / 'function-calls-128'
        project.mkdir()
        original = fixture.with_name('function_calls')
        (project / 'provider.phs').write_text((original / 'provider.phs').read_text())
        for unit in range(8):
            bodies = []
            for n in range(unit * 16, (unit + 1) * 16):
                tail = f'round{n+1}($v)' if n < 127 else '$v'
                bodies.append(f'function round{n}(int &$v):int {{'
                              f'$n=observe(view:$v,writer:$v);change($v,pick(first:$n));'
                              f'$v=use_pack($v,$n);return {tail};}}')
            (project / f'batch{unit}.phs').write_text('\n'.join(bodies))
        (project / 'main.phs').write_text('$v=cli_argc();return round0($v);')
        if args.verify_calls_batch:
            compare_project(work, project, (10, 10, 10))
        else:
            benchmark(work, original)
            benchmark(work, project)
        raise SystemExit(0)
    if args.cross_reference or args.function_calls:
        project = fixture.with_name('function_calls' if args.function_calls else 'cross_reference')
        dump = work / 'dump'
        emit('dump', project, dump)
        for name in ('main.ir', 'provider.ir'):
            assert (dump / name).read_bytes() == (project / name).read_bytes()
        compare_project(work, project, (180, 104, 28) if args.function_calls else (3, 6, 9))
        if args.benchmark:
            benchmark(work, project)
        raise SystemExit(0)
    if args.vector_reference_return:
        project = fixture.with_name('vector_reference_return')
        compare_project(work, project, (0,), b'42|42:2:73|42:51|42:61|changed')
        invalid = work / 'vector_escape.phs'
        invalid.write_text("""function &escape(vector<int> &$slot): vector<int> {
            $local vector<int> = [17]; return $local;
        }
        return 0;""")
        for mode in modes:
            output = work / ('invalid-' + mode)
            run = subprocess.run([args.php, driver, mode, invalid, output], capture_output=True, env=env)
            assert run.returncode and b'Reference return must originate' in run.stderr and not output.exists(), run
        raise SystemExit(0)
    if args.reference_return:
        source = fixture.with_name('reference_return.phs')
        emit('dump', source, work / 'dump')
        assert (work / 'dump').read_text() == source.with_suffix('.ir').read_text()
        compare(work, source, [(3, b'', b''), (6, b'', b''), (9, b'', b'')])
        forward = work / 'forward.phs'
        forward.write_text("""function &leaf(int &$v):int {$v=$v*2; return $v;}
            function &forward(int &$v):int {$a =& $v; return leaf($a);}
            $v=cli_argc(); $saved=forward($v); $a =& forward($v);
            $a=$a*3; return $saved*$v;""")
        compare(work, forward, [(24, b'', b''), (96, b'', b''), (216, b'', b'')])
        invalid = work / 'escape.phs'
        invalid.write_text(source.read_text().replace('return $slot;', '$copy=$slot; return $copy;'))
        for mode in modes:
            output = work / 'invalid'
            run = subprocess.run([args.php, driver, mode, invalid, output], capture_output=True, env=env)
            assert run.returncode and b'Reference return must originate' in run.stderr and not output.exists(), run
        if args.benchmark:
            batch = work / 'reference-return-batch.phs'
            text = ['$v=cli_argc(); $a =& select0($v); $a=$a*3; return $v;']
            for i in range(128):
                result = f'select{i + 1}($v)' if i < 127 else '$v'
                text.append(f'function &select{i}(int &$v):int {{return {result};}}')
            batch.write_text('\n'.join(text))
            compare(work, batch, [(3, b'', b''), (6, b'', b''), (9, b'', b'')])
            for measured in (source, batch):
                benchmark(work, measured)
        raise SystemExit(0)
    if args.reference:
        reference = fixture.with_name('reference.phs')
        emit('dump', reference, work / 'dump')
        assert (work / 'dump').read_text() == reference.with_suffix('.ir').read_text()
        compare(work, reference, [(3, b'', b''), (6, b'', b''), (9, b'', b'')])
        alias = work / 'alias.phs'
        alias.write_text("""function replace(int &$a,int &$b):int {$a=3; $b=$b*2; return $a;}
            function forward(int &$v):int {return replace($v,$v);}
            function product(int $before,int $after):int {return $before*$after;}
            function isolated(int $v):int {return forward($v);}
            $v=cli_argc(); isolated($v);
            $result=product($v,forward($v)); return $result*$v;""")
        compare(work, alias, [(36, b'', b''), (72, b'', b''), (108, b'', b'')])
        invalid = work / 'literal.phs'
        invalid.write_text(reference.read_text().replace('triple($quantity);', 'triple(5);'))
        for mode in modes:
            output = work / 'invalid'
            run = subprocess.run([args.php, driver, mode, invalid, output], capture_output=True, env=env)
            assert run.returncode and b'reference' in run.stderr.lower() and not output.exists(), run
        if args.benchmark:
            batch = work / 'reference-batch.phs'
            text = ['$v=cli_argc(); update0($v,1); return $v;']
            for i in range(128):
                tail = f'update{i + 1}($v,1);' if i < 127 else '$v=$v*3;'
                text.append(f'function update{i}(int &$v,int $factor):int '
                            f'{{$v=$v*$factor;{tail}return 7;}}')
            batch.write_text('\n'.join(text))
            compare(work, batch, [(3, b'', b''), (6, b'', b''), (9, b'', b'')])
            for source in (reference, batch):
                benchmark(work, source)
        raise SystemExit(0)
    if args.mutable:
        mutable = fixture.with_name('mutable.phs')
        emit('dump', mutable, work / 'dump')
        assert (work / 'dump').read_text() == mutable.with_suffix('.ir').read_text()
        compare(work, mutable, [(3, b'', b''), (12, b'', b''), (27, b'', b'')])
        repeated = work / 'repeated.phs'
        repeated.write_text("""function replace(int $x):int {
            $saved=$x; $x=2; $x=$saved*$x; $x=$x; return $x;
        }
        $input=cli_argc(); $result=replace($input); $input=$input*$result; return $input;""")
        compare(work, repeated, [(2, b'', b''), (8, b'', b''), (18, b'', b'')])
        if args.benchmark:
            batch = work / 'mutable-batch.phs'
            text = ['return price0(cli_argc(), 1);']
            for i in range(128):
                result = f'price{i + 1}($price, $before)' if i < 127 else '$before*$price'
                text.append(f'function price{i}(int $q, int $p):int '
                            f'{{$price=$p;$before=$price;$price=$price*$q;return {result};}}')
            batch.write_text('\n'.join(text))
            compare(work, batch, [(1, b'', b''), (2, b'', b''), (3, b'', b'')])
            for source in (mutable, batch):
                benchmark(work, source)
        raise SystemExit(0)
    emit('dump', fixture, work / 'dump')
    assert (work / 'dump').read_text() == (fixture.with_suffix('.ir')).read_text()
    compare(work, fixture, [(7, b'', b''), (14, b'', b''), (21, b'', b'')])
    checked = work / 'checked.phs'
    checked.write_text(fixture.read_text().replace('(), 7', '(), 2147483647'))
    compare(work, checked, [(255, b'', b''), (1, b'', b'Entry return is outside native int range\n')])
    rejected = work / 'unsupported.phs'
    remainder = work / 'remainder.phs'
    remainder.write_text('return cli_argc() % 3;')
    compare(work, remainder, [(1, b'', b''), (2, b'', b''), (0, b'', b'')])
    # Multi-parameter generator frames currently admit integer captures.
    rejected.write_text('function names(string $a, string $b): Iterator<string> {yield $a; yield $b;} return 0;')
    for mode in ('cpp', 'llvm', 'dump'):
        output = work / 'rejected'
        failure = subprocess.run([args.php, driver, mode, rejected, output], capture_output=True, env=env)
        assert failure.returncode and b'Unsupported scalar lowering' in failure.stderr and not output.exists()
    if args.benchmark:
        batch = work / 'batch.phs'
        text = ['return price0(cli_argc(), 7);']
        for i in range(128):
            result = f'price{i + 1}($amount, 1)' if i < 127 else '$amount'
            text.append(f'function price{i}(int $q, int $p):int {{$amount int=$q*$p;return {result};}}')
        batch.write_text('\n'.join(text))
        compare(work, batch, [(7, b'', b''), (14, b'', b'')])
        for source in (fixture, batch):
            benchmark(work, source)
