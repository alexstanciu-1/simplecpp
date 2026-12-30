<?php

declare(strict_types=1);

const MATRIX_MANIFEST = '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric","json"]}}}';

/**
 * The individual source also used by matrix.php when checking preview preparation and emission.
 * @param array{string,string,?string,3?:string|array{string,string}} $row Matrix program and expected outcome.
 */
function matrix_source(array $row): string
{
	[$fn,$setup,$test] = $row;
	$body = $test === null ? '' : 'function check():bool {'.$setup.'return '.$test.';} if(!check()){return 1;}';
	return PREAMBLE."\n$fn\n$body\nreturn 0;";
}

/**
 * Preserve the original family program and each check's observable failure ID.
 * @param array{string,string,string,3?:string|array{string,string}} $row Positive matrix program and expected outcome.
 * @return array{string,int,string,string|array{string,string}|null} Program, ordinal, case ID and expected outcome.
 */
function matrix_group_case(array $row, int $ordinal, string $id): array
{
	[$fn,$setup,$test] = $row;
	$program = preg_replace('/\b(probe|inner|check|Duo|Triple|last|fail_arg|SignedTag|LargeTag|Destination|SignedDelivery)\b/',
		'$1_'.$ordinal, "$fn\nfunction check():bool {".$setup.'return '.$test.';}');
	return [$program,$ordinal,$id,$row[3] ?? null];
}

/** @param list<array{string,int,string,mixed}> $group Programs with ordinals, IDs and expectations. */
function matrix_group_source(array $group): string
{
	$source = PREAMBLE."\n";
	foreach ($group as [$program]) $source .= $program."\n";
	foreach ($group as [,$n,$id]) $source .= 'if(!check_'.$n.'()){echo "'.$id.'";return 1;}'."\n";
	return $source."return 0;";
}

/**
 * Source-specific checks shared by the preview matrix and the installed Runtime 2 evidence reader.
 * @return array{required:?list<string>,destinations:?array<int,int>,entry_projections:?list<string>,table_count:?int}
 */
function matrix_projection_oracle(string $key, string $id): array
{
	$family = explode('/',$id)[0];
	$destinations = null;
	$required = match ($family) {
		'compareTransfer' => ['d0','d1','d2','entry_table0','eq1','stride1','table0'],
		'readCompare','readBranch' => ['d0','d1','d2','eq1','stride1','table0'],
		'keyAndWidth' => ['d0','d1','d2','read1','stride1','table0'],
		'getLength','forwardCount','twoCounts' => [],
		'bothReads','twoReads' => ['d0','d2','stride0','stride2'],
		'secondRead' => ['d2','stride2'],
		'compareThree','compareAnd','compareOr','compareForward','compareMixed' => ['d0','d1','d2','eq0','eq1','eq2'],
		default => null,
	};
	if ($key === 'table_words' || $key === 'fixed_keys') {
		$member=str_starts_with($family,'memberEntries_');
		$operation=explode('_',$family)[1];
		$table=$member?'table0':'table';
		$required=[$table];
		if (!in_array($operation,['count','has','remove'],true)) $required[]=$member?'d2':'d0';
		if ($member && !in_array($operation,['alias','walk','snapshot'],true)) $required[]='d0';
		if (!$member && in_array($operation,['forward','revisit'],true)) $required[]='d1';
		if (in_array($operation,['insert','replace','walk','alias','revisit'],true)) $required[]='entry_'.$table;
		sort($required);
	}
	if ($key === 'slot_delivery') $required=match ($family) {
		'deliver_member'=>['d2','stride2'],
		'deliver_field','deliver_forward'=>['d0','d2','read0','stride0'],
		'deliver_append'=>['d0','d2','stride0'],
		default=>['d0','stride0'],
	};
	if ($key === 'enum_wide' || $key === 'enum_mutations') $required=['d2','stride2'];
	if (in_array($key,['destinations','live','integer_destinations','member_destinations','paired_destinations'],true)) {
		$member=str_starts_with($family,'member_');
		$operation=$member?substr($family,7):$family;
		$first=$member?2:0;
		$required=['d'.$first];
		$slots=match ($operation) {
			'destPrivate','destLocal'=>[],
			'destAlias','destForward','destSnapshot','liveAlias','liveOld'=>[1=>$first],
			'destReverse','destExchange','liveSwap'=>[0=>$first,1=>$first],
			default=>[0=>$first],
		};
		if ($key==='paired_destinations') {
			$slots=[0,$member?2:1];
			$required=['d0','d'.$slots[1]];
		}
		if ($member && $operation==='destConditional') $required[]='dbool';
		foreach ($slots as $index=>$binder) $required[]='slot'.$index;
		$destinations = $slots;
	}
	if ($key === 'mixed_delivery') {
		$member=str_starts_with($family,'project_');
		$required=['d0',$member?'d2':'d1','slot0','table0'];
		$destinations = [0 => $member ? 2 : 0];
	}
	$entry_projections = $key !== 'policies' ? null : match ($family) {
		'policyCopy','policyVisit','policyRelay' => ['entry_table0'],
		'policyReverse' => ['entry_table1'],
		default => [],
	};
	$table_count = match ($key) {
		'paired' => 1,
		'policies' => 2,
		default => null
	};
	return ['required'=>$required,'destinations'=>$destinations,'entry_projections'=>$entry_projections,'table_count'=>$table_count];
}

/**
 * Export the original fixtures and independent expectations without building either preview emitter.
 * @param array<string,array{array<string,array>,int}> $suites Case rows and expected counts keyed by suite.
 */
function matrix_inventory(array $suites): void
{
	foreach ($suites as $key=>[$suite,$total]) {
		$count = 0;
		$seen = $groups = [];
		foreach ($suite as $id=>$row) {
			if (isset($seen[$id])) throw new LogicException("Duplicate matrix case $key/$id");
			$seen[$id] = true;
			$source = matrix_source($row);
			$positive = $row[2] !== null;
			if ($positive) $groups[explode('/',$id)[0]][] = matrix_group_case($row,$count,$id);
			$failed = $positive && is_array($row[3] ?? null);
			$oracle = $positive ? ['status'=>$failed ? 1 : 0, 'stdout'=>$failed ? (string)$row[3][0] : '',
				'stderr'=>$failed ? $row[3][1]."\n" : ''] : ['diagnostic'=>$row[3]];
			echo json_encode(['kind'=>'case','suite'=>$key,'total'=>$total,'ordinal'=>$count++,'id'=>$id,'source'=>$source,
				'sha256'=>hash('sha256',$source),'manifest'=>MATRIX_MANIFEST,'positive'=>$positive,'oracle'=>$oracle,
				'projection'=>$positive ? matrix_projection_oracle($key,$id) : null,
				'forwarding'=>$positive && str_contains($row[0],'function inner<')],JSON_THROW_ON_ERROR),"\n";
		}
		if ($count !== $total) throw new LogicException("Unexpected matrix size for $key: $count of $total");
		foreach ($groups as $family=>$group) {
			$source = matrix_group_source($group);
			$failure = $group[0][3];
			if (is_array($failure) && count($group) !== 1) throw new LogicException('A failing program requires its own executable');
			echo json_encode(['kind'=>'group','suite'=>$key,'id'=>$family,'cases'=>array_column($group,2),
				'source'=>$source,'sha256'=>hash('sha256',$source),'manifest'=>MATRIX_MANIFEST,'positive'=>true,
				'oracle'=>['status'=>is_array($failure) ? 1 : 0,'stdout'=>is_array($failure) ? (string)$failure[0] : '',
					'stderr'=>is_array($failure) ? $failure[1]."\n" : '']],JSON_THROW_ON_ERROR),"\n";
		}
	}
}
