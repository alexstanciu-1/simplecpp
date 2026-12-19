function bconstant(int $x):int { return identity<int>(1); }
function bidentity(int $x):int { return identity<int>($x); }
function bborrow(int $x):int { return add_ten<int>(2); }
function bforward(int $x):int { return add_ten<int>($x) - 10; }
function brepeat(int $x):int { return twice<int>($x) - 20; }
function bdeep(int $x):int { $n int32 = (int32)$x; return (int)twice<int32>($n) - 20; }
function bpair(int $x):int { $y int = $x + 1; return select_value<int>($x > 0,$x,$y); }
function bmixed(int $x):int { return $x; }
function bstring(int $x):int {
    $a string = "before";
    $b string = "after";
    return (int)(rotate<string>(1,$a,$b) === "after");
}
return 0;
