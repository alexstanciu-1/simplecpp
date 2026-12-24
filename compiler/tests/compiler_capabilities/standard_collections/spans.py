"""RT3.3 installed nullable span and HTML behavior against the PHP byte oracle.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/spans.py WORK --sanitize --libcxxabi-workaround
"""
from pathlib import Path
import subprocess
import sys
import tempfile

from boolean import check_imports
from fields import clients, observe


# The same ordinary source runs on both runtimes, including forwarding an
# absent or present optional argument across the compiled library boundary.
BODY = r'''
function spans(string $text, string $mask, int $offset, ?int $length):void {
    echo strspn($text, $mask, $offset, $length), ":", strcspn($text, $mask, $offset, $length), ";";
}
function escape_bytes(string $text, ?string $encoding):void {
    echo htmlspecialchars($text), "|", htmlspecialchars($text, ENT_NOQUOTES), "|";
    echo htmlspecialchars($text, ENT_QUOTES, $encoding), "|";
    echo htmlspecialchars($text, ENT_SUBSTITUTE | ENT_COMPAT | ENT_HTML401, $encoding, true), "|";
    echo htmlspecialchars($text, ENT_IGNORE | ENT_SUBSTITUTE | ENT_QUOTES, $encoding, true), "|";
}
echo strspn("aaab", "a"), ":", strcspn("aaab", "a"), ";";
echo strspn("aaab", "ab", -3), ":", strcspn("aaab", "b", -3), ";";
echo strspn("abc", "ab", 0, null), ":", strcspn("aaa", "", 0, 0), ";";
spans("a\0ab","a\0",0,null);
spans("a\0ab","a\0",-3,0);
spans("a\0ab","a\0",-3,-1);
spans("a\0ab","",-3,2);
spans("a\0ab","a",20,5);
spans("a\0ab","a",-9223372036854775807-1,9223372036854775807);
spans("a\0ab","a",0,-9223372036854775807-1);
escape_bytes("<&>'\"\0&amp;¢é猫😀",null);
escape_bytes($raw, "uTf-8");
'''
FAILURES = {
    'flags': ('ENT_HTML5, "invalid", false', 'unsupported flags for HTML 4.01'),
    'quote': ('1, null, true', 'unsupported flags for HTML 4.01'),
    'double': ('ENT_QUOTES, "", false', 'double_encode must be true'),
    'charset': ('ENT_COMPAT, "ISO-8859-1", true', 'encoding must be UTF-8'),
}
# Overlong forms, truncated sequences, surrogates, invalid continuations,
# adjacent valid characters and all non-NUL bytes (NUL is a source literal).
EDGES = bytes.fromhex('26 7f 80 9f a0 bf c0 c1 c2 df e0 ed ef f0 f4 f5 ff')
RAW = bytes(range(1, 256)) + b'|'.join(bytes((a, b)) for a in EDGES for b in EDGES) + bytes.fromhex(
    'c0af e282 eda080 e08080 f4908080 f09f92 c241 c2ff e0ffc2a2 f0ffff41 e2c3a9 f58080')


def source():
    code = ['$args = cli_arguments();']
    for name, (args, _) in FAILURES.items():
        code.append(f'if ($args[1] === "{name}") {{ echo htmlspecialchars("", {args}); return 2; }}')
    return '\n'.join(code + ['$raw = $args[2];', BODY, 'return 0;'])


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='spans-', dir=work))
    oracle = subprocess.check_output(['php', '-n', '-d', 'default_charset=UTF-8', '-r',
                                      '$raw = $argv[1];' + BODY, '--', RAW])
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('spans', source())
        check_imports(client.pkg, out, 'phs', 'strspn strcspn htmlspecialchars')
        programs = [out/'bin/program']
        if sanitized:
            programs.append(client.instrument(out, paths, sanitized))
        for program in programs:
            actual = observe(program, 'ok', RAW)
            assert actual == (0, oracle, b''), (program, actual, oracle)
            for name, (_, message) in FAILURES.items():
                actual = observe(program, name, host_exception=True)
                assert actual == (1, b'', f'htmlspecialchars(): {message}\n'.encode()), actual
        print(client.name, len(oracle), 'span and HTML oracle bytes passed', flush=True)


if __name__ == '__main__':
    main()
