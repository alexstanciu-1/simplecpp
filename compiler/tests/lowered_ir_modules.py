"""Verify module-selected runtime calls and source membership across the three emitters."""
import argparse
import json
import os
from contextlib import nullcontext
from database_desktop_native import private_database
from lowered_ir_regex_rewrites import TYPES, write_rewrite_module
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--filesystem', type=Path, default=root / 'build/clang/libscpp_filesystem.a')
profile = parser.add_mutually_exclusive_group()
profile.add_argument('--mysqli', type=Path, help='Run the database binding fixture with the configured provider')
profile.add_argument('--numeric', action='store_true', help='Run optional-width conversions against the numeric publication')
profile.add_argument('--process', type=Path, help='Run the process fixture with this configured module archive')
profile.add_argument('--regex', type=Path, help='Run the regular expression fixture with this configured module archive')
profile.add_argument('--fcgi', type=Path, help='Run the FastCGI Unix socket fixture with this configured module archive')
profile.add_argument('--curl', type=Path, help='Run the local-file curl fixture with this configured module archive')
profile.add_argument('--io', type=Path, help='Run the stream fixture with this configured module archive')
profile.add_argument('--json', type=Path, help='Run the JSON fixture with this configured module archive')
profile.add_argument('--datetime', type=Path, help='Run the datetime fixture with this configured module archive')
parser.add_argument('--private-server', action='store_true', help='Start an isolated Unix-socket MariaDB for the mysqli fixture')
parser.add_argument('--private-default-endpoint', action='store_true', help='Exercise both no-argument connections in a private loopback network')
parser.add_argument('--parent-netns', type=int, help=argparse.SUPPRESS)
parser.add_argument('--mysqli-socket', type=Path, help='Also exercise live operations against this private test server')
parser.add_argument('--callback-tables', action='store_true', help='Exercise ordered regex replacement tables')
parser.add_argument('--rewrite-subject', choices=[*TYPES, 'all'], help='Check every published preg_filter/preg_replace rule shape and arity for this subject')
parser.add_argument('--mode', action='append', choices=('cpp', 'llvm'), help='Run only the selected backend(s)')
parser.add_argument('--check-leaks', action='store_true')
args = parser.parse_args()
module = 'mysqli_module' if args.mysqli else 'numeric_module' if args.numeric else 'regex_module' if args.regex else 'fcgi_module' if args.fcgi else 'curl_module' if args.curl else 'process_module' if args.process else 'io_module' if args.io else 'json_module' if args.json else 'datetime_module' if args.datetime else 'runtime_module'
if args.callback_tables:
    if not args.regex:
        parser.error('--callback-tables requires --regex')
    module = 'regex_tables'
if args.rewrite_subject:
    if not args.regex or args.callback_tables:
        parser.error('--rewrite-subject requires --regex and its own fixture')
    module = 'rewrite_shapes'
manifest = root / 'compiler/tests/fixtures/lowered_ir' / module / 'module.json'


def check_unsigned_transport(mode, out):
    if mode == 'llvm':
        declaration = 'extern "C" uint64_t fn_forward_ticks(uint64_t);'
        function = 'fn_forward_ticks'
        units = [out / 'calendar/ticks.ll']
    else:
        if mode == 'cpp':
            definition = out / 'calendar/ticks.cpp'
            function = 'scpp_scalar::fn_forward_ticks'
        else:
            header, = (h for h in out.rglob('*.hpp') if ' forward_ticks_(' in h.read_text())
            definition = header.with_suffix('.cpp')
            function = 'App::forward_ticks_'
        declaration = f'#include "{definition}"'
        units = []
    probe = out / 'unsigned.cpp'
    probe.write_text(f"""#include <cstdint>
#include <type_traits>
{declaration}
static_assert(std::is_same_v<decltype(&{function}), uint64_t(*)(uint64_t)>);
int main() {{
    return {function}(UINT64_MAX) == UINT64_MAX && {function}(UINT64_C(1) << 63) == (UINT64_C(1) << 63) ? 0 : 1;
}}
""")
    exe = out / 'unsigned'
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    probe, *units, args.archive, '-o', exe], check=True)
    subprocess.run([exe], check=True, timeout=5)


def check_fcgi(exe, out):
    sock = out / 'service.sock'
    idle = subprocess.run([exe, 'idle'], cwd=out, capture_output=True, timeout=5)
    assert (idle.returncode, idle.stdout, idle.stderr) == (0, b'', b''), idle
    assert not sock.exists()
    missing = subprocess.run([exe, 'idle', 'extract'], cwd=out, capture_output=True, timeout=5)
    assert (missing.returncode, missing.stdout, missing.stderr) == (1, b'', b'carrier_no_value\n'), missing
    missing_argument = subprocess.run([exe, 'idle', 'extract', 'argument'], cwd=out, capture_output=True, timeout=5)
    assert (missing_argument.returncode, missing_argument.stdout, missing_argument.stderr) == (1, b'', b'carrier_no_value\n'), missing_argument
    assert not sock.exists()
    server = subprocess.Popen([exe], cwd=out, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    try:
        until = time.monotonic() + 5
        while not sock.is_socket():
            if server.poll() is not None or time.monotonic() > until:
                raise AssertionError('FastCGI listener failed to start')
            time.sleep(.01)
        for body, expected in (
                (b'012345678', b'Status: 413 Payload Too Large\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'),
                (b'A\0B', b'Status: 201\r\nSet-Cookie: first=1\r\nSet-Cookie: second=2\r\nContent-Type: application/json; charset=utf-8\r\nContent-Length: 3\r\n\r\nA\0B'),
                (b'', b'Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n')):
            response = subprocess.run(['cgi-fcgi', '-bind', '-connect', sock], input=body,
                                      env={'PATH': os.defpath, 'REQUEST_METHOD': 'POST', 'REQUEST_URI': '/receipt?k=7',
                                           'QUERY_STRING': 'k=7', 'HTTP_X_PROBE': 'seen', 'CONTENT_LENGTH': str(len(body))},
                                      capture_output=True, timeout=5, check=True)
            assert response.stdout == expected and response.stderr == b'', response
        stdout, stderr = server.communicate(timeout=5)
        assert (server.returncode, stdout, stderr) == (1, b'seen|POST|/receipt|k=7|A\0B', b'FastCGI exchange has finished\n'), (server.returncode, stdout, stderr)
        assert not sock.exists()
    finally:
        if server.poll() is None:
            server.kill()
        server.communicate()


def check_json_publication(exe, out, mode):
    examples = [
        r'{"path":"a/b","é/😀":"quote\"\\\u0000\u000b\b\f\n\r\t","empty":{},"list":[],"0":{"0":[true,null]}}',
        r'{"format":"scpp-cpp-program-v3","translation_units":["entry.cpp"],"build":{"inputs":{"entry":"confirmed"},"untouched":17},"source_root":"/workspace/src","tags":["a/b","é/😀"]}',
        '[0.1,1.25,1.0,0.0,-0.0,1e-4,9.999999999999999e-5,1e-5,1e16,1e17,1e20,-1e20,'
        '1.0000000000000002,2.2250738585072014e-308,5e-324,-5e-324,1.7976931348623157e308]',
    ]
    for source in examples:
        expected = subprocess.check_output([
            args.php, '-d', 'serialize_precision=-1', '-r',
            'echo json_encode(json_decode($argv[1], flags: JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);',
            '--', source,
        ])
        run = subprocess.run([exe, 'publication', source], cwd=out, capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (mode, source, run, expected)


def check(mode, work):
    out = work / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, manifest, out], cwd=root, check=True)
    if mode == 'llvm':
        units = sorted(out.rglob('*.ll'))
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units += [native / name for name in ('entry.cpp', 'cleanup.cpp', 'errors.cpp', 'boxed.cpp', 'packs.cpp')]
        bridge = out / 'runtime_bindings.cpp'
        if args.json:
            fields = next(unit for unit in units if unit.name == 'document.ll').read_text()
            for record in ('r_ReaderFields', 'r_DocumentFields'):
                assert f'load %{record},' not in fields and f'store %{record} %' not in fields
            reserve = fields.split('define internal void @init_r_ReaderFields(', 1)[1].split('ret void', 1)[0]
            defaults = fields.split('define internal void @init_r_DocumentFields(', 1)[1].split('ret void', 1)[0]
            assert '@scpp_json_document_default_field(ptr %f0)' in defaults
            assert '@scpp_json_node_default_field(ptr %f1)' in defaults
            assert 'store %r_ReaderFields zeroinitializer' in reserve
            assert '@scpp_json_pull_reader_' not in reserve
            _, first, second = fields.split('invoke void @scpp_json_pull_reader_default_field', 2)
            assert '@scpp_json_pull_reader_' not in first.split('resume ', 1)[0]
            rollback = second.split('resume ', 1)[0]
            assert rollback.count('@scpp_json_pull_reader_') == 1
            assert rollback.index('@scpp_json_pull_reader_drop') < rollback.index('@scpp_json_document_drop')
        if module == 'runtime_module':
            assert bridge.read_text().count('::scpp::fs::basename(*value0)') == 1
        if args.regex or module == 'runtime_module':
            units.extend([native / 'owners.cpp', native / 'hashes.cpp'])
        elif args.process or args.mysqli or args.json:
            units.append(native / 'owners.cpp')
        if module == 'regex_module':
            publication = json.loads((root / 'runtime/metadata/regex_publication.json').read_text())
            adapters = bridge.read_text()
            calls = set(publication['functions'])
            calls.update(f'preg_match_{shape}_{mode}' for shape in ('named', 'numbered')
                         for mode in publication['capture_modes'])
            orientations = ('numbered', 'named_rows', 'named_columns', 'set_order_numbered',
                            'pattern_order_numbered', 'set_order_named', 'pattern_order_named')
            calls.update(f'preg_match_all_{shape}_{mode}' for shape in orientations
                         for mode in publication['capture_modes'])
            missing = [name for name in sorted(calls) if f'#include <scpp/regex/{name}.hpp>' not in adapters]
            assert not missing, missing
        if args.mysqli:
            catalog = json.loads((root / 'runtime/metadata/mysqli_publication.json').read_text())
            published = {entry['native'] for entry in catalog['operations']}
            adapters = bridge.read_text()
            missing = {name for name in published if f'::scpp::mysqli_api::{name}(' not in adapters}
            assert not missing, missing
        if args.fcgi or args.curl:
            family = 'fcgi' if args.fcgi else 'curl'
            publication = json.loads((root / f'runtime/metadata/{family}_publication.json').read_text())
            adapters = bridge.read_text()
            for operation in publication['operations']:
                assert f"::scpp::{family}::{operation['native']}(" in adapters, operation['native']
        units.append(bridge)
    else:
        units = sorted(out.rglob('*.cpp'))
    exe = out / 'app'
    external = []
    if args.mysqli:
        external.append(args.mysqli.parent / 'mysqli-deps/libmariadb.so')
    if args.regex:
        external.append(args.regex.parent / 'regex-deps/libpcre2-8.so')
    if args.fcgi or args.curl:
        family, archive = ('fcgi', args.fcgi) if args.fcgi else ('curl', args.curl)
        external.append(archive.parent / f'{family}-deps/lib{family}.so')
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    *units, *([] if args.numeric else [args.mysqli or args.regex or args.fcgi or args.curl or args.process or args.io or args.json or args.datetime or args.filesystem]), args.archive, *external, *(['-fsanitize=leak'] if args.check_leaks else []), '-o', exe], check=True)
    if args.mysqli:
        cases = [([], (0, b'batch|closed', b'')),
                                    (['invalid'], (1, b'batch|closed|final', b'invalid typed cursor layout code\n'))]
        if args.mysqli_socket:
            (out / 'live.sock').symlink_to(args.mysqli_socket.resolve())
            cases.append((['live', 'database'], (0, b'batch|closed|floats:1.25,-7.5|sum:-6.25|slice:1.25|bound:-2.5,6.25|query:123|rows:17,41|commit|buffered:9:41', b'')))
            cases.append((['live', 'database', 'invalid'], (1, b'batch|closed|retained:1.25', b'typed cursor slot has wrong type or is null\n')))
            cases.append((['live', 'database', 'php', 'receiver', 'forms'], (0, b'batch|closed|score:2.5|rows:4,4,17', b'')))
            cases.append((['live', 'database', 'php', 'receiver', 'forms', 'missing'], (1, b'batch|closed|score:2.5|missing:|final', b'carrier_no_value\n')))
            cases.append((['live', 'database', 'query', 'extract'], (1, b'batch|closed|floats:1.25,-7.5|sum:-6.25|slice:1.25|bound:-2.5,6.25|retained rows:1', b'carrier_no_value\n')))
        if args.private_default_endpoint:
            cases.append((['default'] * 8, (0, b'batch|closed|default:3306,3306', b'')))
        for arguments, expected in cases:
            result = subprocess.run([exe, *arguments], cwd=out, capture_output=True, timeout=5, env=db_env)
            assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)
        return
    if args.numeric:
        expected = b'-128:-32768:-2147483648:65535:4294967295|-128:65535:65535|-7:-2|48:3|2147483647:1073741823|compound:8|wrap:0:4294967295|promoted:4294967293:4294967293|width:0:14|cmp|unary:-2:4294967295:4294967294|trunc:-12:127|mixed:-37.75:-37.75:-37'
        expected += b'|hash:18087187388830272498:14695981039346656037'
        expected += (b'|arith:14:10:24:6:0|bits:0:14:14:48:3|compare:010011|same:100101'
                     b'|sign:12:-12:-13|wide:17:17|assign:14:12:24:12:0:12:0:12:48:12:17|update:18:19:18:17')
        normal = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
        assert (normal.returncode, normal.stdout, normal.stderr) == (0, expected, b''), (mode, normal)
        failed = subprocess.run([exe, 'overflow'], cwd=out, capture_output=True, timeout=5)
        assert (failed.returncode, failed.stdout, failed.stderr) == (
            1, expected + b'|retained:-128', b'integer_cast_out_of_range\n'), (mode, failed)
        zero = subprocess.run([exe, 'divide', 'zero'], cwd=out, capture_output=True, timeout=5)
        assert (zero.returncode, zero.stdout, zero.stderr) == (
            1, expected + b'|retained:12', b'division_by_zero\n'), (mode, zero)
        negative = subprocess.run([exe, 'negative', 'to', 'unsigned'], cwd=out, capture_output=True, timeout=5)
        assert (negative.returncode, negative.stdout, negative.stderr) == (
            1, expected + b'|retained:4294967295', b'integer_cast_out_of_range\n'), (mode, negative)
        compound = subprocess.run([exe, 'compound', 'write', 'back', 'overflow'], cwd=out, capture_output=True, timeout=5)
        assert (compound.returncode, compound.stdout, compound.stderr) == (
            1, expected + b'|rhs|retained:8', b'integer_cast_out_of_range\n'), (mode, compound)
        shift = subprocess.run([exe, 'shift', 'count', 'outside', 'operand', 'width'], cwd=out, capture_output=True, timeout=5)
        assert (shift.returncode, shift.stdout, shift.stderr) == (
            1, expected + b'|retained:8', b'shift_count_out_of_range\n'), (mode, shift)
        floating = subprocess.run([exe, 'float', 'past', 'signed', 'byte', 'upper', 'bound'], cwd=out, capture_output=True, timeout=5)
        assert (floating.returncode, floating.stdout, floating.stderr) == (
            1, expected + b'|retained:127', b'integer_cast_out_of_range\n'), (mode, floating)
        for count, result in enumerate([
            (0, b'-9:65535:4294967295', b''),
            (1, b'', b'carrier_no_value\n'),
            (1, b'-9:', b'carrier_no_value\n'),
            (1, b'-9:65535:', b'carrier_no_value\n'),
        ]):
            observed = subprocess.run([exe, *['arg'] * (7 + count)], cwd=out, capture_output=True, timeout=5)
            assert (observed.returncode, observed.stdout, observed.stderr) == result, (mode, count, observed)
        return
    if args.rewrite_subject:
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=10)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'', b''), (mode, run)
        return
    if args.callback_tables:
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'A|before:D:after||selected:DA\0B', b''), (mode, run)
        bad = subprocess.run([exe, 'extract'], cwd=out, capture_output=True, timeout=5)
        assert (bad.returncode, bad.stdout, bad.stderr) == (
            1, b'A|before:D:after||selected:DA|retained:A\0B:0', b'carrier_no_value\n'), (mode, bad)
        missing = subprocess.run([exe, 'lookup', 'absent'], cwd=out, capture_output=True, timeout=5)
        assert (missing.returncode, missing.stdout, missing.stderr) == (
            1, b'A|before:D:after||selected:D|missingD', b'hash_missing_key\n'), (mode, missing)
        return
    if args.regex:
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
        expected = '🇷🇴|'.encode() + br'a\.b\/|2:3|ba' + b'\0ab|bX:2'
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (mode, run)
        failed = subprocess.run([exe, 'bad-pattern'], cwd=out, capture_output=True, timeout=5)
        assert (failed.returncode, failed.stdout, failed.stderr) == (1, expected + b'|retained:aa', b'carrier_no_value\n'), (mode, failed)
        empty = subprocess.run([exe, 'empty', 'match'], cwd=out, capture_output=True, timeout=5)
        assert (empty.returncode, empty.stdout) == (1, expected + b'|empty-invoked'), (mode, empty)
        assert empty.stderr == b'std::exception\n', (mode, empty)
        flags = subprocess.run([exe, 'wrong', 'capture', 'flags'], cwd=out, capture_output=True, timeout=5)
        assert (flags.returncode, flags.stdout, flags.stderr) == (
            1, expected + '|flags:71:αa!'.encode(), b'capture flags do not match callback row\n'), (mode, flags)
        return
    if args.fcgi:
        check_fcgi(exe, out)
        return
    if args.curl:
        (out / 'empty.bin').touch()
        (out / 'receipt.bin').write_bytes(b'A\0B')
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'A\0B|0|A\0B', b''), (mode, run)
        failed = subprocess.run([exe, 'closed-handle'], cwd=out, capture_output=True, timeout=5)
        assert (failed.returncode, failed.stdout, failed.stderr) == (1, b'A\0B|0', b'carrier_no_value\n'), (mode, failed)
        return
    if args.process:
        (out / 'fixture-php').symlink_to(shutil.which(args.php))
        (out / 'worker.php').symlink_to(root / 'compiler/host/fragment_worker.php')
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=10)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'A\0B|a b;*|problem|127', b''), (mode, run)
        failed = subprocess.run([exe, 'closed-child'], cwd=out, capture_output=True, timeout=5)
        assert (failed.returncode, failed.stdout, failed.stderr) == (1, b'', b'carrier_no_value\n'), (mode, failed)
        absent = subprocess.run([exe, 'absent-channel', 'extra'], cwd=out, capture_output=True, timeout=5)
        assert (absent.returncode, absent.stdout, absent.stderr) == (1, b'', b'carrier_no_value\n'), (mode, absent)
        return
    if args.io:
        run = subprocess.run([exe], cwd=out, input=b'in', capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'in:A\0B', b'err'), (mode, run)
        assert (out / 'receipt.bin').read_bytes() == b'A\0B\n"a,b",c\n'
        failed = subprocess.run([exe, 'closed'], cwd=out, input=b'in', capture_output=True, timeout=5)
        assert (failed.returncode, failed.stdout, failed.stderr) == (1, run.stdout, b'errstream is closed\n'), (mode, failed)
        return
    if args.json:
        old_syntax = work / (mode + '-old-marker')
        old_syntax.mkdir()
        (old_syntax / 'module.json').write_text('{"entry":"main.phs","dependencies":{"runtime":{"modules":["json"]}}}')
        (old_syntax / 'main.phs').write_text('data struct Packet { public int $id; } json_decode_as("{}", Packet::class);')
        rejected = subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, old_syntax / 'module.json', old_syntax / 'out'],
                                  cwd=root, capture_output=True)
        assert rejected.returncode and b'Use json_decode_as<Record>(text)' in rejected.stderr, rejected.stderr
        run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, br'{"n":0,"s":"A\u0000B"}|[false,7]|false|17|null|"A\u0000B"|1.25|local:0.125:-3.25:-3.25|false|null|0.125|null|""|null|replacement failed|"long enough to allocate: A\u0000B"|object|lines|1e9999|row|42' + b'|A\0B|duplicate object key "\xc3\xa9"', b''), (mode, run)
        failed = subprocess.run([exe, 'bad-document'], cwd=out, capture_output=True, timeout=5)
        assert failed.returncode == 1 and failed.stdout == run.stdout.replace(b'local:0.125:-3.25:-3.25', b'local:0.125:7.5:7.5') + b'|retained:object', (mode, failed)
        assert failed.stderr == b'carrier_no_value\n', (mode, failed)
        check_json_publication(exe, out, mode)
        return
    if args.datetime:
        check_unsigned_transport(mode, out)
        run = subprocess.run([exe], cwd=out, env={**os.environ, 'TZ': 'UTC0'}, capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'86400:x:0:1:86400', b''), (mode, run)
        return
    environment = {**os.environ, 'SCPP_CATEGORY11_EMPTY': '', 'SCPP_CATEGORY11_VALUE': 'ok:é'}
    environment.pop('SCPP_CATEGORY11_ABSENT', None)
    cli = subprocess.run([exe, 'cli', 'two words', '', 'é'], cwd=out, env=environment, capture_output=True, timeout=5)
    assert (cli.returncode, cli.stdout, cli.stderr) == (0, 'ok:é'.encode(), b''), (mode, cli)
    overflow = subprocess.run([exe, 'replace', 'byte', 'with', 'larger', 'integer'], cwd=out, capture_output=True, timeout=5)
    assert (overflow.returncode, overflow.stdout, overflow.stderr) == (1, b'5=255', b'integer_cast_out_of_range\n'), (mode, overflow)
    (out / 'receipt.csv').write_bytes(b'A\0B')
    (out / 'large.bin').write_bytes(b'A\0B' * 64)
    (out / 'receipt.link').symlink_to('receipt.csv')
    listing = out / 'listing'
    listing.mkdir()
    for entry in ['z.txt', 'A.txt']:
        (listing / entry).touch()
    (out / 'empty-listing').mkdir()
    run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
    assert not (out / 'bookings').exists(), mode
    expected = (
        b'bookings:invoice.csv:receipt.csv:dir:file:3:90:bytes=3:fs_size: cannot determine file size:'
        b'wrote=3:other.bin|Z\0ZbZ/3/A<br>\nB/ab.c./a\r\n|A\0B|A\0B|receipt.csv|A\0B|A\0B|'
        + b'A\0B' * 64
        + b'|A<br>\nB|A\nB|keep||A\0B|A\0B|abin|ac|A.txt:z.txt|z.txt|b\0c:d|second,field|a/b\0c:d|a+b+c|X:Y'
        b'|415c3042:410042|aBCAbcTwo WordsyX|abcd|a%20b%2B:a b+:a+b%2B:a b+|AA:Z:cba:nop'
        b'|A=B:A=3DB|a..:abZf:cd|XbYd:one/two|1,234.00:a&lt;b:ZBZ|truetruetrue|000000|11223|2220|00:xyxy:!b:ff'
        b'|trimset:abcd|chunk:41420d0a:a<br />\nb|html:&lt;:&amp;:&amp;amp;|csv:y:y;z:y;z|replace:XBX:2:xBx'
        b'|pad:a  :.a..|span:2121|offset:3311:a:abcA|sub:bc:aXbc:00|count:10|words:One-Two:one two:one\ntwo:abc/def|xyxa:axyx'
    )
    member_prefix = (b'|trim:Ab:Ab : Ab|case:abab:ABAB:AbAbAbAb|match:1:1:1|replace:xx:xAb'
                     b'|pad:  AbAb:xyAbAb:AbAb  :AbAbxy|pos:0:2:2:0')
    member_suffix = b'|count:2:1:0|split:A/A/:A/A'
    expected += member_prefix + b'|past:-1|slice:bAb:bA' + member_suffix
    expected += member_prefix + b'|past:4|slice:bAb:b' + member_suffix
    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (mode, run)

    assert (out / 'moved.bin').read_bytes() == b'A\0B', mode
    assert (out / 'receipt.csv').read_bytes() == b'A\0B', mode
    assert (out / 'new.csv').read_bytes() == b'', mode
    for name in ('original.bin', 'duplicate.bin', 'other.bin'):
        assert not (out / name).exists(), (mode, name)

    extraction = subprocess.run([exe, *(['missing'] * 9)], cwd=out, capture_output=True, timeout=5)
    assert (extraction.returncode, extraction.stdout, extraction.stderr) == (1, b'1:3', b'carrier_no_value\n'), (mode, extraction)

    failed = subprocess.run([exe, 'bad-index'], cwd=out, capture_output=True, timeout=5)
    assert failed.returncode != 0 and failed.stdout == run.stdout + b'|a', (mode, failed)
    assert failed.stderr == b'sequence_index_out_of_range\n', (mode, failed)

    html = subprocess.run([exe, 'unsupported', 'double', 'encode'], cwd=out, capture_output=True, timeout=5)
    assert (html.returncode, html.stdout, html.stderr) == (
        1, b'original', b'htmlspecialchars(): double_encode must be true\n'), (mode, html)

    policy = subprocess.run([exe, 'negative', 'position'], cwd=out, capture_output=True, timeout=5)
    assert (policy.returncode, policy.stdout, policy.stderr) == (
        1, b'2|done', b'Search position must be nonnegative\n'), (mode, policy)

    absent = subprocess.run([exe, *(['absent'] * 8)], cwd=out, capture_output=True, timeout=5)
    assert (absent.returncode, absent.stdout, absent.stderr) == (1, b'1:19', b'std::exception\n'), (mode, absent)

    for count, message in [(6, b'negative string parts reserve'), (7, b'negative text builder reserve')]:
        rejected = subprocess.run([exe, *(['reserve'] * count)], cwd=out, capture_output=True, timeout=5)
        assert (rejected.returncode, rejected.stdout, rejected.stderr) == (
            1, b'A\0B42', message + b'\n'), (mode, rejected)

    if mode == 'llvm':
        changed = work / 'edited-module'
        shutil.copytree(manifest.parent, changed)
        (changed / 'collection_helpers.phs').write_text('function check_collection_helpers(): int { return 0; }')
        (changed / 'text.phs').write_text('function check_text_helpers(): int { return 0; }')
        (changed / 'predicates.phs').write_text('function check_predicates(): int { return 0; }')
        (changed / 'query.phs').write_text('function check_query_bindings(): int { return 0; }')
        (changed / 'locks.phs').write_text('function check_locks(): int { return 0; }')
        (changed / 'padding.cpp').write_text('int check_padding() { return 0; }')
        (changed / 'members.cpp').write_text('int check_cpp_members() { return 0; }')
        (changed / 'js_members.js').write_text('function check_js_members(): int { return 0; }')
        (changed / 'main.phs').write_text('echo filename("hello"); return 0;')
        (changed / 'format.phs').write_text('function filename(string $path): string { return $path; }')
        subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, changed / 'module.json', out], cwd=root, check=True)
        assert not bridge.exists(), 'unused generated runtime binding survived its last caller'
        subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, manifest, out], cwd=root, check=True)
        assert bridge.read_text().count('::scpp::fs::basename(*value0)') == 1


socket_wrapper = os.environ.get('SCPP_TEST_SOCKET_WRAPPER') if args.private_default_endpoint else None
db_env = None
if args.private_default_endpoint:
    if not args.mysqli or args.mysqli_socket:
        parser.error('--private-default-endpoint requires --mysqli and creates its own database')
    if not socket_wrapper:
        netns = Path('/proc/self/ns/net').stat().st_ino
        if args.parent_netns is None:
            os.execvp('unshare', ['unshare', '--map-root-user', '--net', sys.executable, __file__,
                                  *sys.argv[1:], '--parent-netns', str(netns)])
        if args.parent_netns == netns or os.getuid() != 0:
            raise RuntimeError('Expected a new user and network namespace')
        subprocess.run(['ip', 'link', 'set', 'lo', 'up'], check=True)
    args.private_server = True
if args.private_server and (not args.mysqli or args.mysqli_socket):
    parser.error('--private-server requires --mysqli and creates its own socket')
if module == 'runtime_module':
    subprocess.run([args.php, root / 'compiler/tests/lowered_ir_string_arities.php', manifest], cwd=root, check=True)
with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    if args.rewrite_subject:
        fixture = work / 'fixture'
        fixture.mkdir()
        manifest, cases = write_rewrite_module(root, fixture, args.rewrite_subject)
        print(f'{cases} published rewrite cases per backend', flush=True)
    if socket_wrapper:
        shim = Path(socket_wrapper).resolve(strict=True)
        network = work / 'network'
        network.mkdir(mode=0o700)
        db_env = {**os.environ, 'LD_PRELOAD': str(shim), 'SOCKET_WRAPPER_DIR': str(network),
                  'SOCKET_WRAPPER_DEFAULT_IFACE': '1'}
        # Verify an ephemeral IPv4 listener is backed by a private Unix socket before starting MariaDB.
        subprocess.run([sys.executable, '-c', 'import os, pathlib, socket; '
                        's=socket.socket(); s.bind(("127.0.0.1",0)); s.listen(); '
                        'assert any(p.is_socket() for p in pathlib.Path(os.environ["SOCKET_WRAPPER_DIR"]).iterdir())'],
                       env=db_env, check=True)
    with private_database(work, default_endpoint=args.private_default_endpoint, server_env=db_env) if args.private_server else nullcontext(args.mysqli_socket) as sock:
        if socket_wrapper and not (network / 'T010CEA').is_socket():
            raise RuntimeError('MariaDB did not publish port 3306 in the private socket network')
        args.mysqli_socket = sock
        with ThreadPoolExecutor(max_workers=3) as pool:
            jobs = [pool.submit(check, mode, work) for mode in (args.mode or ('cpp', 'llvm'))]
            for job in jobs:
                job.result()
