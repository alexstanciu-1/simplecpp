function bconstant(int $x):int { $a Slot<int> = {value: 1}; return $a->read(); }
function bidentity(int $x):int { $a Slot<int> = {value: $x}; return $a->read(); }
function bborrow(int $x):int { $a Slot<int> = {value: $x}; return $a->relay<int>(12); }
function bforward(int $x):int { $a Slot<int> = {value: 3}; return $a->relay<int>($x); }
function brepeat(int $x):int { $a = pair_of<int,int>($x, 1); return $a->left; }
function bdeep(int $x):int { $a = through<int,int>($x, 1); return $a->right; }
function bpair(int $x):int {
    $a Pair<int,int> = {left: $x, right: 2};
    $b = branch_copy<int,int>($a, $x > 0);
    return $b->left;
}
function bmixed(int $x):int { $a = through<int,string>($x, "data"); return $a->right; }
function bstring(int $x):int {
    $a Slot<string> = {value: "data"};
    return (int)($a->read() === "data");
}
return 0;
