function same(int $x):int { return $x; }
function positive(int $x):bool { return $x > 0; }
function flag(bool $x):bool { return $x; }
function first(const vector<int> &$xs):int { return $xs[0]; }
function bconstant(int $x):int { return (int)apply_value<int,bool>($x,positive(...)); }
function bidentity(int $x):int { return apply_value<int,int>($x,same(...)); }
function bborrow(int $x):int { return apply_value<int,int>(12,fn($n) => $n); }
function bforward(int $x):int { $xs vector<int> = [$x]; return apply_vector<int,int>($xs,first(...)); }
function brepeat(int $x):int { $xs vector<int> = [$x]; $ys = map_values<int,int>($xs,same(...)); return $ys[0]; }
function bdeep(int $x):int { $xs vector<int> = [1,2,3,4,5,6,7,$x]; $ys = map_values<int,int>($xs,same(...)); return $ys[7]; }
function bpair(int $x):int { $xs vector<int> = [1,2,3,4,5,6,7,$x]; $ys = map_values<int,bool>($xs,positive(...)); return $ys[7] ? $x : 0; }
function bmixed(int $x):int { return apply_value<int,int>($x,fn($n) => $n); }
function bstring(int $x):int { return (int)apply_value<bool,bool>(true,flag(...)); }
return 0;
