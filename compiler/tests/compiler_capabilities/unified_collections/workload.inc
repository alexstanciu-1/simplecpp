function b0(const vector<int> &$a):int {return tally<int>($a)-7;}
function b1(const vector<int> &$a):int {return read_item<int>($a,0);}
function b2(const vector<int> &$a):int {$b vector<int> = [];transfer<int>($a,$b); return $b[0];}
function b3(const vector<string> &$a):int {return tally<string>($a)-7;}
function b4(const vector<string> &$a):int {$b vector<string> = []; transfer<string>($a,$b); grow<string>($b,7);return count($b);}
function b5(const hash<int,int> &$a):int {return entries<int,int>($a)-6;}
function b6(const hash<int,int> &$a):int {return lookup<int,int>($a,0);}
function b7(const hash<int,string> &$a):int {return entries<int,string>($a)+1;}
function b8(const hash<int,string> &$a):int {return lookup<int,string>($a,"key");}
return 0;
