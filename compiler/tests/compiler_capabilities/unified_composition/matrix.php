<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__.'/cases.php';
require_once __DIR__.'/methods.php';
$suites = [
	'basic' => [cases(), 372],
	'methods' => [method_cases(), 301],
	'receivers' => [receiver_cases(), 128],
	'tables' => [table_cases(), 40],
	'widths' => [width_cases(), 49],
	'sequences' => [sequence_cases(), 117],
	'boundaries' => [boundary_cases(), 24],
	'relays' => [relay_cases(), 50],
	'loops' => [loop_cases(), 59],
	'comparisons' => [comparison_cases(), 35],
	'identity' => [identity_cases(), 39],
	'fixed' => [fixed_cases(), 24],
	'chains' => [chain_cases(), 36],
	'enums' => [enum_cases(), 54],
	'mutations' => [mutation_cases(), 48],
	'layouts' => [layout_cases(), 20],
	'paired' => [paired_cases(), 16],
	'predicates' => [predicate_cases(), 43],
	'presence' => [presence_cases(), 56],
	'fill' => [fill_cases(), 20],
	'reordered' => [reordered_cases(), 40],
	'inputs' => [record_input_cases(), 64],
	'enum_mutations' => [enum_mutation_cases(), 42],
	'enum_wide' => [enum_mutation_cases(true), 24],
	'slot_delivery' => [slot_delivery_cases(), 112],
	'destinations' => [destination_cases(), 174],
	'live' => [live_destination_cases(), 65],
	'integer_destinations' => [integer_destination_cases(), 84],
	'member_destinations' => [method_destination_cases(), 314],
	'paired_destinations' => [paired_destination_cases(), 360],
	'collection_destinations' => [collection_destination_cases(), 108],
	'iteration_destinations' => [iteration_destination_cases(), 84],
	'nested_walks' => [iteration_destination_cases(true), 26],
	'fixed_keys' => [fixed_key_cases(), 36],
	'table_words' => [table_word_cases(), 324],
	'table_integers' => [table_integer_cases(), 166],
	'replacement' => [replacement_cases(), 60],
	'control' => [control_cases(), 44],
	'effects' => [effect_cases(), 36],
	'fields' => [field_cases(), 36],
	'policies' => [policy_cases(), 64],
	'bridges' => [bridge_cases(), 64],
	'word_bridges' => [bridge_cases(true), 160],
	'optional' => [optional_cases(), 40],
	'indirect' => [indirect_cases(), 36],
	'combined' => [combined_cases(), 112],
	'positions' => [position_cases(), 88],
	'mixed_delivery' => [mixed_delivery_cases(), 224],
];
if (($argv[1] ?? '') === '--list') {
	echo implode(' ',array_keys($suites)),"\n";
	exit(0);
}
$compiler = $argv[2] ?? dirname(__DIR__,3);
require_once "$compiler/boot.php";
require_once "$compiler/05_backend/lowering/scalars.php";
require_once "$compiler/05_backend/emit_cpp/unit.php";
require_once "$compiler/05_backend/emit_llvm/unit.php";

$installed = in_array('--installed', $argv, true);
if ($installed) {
	require_once "$compiler/host/native_build.php";
	require_once "$compiler/host/library.php";
	require_once "$compiler/05_backend/emit_llvm/program.php";
	$config = scpp\compiler\Native_Build::consumer(['cxx'=>'clang++','flags'=>['-std=c++23','-stdlib=libc++']]);
	$config->bind_sdk("$config->sdk/native-layout/facts.json", $argv[1].'/dependencies');
	$build = new scpp\compiler\Library_Build($config, "$config->sdk/native-layout/facts.json", $argv[1].'/dependencies', true);
	scpp\compiler\Generic_Policy::select_compact(true);
}
$root = $argv[1];
if (!is_dir($root)) mkdir($root,0777,true);
$manifest = '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric","json"]}}}';
file_put_contents("$root/module.json",$manifest);
$verify = ($argv[3] ?? '') === '--verify';
$counts = $rows = $groups = $unexpected = $providers = [];
$key = ltrim($argv[4] ?? 'basic','-');
[$suite, $total] = $suites[$key] ?? throw new InvalidArgumentException("Unknown suite $key");
foreach ($suite as $id=>$row) {
	if (!$verify && isset($argv[3]) && $argv[3] !== '--observe' && !preg_match($argv[3],$id)) continue;
	[$fn,$setup,$test] = $row;
	$expected = $test === null ? 'rejected' : 'shared';
	if (!$installed && $key==='table_words' && preg_match('~/int(8|16),~',$id)) $expected='unpublished';
	if (!$installed && in_array($id, ['numberVector/int8', 'numberVector/int16', 'numberVector/byte', 'chainVector/byte'], true)) $expected = 'unpublished';
	$body = $test === null ? '' : 'function check():bool {'.$setup.'return '.$test.';} if(!check()){return 1;}';
	file_put_contents("$root/main.phs",PREAMBLE."\n$fn\n$body\nreturn 0;");
	$stage = 'prepare';
	$message = '';
	try {
		$session = $installed ? $build->session($root, "$root/tmp") : (new Module_Loader())->load("$root/module.json");
		$program = (new Program_Frontend())->prepare($session,new entry_target(31));
		$stage = 'lower';
		$units = (new Lowering_Publication($program))->finish();
		$shared = [];
		foreach ($units as $unit) $shared += $unit->algorithms;
		$concrete = 0;
		$routes = $origins = [];
		foreach ($program->files as $file) {
			foreach ($file->generic_methods() as $method) if (!$method->shared_body) $routes[] = $method;
			foreach ($file->functions() as $family) if ($family->is_generic_template()) {
				foreach ($file->generic_implementations($family) as $implementation) if (!$implementation->shared_body) {
					$routes[] = $implementation;
					$origins[spl_object_id($implementation)] = $family;
				}
			}
		}
		$concrete = count($routes);
		foreach (['cpp'=>Scalar_Cpp::class,'llvm'=>Scalar_Llvm::class] as $stage=>$backend) {
			foreach ($units as $unit) {
				if ($installed && $stage === 'llvm') {
					new scpp\compiler\llvm_source_output($unit, $session->optimization, $session->fixed_operations, true);
					continue;
				}
				$emitter = new $backend(true);
				$emitter->unit($unit);
				$emitter->finish();
			}
		}
		$status = $test === null ? 'invalid-accepted' : ((isset($shared['probe']) || isset($shared['Duo::probe'])) ? 'shared' : 'specialized');
		if ($test !== null && ($concrete || (str_contains($fn,'function inner<') && !isset($shared['inner']) && !isset($shared['Duo::inner'])))) $status='specialized';
		if ($test !== null) {
			$plan = $shared['Duo::probe'] ?? $shared['probe'] ?? null;
			$family = explode('/',$id)[0];
			$names = $plan ? array_keys($plan->projections()) : [];
			sort($names);
			$evidence = [$id,count($shared),$concrete,implode(' ',$names)];
			if ($installed) {
				$reasons = [];
				foreach ($routes as $route) {
					$reason = 'unexplained';
					if ($route->parent instanceof scpp\compiler\ast_record_declaration) {
						foreach ($route->parent->fields as $field) {
							if (scpp\compiler\Collection_Roles::mask($field->type_def())) $reason = 'collection field';
						}
					}
					foreach ($route->parameters as $p) {
						if (scpp\compiler\Collection_Roles::mask($p->type_def())) {
							$reason = 'authored collection parameter';
							break;
						}
					}
					if (array_any($route->generic_arguments, scpp\compiler\Collection_Roles::mask(...)))
						$reason = 'collection as value';
					$owner = $origins[spl_object_id($route)] ?? $route->generic_method_origin?->shared_body ?? $route->generic_origin?->shared_body;
					$summary = $owner?->generic_summary;
					$stage = match (true) {
						!$owner => 'unresolved',
						!$summary => 'no summary',
						(bool)$summary->edges => 'forwarding',
						default => 'physical',
					};
					if (!$owner || ($reason === 'collection as value' && $stage === 'physical' && !$summary->record))
						$unexpected[] = "$id unexpected $stage fallback";
					$reasons[] = $reason === 'unexplained' ? $reason : "$reason/$stage";
				}
				$evidence[] = implode('|', $reasons);
				if ($status === 'specialized' && $reasons && !in_array('unexplained', $reasons, true)) {
					$status = 'local-collection';
				}
			}
			$providers[] = $evidence;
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
				if ($plan && ($plan->destinations??[])!==$slots) $unexpected[]="$id reordered destination binding";
			}
			if ($key === 'mixed_delivery') {
				$member=str_starts_with($family,'project_');
				$required=['d0',$member?'d2':'d1','slot0','table0'];
				if ($plan && $plan->destinations!==[0=>$member?2:0]) $unexpected[]="$id field storage role";
			}
			// Native table/entry policies and installed buffer projections have different physical ABIs.
			// composition.py checks every installed projection set, including fixed words and forwarded slots.
			$native = !$installed || !$plan?->record;
			if ($native && $plan && $key === 'policies') {
				$entries = array_values(array_filter($names,static fn($name) => str_starts_with($name,'entry_')));
				$wanted = match ($family) {
					'policyCopy','policyVisit','policyRelay' => ['entry_table0'],
					'policyReverse' => ['entry_table1'],
					default => [],
				};
				if ($entries !== $wanted) $unexpected[]="$id entry projections ".implode(' ',$entries);
			}
			if ($native && $plan && ($key === 'policies' || $key === 'paired')) {
				$tables = array_filter($names,static fn($name) => str_starts_with($name,'table'));
				if (count($tables) !== ($key === 'paired'?1:2)) $unexpected[] = "$id table policy count";
			}
			if ($native && $plan && $required !== null && $names !== $required) $unexpected[] = "$id projections ".implode(' ',$names);
			$n = count($rows);
			$groups[$family][] = [preg_replace('/\b(probe|inner|check|Duo|Triple|last|fail_arg|SignedTag|LargeTag|Destination|SignedDelivery)\b/', '$1_'.$n, "$fn\nfunction check():bool {".$setup.'return '.$test.';}'),$n,$id,$row[3] ?? null];
		}
	} catch (Throwable $e) {
		$message = preg_replace('/\s+/',' ',$e->getMessage());
		$status = $stage;
		if ($stage === 'prepare' && $e instanceof diagnostic && preg_match('/Unavailable runtime specialization: (vector|hash)</',$message)) $status='unpublished';
		// Preserve the diagnostic category when replaying the previous two-parameter reference compiler.
		if ($key === 'basic' && preg_match('/^(?:triple|repeated|reorder|loop|integer3.*|insert|record|vector|callback)\//',$id)
			&& $stage === 'prepare' && ($e instanceof diagnostic || $e instanceof diagnostic_group)
			&& str_ends_with($message,str_starts_with($id,'record/') ? 'at most two type parameters' : 'Expected >')) $status='arity';
		if ($test === null && $stage === 'prepare' && ($e instanceof diagnostic || $e instanceof diagnostic_group)
			&& stripos($message,$row[3])!==false) $status='rejected';
	}
	if ($expected !== $status && !($expected === 'shared' && $status === 'local-collection')) $unexpected[] = "$id expected $expected, saw $status $message";
	$counts[$status]=($counts[$status]??0)+1;
	$rows[]=[$id,$status,$message];
}
foreach (['results'=>$rows,'providers'=>$providers] as $report=>$lines) {
	$fp=fopen("$root/$report.csv",'w');
	foreach ($lines as $record) fputcsv($fp,$record,escape:'');
	fclose($fp);
}
foreach ($groups as $key=>$group) {
	$dir="$root/".strtr($key,['*'=>'mul','%'=>'mod','+'=>'plus','-'=>'minus']);
	if (!is_dir($dir)) mkdir($dir);
	$source=PREAMBLE."\n";
	foreach ($group as [$program,$n,$id]) $source.=$program."\n";
	foreach ($group as [,$n,$id]) $source.='if(!check_'.$n.'()){echo "'.$id.'";return 1;}'."\n";
	file_put_contents("$dir/main.phs",$source."return 0;");
	file_put_contents("$dir/module.json",$manifest);
	if (is_array($group[0][3])) {
		if (count($group) !== 1) throw new RuntimeException("A failing program requires its own executable");
		file_put_contents("$dir/failure", implode(" ",$group[0][3])."\n");
	}
}
echo json_encode($counts),"\n";
if ($verify && ($unexpected || count($rows)!==$total)) throw new RuntimeException(implode("\n",$unexpected) ?: "Unexpected matrix size");
