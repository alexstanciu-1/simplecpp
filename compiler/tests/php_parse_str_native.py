"""Compare PHP query tables recursively, including key kind, order and byte values."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import ROOT, invoke, service


from php_parse_str_cases import body, walk


with tempfile.TemporaryDirectory(prefix='scpp-query-') as directory:
    work = Path(directory)
    app, output = work/'app', work/'out'
    app.mkdir()
    (app/'module.json').write_text('{}')
    main = app/'main.phs'
    failures = ''
    for q in ['ok=new&a[-1]=x', 'ok=new&2147483648=x', 'a[2147483647]=x&a[]=y']:
        failures += '$out=["original"=>"ok"]; try {parse_str("' + q + '",$out);return 1;} catch (Exception $e) {dump_query($out);}'
    main.write_text(walk + body + failures)
    proc = service(app, output)
    try:
        result = invoke(proc)
        assert 'error' not in result, result
        manifest = json.loads((output/'manifest.json').read_text())
        units = [output/u for u in manifest['translation_units']]
        assert any('::scpp::php::parse_str(' in unit.read_text() for unit in units)
        subprocess.run([sys.argv[1], '-std=c++23', '-stdlib=libc++', '-I', ROOT/'runtime/generated/public',
                        *units, *manifest['link_inputs'], '-o', work/'run'], check=True)
        expected = subprocess.run(['php', '-n', '-d', 'display_errors=stderr', '-d', 'max_input_vars=1000',
                                   '-d', 'max_input_nesting_level=64', '-r', walk + body], capture_output=True, check=True)
        actual = subprocess.run([work/'run'], capture_output=True)
        assert actual.returncode == 0, (actual.stderr, actual.stdout[-300:])
        assert actual.stdout == expected.stdout + b'[s6f726967696e616c:6f6b;]' * 3, (actual.stdout, expected.stdout)
        assert actual.stderr.count(b'Input variables exceeded 1000') == expected.stderr.count(b'Input variables exceeded 1000') == 2
        for bad in ['$out dynamic=[]; parse_str("a=1",$out);', 'parse_str("a=1",[]);']:
            main.write_text(bad)
            result = invoke(proc)
            assert 'error' in result, result
    finally:
        proc.stdin.close()
        proc.wait()
