"""Indexed fixed-array writes and local copies across record value boundaries."""
from pathlib import Path
import sys
import tempfile

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Packet {public fixed_array<fixed_array<byte,3>,2> $grid;}
function adjust(Packet $input): Packet {
    $input->grid[1][2]=6;
    return $input;
}
'''
main = '''
$original Packet;
$original->grid[1][2]=9;
$grid fixed_array<fixed_array<byte,3>,2>=$original->grid;
$copy=adjust($original);
$grid[1][2]=0;
echo (int)$original->grid[1][2],(int)$copy->grid[1][2],(int)$grid[1][2];
return 8;
'''
owned_api = api + '''
data class Envelope {
    public Packet $packet;
    public function __destruct() {echo "D";}
}
function replace(Envelope &$box): int {
    $box=new Envelope();
    echo "R";
    return 23;
}
'''
owned_main = '''
$box=new Envelope();
$box->packet->grid[1][2]=replace($box);
echo "A",(int)$box->packet->grid[1][2];
return 8;
'''
data_main = """
data struct Buffer {public int $tag; public fixed_array<byte,4> $data;}
$b Buffer={tag:7};
echo $b->tag,(int)$b->data[3];
return 8;
"""
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': main, 'api': api}, [
        (None, None, b'960'), ('api', api.replace('=6;', '=1;'), b'910'), (None, None, b'910'),
        ('api', owned_api, b'960'), ('main', owned_main, b'RDA0D'), ('main', data_main, 'An inline fixed array cannot be passed as a data constructor input'),
        ('main', owned_main, b'RDA0D')],
        **({'rebuilt': {1: ['api'], 2: [], 6: []}} if '--llvm' in sys.argv else {}))
