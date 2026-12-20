function bconstant(int $x):int {
	$h hash<bool,int> = [2=>true];
	return (int)lookup<bool,int>($h,2);
}
function bidentity(int $x):int {
	$h hash<int,int> = [2=>$x];
	return lookup<int,int>($h,2);
}
function bborrow(int $x):int {
	$y uint16=12;
	$h hash<uint16,int> = [2=>$y];
	return (int)lookup<uint16,int>($h,2);
}
function bforward(int $x):int {
	$y uint32=(uint32)$x;
	$h hash<uint32,int> = [];
	return (int)store_last<uint32,int>($y,2,$h);
}
function brepeat(int $x):int {
	$h hash<int,int> = [];
	return fixed_entry<int>($h,1,$x);
}
function bdeep(int $x):int {
	$y int32=(int32)$x;
	$h hash<int32,string> = ["key"=>$y];
	return (int)delegate_read<int32,string>($h,"key");
}
function bpair(int $x):int {
	$h hash<TableTag,int> = [2=>TableTag::Low];
	$tag=$x%2===0 ? TableTag::Low : TableTag::High;
	if(store_entry<TableTag,int>($h,2,$tag)!==$tag){return -1;}
	return $x;
}
function bmixed(int $x):int {
	$p Index<string,bool> = {first:"key",last:true};
	$y uint32=(uint32)$x;
	$h hash<uint32,string> = ["key"=>$y];
	return (int)$p->read<uint32>($h);
}
function bstring(int $x):int {
	$h hash<string,string> = ["key"=>"old"];
	return (int)(store_entry<string,string>($h,"key","a new long string for table delivery")==="a new long string for table delivery");
}
return 0;
