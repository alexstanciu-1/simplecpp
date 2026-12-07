"""Checked string byte access observes the selected slot through index and RHS effects."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

library = r'''
function offset(string &$text):int {echo "K";$text="Z\0Y";return 1;}
function value(string &$text):int {echo "V";$text="abc";return 255;}
function write(string &$text):void {$text[offset($text)]=value($text);}
'''
main = r'''
$text string="012345678901234567890123456789\0X";
$original string=$text;
echo $text[offset($text)],"/";
write($text);echo $text,"/",$original[30],$original[31];return 8;'''
expected = b'K0/KVa\xffc/088'
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    options = dict(executable_prefix=memcheck_prefix(work), restart_before=(2,),
                   rebuilt={1: ['library'], 2: ['library'], 3: []}) if llvm else {}
    revisions(work, 'php', dict(main=main, library=library),
              [(None, None, expected), ('library', library.replace('255', '0'), expected.replace(b'\xff', b'\0')),
               ('library', library, expected), (None, None, expected)], **options)
    for label, rhs, error in [('narrow', 256, 'integer_cast_out_of_range'),
                              ('bounds', 255, 'sequence_index_out_of_range')]:
        source = f'function rhs():int {{echo "V";return {rhs};}}$s string="";echo "K";$s[0]=rhs();return 8;'
        guard(work, 'php', label, source, error, expected_stdout=b'KV')
