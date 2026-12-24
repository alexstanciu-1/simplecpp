if ($other->matches(1,8)!==3 || $backup->matches($key,$value)!==3) {return 8;}
$index=$backup->position($key)-1;
if ($backup->survives_clear($index,$value)!==1 || $backup->position($key)!==0) {return 9;}
