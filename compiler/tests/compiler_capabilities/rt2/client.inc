if (exercise(17)!==42) {return 1;}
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
$savedStrings=$strings;
$ok=$strings->replace($key,$key);
if ($savedStrings->at($key)!==$value || $strings->at($key)!==$key) {return 7;}

$permuted SparseProbe<int,int>;
$state = 123;
$round = 0;
while ($round < 4) {
    $j = 0;
    while ($j < 2048) {
        $state = ($state * 109 + 37) % 2048;
        $ok = $permuted->put($state, $round * 2048 + $state);
        $j++;
    }
    $permuted = $permuted;
    $before = $permuted;
    $j = 0;
    while ($j < 2048) {
        if ($permuted->at($j) !== $round * 2048 + $j) {return 10;}
        $ok = $permuted->remove($j);
        if ($permuted->position($j) !== 0 || $before->at($j) !== $round * 2048 + $j) {return 11;}
        $j++;
    }
    $round++;
}
