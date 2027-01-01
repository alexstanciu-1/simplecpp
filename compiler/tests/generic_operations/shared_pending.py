"""Check result ownership and publication across finalizers in all three probe modes."""
import os
from pathlib import Path
import shutil
import subprocess
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check, main
from shared_signatures import MANAGED


RETURN_MESSAGE = '$m Message; $m->code=(int)$z; return $m;'
READ_MESSAGE = '$got=probe<int>(2); echo $got->code,"|",$got->text;'
CASES = (
    *comparisons('pending', MANAGED, [
        Probe('managed', f'try {{{RETURN_MESSAGE}}} finally {{echo "F";}}',
              'D2F2|a managed message beyond inline storageD2'),
        Probe('nested', f'''
            try {{
                try {{{RETURN_MESSAGE}}} finally {{echo "I";}}
            }} finally {{echo "O";}}
        ''', 'D2IO2|a managed message beyond inline storageD2'),
    ], result='Message', main=READ_MESSAGE),
    *comparisons('pending', '', [
        Probe('element_text', 'try {return "text beyond inline capacity";} finally {echo "F";}',
              'Ftext beyond inline capacity'),
    ], constraints='T:Element', result='string'),
    # D2 belongs to the cancelled result. The old value remains live until D7.
    *comparisons('pending', MANAGED + '''
        function make(int $code):Message {$m Message; $m->code=$code; return $m;}
    ''', [
        Probe('cancel', 'try {return make((int)$z);} finally {echo "F"; throw new Exception("stop");}',
              'FD2stop7D7'),
    ], result='Message', main='''
        $got Message; $got->code=7;
        try {$got=probe<int>(2);} catch(Exception $e) {echo $e->get_message(),$got->code;}
    '''),
    *comparisons('pending', '', [
        Probe('checked', '''
            try {if ($z>1) return new Exception("bad"); return 4;}
            finally {echo "F";}
        ''', 'FF5|bad'),
    ], result='result<int>', main='''
        $ok=probe<int>(1); $bad=probe<int>(2);
        echo ($ok+1),"|",($bad->error()->get_message());
    '''),
    *comparisons('pending', '', [
        Probe('nullable', '''
            try {if ($z>1) return null; return 4;}
            finally {echo "F";}
        ''', 'F9|F4'),
    ], result='?int', main='echo (probe<int>(2) ?? 9),"|",(probe<int>(1) ?? 9);'),
    *comparisons('pending', '', [
        Probe('text', 'try {return "text beyond inline capacity";} finally {echo "F";}',
              'Ftext beyond inline capacity'),
        Probe('text_overwrite', '''
            $x="original text beyond inline storage";
            try {return $x;}
            finally {$x="replacement text beyond inline storage"; echo $x,"|";}
        ''', 'replacement text beyond inline storage|original text beyond inline storage'),
    ], result='string'),
    *comparisons('pending', '', [
        Probe('text_cancel', '''
            $x="original text beyond inline storage";
            try {return $x;}
            finally {$x="replacement text beyond inline storage"; throw new Exception("cancel");}
        ''', 'cancel|caller text beyond inline storage'),
    ], result='string', main='''
        $got="caller text beyond inline storage";
        try {$got=probe<int>(2);} catch(Exception $e) {echo $e->get_message(),"|";}
        echo $got;
    '''),
)


def check_cancelled_text(sdk):
    # The caller only activates its result on success. A copy made directly
    # into that slot before the throw leaks even when the output is correct.
    if not shutil.which('valgrind'):
        print('Valgrind unavailable, skipping heap check')
        return
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    case, = (c for c in CASES if c.name == 'text_cancel' and c.mode == 'shared')
    with TemporaryDirectory(prefix='shared-pending-') as tmp:
        folder = Path(tmp)
        check(folder, sdk, case, probe_only=True)
        executable = folder / '.scpp/debug/compiler/native/program'
        result = subprocess.run(['valgrind', '--quiet', '--leak-check=full',
                                 '--errors-for-leak-kinds=definite,indirect', '--error-exitcode=99', executable],
                                capture_output=True, timeout=60)
        if (result.returncode, result.stdout, result.stderr) != (8, case.output.encode(), b''):
            raise AssertionError(result)
        print('Cancelled string result passed Valgrind')


if __name__ == '__main__':
    main(CASES, probe_only=True)
