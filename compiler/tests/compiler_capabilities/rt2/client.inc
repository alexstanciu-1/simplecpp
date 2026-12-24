if (exercise(17)!==42) {return 1;}
try { $ignore=exercise(-1); return 2; }
catch (Exception $failure) { if ($failure->get_message()!=="hash_missing_key") {return 3;} }
$grid SparseProbe<int,int>;
$i=0;
while ($i<4096) {
    $ok=$grid->put($i,$i+7);
    $i++;
}
$i=0;
while ($i<4096) {
    if ($grid->at($i)!==$i+7) {return 4;}
    $ok=$grid->remove($i);
    $i+=2;
}
$other=$grid;
$i=0;
while ($i<4096) {
    if ($grid->position($i)!==0 || $other->at($i+1)!==$i+8) {return 5;}
    $ok=$grid->put($i,33);
    $ok=$grid->replace($i+1,19);
    $i+=2;
}
$ok=$grid->reset();
if ($other->at(4095)!==4102) {return 6;}
$strings SparseProbe<string,string>;
$key="this string key is heap allocated";
$value="this string value is heap allocated";
$ok=$strings->put($key,$value);
$backup=$strings;
$ok=$strings->replace($key,$key);
if ($backup->at($key)!==$value || $strings->at($key)!==$key) {return 7;}
