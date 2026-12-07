"""Embedding of cross-unit omitted scalar, string and enum defaults."""
from pathlib import Path
import os
import sys
import tempfile

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

kind = 'enum Kind {case First=1; case Last=300;}'
token = '''
struct Token {
    public Kind $kind=Kind::First;
    public function __construct(Kind $k=Kind::Last){$this->kind=$k;}
    public function label(string $s="A\\0B"):string {return $s;}
}
'''
api = 'function fee(byte $n=7):int {return (int)$n;}'
omitted = '''
function implicitUse():void {
    $t Token;
    echo enum_value($t->kind),$t->label(),fee();
}
'''
explicit = '''
function explicitUse():void {
    $t Token(Kind::First);
    echo enum_value($t->kind),$t->label("E"),fee(9);
}
'''
sources = {'main': 'implicitUse(); echo "|"; explicitUse(); return 8;', 'kind': kind,
           'api': api, 'token': token, 'omitted': omitted, 'explicit': explicit}
# Fresh embeds the default only in the caller and uses a fixed word for this enum.
enum_consumers = ['omitted'] if os.getenv('SCPP_LLVM_BACKEND') == 'fresh' else ['omitted', 'token']
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', sources, [
        (None, None, b'300A\0B7|1E9'),
        ('api', api.replace('=7', '=8'), b'300A\0B8|1E9'),
        ('token', token.replace('A\\0B','X\\0Z'), b'300X\0Z8|1E9'),
        ('kind', kind.replace('300','70000'), b'70000X\0Z8|1E9'),
        (None, None, b'70000X\0Z8|1E9'),
        ('api', api, b'70000X\0Z7|1E9'),
        ('token', token, b'70000A\0B7|1E9'),
        ('kind', kind, b'300A\0B7|1E9'),
        (None, None, b'300A\0B7|1E9')],
        **({'rebuilt': {1: ['omitted'], 2: ['omitted'], 3: enum_consumers, 4: [],
                        5: ['omitted'], 6: ['omitted'], 7: enum_consumers, 8: []}, 'restart_before': (5, 6, 7, 8)} if '--llvm' in sys.argv else {}))
