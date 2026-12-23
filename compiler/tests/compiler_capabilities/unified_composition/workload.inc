function bconstant(int $x):int { return (int)choose_arg<int,bool>($x,true,true); }
function bidentity(int $x):int { return choose_arg<int,int>(0,$x,true); }
function bborrow(int $x):int { return replace_arg<int,int>($x,0,12); }
function bforward(int $x):int { return copy_arg<int,int>(0,$x); }
function brepeat(int $x):int { return replace_arg<bool,int>(true,0,$x); }
function bdeep(int $x):int { return choose_arg<int,int>($x,$x,false); }
function bpair(int $x):int { return choose_arg<bool,int>(false,$x,true); }
function bmixed(int $x):int { return choose_arg<string,int>("arg",$x,true); }
function bstring(int $x):int { return (int)(choose_arg<int,string>($x,"a long string for the managed branch",true)==="a long string for the managed branch"); }
return 0;
