<?php
[$script,$file,$shape,$repeats]=$argv;
$invoices=json_decode(file_get_contents($file), false, flags: JSON_THROW_ON_ERROR);
foreach ($invoices as $v) foreach ($v->Items as $item) $item->Owner=WeakReference::create($v);
/** Produce the projected JSON for this benchmark case. */
function project($v, $shape)
{
	if ($shape==='0') return ['Id'=>$v->Id];
	$out=['Id'=>$v->Id,'Number'=>$v->Number,'CustomerName'=>$v->CustomerName,'Currency'=>$v->Currency,
		'BillingEmail'=>$v->BillingEmail,'PaymentTerms'=>$v->PaymentTerms,'Paid'=>$v->Paid];
	if ($shape==='2') $out['RecipientIds']=$v->RecipientIds;
	$out['DeliveryNote']=$shape==='1' && $v->DeliveryNote!==null ? new stdClass() : $v->DeliveryNote;
	if ($shape==='2') {
		$items=[];
		foreach ($v->Items as $x) $items[]=['Description'=>$x->Description,'Quantity'=>$x->Quantity,
			'UnitPrice'=>$x->UnitPrice,'SKU'=>$x->SKU,'Warehouse'=>$x->Warehouse];
		$out['Items']=$items;
	}
	return $out;
}
/** Produce the projected JSON for this benchmark case. */
function batch($invoices,$shape,$print)
{
	$bytes=0;
	foreach ($invoices as $v) {
		$json=json_encode(project($v,$shape), JSON_THROW_ON_ERROR);
		if ($print) echo $json,"\n";
		$bytes+=strlen($json);
	}
	return $bytes;
}
if ((int)$repeats===0) batch($invoices,$shape,true);
else {
	for ($i=0;$i<3;++$i) batch($invoices,$shape,false);
	$bytes=0;
	$start=hrtime(true);
	for ($i=0;$i<(int)$repeats;++$i) $bytes+=batch($invoices,$shape,false);
	echo (hrtime(true)-$start)/1e9,' ',$bytes,"\n";
}
