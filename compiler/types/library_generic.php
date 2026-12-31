<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';

/** Public constraints and their masks come from the registry. Each archive ABI supports a closed subset. */
enum library_constraint_profile
{
	case ordinary;
	case tagged;
	case record;

	/** Reject promises without a representation in the selected archive format. */
	public function flags(mixed $name): ?int
	{
		$allowed = match ($name) {
			'Integer', 'Element' => true,
			'Copyable' => $this === self::tagged,
			'HashKey' => $this === self::record,
			default => false,
		};
		return $allowed ? (Generic_Capabilities::FLAGS[$name] ?? null) : null;
	}

	public function constraint(int $flags /** int64 */): ?string
	{
		if ($flags === Generic_Capabilities::IMPLICIT_ELEMENT) $flags = Generic_Capabilities::ELEMENT;
		$name = array_search($flags, Generic_Capabilities::FLAGS, true);
		return $this->flags($name) !== null ? $name : null;
	}
}

/** A bodyless declaration. Its provider supplies the definition and its caller supplies the descriptors. */
final class library_generic extends ast_function_declaration
{
	/** PROPERTIES */
	public private(set) symbol_entry $entry;
	public private(set) string $semantic_digest;
	public private(set) string $physical_digest;

	/** CONSTRUCTOR */
	/** @param array<string,mixed> $row */
	public function __construct(string $module, string $key, array $row, bool $standalone)
	{
		$invalid = new \RuntimeException("Invalid generic interface for $key");
		$signature = $row['generic'];
		$abi = $row['abi'] ?? null;
		if (!is_array($signature) || !is_array($abi) || ($abi['version'] ?? null) !== ($standalone ? 2 : 1)
			|| !is_array($signature['binders'] ?? null) || !array_is_list($signature['binders'])
			|| !is_array($signature['parameters'] ?? null) || !array_is_list($signature['parameters'])) throw $invalid;
		$profile = $standalone ? library_constraint_profile::tagged : library_constraint_profile::ordinary;
		$flags = $ranges = [];
		foreach ($signature['binders'] as $slot => $binder) {
			$name = $binder['name'] ?? null;
			if (!self::identifier($name) || isset($flags[$name]) || Type_Resolution::registered_builtin($name)) throw $invalid;
			$flags[$name] = $profile->flags($binder['constraint'] ?? null) ?? throw $invalid;
			if (array_key_exists('ranges', $binder)) {
				if ($binder['constraint'] !== 'Integer' || !is_array($binder['ranges']) || !array_is_list($binder['ranges'])) throw $invalid;
				foreach ($binder['ranges'] as $value) {
					if (!is_int($value) || ($value >= 0 && $value <= type_registry::INTEGER_COMMON_MAX)) throw $invalid;
					$ranges[$slot][$value] = new integer_range_requirement($value, $name);
				}
			}
		}
		$names = array_keys($flags);
		$result = $signature['result'] ?? null;
		if (!is_int($result) || !isset($names[$result])) throw $invalid;
		$params = $labels = $inputs = [];
		foreach ($signature['parameters'] as $i => $p) {
			$slot = $p['binder'] ?? null;
			$label = $p['name'] ?? null;
			if (!is_int($slot) || !isset($names[$slot]) || !self::identifier($label) || isset($labels[$label])) throw $invalid;
			$labels[$label] = true;
			$inputs[] = $slot;
			$mode = match ($p['mode'] ?? null) {
				'value' => passing_mode::value,
				'readonly_reference' => passing_mode::readonly_reference,
				default => throw $invalid,
			};
			$params[] = new ast_parameter_declaration($label, new ast_type_reference(0, 0, $names[$slot]), $i, 0, 0, mode: $mode);
		}
		$parts = explode('\\', $key);
		$short = array_pop($parts);
		parent::__construct($short, new ast_type_reference(0, 0, $names[$result]), 0, 0,
			namespace: $parts ? implode('\\', $parts) : null, parameters: $params);
		$this->set_generic_parameters($flags);
		Generic_Functions::settle_template($this);
		$types = array_values($this->generic_arguments);
		foreach ($params as $i => $param) $param->settle_type($types[$inputs[$i]]);
		$this->settle_return_type($types[$result]);
		$needs = $abi['needs'] ?? null;
		if (!is_array($needs) || !array_is_list($needs) || !array_all($needs, static fn($i) => is_int($i) && isset($names[$i]))
			|| !is_bool($abi['whole'] ?? null) || !is_bool($abi['storage_only'] ?? null) || !is_bool($signature['worker_values'] ?? null)) throw $invalid;
		$plan = new shared_generic_plan($key, $inputs, $result, $signature['worker_values'], [], $needs,
			storage_only: $abi['storage_only'], whole: $abi['whole'], ranges: $ranges);
		$plan->qualify($module, true);
		$this->summarize_generic($plan);
		$this->publish_shared_plan($plan);
		if (self::header($this, $standalone) !== $row) throw $invalid;
		$this->entry = new symbol_entry();
		$this->entry->publish($this);
		$this->semantic_digest = hash('sha256', json_encode($signature, JSON_THROW_ON_ERROR));
		$this->physical_digest = hash('sha256', json_encode($abi, JSON_THROW_ON_ERROR));
	}

	/** STATIC METHODS */
	private static function identifier(mixed $name): bool
	{
		return is_string($name) && preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $name);
	}

	/** @return array<string,mixed> */
	public static function header(ast_function_declaration $fn, bool $standalone = false): array
	{
		$plan = $fn->shared_plan;
		$error = new \RuntimeException('Unsupported generic export: ' . $fn->name());
		if (!$plan || $plan->shapes || $plan->uses || $plan->callbacks || $plan->collection || $plan->record
			|| $plan->writes || $plan->destinations || $plan->equality || $plan->optional || $plan->fixed_result || $plan->vector_output) throw $error;
		// Private backing can spill, but publication cannot limit the Element domain.
		if ($standalone && $plan->scratch_limit !== null) throw $error;
		$profile = $standalone ? library_constraint_profile::tagged : library_constraint_profile::ordinary;
		$binders = $params = $projections = [];
		foreach ($fn->generic_parameters as $name => $flags) {
			$constraint = $profile->constraint($flags) ?? throw $error;
			$binder = ['name'=>$name, 'constraint'=>$constraint];
			if (isset($plan->ranges[count($binders)])) {
				if ($constraint !== 'Integer') throw $error;
				$binder['ranges'] = array_keys($plan->ranges[count($binders)]);
				sort($binder['ranges']);
			}
			$binders[] = $binder;
		}
		$types = array_values($fn->generic_arguments);
		foreach ($fn->parameters as $i => $p) {
			$slot = array_search($p->type_def(), $types, true);
			if ($slot === false || $slot !== $plan->inputs[$i] || $p->mode === passing_mode::reference) throw $error;
			$params[] = ['name'=>$p->name(), 'mode'=>$p->mode->name, 'binder'=>$slot];
		}
		if (array_search($fn->return_type_def(), $types, true) !== $plan->result) throw $error;
		foreach ($plan->projections() as $projection) $projections[] = [$projection->slot, $projection->kind->name];
		$abi = $standalone
			? ['version'=>2, 'symbol'=>'fn_' . $plan->tagged_link_name(), 'return'=>'tagged-i64', 'destination'=>'fresh-trailing-pointer']
			: ['version'=>1, 'symbol'=>'scpp_g_' . Link_Identity::symbol($plan->link_name)];
		$abi += ['whole'=>$plan->whole, 'storage_only'=>$plan->storage_only, 'needs'=>$plan->needs, 'projections'=>$projections];
		return ['generic'=>['binders'=>$binders, 'parameters'=>$params, 'result'=>$plan->result, 'worker_values'=>$plan->worker_values],
			'abi'=>$abi];
	}
}
