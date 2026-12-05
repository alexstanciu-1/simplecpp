"""Check clock invariants, deterministic temporal conversions and the optional archive boundary."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, datetime, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
program = r'''
$before int = time(); $stamp string = microtime();
if (substr($stamp,0,2)!=="0." || substr($stamp,8,3)!=="00 ") {return 1;}
$sample int = (int)substr($stamp,11);
if ($sample < $before || $sample > dt_now()) {return 2;}
$start int = dt_monotonic_ms(); dt_sleep_ms(0);
$us uint64 = dt_monotonic_us(); $ns uint64 = dt_monotonic_ns();
if (dt_monotonic_ms() < $start || dt_now_ms() < $before*1000) {return 3;}
$epoch int = dt_parse_iso_utc(dt_format_iso_utc(0)); $bad=dt_parse_iso_utc("bad");
echo $epoch,isset($bad)?"?":"F",date("Y-m-d H:i:s",-1);
$relative int=strtotime("+1 day",0); echo $relative;
$badDate=strtotime("not a date",0);echo isset($badDate)?"?":"F";
$local int=dt_parse("1970-01-01");echo dt_format("U",$local),dt_format_now("x");
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'source'
    app.mkdir()
    (app/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["datetime"]}}}')
    for source, expected, clock_only in [(program, b'0F1969-12-31 23:59:5986400F0x', False),
                                         ('return dt_now()>0 ? 0 : 1;', b'', True)]:
        (app/'main.phs').write_text(source)
        result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', app, facts, work/'main.ll', work/'main.cpp'],
                                input='build\n', text=True, capture_output=True)
        assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
        for suffix in ['.cpp', '.ll']:
            exe = work/'program'
            subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                            work/('main'+suffix), datetime, runtime, '-o', exe], check=True)
            run = subprocess.run([exe], capture_output=True, env={**os.environ, 'TZ': 'UTC0'}, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (suffix, run)
            symbols = subprocess.check_output(['nm', exe])
            assert (b'timelib_strtotime' not in symbols) == clock_only, suffix
