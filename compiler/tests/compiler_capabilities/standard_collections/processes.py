"""Installed process provider with projected, read-only argument lists. Run with WORK [--sanitize]."""
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import ROOT, execute

PROCESS = ('process',)
BASE = (ROOT / 'compiler/tests/fixtures/lowered_ir/process_module/main.phs').read_text().split('class FragmentHolder')[0]
CHANNEL = r'''
function change(vector<string> &$args): string {
    $args[0] = "changed";
    return "";
}
$args vector<string> = ["-u"];
$channel = new process_channel("/bin/cat", $args, change($args));
if ($args[0] !== "changed") { return 1; }
$alias = $channel;
$alias->renew(5000);
$read string = "";
$sent int = 0;
while (strlen($read) < 3) {
    $read .= $channel->step("a\0b", $sent);
}
if ($sent !== 3 || $read !== "a\0b") { return 2; }
$alias->close();
$channel->close();
try { $channel->renew(10); return 3; } catch (Exception $expected) {}
if (is_success(process_start("/bin/echo", ["a\0b"], "", 0))) { return 4; }
echo "ok";
'''


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='processes-', dir=work))
    print('Processes trial', trial, flush=True)
    for client, sanitized in clients(work, trial):
        for label, src, expected in [('process', BASE, 'A\0B|a b;*|problem|127'), ('channel', CHANNEL, 'ok')]:
            out, _, paths = client.build(label, src, modules=PROCESS)
            assert paths.count(client.pkg / 'modules/process/provider.a') == 1
            execute(out / 'bin/program', expected)
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
            _, report, _ = client.build(label, src, modules=PROCESS)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        failure = '$child process_handle = process_start("/missing/scpp-program", [], "", 0); echo "unreachable";'
        out, _, _ = client.build('failed-extraction', failure, modules=PROCESS)
        execute(out / 'bin/program', 'carrier_no_value', failure=True)
        client.build('closed', 'fragment_open("unused","unused");', modules=PROCESS,
                     error='not published by installed module runtime-process')
        client.build('closed', '$session fragment_session;', modules=PROCESS, error='runtime-process')
        client.build('closed', '$c = new process_channel("/bin/true", [], "");', error='runtime-process')
        print(client.name, 'process launch, results, constructor and channel passed', flush=True)


if __name__ == '__main__':
    main()
