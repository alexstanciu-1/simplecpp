function bconstant(int $x):int {
	store<int>($x,1);
	return $x;
}
function bidentity(int $x):int {
	$y=0;
	store<int>($y,$x);
	return $y;
}
function bborrow(int $x):int {
	$t int8=2;
	increment<int8>($t);
	return (int)$t;
}
function bforward(int $x):int {
	$t uint32=(uint32)$x;
	increment<uint32>($t);
	return (int)$t-10;
}
function brepeat(int $x):int {
	$y=0;
	relay_write<int>($x,$y);
	return $y;
}
function bdeep(int $x):int {
	$y=0;
	$z byte=1;
	$v byte=3;
	distribute<int,byte>($y,$z,$x,$v);
	return $y+(int)$z-3;
}
function bpair(int $x):int {
	$v vector<NarrowCode> = [];
	$tag=$x%2===0 ? NarrowCode::Low : NarrowCode::High;
	append_value<NarrowCode>($v,$tag);
	if($v[0]!==$tag){return -1;}
	return $x;
}
function bmixed(int $x):int {
	$v vector<NarrowCode> = [NarrowCode::Low];
	$tag=$x%2===0 ? NarrowCode::Low : NarrowCode::High;
	replace_value<NarrowCode>($v,$tag);
	if($v[0]!==$tag){return -1;}
	return $x;
}
function bstring(int $x):int {
	$p Destination<int,bool> = {first:$x,last:true};
	$s="old";
	$p->write<string>($s,"a new long string for reference delivery");
	return (int)($s==="a new long string for reference delivery");
}
return 0;
