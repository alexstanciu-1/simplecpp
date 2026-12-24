if ($other->matches(1,8)!==3 || $savedStrings->matches($key,$value)!==3) {return 8;}
$index=$savedStrings->position($key)-1;
if ($savedStrings->survives_clear($index,$value)!==1 || $savedStrings->position($key)!==0) {return 9;}
