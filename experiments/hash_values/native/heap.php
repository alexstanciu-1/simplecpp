<?php
$width=(int)$argv[1];
$keys=$values=[];
for ($i=0;$i<1024;++$i) {
    $keys[]='field_'.$i;
    $values[]=$width===1 ? [$i] : range($i,$i+7);
}
$base=memory_get_usage(false);
memory_reset_peak_usage();
$table=[];
for ($i=0;$i<1024;++$i) $table[$keys[$i]]=$values[$i];
$retained=memory_get_usage(false)-$base;
$peak=memory_get_peak_usage(false)-$base;
for ($i=0;$i<1024;++$i) if ($table[$keys[$i]]!==$values[$i]) exit(2);
unset($table);
if (memory_get_usage(false)!==$base) exit(3);
echo "$retained $peak\n";
