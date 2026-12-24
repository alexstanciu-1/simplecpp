"""RT3.3 grouped text writes and diagnostics. See fields.py for SDK layout."""
import json
from pathlib import Path
import sys
import tempfile

from census import compile_one
from fields import clients, observe
from run import FLAGS, ROOT, TARGETS, run


SOURCE = r'''
function observed(string $s, int $digit, int &$trace):string {
    $trace = 10 * $trace + $digit;
    return $s;
}
function replace_through(string $s, int &$count):string {
    return str_ireplace("a", "!", $s, $count);
}
function must_fail():string { throw new Exception("subject failed"); }

$args = cli_arguments();
if (count($args) > 1) {
    echo str_decrement($args[1]);
    return 3;
}

$count = 777;
$trace = 0;
echo str_replace(observed("a", 1, $trace), observed("!", 2, $trace),
                 observed("aAa", 3, $trace), $count), "|", $count, "|", $trace, "|";
echo replace_through("aAa", $count), "|", $count, "|";
echo str_replace("", "x", "abc", $count), "|", $count, "|";
echo str_ireplace("aa", "aa", "aaaAA", $count), "|", $count, "|";
echo str_ireplace("more", "", "a", $count), "|", $count, "|";
echo str_replace("aa", "aaa", "aaaaa", $count), "|", $count, "|";
echo str_replace("X", "", "XX", $count), "|", $count, "|";
echo str_replace("a", "b", "aba"), "|", str_ireplace("a", "b", "aBa"), "|";
$subject = "aB\0Ab\0c";
$subject = str_ireplace("ab\0", "!\0", $subject, $count);
echo $subject, "|", $count, "|";
echo str_replace("!\0", "X", $subject, $count), "|", $count, "|";
echo str_ireplace(chr(192), chr(200), chr(192) . chr(224), $count), "|", $count, "|";
$count = 37;
try {
    echo str_replace("a", "b", must_fail(), $count);
} catch (Exception $e) {
    echo $count, "|";
}
echo str_decrement(string:"1"), "|", str_decrement("10a"), "|", str_decrement("aa"), "|";
echo str_decrement("A0"), "|", str_decrement("100"), "|", str_decrement("Z0aA"), "|";
echo str_decrement("21B"), "|", str_decrement("a10"), "|", str_decrement("B"), "|";
return 0;
'''

EXPECTED = (b'!A!|2|123|!!!|3|abc|0|aaaaA|2|a|0|aaaaaaa|2||2|bbb|bBb|'
            b'!\0!\0c|2|XXc|2|\xc8\xe0|1|37|0|9z|z|9|99|Y9zZ|21A|a09|A|')
INVALID = ('', 'a', 'A', '0', '0!a', '01', '0' + 'aB7' * 40)


def imports(client, out):
    profile = json.loads((client.pkg/'interface.json').read_text())['collections']
    exports = json.loads((client.pkg/'runtime-fields'/profile['fields']/'interface.json').read_text())['functions']
    keys = ('str_replace', 'str_ireplace', 'str_decrement')
    names = {name for key in keys for name in profile['aliases']['php:func:' + key]}
    symbols = {exports['fields\\' + name]['symbol'] for name in names}
    objects = list((out/'bin').rglob('*.o'))
    linked = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
              if line.strip().startswith('U ')}
    assert len(symbols) == 5 and symbols <= linked, symbols - linked
    if client.target == 'llvm':
        assert not list((out/'gen').rglob('*.cpp'))


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='write-text-', dir=work))
    config = trial/'production.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference', cache=str(trial/'cache'),
                                      flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')])))
    errors = {}
    for target in TARGETS:
        out = trial/('reference-' + target)
        result = compile_one(ROOT, ROOT/'build/clang', config, out, SOURCE, target)
        assert result == ['run', 0, EXPECTED.hex(), ''], (out, result)
        for key in INVALID:
            actual = observe(out/'bin/program', key)
            assert actual[0] == 1 and actual[2] and errors.setdefault(key, actual) == actual, actual
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('write-text', SOURCE)
        imports(client, out)
        programs = [out/'bin/program']
        if sanitized:
            programs.append(client.instrument(out, paths, sanitized))
        for exe in programs:
            actual = observe(exe)
            assert actual == (0, EXPECTED, b''), (exe, actual)
            for key, wanted in errors.items():
                actual = observe(exe, key, host_exception=exe.parent.name == 'instrument')
                assert actual == wanted, (exe, key, actual, wanted)
        client.build('bad-count', 'echo str_replace("a","b","a",42);', error='writable')
        client.build('bad-count', '$n byte = 0; echo str_ireplace("a","b","a",$n);', error='writable')
        client.build('bad-count', 'echo str_replace(search:"a",replace:"b",subject:"a");',
                     error='Named arguments require')
        print(client.name, 'writable counts, exact diagnostics and imported symbols passed', flush=True)


if __name__ == '__main__':
    main()
