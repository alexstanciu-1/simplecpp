"""Run native resource callers from both backends with the selected provider archives and SDK."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from database_desktop_native import verify_website

module, php, clang, facts, sdk, *archives = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
fixtures = repo/'compiler/tests/fixtures/resource_modules'
db = r'''
$db=new mysqli("localhost","root","","test",0,"/no/such/scpp-socket");
echo $db->connect_errno!==0 && $db->connect_error!==""?"F":"?";
$status=$db->transaction_status();echo $status->available?"?":"N";
$layout=new mysqli_layout("isd");$batch=new mysqli_batch();$nums vector<int>=[2,3];
echo $batch->add_ints($nums)?"Y":"?";
$failed=db_connect("localhost","root","","test",0,"/no/such/scpp-socket");
echo isset($failed)?"?":"F";return 0;
'''
# The two complete website runs took 4.54 s together and 4.38 s in isolation on dev002.
# The default checks window lifetime and alias invalidation; the on-demand run also exchanges JS messages.
full = module == 'webview-full'
if full:
    module = 'webview'
quick_webview = r"""
$app ui_app=ui_app_create();$window ui_window=ui_window_create($app,"LLVM",200,120);
$view webview=webview_create($window);$copy=$view;webview_close($copy);
if (isset(webview_load_html($view,"closed"))) {return 1;}
$ok bool=ui_window_close($window);ui_app_exit($app);return $ok?0:2;
"""
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    source = db if module == 'mysqli' else (fixtures/('desktop.phs' if module == 'webview' else 'window.phs')).read_text()
    if module == 'webview' and not full:
        source = quick_webview
    modules = ['ui', 'webview'] if module == 'webview' else [module]
    (work/'module.json').write_text(json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': modules}}}))
    (work/'main.phs').write_text(source)
    result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', work, facts, work/'main.ll', work/'main.cpp'],
                            input='build\n', text=True, capture_output=True)
    assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
    libraries = subprocess.check_output(['pkg-config', '--libs', *sdk.split(',')], text=True).split()
    if module == 'webview':
        shutil.copytree(fixtures/'assets', work/'assets')
    for suffix in ['.cpp', '.ll']:
        exe = work/'program'
        subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                        work/('main'+suffix), *archives, *libraries, '-o', exe], check=True)
        if module == 'mysqli':
            run = subprocess.run([exe], cwd=work, timeout=5, capture_output=True)
            assert (run.returncode, run.stdout, run.stderr) == (0, b'FNYF', b''), (suffix, run)
        else:
            command = ['xvfb-run', '-a', 'dbus-run-session', '--', exe]
            if full:
                verify_website(work, command)
            else:
                subprocess.run(command, cwd=work, timeout=40, check=True)
