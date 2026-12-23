"""Installed process provider with projected, read-only argument lists. Run with WORK [--sanitize]."""
from pathlib import Path
import shutil
import sys
import tempfile

from fields import clients
from modules import generated
from run import ROOT, execute

PROCESS = ('process',)
FIXTURE = (ROOT / 'compiler/tests/fixtures/lowered_ir/process_module/main.phs').read_text()
BASE, HOLDER, TAIL = FIXTURE.partition('class FragmentHolder')
FRAGMENTS = (HOLDER + TAIL).replace('/proc/self/cwd/fixture-php', shutil.which('php')).replace(
    'worker.php', str(ROOT / 'compiler/host/fragment_worker.php')).replace('fragment_close($second);', '''
$copy = $good;
$other = $copy->parameters;
$other[0] = "changed";
$other[] = "another";
$empty = $bad->parameters;
if (count($other) !== 3 || count($empty) !== 0 || count($copy->parameters) !== 2) { return 61; }
$again = fragment_parse($second, 0, 0)->parameters;
if ($again[0] !== "a" || $again[1] !== "b") { return 62; }
$long = fragment_register($session, "name.model", "fn(long_parameter_name_requiring_storage) { return 1; }");
$full = fragment_parse($session, $long, 0);
$list = $full->parameters;
if ($list[0] !== "long_parameter_name_requiring_storage") { return 63; }
function select_key(int &$calls): string { $calls++; return "name"; }
$calls int = 0;
$batch vector<function_fragment> = [$good, $full];
$lookup hash<function_fragment,string> = ["name" => $full];
$saved = $lookup[select_key($calls)]->parameters;
if ($calls !== 1 || !$batch[0]->ok || $batch[0]->parameters[1] !== "b") { return 64; }
$batch->clear();
$lookup->clear();
if (count($saved) !== 1 || $saved[0] !== "long_parameter_name_requiring_storage") { return 65; }
fragment_close($second);
''')
CALLBACK_OUTPUT = 'abcdefghijklmnopqrstuvwxyz24abcdefghijklmnopqrstuvwxyz'
CALLBACKS = r'''
$child process_handle = process_start("/bin/sh", ["-c", "printf abcdefghijklmnopqrstuvwxyz; exit 24"], "", 0, "/proc/self/cwd");
$done bool = false;
take($done, $error, $ok) = process_wait($child);
$out process_output = process_result($child);
take($done, $error, $ok) = process_close($child);

function saved(process_output $value): function<process_output()> {return fn() => $value;}
function identity_output(process_output $v): process_output {return $v;}
$local = fn(process_output $x): process_output => $x;
$z = $local($out);
$named function<process_output(process_output)> = identity_output(...);
$read function<int(process_output)> = fn($x) => $x->exit_code;
$escaped = saved($named($z));
if ($read($out) !== 24) {return 41;}
$cb function<process_output(bool)> = function($fail) use ($out): process_output { if ($fail) {throw new Exception("stop");} return $out; };
try {$out=$cb(true);return 1;} catch(Exception $e) {}
echo $out->stdout_text; $out = $cb(false); echo $out->exit_code;
$copy = $escaped();
echo $copy->stdout_text;
'''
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
        for label, src, expected in [('process', BASE, 'A\0B|a b;*|problem|127'), ('channel', CHANNEL, 'ok'),
                                     ('callbacks', CALLBACKS, CALLBACK_OUTPUT), ('fragments', FRAGMENTS, '')]:
            out, _, paths = client.build(label, src, modules=PROCESS)
            assert paths.count(client.pkg / 'modules/process/provider.a') == 1
            execute(out / 'bin/program', expected)
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
            _, report, _ = client.build(label, src, modules=PROCESS)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        client.build('callbacks', CALLBACKS.replace('identity_output(...)', 'absent_output(...)'),
                     modules=PROCESS, error='absent_output')
        restored, _, _ = client.build('callbacks', CALLBACKS, modules=PROCESS)
        fresh, _, _ = client.build('callbacks-clean', CALLBACKS, modules=PROCESS)
        assert generated(restored) == generated(fresh)
        execute(restored / 'bin/program', CALLBACK_OUTPUT)
        changed = FRAGMENTS.replace('long_parameter_name_requiring_storage', 'another_long_parameter_requiring_storage')
        edited, _, _ = client.build('fragments', changed, modules=PROCESS)
        clean, _, _ = client.build('fragments-clean', changed, modules=PROCESS)
        assert generated(edited) == generated(clean)
        execute(edited / 'bin/program', '')
        execute(clean / 'bin/program', '')
        failure = '$child process_handle = process_start("/missing/scpp-program", [], "", 0); echo "unreachable";'
        out, _, _ = client.build('failed-extraction', failure, modules=PROCESS)
        execute(out / 'bin/program', 'carrier_no_value', failure=True)
        client.build('closed', 'fragment_open("unused","unused");', error='requires module runtime-process')
        client.build('closed', '$session fragment_session;', error='runtime-process')
        client.build('closed', '$c = new process_channel("/bin/true", [], "");', error='runtime-process')
        for write in ('$f->parameters[0] = "x";', '$f->parameters[]="x";', '$f->parameters->clear();'):
            client.build('closed', 'function fail(function_fragment $f):void {' + write + '}', modules=PROCESS,
                         error='Runtime properties are read-only')
        print(client.name, 'process launch, results, constructor, channel and fragment fields passed', flush=True)


if __name__ == '__main__':
    main()
