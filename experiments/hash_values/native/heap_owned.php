<?php
// Count the map, keys and rows that remain live after construction.
$width=(int)$argv[1];
$n=(int)$argv[2];
$base=memory_get_usage(false);
memory_reset_peak_usage();
$table=[];
for ($i=0;$i<$n;++$i) {
    $table['field_'.$i]=$width===1 ? [$i] : range($i,$i+7);
}
$retained=memory_get_usage(false)-$base;
$peak=memory_get_peak_usage(false)-$base;
for ($i=0;$i<$n;++$i) {
    if ($table['field_'.$i][$width-1]!==$i+$width-1) exit(2);
}
unset($table);
if (memory_get_usage(false)!==$base) exit(3);
echo "$width $n $retained $peak\n";
