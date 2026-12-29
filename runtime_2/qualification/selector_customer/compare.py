import subprocess
cases = [
    '{"Orders":[{"unused":[null,false,2.5]}],"Address":{"City":{"Population":10,"Name":"Montr\\u00e9al"}},"Towns":[{"Population":100,"Name":"Oslo"}],"Codes":[4,9],"Active":true,"Id":0}',
    '{"Id":3}',
    '{"Id":0,"Active":false,"Codes":[],"Towns":[],"Address":{}}',
    '{"Id":-9223372036854775808,"Towns":[{},{"Name":""},{"Name":"A\\u0000B"}],"Address":{"City":{}}}',
    '{"Id":9223372036854775807,"Orders":{"bogus":{"more":[null]}}, "Address":{"City":{"Name":"heap-backed label beyond inline space","Population":{"any":true}}}}',
    '{"Codes":[false]}',
    '{"Orders":[1,]}',
    '{"Orders":{"a":1,"a":2}}',
    '{"Id":1,"Id":2}',
    '{"Id":3} false',
    '{}',
    '{',
    '',
    '[]',
    '{"Id":1,"Unknown":false}',
    '{"Id":1,"Unknown" false}',
    '{"Id":1,"Id" false}',
    '{"Id":1,"Address":{"City":{"Name":"heap-backed prior field text","Unknown":false}}}',
    '{"Id":1,"Towns":[{"Name":"heap-backed prior field text"},{"Name":5}]}',
    '{"Id":1,"Active":null}',
    '{"Id":1,"Codes":null}',
    '{"Id":1,"Address":null}',
    '{"Id":1,"Codes":[1e0]}',
    '{"Id":9223372036854775808}',
    '{"Id":1,"Orders":[' + '[' * 126 + '0' + ']' * 126 + ']}',
    '{"Id":1,"Orders":[' + '[' * 127 + '0' + ']' * 127 + ']}',
    bytes(b'{"Id":1,"Orders":"\xff"}'),
]
def compare(native, binary):
    checked_errors = 0
    for source in cases:
        first = subprocess.run([native, source], capture_output=True, timeout=5)
        second = subprocess.run([binary, source], capture_output=True, timeout=5)
        assert (first.returncode, first.stderr) == (0, b''), (source, first)
        assert (second.returncode, second.stderr) == (0, b''), (source, second)
        if first.stdout.startswith(b'error|'):
            prefix, old_origin, old_line, prior = first.stdout.rsplit(b'|', 3)
            seen, origin, line, preserved = second.stdout.rsplit(b'|', 3)
            assert (seen, preserved) == (prefix, prior), (source, first.stdout, second.stdout)
            assert (old_origin, old_line) == (b'', b'0'), first.stdout
            assert origin == b'runtime-json-reader/pull_reader.phs' and int(line) > 0, second.stdout
            checked_errors += 1
            print(repr(source)[:100], seen, origin, line)
        else:
            assert first.stdout == second.stdout, (source, first.stdout, second.stdout)
            print(repr(source)[:100], first.stdout)
    print(f'{len(cases)} cases, {checked_errors} checked failures. Native diagnostics are originless; installed diagnostics retain the pull-reader source site.')
