function bconstant(int $x):int {
	$p Choice<int,bool> = {first:$x,last:false};
	return $p->choose<int>(0,1,true);
}
function bidentity(int $x):int {
	$p Choice<int,bool> = {first:0,last:true};
	return $p->read<int>($x);
}
function bborrow(int $x):int {
	$p Choice<bool,int> = {first:false,last:$x};
	$b int8=2;
	return (int)$p->increment<int8>($b);
}
function bforward(int $x):int {
	$p Choice<bool,int> = {first:false,last:$x};
	return $p->increment<int>($x-10);
}
function brepeat(int $x):int {
	$p Choice<int,int> = {first:1,last:2};
	$y uint32=(uint32)$x;
	return (int)$p->increment<uint32>($y)-10;
}
function bdeep(int $x):int {
	$p Choice<bool,int> = {first:false,last:$x};
	$table hash<int,int> = [1=>$x];
	return $p->lookup<int>($table,1);
}
function bpair(int $x):int {
	$p Choice<bool,int> = {first:false,last:$x};
	return $p->choose<int>(0,$x,true);
}
function bmixed(int $x):int {
	$p Choice<bool,int> = {first:false,last:$x};
	$table hash<int,string> = ["key"=>$x];
	return $p->lookup<string>($table,"key");
}
function bstring(int $x):int {
	$p Choice<int,bool> = {first:$x,last:true};
	return (int)($p->choose<string>("old","a long string for the managed branch",true)==="a long string for the managed branch");
}
return 0;
