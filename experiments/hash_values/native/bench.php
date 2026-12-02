<?php
$width=(int)$argv[1];
$n=1024;
$reps=256;
$keys=$values=[];
for ($i=0;$i<$n;++$i) {
    $keys[]='field_'.$i;
    $values[]=$width===1 ? [$i] : range($i,$i+7);
}
$sums=[0,0,0];
$checksum=0;
for ($pass=0;$pass<$reps;++$pass) {
    $table=[];
    $start=hrtime(true);
    for ($i=0;$i<$n;++$i) $table[$keys[$i]]=$values[$i];
    $built=hrtime(true);
    for ($i=0;$i<$n;++$i) $checksum+=$table[$keys[($i*73+$pass)&1023]][0];
    $read=hrtime(true);
    for ($i=0;$i<$n;++$i) $table[$keys[($i*73+$pass)&1023]]=$values[($i+1)&1023];
    $replaced=hrtime(true);
    for ($i=0;$i<$n;++$i) {
        if ($table[$keys[($i*73+$pass)&1023]][0] !== (($i+1)&1023)) exit(2);
    }
    $sums[0]+=$built-$start;
    $sums[1]+=$read-$built;
    $sums[2]+=$replaced-$read;
}
if ($checksum!==intdiv($reps*$n*($n-1),2)) exit(3);
foreach ($sums as $time) printf("%.4f ",$time/($n*$reps));
