"""CLI and entry gate against fields.py's installed SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/cli.py WORK --sanitize
"""
from pathlib import Path
import subprocess
import sys
import tempfile

from fields import clients
from run import ENV

HELPER = r'''
echo "once|";
function snapshot():vector<string> { return cli_arguments(); }
struct Guard { public function __destruct() { echo "G"; } }
function guarded():void { $g Guard; throw new Exception("oops"); }
'''
BODY = r'''
require_once "read.phs";
require_once "read.phs";
try { guarded(); } catch (Exception $e) { echo $e->get_message(), "|"; }
$n = cli_argument_count();
if ($n !== cli_argc()) { return 61; }
$values = snapshot();
if (count($values) !== $n) { return 62; }
$values[0]="changed";
$fresh = cli_arguments();
$mixed mixed=cli_argv();
$alias mixed=cli_args();
$i int=0;
foreach ($fresh as $s) {
    if ((string)$mixed[$i] !== $s || (string)$alias[$i] !== $s) { return 64; }
    echo strlen($s),"|",$s,"\n";
    ++$i;
}
$prior string="prior";
take($prior,$found) = getenv("SCPP_CLI_PROBE");
echo $found,"|",$prior;
$second string="second";
take($second,$ok) = env_get("SCPP_CLI_PROBE");
if ($ok !== $found || ($found && $second !== $prior)) { return 63; }
return $n;
'''


def verify(program):
    for argv in ([b'custom-name'], [b'custom-name', b'', b'two words', b'\xff-x']):
        listed = b''.join(str(len(arg)).encode() + b'|' + arg + b'\n' for arg in argv)
        for value in (None, '', 'long environment value beyond inline storage'):
            env = dict(ENV)
            if value is not None:
                env['SCPP_CLI_PROBE'] = value
            result = subprocess.run(argv, executable=program, env=env, capture_output=True, timeout=10)
            tail = b'false|prior' if value is None else b'true|' + value.encode()
            expected = b'once|Goops|' + listed + tail
            assert (result.returncode, result.stdout, result.stderr) == (len(argv), expected, b''), (program, result)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='cli-', dir=work))
    print('CLI trial', trial, flush=True)
    for client, sanitized in clients(work, trial):
        args = dict(helpers=[('read.phs', HELPER)])
        out, _, paths = client.build('cli', BODY, **args)
        verify(out/'bin/program')
        if sanitized:
            verify(client.instrument(out, paths, sanitized))
        _, report, _ = client.build('cli', BODY, **args)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        client.check('cli', r'$bad=getenv("SCPP_CLI_PROBE\0suffix");', 'environment name must not contain NUL', failure=True)
        client.check('cli', 'function code():int { return 2147483648; } return code();',
                     'Entry return is outside native int range', failure=True)
        client.check('cli', 'echo __FILE__,"|",__DIR__;', str(client.app/'main.phs') + '|' + str(client.app))
        verify(client.build('cli', BODY, **args)[0]/'bin/program')
        print(client.name, 'CLI, environment, cleanup and entry checks passed', flush=True)


if __name__ == '__main__':
    main()
