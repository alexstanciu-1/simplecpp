<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Observe implementation decisions during one synchronous preparation.
 * The observer receives borrowed sites and must not retain syntax across edits.
 * Stage 3. Keep route observations scoped to the current attempt as ordinary and symbolic checks converge.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::DIAGNOSTICS)]
#[MigrationPending('M04')]
final class Generic_Routes
{
	private static ?\Closure $observer = null;

	/**
	 * Scope a failure to one attempt. Keep the source position without retaining syntax.
	 * Stage 3. Keep route observations scoped to the current attempt as ordinary and symbolic checks converge.
	 */
	#[Migrated('M04')]
	#[Action('generic_attempt')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function attempt(\Closure $check, ?string &$failure): mixed
	{
		$previous = self::$observer;
		$failure = null;
		self::$observer = static function ($site, $route, $reason, $scope, $line, $context = null) use (&$failure, $previous): void {
			if ($route === 'declined' && $failure === null) {
				$file = $site->source();
				$at = $file->location($site->byte_start());
				$failure = "$reason at $file->path:$at->line:$at->column" . ($context ? " via $context" : "");
			}
			if ($previous) $previous($site, $route, $reason, $scope, $line, $context);
		};
		try {
			return $check();
		} finally {
			self::$observer = $previous;
		}
	}

	/** @param array<int|string,type_definition> $arguments */
	public static function failure(ast_function_declaration $origin, ?ast_node $site, array $arguments, string $reason): diagnostic
	{
		$site ??= $origin;
		$name = $origin->short_name;
		$names = array_keys($origin->generic_parameters);
		if ($method = $origin->generic_method_origin) {
			$family = $origin->parent->generic_origin;
			$name = $family->short_name . '::' . $method->short_name;
			$names = [...array_keys($family->generic_parameters), ...array_keys($method->generic_parameters)];
		}
		$bindings = [];
		foreach ($arguments as $i => $argument) $bindings[] = ($names[$i] ?? $i) . '=' . $argument->diagnostic_name();
		if ($bindings) $name .= '<' . implode(', ', $bindings) . '>';
		$detail = $origin->generic_failure ?? $reason;
		// The location and callee chain may themselves contain words such as "provider".
		$code = explode(' ', $detail, 2)[0];
		$kind = str_ends_with($code, 'provider') || str_starts_with($code, 'binding.')
			? 'Unavailable descriptor' : 'Unavailable shared implementation';
		if ($method && $family->installed) $kind = 'Unavailable installed member storage';
		$explanation = match ($code) {
			'plan.provider' => 'the argument cannot provide the required value transport',
			'plan.record_provider' => 'the record cannot provide the required field operations',
			'plan.child_summary' => 'a called function has no shared implementation',
			'element.unbound_operation' => 'the operation lacks a physical binding',
			'element.destination_provider' => 'the write has no bound destination',
			'element.callback_signature' => 'the closure entry lacks a calling convention for its symbolic signature',
			'element.callback_environment' => 'the captured storage lacks a provider for the required lifetime',
			'element.input_provider' => 'the symbolic operand has no physical binding',
			'element.unpublished_inputs' => 'the expression has not published its operand requirements',
			'element.output_type' => 'the output has no shared representation',
			'element.buffer_scratch' => 'the local buffer exceeds the shared scratch budget',
			'binding.callback_provider' => 'the callback has no compatible argument or result transport',
			default => null,
		};
		// Resource failures include concrete capacity evidence after the declaration location.
		if (($code === 'plan.record_provider' || $code === 'element.record_scratch')
			&& preg_match('/^(.+:\d+:\d+) via (.+)$/sD', $detail, $parts)) {
			[, $detail, $explanation] = $parts;
		}
		$message = "$kind for $name" . ($explanation ? " because $explanation" : '');
		return new diagnostic($site->source(), $site->byte_start(), "$message ($detail)");
	}

	/** Restore the outer observer even when the observed preparation fails. */
	public static function observe(\Closure $observer, \Closure $prepare): void
	{
		$previous = self::$observer;
		self::$observer = $observer;
		try {
			$prepare();
		} finally {
			self::$observer = $previous;
		}
	}

	public static function record(ast_node $site, string $route, string $reason, string $scope, int $line /** uint32 */): void
	{
		if (self::$observer !== null) (self::$observer)($site, $route, $reason, $scope, $line);
	}

	/** Eligibility collectors return false, while the plan and signature builders return null. */
	public static function decline(ast_node $site, string $reason, string $scope, int $line /** uint32 */): false
	{
		self::record($site, 'declined', $reason, $scope, $line);
		return false;
	}

	public static function unavailable(ast_node $site, string $reason, string $scope, int $line /** uint32 */, ?string $context = null): null
	{
		if (self::$observer !== null) (self::$observer)($site, 'declined', $reason, $scope, $line, $context);
		return null;
	}
}
