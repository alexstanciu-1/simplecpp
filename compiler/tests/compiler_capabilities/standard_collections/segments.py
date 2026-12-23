"""Joined worker grants over installed lists and maps. Run with WORK [--sanitize]."""
from pathlib import Path
import sys
import tempfile

from fields import clients
from modules import generated
from run import ENV, ROOT, run

sys.path.insert(0, str(ROOT / 'compiler/tests'))
from mt_segments_native import EXPECTED, sources_for

ALIAS = '''
function writeRange(hash_segment<int,string> $s):int {
    foreach ($s as $key=>$v) { $v+=1; }
    return count($s);
}
function readRange(read_hash_segment<int,string> $s):int {
    foreach ($s as $key=>$v) { return $v; }
    return 0;
}
$x hash<int,string>=["long key with managed storage"=>1,"next"=>2];
$a=&$x;
'''
SUCCESS = ALIAS + '''
$r=mt_join(writeRange(segment($x,0,1)),readRange(segment($a,1,1)));
if ($r[0]!==1 || $r[1]!==2 || $x["long key with managed storage"]!==2) {return 1;}
function invert(segment<bool> $s):int { $s[1]=true; return count($s); }
function updateFloat(segment<float> $s):int { $s[1]=2.5; return count($s); }
$flags vector<bool>=[true,false];
$data vector<float>=[1.0,2.0];
mt_join(invert(segment($flags,0,2)),updateFloat(segment($data,0,2)));
if (!$flags[1] || $data[1]!==2.5) {return 2;}
echo "ok";
'''
REJECTIONS = [
    ('function bad(segment<string> $s):int {return 0;}', 'isolated inline elements'),
    ('function bad(read_segment<int> $s):int {$s[0]=0;return 0;}', 'read-only'),
    ('function bad(segment<int> $s):int {return 0;} $x vector<float>=[0.1]; mt_join(bad(segment($x,0,1)));',
     'matching local vector or hash'),
]
FAILURES = [
    (ALIAS+'mt_join(writeRange(segment($x,0,1)),writeRange(segment($a,0,1)));', 'Overlapping exclusive segments'),
    (ALIAS+'mt_join(writeRange(segment($x,1,1)),readRange(segment($a,1,1)));', 'Overlapping read and write segments'),
    (ALIAS+'mt_join(readRange(segment($x,1,2)));', 'Segment bounds'),
    ('function readAt(read_segment<int> $s):int {return $s[1];} $v vector<int>=[2,4];'
     'mt_join(readAt(segment($v,0,1)),readAt(segment($v,1,1)));', 'Segment index'),
]


def verify(c, sanitized):
    for flavor in ('php', 'cpp', 'js', 'py'):
        files = sources_for(flavor)
        source = files.pop('main.phs')
        out, _, links = c.build('batch-' + flavor, source, helpers=list(files.items()))
        for policy in ('active', 'sleep'):
            proc = run(out / 'bin/program', env=dict(ENV, SCPP_MT_WAIT=policy))
            assert (proc.stdout.encode(), proc.stderr) == (EXPECTED, ''), proc
        if sanitized:
            c.sanitize(out, links, sanitized, EXPECTED.decode())
    for bad, message in REJECTIONS:
        c.build('batch', bad, error=message)
    out, _, links = c.check('batch', SUCCESS, 'ok')
    clean, _, _ = c.check('fresh', SUCCESS, 'ok')
    assert generated(clean) and generated(clean) == generated(out)
    if sanitized:
        c.sanitize(out, links, sanitized, 'ok')
    for idx, (source, message) in enumerate(FAILURES):
        out, _, links = c.check(f'failure-{idx}', source, message, failure=True)
        if sanitized:
            env = ENV
            if '--libcxxabi-workaround' in sys.argv:
                env = dict(ENV, ASAN_OPTIONS=ENV['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
            proc = run(c.instrument(out, links, sanitized), env=env, status=1)
            assert (proc.stdout, proc.stderr) == ('', message + '\n'), proc
    print(c.name, 'worker grants, failure order, overlap and recovery passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    for client, san in clients(work, Path(tempfile.mkdtemp(dir=work, prefix='segments-'))):
        verify(client, san)
