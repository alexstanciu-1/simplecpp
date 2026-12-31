"""Projected shifts use the left width even when the count has a different type."""

# Both inputs have low byte 0xf3. The nested shift observes restoration of
# 0x80 before a signed or unsigned right shift. A word can shift by nine.
SHIFTS = ("""
function same(T $x,T $n):T { return $x >> $n; }
function pair(T $x,int $n):T { return ($x << $n) >> $n; }
function wide(int $x,T $n):int { return $x << $n; }
function store_left(T &$x,int $n):void { $x <<= $n; }
function store_right(T &$x,int $n):void { $x >>= $n; }
""", """
echo (int)same($x,$y),":",(int)pair($x,7),":",wide(3,(T)9);
store_left($x,7);
echo ":",(int)$x;
store_right($x,7);
echo ":",(int)$x,"|";
""", ('-1:-1:1536:-128:-1|', '7:1:1536:128:1|'))

SHIFT_FAILURES = [('store_left', 8, 'shift_count_out_of_range'),
                  ('store_right', -1, 'shift_count_out_of_range'),
                  ('store_left', 256, 'shift_count_out_of_range')]
