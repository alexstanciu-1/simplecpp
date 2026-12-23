"""Grouped scalar text conformance and lifetime checks. Use fields.py's SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/scalar_text.py WORK --sanitize
"""
import json
from pathlib import Path
import sys
import tempfile

from census import FIXTURES, compile_one
from fields import clients, observe
from run import FLAGS, ROOT, TARGETS


def programs():
    # Keep the PHP binding checks independent of the filesystem fixture and
    # run the two other language member suites as their own application units.
    php = (FIXTURES/'format.phs').read_text()
    php = php[php.index('function check_string_bindings()'):].replace('return check_padding();', 'return 0;')
    php += (FIXTURES/'text.phs').read_text()
    php += r'''
if (check_string_bindings() !== 0 || check_text_helpers() !== 0) { return 1; }
$decimal = "+123";
echo (int)$decimal, ":", (string)3.5, ":", (string)null, ":", (string)false, "\n";
echo chr(255), chr(-1), ord(""), ord("A"), str_repeat("xy",2);
$s string="";
take($s,$ok) = stristr("abcdefghijklmnopqrstuvwxyz", "B");
if (!$ok || $s !== "bcdefghijklmnopqrstuvwxyz") { return 2; }
take($s,$ok) = stristr("short","missing");
if ($ok || $s !== "bcdefghijklmnopqrstuvwxyz") { return 3; }
take($d,$ok) = hex2bin("410042");
if (!$ok) { return 4; }
if ($d !== "A\0B") { return 4; }
'''
    yield 'phs', php
    for name, suffix in [('members.cpp','cpp'), ('js_members.js','js')]:
        yield suffix, (FIXTURES/name).read_text() + f'\nreturn check_{suffix}_members();\n'


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='scalar-text-', dir=work))
    print('Scalar text trial', trial, flush=True)
    config = trial/'production.json'
    config.write_text(json.dumps(dict(cxx='clang++', cache=str(trial/'cache'),
                                      flags=[*FLAGS,'-I',str(ROOT/'runtime/generated/public')])))
    expected = {}
    for suffix, source in programs():
        for target in TARGETS:
            result = compile_one(ROOT, ROOT/'build/clang', config, trial/(suffix+'-'+target), source, target, suffix)
            assert result[:2] == ['run', 0] and not result[3], (suffix, target, result)
            assert expected.setdefault(suffix, bytes.fromhex(result[2])) == bytes.fromhex(result[2])
    assert expected['phs'].endswith(b'123:3.5:null:false\n\xff\xff065xyxy')
    for client, sanitized in clients(work, trial):
        for suffix, source in programs():
            out, _, paths = client.build('text-'+suffix, source, suffix=suffix)
            programs_to_test = [out/'bin/program']
            if sanitized:
                programs_to_test.append(client.instrument(out, paths, sanitized))
            for program in programs_to_test:
                actual = observe(program)
                assert actual == (0,expected[suffix],b''), (program, actual, expected[suffix])
            print(client.name, suffix, 'passed', flush=True)


if __name__ == '__main__':
    main()
