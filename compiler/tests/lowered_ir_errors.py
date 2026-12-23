"""Compile each error-handling fixture through both IR emitters and compare all observable outputs."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import os
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--check-leaks', action='store_true')
parser.add_argument('--check-program', type=Path, help='Run the runtime oracle on a previously built application')
parser.add_argument('--case', choices=('error_take', 'error_result', 'error_regions', 'error_exits',
                                       'scalar_carrier_calls', 'nullable_float_updates', 'string_result_dispatch', 'string_match_throw',
                                       'boxed_float_extraction', 'boxed_result_extraction', 'record_result_fields', 'falseable_mixed',
                                       'boxed_integer_operators', 'enum_presence', 'tagged_output', 'exception_field',
                                       'boxed_scalar_crossing', 'boxed_key_coalesce', 'braced_interpolation',
                                       'payload_enum', 'bundle_reuse_enum', 'runtime_guard_cleanup',
                                       'published_collection_returns', 'typed_predicate_scans', 'scope_inventory_order',
                                       'sorted_key_vectors', 'string_flags'))
args = parser.parse_args()

mirror_sources = {
    'scope_inventory_order': '03_parse/collect/scope.phs',
    'sorted_key_vectors': 'compiler/sorted_keys.phs',
    'string_flags': 'compiler/string_flags.phs',
}


def verify(mode, fixture, work, cases):
    out = work / fixture / mode
    source = root / 'compiler/tests/fixtures/lowered_ir' / fixture
    if fixture in ('payload_enum', 'record_result_fields') or fixture in mirror_sources:
        # Module loading publishes its source manifest beside the inputs.
        scratch_source = work / fixture / (mode + '-source')
        shutil.copytree(source, scratch_source)
        if fixture in mirror_sources:
            mirror_source = root / 'compiler-scpp' / mirror_sources[fixture]
            shutil.copyfile(mirror_source, scratch_source / mirror_source.name)
        source = scratch_source / 'module.json'
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, out], cwd=root,
                   env={**os.environ, 'XDEBUG_MODE': 'off'}, check=True, stdout=subprocess.DEVNULL)
    units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
    if mode == 'llvm':
        if fixture == 'error_regions':
            dump = out / 'dump'
            subprocess.run([args.php, 'compiler/tools/lowered_ir.php', 'dump', source, dump],
                           cwd=root, check=True, stdout=subprocess.DEVNULL)
            functions = (dump / 'provider.ir').read_text().split('symbol func:')
            saved = next(body for body in functions if body.startswith('saved_price\n'))
            assert 'symbol func:' + saved == (source / 'saved_price.ir').read_text()
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units += [native / 'entry.cpp', native / 'cleanup.cpp', native / 'errors.cpp']
        if fixture in ('error_result', 'exception_field', 'payload_enum', 'bundle_reuse_enum', 'runtime_guard_cleanup'):
            units.append(native / 'owners.cpp')
        if fixture in ('scalar_carrier_calls', 'nullable_float_updates', 'string_result_dispatch', 'error_result'):
            units.append(out / 'runtime_bindings.cpp')
        if fixture == 'scalar_carrier_calls':
            units += [native / 'packs.cpp', native / 'boxed.cpp']
        if fixture == 'nullable_float_updates':
            units.append(native / 'boxed.cpp')
        if fixture == 'record_result_fields':
            units += [native / 'boxed.cpp', native / 'owners.cpp', out / 'runtime_bindings.cpp']
        if fixture == 'boxed_float_extraction':
            units += [native / 'boxed.cpp', native / 'owners.cpp', out / 'runtime_bindings.cpp']
        if fixture in ('payload_enum', 'runtime_guard_cleanup', 'published_collection_returns'):
            units.append(out / 'runtime_bindings.cpp')
        if fixture == 'published_collection_returns':
            units += [native / 'packs.cpp', native / 'hashes.cpp', native / 'boxed.cpp']
        if fixture == 'typed_predicate_scans':
            units += [native / 'packs.cpp', out / 'runtime_bindings.cpp']
        if fixture in ('scope_inventory_order', 'sorted_key_vectors'):
            units += [native / 'packs.cpp', native / 'owners.cpp']
            # Direct integer ordering can eliminate the last generated adapter.
            if (out / 'runtime_bindings.cpp').is_file():
                units.append(out / 'runtime_bindings.cpp')
        if fixture == 'sorted_key_vectors':
            units.append(native / 'hashes.cpp')
        if fixture == 'string_flags':
            units += [native / 'packs.cpp', native / 'hashes.cpp']
        if fixture in ('boxed_result_extraction', 'falseable_mixed', 'boxed_integer_operators', 'tagged_output',
                       'boxed_scalar_crossing', 'boxed_key_coalesce', 'braced_interpolation'):
            units += [native / 'boxed.cpp', out / 'runtime_bindings.cpp']
    app = out / 'app'
    parallel_helpers = fixture in ('published_collection_returns', 'scope_inventory_order', 'sorted_key_vectors',
                                   'string_flags')
    optimization = '-O0' if parallel_helpers else '-O2'
    clang = [args.clang, optimization, '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
    if parallel_helpers and mode == 'llvm':
        # Compile independent native adapters concurrently to keep these checks short.
        objects = [out / f'unit{i}.o' for i in range(len(units))]
        with ThreadPoolExecutor(max_workers=4) as pool:
            jobs = [pool.submit(subprocess.run, [*clang, '-c', unit, '-o', obj], check=True)
                    for unit, obj in zip(units, objects)]
            for job in jobs:
                job.result()
        units = objects
    subprocess.run([*clang, *units, args.archive, *(['-fsanitize=leak'] if args.check_leaks else []), '-o', app], check=True)
    check_program(app, fixture, mode, cases)
    if fixture == 'bundle_reuse_enum':
        check_rejected_reuse(mode, source, out)


def check_program(app, fixture, mode, cases):
    for argv, expected in cases:
        run = subprocess.run([app, *argv], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == expected, (fixture, mode, run)


def check_rejected_reuse(mode, source, out):
    probes = [
        ('missing_case', (source / 'main.phs').read_text().replace('\tBundleReuse::Rebuild => report_rebuild(),\n', ''),
         'Non-exhaustive match, missing enum cases: BundleReuse::Rebuild'),
        ('missing_inventory', 'BundleReuse::Reuse(null);\nreturn 0;\n', 'Required object cannot be null: PublishedInventory'),
    ]
    for name, entry, diagnostic in probes:
        project = out / name
        project.mkdir()
        shutil.copyfile(source / 'decision.phs', project / 'decision.phs')
        (project / 'main.phs').write_text(entry)
        output = project / 'out'
        result = subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, project, output],
                                cwd=root, env={**os.environ, 'XDEBUG_MODE': 'off'}, capture_output=True, text=True)
        assert result.returncode == 1 and diagnostic in result.stderr and not output.exists(), (mode, name, result)


# Retain the optimized mixed-payload check for string copying and object ownership.
# Two isolated CTest runs took 3.33 s and 3.17 s. The scalar capability case
# gives a separate fast check without the string and object runtime paths.
payload_enum_output = (b'S42: area|ready|done|-7|failed\0detail|false|1.25|255|65535|before/after'
                       b'|Bucharest|present|same|kept|cleared|address dropped|expired')
guard_trace = b'body;second;first;finally:19:17;finally-local;outer;'
sorted_key_trace = (
    b'-9223372036854775808=min|-10=minus ten|-2=minus two|2=two|10=ten|'
    b'9223372036854775806=near max|9223372036854775807=max|\n'
    b'=empty|02=leading zero|10=ten|2=two|Z=upper|a=prefix|a\0a=nul a|a\0b=nul b|\xc3\xa9=utf8|\n'
    b'10=ten|2=two|-2=minus two|-10=minus ten|9223372036854775807=max|'
    b'-9223372036854775808=min|9223372036854775806=near max|\n'
    b'2=two|10=ten|02=leading zero|a\0b=nul b|a=prefix|a\0a=nul a|=empty|\xc3\xa9=utf8|Z=upper|\n'
)
string_flags_trace = (
    b'7|0:=0|1:0=0|2:00=0|13:runtime-regex=0|3:A\0B=0|15:runtime-numeric=0|2:\xc3\xa9=0|\n'
    b'7|0:=0|1:0=0|2:00=0|13:runtime-regex=1|3:A\0B=0|15:runtime-numeric=0|2:\xc3\xa9=0|\n'
    b'7|0:=1|1:0=1|2:00=1|13:runtime-regex=1|3:A\0B=1|15:runtime-numeric=1|2:\xc3\xa9=1|\n'
    b'0|\n'
)

with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    # Module builds qualify __FILE__ with the application name.
    prefix = b'app/' if args.check_program else b''
    main_file = prefix + b'main.phs'
    provider_file = prefix + b'provider.phs'
    cases = {
        'string_flags': [([], (0, string_flags_trace, b''))],
        'sorted_key_vectors': [([], (0, sorted_key_trace, b''))],
        'scope_inventory_order': [([], (0, b'BEIDHFACG|ACGFDHBEI|4:1;3:2;1:2;comparison failed|ABCD|BDCA||S|', b''))],
        'typed_predicate_scans': [([], (0, b'[model.phs][--future]Y|02Y|00N|N|0-1predicate failed|', b''))],
        'published_collection_returns': [([], (0, b'clear;clear;clear;clear;cancelled;two/changed;1/9;stored/changed', b''))],
        'payload_enum': [([], (0, payload_enum_output, b'')),
                         (['absent'], (1, payload_enum_output, b'ownership_empty_access\n'))],
        'bundle_reuse_enum': [([], (0, b'lookup;reuse:12:8;', b'')),
                              (['miss'], (0, b'lookup;rebuild;', b'')),
                              (['force', 'hit'], (0, b'rebuild;', b'')),
                              (['first', 'build', 'hit'], (0, b'rebuild;', b''))],
        'runtime_guard_cleanup': [
            ([], (1, guard_trace, b'integer_cast_out_of_range\n')),
            (['divide'], (1, guard_trace, b'division_by_zero\n')),
            (['empty', 'owner'], (1, guard_trace, b'ownership_empty_access\n')),
            (['language', 'exception', 'control'],
             (0, b'body;second;first;catch:language exception;finally:19:17;finally-local;after;outer;', b'')),
            (['successful', 'assignment', 'finally', 'control'],
             (0, b'body;assigned;second;first;finally:25:14;finally-local;after;outer;', b'')),
        ],
        'exception_field': [([], (0, b'empty:failed:retained:failed:cleared:copied', b''))],
        'error_take': [([], (0, b'101:02', b''))],
        'nullable_float_updates': [
            ([], (0, b'1.5:0.5|0.5:1.5|2.5:2.5|1.5:1.5|1.5\n', b'')),
            (['postfix'], (1, b'42:1\n', b'carrier_no_value\n')),
            (['prefix', 'absent'], (1, b'42:1\n', b'carrier_no_value\n')),
        ],
        'scalar_carrier_calls': [
            ([], (0, b'BfailureB:falseT:sentinelT:[]T:a\0bRBBLBV:2:Ifirst:replacement:V0:Vsecond'
                  b'FFFFTSSSSRVIVIXVYFNFVVVCVV.......', b'')),
            (['index'], (1, b'V', b'carrier_no_value\n')),
            (['count', 'failure'], (1, b'V', b'carrier_no_value\n')),
            (['index', 'empty', 'vector'], (1, b'V', b'sequence_index_out_of_range\n')),
            (['compound'] * 4, (1, b'F', b'carrier_no_value\n')),
            (['receiver'] * 5, (1, b'V', b'carrier_no_value\n')),
            (['unary'] * 6, (1, b'F', b'carrier_no_value\n')),
            (['vector', 'argument'] + ['failure'] * 5, (1, b'V', b'carrier_no_value\n')),
            (['foreach'] * 8, (1, b'V', b'carrier_no_value\n')),
        ],
        'string_result_dispatch': [
            ([], (0, b'S42,S13,S7,S-1,S-1,SSSSSSSVEmatch throwLLFSXSRE', b'')),
            (['failed-elvis'] * 4, (1, b'S42,S13,S7,S-1,S-1,SSSSSSSVEmatch throwLL', b'carrier_no_value\n')),
            (['index'], (1, b'S', b'carrier_no_value\n')),
            (['append', 'failed-destination'], (1, b'S', b'carrier_no_value\n')),
            (['concatenate', 'failed', 'left'], (1, b'S', b'carrier_no_value\n')),
        ],
        'string_match_throw': [([], (0, b'Vitem;GVitem;Vitem;echo:Fmissing;GFmissing:item;Fmissing', b'')),
                               (['miss'], (1, b'F', b'missing\n'))],
        'record_result_fields': [
            ([], (0, b'RRRVRIDxDxRRRRRok', b'')),
            (['field'], (1, b'R', b'carrier_no_value\n')),
            (['plain', 'extraction'], (1, b'R', b'carrier_no_value\n')),
            (['failed', 'value', 'argument'], (1, b'R', b'carrier_no_value\n')),
            (['failed', 'method', 'skips', 'argument'], (1, b'R', b'carrier_no_value\n')),
            (['reject', 'cleared', 'record', 'result', 'error'], (1, b'R', b'result_requires_real_error\n')),
            (['success'] * 6, (1, b'', b'result_no_error\n')),
            (['dump'] * 7, (0,
                            b'Robject(result)(1) {\n  ["success"]=>\n  object(Row)(2) {\n'
                            b'    ["version"]=>\n    int(7)\n'
                            b'    ["label"]=>\n    string(31) "heap-backed label with a \0 byte"\n  }\n}\n'
                            b'object(result)(1) {\n  ["success"]=>\n  object(DumpRecord)(2) {\n'
                            b'    ["details"]=>\n    array(1) {\n      ["active"]=>\n      bool(false)\n    }\n'
                            b'    ["label"]=>\n    string(2) "ok"\n  }\n}\n', b'')),
        ],
        'boxed_float_extraction': [([], (0, b'1.25|-0|0|null|null|null|null|5', b'')),
                                   (['wrong-kind'], (1, b'7.5', b'boxed_scalar_kind\n'))],
        'boxed_result_extraction': [
            ([], (0, b'Mfalse:DNULL:1:2|Mfalse:Ffalse:boxed extraction failed:DNULL:FsavedKMD', b'')),
            (['mixed'], (1, b'F', b'carrier_no_value\n')),
            (['dynamic', 'failure'], (1, b'F', b'carrier_no_value\n')),
            (['mixed', 'interpolation', 'failure'], (1, b'Fprior:', b'carrier_no_value\n')),
            (['mixed', 'interpolation', 'successful', 'null'], (0, b'prior:value=null', b'')),
            (['mixed-index-failure'] * 5, (1, b'F', b'carrier_no_value\n')),
            (['strict-key'] * 6, (1, b'prior:', b'boxed_missing_key\n')),
            (['scalar-index'] * 7, (1, b'MK', b'boxed_expected_container\n')),
            (['count-failure'] * 8, (1, b'F', b'carrier_no_value\n')),
            (['isset-failure'] * 9, (1, b'F', b'carrier_no_value\n')),
            (['foreach-failure'] * 10, (1, b'F', b'carrier_no_value\n')),
            (['success-null-error'] * 11, (1, b'D', b'result_no_error\n')),
        ],
        'falseable_mixed': [([], (0, b'Vpresent:false:Msentinel:Mfalse:NULL', b''))],
        'boxed_integer_operators': [
            ([], (0, b'RLR28:LR2:275281-8:275281-8', b'')),
            *[(['kind'] * n, (1, b'LR', b'boxed_scalar_kind\n')) for n in (1, 2)],
            *[(['shift'] * n, (1, b'LR', b'shift_count_out_of_range\n')) for n in (3, 4, 5, 6)],
            *[(['unary'] * n, (1, b'L', b'boxed_expected_integer\n')) for n in (7, 8)],
        ],
        'enum_presence': [([], (0, b'111|Z1F1', b'')),
                          (['fail'], (1, b'X', b'enum operand failed\n'))],
        'tagged_output': [([], (0, b'[falsenull]Array|Object|true|-17|1.25|Ma\0b|[Nfalse]0|text\0|0.5|0[falsefalsefalse]0truetrue|2.5|ok|Estored\0error', b'')),
                          (['fail'], (1, b'0|F', b'boxed_scalar_kind\n'))],
        'boxed_scalar_crossing': [([], (0, b'D-9223372036854775808|-0:-0|Ma\0b', b'')),
                                  (['mixed'], (1, b'm23', b'boxed_container_family_conversion\n')),
                                  (['dynamic', 'table'], (1, b'd31', b'boxed_container_family_conversion\n'))],
        'boxed_key_coalesce': [([], (0, b'Kname=false|KK0|[]|KFunknown|KFunknown|Funknown|Funknown|R7:99|8:31', b'')),
                               (['bad-receiver'], (1, b'K', b'boxed_expected_container\n')),
                               (['miss', 'throws'], (1, b'K', b'missing\n'))],
        'braced_interpolation': [([], (0, b'literal={2 + 3} $name Ada total=12|false:0:[]|Fnull=(unknown)|'
                                    b'Fmissing=(unknown)|quoted=inner 4 }|[]:0:false:1.25', b'')),
                                 (['strict'], (1, b'prior:', b'boxed_missing_key\n')),
                                 (['strict', 'result'], (1, b'prior:', b'carrier_no_value\n'))],
        'error_exits': [([], (0, b'DIO' + b'A\0B' * 24 + b':0117', b'')),
                        (['guard'], (1, b'DF', b'sequence_index_out_of_range\n')),
                        (['saved'] * 2, (0, b'DIOinstead', b'')),
                        (['rethrow'] * 3, (0, b'Ffirst', b'')),
                        (['range'] * 4, (1, b'F', b'Entry return is outside native int range\n'))],
        'error_result': [([], (0, b'17:Exception:' + provider_file + b':9:Exception:' + b'A\0B' * 24 + b':7D', b'')),
                         (['success', 'error'], (1, b'', b'result_no_error\n')),
                         (['dump'] * 3, (0,
                                         b'object(result)(1) {\n  ["success"]=>\n  int(0)\n}\n' * 2
                                         + (b'object(result)(1) {\n  ["failure"]=>\n  object(BookingFailure)(3) {\n'
                                            b'    ["message"]=>\n    string(9) "Exception"\n'
                                            b'    ["file"]=>\n    string(%d) "%s"\n'
                                            b'    ["line"]=>\n    int(1)\n  }\n}\n') % (len(main_file), main_file) * 2,
                                         b'')),
                         (['constructor'], (0, b'17:Exception:' + provider_file + b':9:ExceptionD:constructor failed', b''))],
        'error_regions': [([], (0, b'17:Bsame:parent:DF17:DIODIO7', b'')),
                          (['fail'], (0, b'17:Bsame:parent:DF17:DIOreplacement', b''))],
    }
    if args.check_program:
        if not args.case or args.check_leaks or not __debug__:
            parser.error('External checks require --case and enabled assertions without --check-leaks')
        check_program(args.check_program.resolve(strict=True), args.case, 'external', cases[args.case])
        raise SystemExit(0)
    jobs = [pool.submit(verify, mode, case, Path(tmp), expected)
            for case, expected in cases.items() if args.case in (None, case) for mode in ('cpp', 'llvm')]
    for job in jobs:
        job.result()
