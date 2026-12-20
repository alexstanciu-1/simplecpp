"""Verify collection fixtures on both IR backends; optionally time traversal alone on dev002."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import os
from pathlib import Path
import random
from statistics import median
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--case', choices=['narrow_vector_fields', 'vector_returns', 'record_transforms', 'record_map', 'record_filter', 'vector_prices', 'float_vector_traversal', 'vector_conditionals', 'vector_shared_slots', 'fixed_bytes', 'record_vectors', 'record_vector_drop_order', 'sequence_snapshot', 'sequence_stored_record', 'named_vector_callback', 'borrowed_collection_callbacks', 'private_readers', 'weak_hash', 'boxed_record_vectors', 'boxed_record_casts', 'hash_prices', 'hash_callback_capture', 'hash_nullable_coalesce_store', 'nullable_vector', 'optional_record_collections', 'owner_hash', 'value_hash', 'hash_literals', 'hash_nested_fields', 'hash_staging', 'hash_authored_cleanup', 'hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings', 'lowering_audit', 'traverse_records', 'hash_named_record_values', 'hash_record_values', 'hash_record_cleanup', 'writable_records', 'writable_vector', 'nested_vector_traversal', 'foreach_object_guard', 'nullable_keys', 'nullable_boxing', 'nullable_power', 'nullable_collection_places', 'nullable_collection_quick', 'await_vector', 'yield_vector', 'yield_key_vector', 'parallel_segments', 'parallel_numeric'], default='vector_prices')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--benchmark', action='store_true')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
env = dict(os.environ, XDEBUG_MODE='off')
# These regressions check behavior and compile native hash adapters in the test.
optimization = '-O0' if args.case in ('narrow_vector_fields', 'hash_callback_capture', 'hash_staging', 'hash_nullable_coalesce_store', 'nullable_vector', 'optional_record_collections', 'foreach_object_guard', 'nullable_keys', 'nullable_boxing', 'nullable_power', 'nullable_collection_places', 'nullable_collection_quick') else '-O2'
clang = [args.clang, optimization, '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
archive = args.archive
modes = ['cpp', 'llvm']
fixture = root / 'compiler/tests/fixtures/lowered_ir' / args.case
if args.benchmark and args.case != 'vector_prices':
    parser.error('The traversal benchmark uses vector_prices')
native = root / 'compiler/05_backend/emit_llvm/native'


def run(cmd):
    return subprocess.run(cmd, check=True, stdout=subprocess.PIPE, env=env, cwd=root).stdout


def verify(work, mode):
    out = work / mode
    run([args.php, 'compiler/tools/lowered_ir.php', mode, fixture / 'module.json' if args.case in ('hash_nested_fields', 'narrow_vector_fields', 'parallel_numeric', 'record_filter', 'record_map', 'record_transforms', 'boxed_record_casts', 'weak_hash', 'nullable_keys', 'nullable_boxing', 'nullable_power', 'nullable_collection_places', 'nullable_collection_quick') else fixture, out])
    units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
    helpers = []
    if mode == 'llvm':
        for unit in units:
            run(['opt-18', '-passes=verify', '-disable-output', unit])
        helpers = [native / name for name in ('entry.cpp', 'packs.cpp', 'cleanup.cpp')]
        if args.case in ('lowering_audit', 'vector_shared_slots', 'record_filter', 'record_map', 'record_transforms', 'sequence_snapshot', 'named_vector_callback', 'float_vector_traversal'):
            helpers.append(native / 'errors.cpp')
        if args.case == 'vector_conditionals':
            helpers.extend([native / 'owners.cpp', native / 'errors.cpp'])
        if args.case == 'float_vector_traversal':
            helpers.append(out / 'runtime_bindings.cpp')
        if args.case in ('hash_staging', 'narrow_vector_fields', 'hash_nested_fields', 'hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings'):
            helpers.append(out / 'runtime_bindings.cpp')
        if args.case in ('hash_nested_fields', 'hash_staging', 'hash_authored_cleanup', 'hash_record_string', 'hash_record_vector', 'hash_record_shared', 'hash_record_shared_drop', 'hash_record_two_shared', 'hash_record_mixed', 'hash_record_embedded', 'hash_record_siblings'):
            helpers.extend([native / 'errors.cpp', native / 'owners.cpp', native / 'hashes.cpp'])
        if args.case == 'optional_record_collections':
            helpers.extend([native / 'errors.cpp', native / 'boxed.cpp', out / 'runtime_bindings.cpp'])
        if args.case == 'nullable_vector':
            helpers.extend([native / 'errors.cpp', out / 'runtime_bindings.cpp'])
        if args.case == 'sequence_stored_record':
            helpers.extend([native / 'errors.cpp', out / 'runtime_bindings.cpp'])
        if args.case in ('boxed_record_vectors', 'boxed_record_casts'):
            helpers.extend([native / 'errors.cpp', native / 'boxed.cpp', out / 'runtime_bindings.cpp'])
        if args.case == 'borrowed_collection_callbacks':
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp', native / 'owners.cpp'])
        if args.case == 'hash_nullable_coalesce_store':
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp'])
        if args.case == 'writable_records':
            helpers.append(out / 'runtime_bindings.cpp')
        if args.case == 'hash_callback_capture':
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp', out / 'runtime_bindings.cpp'])
        if args.case == 'private_readers':
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp'])
        if args.case == 'weak_hash':
            helpers.extend([native / 'owners.cpp', native / 'hashes.cpp'])
        if args.case == 'narrow_vector_fields':
            helpers.extend(native / name for name in ('boxed.cpp', 'errors.cpp', 'hashes.cpp'))
        if args.case == 'foreach_object_guard':
            helpers.append(native / 'owners.cpp')
        if args.case == 'nullable_power':
            helpers.extend([native / 'boxed.cpp', native / 'errors.cpp', out / 'runtime_bindings.cpp'])
        if args.case in ('nullable_collection_places', 'nullable_keys'):
            helpers.append(native / 'owners.cpp')
        if args.case in ('nullable_keys', 'nullable_boxing', 'nullable_collection_places', 'nullable_collection_quick'):
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp', native / 'boxed.cpp', out / 'runtime_bindings.cpp'])
        if args.case == 'await_vector':
            helpers.append(native / 'tasks.cpp')
        if args.case in ('boxed_record_casts', 'hash_prices', 'narrow_vector_fields', 'vector_returns', 'owner_hash', 'vector_shared_slots', 'record_map', 'yield_vector', 'yield_key_vector'):
            helpers.append(native / 'owners.cpp')
        if args.case in ('hash_prices', 'owner_hash', 'value_hash', 'hash_literals', 'writable_records', 'hash_named_record_values', 'hash_record_values', 'hash_record_cleanup'):
            helpers.append(native / 'hashes.cpp')
    if args.case in ('parallel_segments', 'parallel_numeric'):
        helpers.append(native / 'parallel.cpp')
        if mode == 'llvm':
            helpers.extend([native / 'errors.cpp', native / 'hashes.cpp', out / 'runtime_bindings.cpp'])
    exe = out / 'app'
    if args.case in ('narrow_vector_fields', 'hash_nullable_coalesce_store', 'hash_staging', 'vector_conditionals') and mode == 'llvm':
        # Compile independent native adapters concurrently to keep the default test short.
        # Narrow fields took 7.07 s at -O0 with serial helpers and 4.00 s with three
        # workers in isolated runs. Keep both backends here to check width and write-back.
        sources = units + helpers
        objects = [out / f'unit{i}.o' for i in range(len(sources))]
        with ThreadPoolExecutor(max_workers=3) as pool:
            commands = ([*clang, '-c', source, '-o', obj] for source, obj in zip(sources, objects))
            list(pool.map(run, commands))
        run([*clang, *objects, archive, '-o', exe])
    else:
        run([*clang, *units, *helpers, archive, '-o', exe])
    if args.case == 'vector_conditionals':
        result = subprocess.run([exe], capture_output=True, timeout=5)
        expected = (b'C;L:7:10\nC;L:7:10\nC;R:9:01\nC;R:9:01\nD9;D7;\n'
                    b'C;L:7\nC;R:9\nC;A\0B:A\0B\nC;other:A\0B\n'
                    b'C;same:1;source:7;D9;end;D7;\nC;F;D3;caught;end;D7;\n')
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return
    if args.case == 'float_vector_traversal':
        result = subprocess.run([exe], capture_output=True, timeout=5)
        expected = b'0:-0;1:-2.5;body;2:1.5;|-0:-2.5:1.5|2.5;3.25;|3.25|0:0;1:-2;2:1;'
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return
    if args.case == 'hash_nullable_coalesce_store':
        result = subprocess.run([exe], capture_output=True, timeout=5)
        expected = (b'KFKFKK:filled:filled::original;Rother:kept:untouched;'
                    b'KXfallback failed;KXfallback failed;KNW:0:42;'
                    b'IIWIXinteger fallback failed;3:-1;0:42:-1:;'
                    b'IIWIW:0:42:42;IXinteger fallback failed;IXinteger fallback failed;'
                    b'0:42:-1:42:9:IIFIIFIF:filled:filled::filled;'
                    b'KKWKWRKXinteger fallback failed;KXinteger fallback failed;'
                    b'A=99;A\0B=0;A\0C=42;A\0E=-1;A\0D=42;A\0F=8;'
                    b'IITIIBIBIXbyte fallback failed;0:0;1:255;3:9;2:255;')
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return
    if args.case == 'optional_record_collections':
        trace = b'D1D1D1D1D3|original:original:vector:hash|D3D2D1D1D3D2D1D1D3D2D1'
        # Replacement drops the old source entry. The loop output survives a present
        # advance, then drops on null or exit. Each body-local copy drops first.
        storage_drop = b'D3D2D3D3D2D1'
        traversal = (
            b'|v0:D1a;D11v1:b;D12D2v2:null;v3:c;D13D3v-end;' + storage_drop
            + b'|h0:D1a;D11h1:b;D12D2h2:null;h3:c;D13D3h-end;' + storage_drop
            + b'|v0:D1a;D11D1v-end;' + storage_drop
            + b'|h0:D1a;D11D1h-end;' + storage_drop
            + b'|v0:D1a;D11D1' + storage_drop + b'vector walk;'
            + b'|h0:D1a;D11D1' + storage_drop + b'hash walk;'
            + b'|reuse:D4end;D4D4D4')
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, trace + b';' + trace + b'|unwind' + traversal, b''), (mode, result)
        return
    if args.case == 'nullable_vector':
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (
            0, b'replacement failed;10:20:90:70;10:20;IIIreplacement failed;80;null;empty;90;null;'
            b'KKKKreplacement failed;Kreplacement failed;100:120:100:10:10;replacement failed;'
            b'0=empty;1=10;3=null;5=120;2=10;6=10;'
            b'SSSSreplacement failed;Sreplacement failed;110:110;'
            b'A=141;A\0B=empty;A\0C=10;A\0E=null;A\0D=10;reset:1;', b''), (mode, result)
        missing = subprocess.run([exe, 'absent'], capture_output=True, timeout=5)
        assert (missing.returncode, missing.stdout, missing.stderr) == (
            1, b'', b'carrier_no_value\n'), (mode, missing)
        bounds = subprocess.run([exe, 'vector', 'bounds'], capture_output=True, timeout=5)
        assert (bounds.returncode, bounds.stdout, bounds.stderr) == (
            1, b'I', b'sequence_index_out_of_range\n'), (mode, bounds)
        return
    if args.case == 'borrowed_collection_callbacks':
        assert run([exe]) == b'2:6|3:7|4:11|8:8|9:9|10:10', mode
        return
    if args.case == 'foreach_object_guard':
        assert run([exe]) == b'2:rebound:2:rebound:2:1:1\n', mode
        invalid = work / f'{mode}-rebound.phs'
        text = (fixture / 'main.phs').read_text()
        after_rebind = "$node = $replacement;"
        assert text.count(after_rebind) == 1
        invalid.write_text(text.replace(after_rebind, after_rebind + "\n        echo $node->arity;"))
        rejected = subprocess.run(
            [args.php, 'compiler/tools/lowered_ir.php', mode, invalid, work / f'{mode}-rejected'],
            cwd=root, env=env, capture_output=True, timeout=5,
        )
        assert rejected.returncode == 1 and b'Unknown field Declaration.arity' in rejected.stderr, rejected
        return
    if args.case == 'nullable_keys':
        # The default test builds this fixture once per backend and reuses the
        # binaries for every case. Two isolated dev002 runs took 3.15 and
        # 3.19 seconds for both builds and all present and absent checks.
        emitted = next(unit.read_text() for unit in units if unit.stem == 'main')
        check = 'scpp::nullable_int64{}.value()' if mode == 'cpp' else '@scpp_carrier_checked('
        for symbol in ('fn_guarded_read', 'fn_guarded_ref', 'fn_guarded_foreach'):
            definition = emitted.rsplit(symbol + '(', 1)[1].split('\n}', 1)[0]
            assert definition.count(check) == 1, (mode, symbol, definition)
        for argv, expected in [
            ([], (0, b'Sempty:I10:I4\n', b'')),
            (['absent'], (1, b'S', b'carrier_no_value\n')),
            (['absent', 'index'], (1, b'I', b'carrier_no_value\n')),
            (['arg'] * 3, (1, b'4:', b'carrier_no_value\n')),
            (['arg'] * 4, (0, b'-1', b'')),
            (['arg'] * 5, (0, b'4:4', b'')),
            (['arg'] * 6, (1, b'4:', b'carrier_no_value\n')),
            (['arg'] * 7, (0, b'4:4', b'')),
            (['arg'] * 8, (1, b'4:', b'carrier_no_value\n')),
            (['arg'] * 9, (0, b'10:10:10:10', b'')),
            (['arg'] * 10, (1, b'20', b'carrier_no_value\n')),
            (['arg'] * 11, (0, b'42:42', b'')),
            (['arg'] * 12, (1, b'', b'carrier_no_value\n')),
            (['arg'] * 13, (0, b'42:failed', b'')),
            (['arg'] * 14, (1, b'', b'ownership_empty_access\n')),
            (['arg'] * 15, (1, b'42:', b'ownership_empty_access\n')),
            (['arg'] * 16, (0, b'C42', b'')),
            (['arg'] * 17, (1, b'', b'carrier_no_value\n')),
            (['arg'] * 18, (0, b'7:7:6', b'')),
            (['arg'] * 19, (1, b'7:7:', b'carrier_no_value\n')),
            (['arg'] * 20, (1, b'7:7:', b'carrier_no_value\n')),
        ]:
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)
        return
    if args.case == 'nullable_boxing':
        assert run([exe]) == b'SNSSSSSNBBBNIN37SE', mode
        return
    if args.case == 'nullable_collection_quick':
        assert run([exe]) == b'KV20:30:5', mode
        result = subprocess.run([exe, 'absent'], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (1, b'KV', b'carrier_no_value\n'), (mode, result)
        return
    if args.case == 'nullable_collection_places':
        for count, expected in enumerate([
            (0, b'KV20:30:5:new', b''),
            (1, b'KV', b'carrier_no_value\n'),
            (1, b'', b'carrier_no_value\n'),
            (1, b'V10', b'sequence_index_out_of_range\n'),
            (0, b'KVV31:5:old-new:20', b''),
            (1, b'K', b'carrier_no_value\n'),
            (0, b'17', b''),
            (1, b'CN', b'carrier_no_value\n'),
            (0, b'22:30:13:10', b''),
            (1, b'22:30:13:10KV', b'carrier_no_value\n'),
            (1, b'KM10', b'carrier_no_value\n'),
            (0, b'changed:original:42:original', b''),
            (1, b'old', b'carrier_no_value\n'),
            (1, b'changed:original:original', b'carrier_no_value\n'),
            (0, b'12:1:1:E', b''),
            (1, b'NH:', b'carrier_no_value\n'),
            (0, b'IVI90:T97IV:I90', b''),
            (1, b'IV', b'carrier_no_value\n'),
            (0, b'KTKFCF', b''),
            (0, b'FFCF', b''),
            (0, b'00140w1x', b''),
            (1, b'', b'carrier_no_value\n'),
            (1, b'00', b'carrier_no_value\n'),
            (0, b'a0b4cxFT65535', b''),
            (1, b'', b'carrier_no_value\n'),
            (1, b'a0', b'carrier_no_value\n'),
            (0, b'OK21KPN4:42:4', b''),
            (1, b'', b'bad optional access\n'),
            (1, b'OK', b'bad optional access\n'),
            (0, b'0516k6l66', b''),
            (1, b'05', b'bad optional access\n'),
            (1, b'0516k6', b'bad optional access\n'),
            (0, b'4444', b''),
            (0, b'M42:42:N7', b''),
            (1, b'M', b'carrier_no_value\n'),
            (0, b'M4', b''),
            (1, b'CN', b'bad optional access\n'),
        ]):
            result = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'nullable_power':
        for count, expected in enumerate([
            (0, b'E8:E[8]', b''),
            (1, b'E[2]', b'carrier_no_value\n'),
            (1, b'E[2]', b'power_negative_exponent\n'),
            (1, b'E[2]', b'power_overflow\n'),
            (1, b'[-1]', b'carrier_no_value\n'),
        ]):
            result = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'nested_vector_traversal':
        assert run([exe]) == b'3:1|0:-1,1:42,2:0,|4:0|17|0:42|1:7|1:8|7', mode
        return
    expected = b'20:9:0:489:4:7' if args.case == 'vector_prices' else b'3:8:255:2:0:090:193:72:3:'
    if args.case == 'narrow_vector_fields':
        assert run([exe]) == b'65535:-12345:32768:9', mode
        for count, suffix, error in [
            (1, b'', b'integer_cast_out_of_range\n'),
            (2, b'R:65535', b'integer_cast_out_of_range\n'),
            (3, b'R:65535', b'integer_cast_out_of_range\n'),
            (4, b'', b'hash_missing_key\n'),
            (5, b'X:0', b'hash_missing_key\n'),
        ]:
            failed = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (failed.returncode, failed.stdout, failed.stderr) == (1, b'65535:-12345:32768:9' + suffix, error), (mode, failed)
        return
    if args.case == 'lowering_audit':
        for argv, result in [
            ([], (0, b'17/0/8/0|M7M227|AI3E8L3E8L3|E8L3', b'')),
            (['throw'], (1, b'17/0/8/0|M7M227|AE8L3E8L3E8L3', b'later\n')),
            (['plain'] * 2, (0, b'AI4L4L4|L4', b'')),
            (['plain'] * 3, (1, b'AL4L4L4', b'later\n')),
        ]:
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'sequence_snapshot':
        cases = [
            (0, b'D|[1D]|D0:1|DD', b''),
            (1, b'D|ADDD', b'argument\n'),
            (1, b'D|CDDD', b'callee\n'),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'sequence_stored_record':
        growth = b'D10;D20;|grow|D20;D10;|'
        cases = [
            (0, growth + b'D10;aax:10:30|D2b2;D1a1;D2b2;D1a1;|D1a1;D2b2;D1a1;D1x3;'
             b'D1a1;D1x3;D2b2;D1x3;D2b2;D1x3;|end|D30;D3c3;D3c3;|return:1|D3c3;D2b2;D1x3;D2b2;D1a1;', b''),
            (1, growth + b'D1a1;D2b2;D1a1;D2b2;D1a1;', b'sequence_index_out_of_range\n'),
            (1, growth + b'D2b2;D1a1;D2b2;D1a1;', b'stop\n'),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'boxed_record_vectors':
        prefix = b'D2D5<>[2D2]D5D5D2!!|0000:24524524524577|D9{produce}'
        cases = [
            ([], (8, prefix + b'D9D99:11|D5D5D5D2', b'')),
            (['throw'], (1, prefix + b'D9D9D5D5D5D2', b'export source\n')),
        ]
        for argv, expected in cases:
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, argv, result)
        return
    if args.case == 'boxed_record_casts':
        record = b'left|version|data|right|label|tags|x|samples|459893old27long text beyond inline string capacityz'
        for argv, expected in [
            ([], (8, b'ABC!!' + record * 2 + b'04', b'')),
            (['throw'], (1, b'AB', b'packet tag\n')),
        ]:
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, argv, result)
        return
    if args.case == 'named_vector_callback':
        if mode == 'llvm':
            bridge = (out / 'bridge.ll').read_text()
            width = bridge.split('define i64 @fn_call_width(', 1)[1].split('\n}', 1)[0]
            # Both throwing edges share one snapshot release. Normal return has its own.
            assert 'invoke i64 @fn_change_items(' in width and 'invoke i64 %p0(' in width, width
            pads = [line.split(' unwind label %')[1] for line in width.splitlines() if ' unwind label %' in line]
            assert len(pads) == 2 and pads[0] == pads[1], width
            cleanup, normal = width.split('  resume ', 1)
            assert cleanup.count('call void @scpp_vec_drop(') == normal.count('call void @scpp_vec_drop(') == 1, width
        for count, suffix in enumerate((b'AC17|9', b'Aargument|9', b'AC1callee|9')):
            result = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (8, b'1:A\0B|' + suffix, b''), (mode, count, result)
        return
    if args.case == 'private_readers':
        if mode == 'cpp':
            caller = (out / 'main.cpp').read_text()
            assert 'fn_Q_collection_reader_width(' in caller and '&fn_width' in caller, caller
            assert 'fn_Q_collection_reader_read_hash(' in caller, caller
            # One declaration and two inert calls. The effectful key takes the ordinary entry.
            assert caller.count('fn_Q_collection_reader_at_key(') == 3 and 'fn_at_key(' in caller, caller
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (8, b'2:2:468:M6:9', b''), (mode, result)
        return
    if args.case == 'weak_hash':
        expected = (b'firstlast:2:3:1:1|raw:gone,last,|live:first,last,'
                    b'|raw:gone,last,expired,tail,|live:first,last,expired,tail,'
                    b'|raw:gone,last,expired,tail,|live:first,last,tail,'
                    b'|raw:17,23,|live:1,23,')
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return
    if args.case == 'vector_returns':
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, b'7294A\0B80', b''), (mode, result)
        return
    if args.case == 'record_transforms':
        def traces(binary):
            mapped = b'M1D1D1M2D2D2M3D3D3|'
            for argv, result in [
                ([], (0, mapped + b'F1D1D1F2D2F3D3D3D3|2:1D1:3D3|D3D1D3D2D1', b'')),
                (['direct'] * 3, (0, b'M8|8|D8', b'')),
                (['map'], (1, b'M1D1D1M2D2D2M3D3D2D1', b'map failed\n')),
                (['filter', 'fail'], (1, mapped + b'F1D1D1F2D2F3D3D3D1D3D2D1', b'filter failed\n')),
            ]:
                p = subprocess.run([binary, *argv], capture_output=True, timeout=5)
                assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        traces(exe)
        if mode == 'cpp':
            run([*clang, '-fno-elide-constructors', *units, archive, '-o', exe])
            traces(exe)
        return
    if args.case == 'record_map':
        for argv, stdout in [([], b'M4M0M2M3|2:100:51:34'), (['fail'], b'M4M0M2M3|map failed:1:68')]:
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == (0, stdout, b''), (mode, p)
        return
    if args.case == 'record_filter':
        for argv, result in [
            ([], (0, b'D1D2D3|F1D11D1F2D12F3D13D3D3|2:3|D3D3D1D3D2D1D3', b'')),
            (['fail'], (1, b'D1D2D3|F1D11D1F2D12F3D13D3D1D3D2D1D3', b'filter failed\n')),
        ]:
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'vector_shared_slots':
        for argv, expected in [([], (0, b'23|D23', b'')),
                               (['bounds'], (1, b'23|D17FD23', b'sequence_index_out_of_range\n'))]:
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)
        return
    if args.case == 'parallel_numeric':
        for count, expected in enumerate([
                (0, b'4294967167:263|3:4294967167:7', b''),
                (1, b'|3:4:7', b'Overlapping read and write segments\n'),
                (1, b'|3:4:7', b'integer_cast_out_of_range\n'),
                (1, b'|3:4294967167:7', b'integer_cast_out_of_range\n'),
                (0, b'19:-7|19.875:-7.5', b''),
                (1, b'|2.75:-7.5', b'Overlapping read and write segments\n'),
                (1, b'|19.875:-7.5', b'Segment index\n'),
                (0, b'1:0|101', b''),
                (1, b'|001', b'Overlapping read and write segments\n'),
                (1, b'|101', b'Segment index\n'),
                (0, b'71|01', b''),
                (0, b'265:47|1:312:199|255:33:128', b''),
                (1, b'|1:185:199|128:33:128', b'Overlapping read and write segments\n'),
                (1, b'|1:533:199|255:254:128', b'integer_cast_out_of_range\n'),
                (0, b'99:2147516798|99', b''),
                (1, b'|99', b'integer_cast_out_of_range\n'),
                (1, b'|99', b'integer_cast_out_of_range\n'),
                (0, b'99:0|99', b'')]):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)
        return
    if args.case == 'parallel_segments':
        cases = [(0, b'2:14:7:14:7/14:7:3|14:7', b''), (1, b'|4:7', b'Overlapping read and write segments\n'),
                 (1, b'|4:7', b'Segment bounds\n'), (1, b'|14:7', b'Segment index\n'),
                 (1, b'|4:7', b'Segment bounds\n'), (1, b'2:14:7:14:7|14:7', b'Group workers must be positive\n'),
                 (1, b'|51:72', b'Segment index\n'), (1, b'|51:72', b'integer_cast_out_of_range\n'),
                 (0, b'3:14:93:93|14:7/3:3', b''),
                 (1, b'|4:7/3:3', b'balanced_range requires length >= 0, parts > 0 and 0 <= part < parts\n'),
                 (0, b'2:7|4:7/2:2', b''), (0, b'23:32/2:23:2|4:7/2:2', b''),
                 (1, b'/2:2:2|4:7/2:2', b'Overlapping read and write segments\n'),
                 (1, b'/2:23:2|4:7/2:2', b'Segment index\n'),
                 (0, b'41:27/1:13:14|4:7/2:2', b''), (1, b'/1:3:4|4:7/2:2', b'Overlapping read and write segments\n'),
                 (0, b'0:27/1:13:14|4:7/2:2', b''), (0, b'418354:8354|4:7/2:2', b''),
                 (1, b'/1:3:4|4:7/2:2', b'Segment bounds\n'), (0, b'14:7|14:7/2:2', b''),
                 (1, b'|4:7/2:2', b'Overlapping read and write segments\n'), (0, b'38:7|4:38/2:3', b''),
                 (1, b'|4:7/2:3', b'Segment bounds\n'),
                 (0, b'12:16:10:|12:16/2:6', b''), (0, b'10:|4:7/2:4', b''),
                 (1, b'|4:7/2:7', b'Segment bounds\n'), (1, b'|4:7/2:3', b'each bound must be nonnegative\n'),
                 (1, b'|4:7/2:4', b'Job workers must be positive\n'), (0, b'4/4747|4:7/2:2', b''),
                 (0, b'0/|4:7/2:2', b''), (0, b'1:8/15|4:7/2:4', b''),
                 (1, b'/4|4:7/2:4', b'Overlapping read and write segments\n'),
                 (1, b'/15|4:7/2:4', b'integer_cast_out_of_range\n'), (0, b'1:10/15:2:2|4:7/2:4', b''),
                 (1, b'/2:2:2|4:7/2:4', b'Overlapping read and write segments\n'),
                 (1, b'/15:2:2|4:7/2:4', b'integer_cast_out_of_range\n'),
                 (1, b'/15:2:2:27|4:7/2:2', b'integer_cast_out_of_range\n'), (0, b'20:10/2:2:2|4:7/2:2', b''),
                 (0, b'1:2/13:2|4:7/2:4', b''), (1, b'/2:2|4:7/2:4', b'Overlapping read and write segments\n'),
                 (1, b'/13:2|4:7/2:4', b'integer_cast_out_of_range\n'),
                 (0, b'11:22/11:2:20|4:7/2:3', b''),
                 (1, b'/2:2:20|4:7/2:3', b'Overlapping read and write segments\n'),
                 (1, b'/11:2:20|4:7/2:3', b'Segment index\n'),
                 (0, b'1:8/11:2|4:7/2:3', b''),
                 (1, b'/2:2|4:7/2:3', b'Overlapping read and write segments\n'),
                 (1, b'/11:2|4:7/2:3', b'integer_cast_out_of_range\n')]
        for count, result in enumerate(cases):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'hash_named_record_values':
        for count, result in enumerate([
            (0, b'|room\0suite=4suite=7D9|47D7|D4D7D7D4', b''),
            (1, b'D4D7D4', b'duplicate_initializer_key\n'),
            (0, b'|room\0suite=4D9|47D7|D4D7D7D4', b''),
        ]):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'hash_record_values':
        for argv, result in [([], (0, b'|r|D4|D3D3D4D7|D7D4', b'')),
                             (['duplicate'], (1, b'D4D7D4', b'duplicate_initializer_key\n'))]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'writable_records':
        for argv, result in [([], (0, b'0=4/12;1=4/12;4/19/27/31', b'')), (['throw'], (1, b'0=4/12;', b'iteration failed\n'))]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case in ('traverse_records', 'hash_record_cleanup'):
        cases = [(0, b'D4D7|0=41=7D9|D7D4D7', b''), (0, b'D4D7|0=4D9|D7D4D7', b''),
                 (1, b'D4D7|0=4D9D7D4D7', b'iteration failed\n')]
        if args.case == 'hash_record_cleanup':
            cases = [(0, b'|1=42=7D9|D4D7D7', b''), (0, b'|1=4D9|D4D7D7', b''),
                     (1, b'|1=4D9D4D7D7', b'iteration failed\n'), (0, b'|D4D7||D7', b'')]
        for count, result in enumerate(cases):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case == 'hash_record_siblings':
        label = b'invoice-0123456789-abcdefghijklmno'
        original, edited = b'E1D3D1', b'E2D4D2'
        before = original + b'|4right/6|2' + label + b'/7|' + original * 2
        written = b'4right/6right?|2' + label + b'/7|9' + label + b'!/'
        last_original = b'E1D3P6D1P7'
        local = b'E9D3P6D1P7'
        cases = [
            (0, before + written + b'8|' + edited + original + edited + b'RE1D3D1P7|E2D4P6D2P8|', b''),
            (1, before + written + b'7|' + edited + original + edited * 2 + last_original, b'after write\n'),
            (1, before + edited + original + last_original, b'key failed\n'),
            (1, before + edited * 2 + original + last_original, b'duplicate_initializer_key\n'),
            (0, local, b''),
            (1, local, b'siblings live\n'),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_mixed', 'hash_record_embedded'):
        label = b'invoice-0123456789-abcdefghijklmno'
        prefix = b'D1|2' + label + b'/7|D1D1'
        written = b'2' + label + b'/7|9' + label + b'!/'
        cases = [
            (0, prefix + written + b'8|D2D1D2RD1P7|D2P8|', b''),
            (1, prefix + written + b'7|D2D1D2D2D1P7', b'after write\n'),
            (1, prefix + b'D2D1D1P7', b'key failed\n'),
            (1, prefix + b'D2D2D1D1P7', b'duplicate_initializer_key\n'),
        ]
        if args.case == 'hash_record_embedded':
            # Each logical Row destruction is preceded by its enclosing Envelope.
            cases = [(code, out.replace(b'D1', b'E1D1').replace(b'D2', b'E2D2'), err)
                     for code, out, err in cases]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_record_two_shared':
        prefix = b'D1|alias7D2'
        cases = [
            (0, prefix + b'|77/87|D2D1RD1|D2P7P8|', b''),
            (0, prefix + b'|77/78|D2D1RD1|D2P8P7|', b''),
            (1, prefix + b'|77/87|D2D1D2P8D1P7', b'after replacement\n'),
            (0, prefix + b'|77/77|D2D1RD1|D2P7|', b''),
            (1, prefix + b'D2D1D1P7', b'duplicate_initializer_key\n'),
            (0, prefix + b'|77/88|D2D1RD1P7|D2P8|', b''),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_shared', 'hash_record_shared_drop'):
        # The final scenario removes the last two table references separately.
        authored = args.case == 'hash_record_shared_drop'
        cases = [
            (0, b'|7truetrue/7/8|D9|D9D1D1D9P8D2D1D2D2P5D1P7' if authored else b'|7truetrue/7/8||P8P5P7', b''),
            (1, b'D2P5D1P4' if authored else b'P5P4', b'key failed\n'),
            (1, b'D1D2P5D1P4' if authored else b'P5P4', b'duplicate_initializer_key\n'),
            (1, b'|7truetrue/7/8|D9D1D1D9D9P8D2D1D2D2P5D1P7' if authored else b'|7truetrue/7/8|P8P5P7', b'after write\n'),
            (0, b'D3|D3|D3P6|' if authored else b'||P6|', b''),
        ]
        for count, expected in enumerate(cases):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case in ('hash_record_string', 'hash_record_vector'):
        original = b'alpha-0123456789-0123456789-0123456789' if args.case == 'hash_record_string' else b'1'
        changed = original + b'!' if args.case == 'hash_record_string' else b'9'
        phases = b'|' + original + b'/' + original + b'/' + changed + b'|'
        for count, expected in enumerate([
            (0, phases + b'D9|D9D1D1D9D2D1D2D2D1', b''),
            (1, b'D2D1', b'key failed\n'),
            (1, b'D1D2D1', b'duplicate_initializer_key\n'),
            (1, phases + b'D9D1D1D9D9D2D1D2D2D1', b'after write\n'),
        ]):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_staging':
        # The call result is a source value. The later key failure releases an
        # internal snapshot and the original local while preserving entry 4.
        result = subprocess.run([exe], capture_output=True, timeout=5)
        expected = (b'named:|call:R2;|failed rhs:R5;row failed;|remove:R2;|scope:R1;'
                    b'|failed write:key;H3;P3;key failed;|remove old:H4;|scope:H4;')
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (mode, result)
        return
    if args.case == 'hash_authored_cleanup':
        phases = b'K|12D2|12D2|92D2|'
        for count, expected in enumerate([
            (0, phases + b'D9|D9D2D1D2D2D1', b''),
            (1, b'KD2D1', b'key failed\n'),
            (1, b'KD1D2D1', b'duplicate_initializer_key\n'),
            (1, phases + b'D9D9D2D1D2D2D1', b'after write\n'),
        ]):
            result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)
        return
    if args.case == 'hash_nested_fields':
        # Read copy, source, written field, throwing key, surviving field, nested write, replacement.
        complete = b'227!782'
        for count in range(4):
            argv = ['duplicate'] * count
            result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            expected = (0, b'|'.join([complete] * 3), b'') if count == 0 else (
                1, b'|'.join([complete] * (count - 1) + [b'227!7']), b'duplicate_initializer_key\n')
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, argv, result)
        return
    if args.case == 'hash_literals':
        cases = [(0, b'142536|5/7/5', b''), (1, b'141536', b'duplicate_initializer_key\n'),
                 (1, b'141', b'price failed\n')]
        for count, result in enumerate(cases):
            p = subprocess.run([exe, *(['arg'] * count)], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case in ('yield_vector', 'yield_key_vector'):
        first, second = (b'4:10', b'7:10') if args.case == 'yield_key_vector' else (b'4', b'7')
        for argc, (status, output, error) in enumerate([(0, first + b'|D' + second + b'D', b''), (0, first + b'|D', b''),
                                                       (1, first + b'|D', b'consumer failed\n'), (0, b'', b'')]):
            argv = ['arg'] * argc
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == (status, output, error), (mode, p)
        return
    if args.case in ('writable_vector', 'await_vector'):
        cases = ([(0, b'0=12D1=13/8D|12/8/4/10/0', b''), (1, b'0=12D1=13/8D', b'iteration\n')]
                 if args.case == 'writable_vector' else [(17, b'4/D9/D', b''), (1, b'4/D', b'after await\n')])
        for argv, result in zip([[], ['fail']], cases):
            p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
            assert (p.returncode, p.stdout, p.stderr) == result, (mode, p)
        return
    if args.case in ('owner_hash', 'value_hash'):
        expected = b'2:19/23|held|4=19;7=23;19;23;19|D4|expired|8|D7' if args.case == 'owner_hash' else b'4/7:2|2/9|15/26|11233822:7|'
        failure = b'owners live\n' if args.case == 'owner_hash' else b'hash_missing_key\n'
        for argv, status, error in [([], 0, b''), (['fail'], 1, failure)]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (status, expected, error), (mode, p)
        if args.case == 'owner_hash':
            # Partial table, pending initializer, then the original field at scope exit.
            for argv in (['duplicate', 'integer'], ['duplicate', 'string', 'key']):
                p = subprocess.run([exe, *argv], capture_output=True, timeout=5)
                assert (p.returncode, p.stdout, p.stderr) == (1, b'D3D4D2', b'duplicate_initializer_key\n'), (mode, p)
        return
    if args.case == 'hash_callback_capture':
        prefix = b'parser.cpp\nemitter.cpp\nparser.cpp\n'
        assert run([exe]) == prefix + b'parser.cpp:changed.cpp\n', mode
        missing = subprocess.run([exe, 'missing'], capture_output=True, timeout=5)
        assert (missing.returncode, missing.stdout, missing.stderr) == (1, prefix, b'hash_missing_key\n'), (mode, missing)
        return
    if args.case == 'hash_prices':
        for argv, status, error in [([], 0, b''), (['missing'], 1, b'hash_missing_key\n')]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (status, b'9:A\0B=9;A=7;22:13:7/31:', error), (mode, p)
        return
    if args.case in ('record_vectors', 'record_vector_drop_order'):
        prefix, drops = (b'P|4:P4:P9|', b'P' * 10) if args.case == 'record_vectors' else (b'4|4:94:9449|', b'9494449494944')
        for argv, code, tail, error in [([], 0, b'okS|', b''), (['throw'], 1, b'S', b'stop\n')]:
            p = subprocess.run([exe, *argv], capture_output=True)
            assert (p.returncode, p.stdout, p.stderr) == (code, prefix + tail + drops, error), (mode, p)
        return
    for argv, result, error in [([], 0, b''), (['bounds'], 1, b'sequence_index_out_of_range\n')]:
        p = subprocess.run([exe, *argv], capture_output=True)
        assert (p.returncode, p.stdout, p.stderr) == (result, expected, error), (mode, p)
    if not args.benchmark:
        return
    provider = None
    for i, unit in enumerate(units):
        obj = out / f'unit-{i}.o'
        run([*clang, '-c', unit, '-o', obj])
        for line in run(['nm', '--defined-only', obj]).decode().splitlines():
            if ' T ' in line and 'sum_prices' in line:
                provider = obj, line.split()[-1]
    assert provider is not None, mode
    obj, symbol = provider
    run([*clang, '-DSUM_SYMBOL="' + symbol + '"', fixture.parent / 'vector_prices_bench.cpp', obj,
         *([native / 'packs.cpp'] if mode == 'llvm' else []), archive, '-o', out / 'traverse'])


with tempfile.TemporaryDirectory() as temp, ThreadPoolExecutor(max_workers=3) as pool:
    work = Path(temp)
    list(pool.map(lambda mode: verify(work, mode), modes))
    if args.benchmark:
        samples = {mode: [] for mode in modes}
        order = modes[:]
        rng = random.Random(801)
        for i in range(16):
            rng.shuffle(order)
            for mode in order:
                elapsed = int(run([work / mode / 'traverse', '1000000']))
                if i:
                    samples[mode].append(elapsed / 1e6)
        for mode, times in samples.items():
            print(f'{mode}: {median(times):.3f} ms per million-element traversal')
