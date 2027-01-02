<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../04_analyze/prepare/shared_generics.php';

/**
 * Bind one published sequence in occurrence order. The counters and lexical stacks
 * belong to this attempt. A declined operation stops binding at its original site.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS, Responsibility::STORAGE)]
#[MigrationPending('M04')]
final class Demand_Replay
{
	/** Never bind a stale generation or another declaration's sequence. */
	#[Migrated('M04')]
	#[Action('bind_body_demands')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public static function bind(ast_function_declaration $fn, body_demands $demands): void
	{
		if ($fn->body()->demands() !== $demands) throw new \LogicException('Mismatched body demands');
		$failure = null;
		$contract = Generic_Routes::attempt(static fn() => operation_requirements::begin($fn), $failure);
		$summary = null;
		if ($contract && self::apply($fn, $demands, $contract, $failure))
			$summary = Generic_Routes::attempt(static fn() => $contract->summary($fn), $failure);
		$summary?->bind_specializations($contract->specializations);
		$summary?->bind_carriers($demands);
		$fn->summarize_generic($summary, $failure);
	}

	/** Lexical marks are nested even when an inner statement has no direct storage demands. */
	private static function apply(ast_function_declaration $fn, body_demands $demands, operation_requirements $contract, ?string &$failure): bool
	{
		$blocks /** list<uint32> */ = [];
		$temporaries /** list<uint32> */ = [];
		$lambdas /** list<ast_lambda_expression> */ = [];
		$skip = null;
		foreach ($demands->kinds as $index => $kind) {
			$site = $demands->sites[$index];
			if ($skip !== null) {
				if ($site !== $skip || $kind !== demand_kind::lambda_exit) continue;
				$skip = null;
			}
			switch ($kind) {
				case demand_kind::block_begin:
					$blocks[] = $contract->scratch->block_mark();
					continue 2;
				case demand_kind::block_end:
					$contract->scratch->end_block(array_pop($blocks));
					continue 2;
				case demand_kind::statement_begin:
					$temporaries[] = $contract->scratch->temporary_mark();
					$contract->count_statement();
					continue 2;
				case demand_kind::statement_end:
					if ($site->parent === $fn->body()) $contract->scratch_statement($site);
					$contract->scratch->end_temporaries(array_pop($temporaries));
					continue 2;
				case demand_kind::branch_test:
					$contract->scratch->receiver_test($site);
					continue 2;
				case demand_kind::cast:
					$contract->cast($site);
					continue 2;
				case demand_kind::arm_conversion:
					$contract->conversion($site->when_true ?? $site->condition, $site->true_conversion, $site->type_def());
					$contract->conversion($site->when_false, $site->false_conversion, $site->type_def());
					continue 2;
				case demand_kind::return_conversion:
					$contract->conversion($site->value, $site->conversion(),
						($site->conversion() & value_conversion::WRAP) ? $fn->return_type_def() : null);
					continue 2;
				case demand_kind::owner_result:
					$contract->owner_use($site->type_def());
					continue 2;
				case demand_kind::callable_use:
					$site->bind_callable_dispatch();
					continue 2;
				case demand_kind::lambda_entry:
					$lambdas[] = $site;
					if (!self::projected_entry($contract, $site)) $skip = $site;
					continue 2;
				case demand_kind::lambda_exit:
					if (array_pop($lambdas) !== $site) throw new \LogicException('Unbalanced closure demands');
					break;
			}
			$lambda = $lambdas ? $lambdas[array_key_last($lambdas)] : null;
			if (Generic_Routes::attempt(static fn() => self::operation($contract, $kind, $site, $fn, $lambda), $failure)) continue;
			if ($failure === null && ($context = self::statement_context($kind)) !== null)
				Generic_Routes::attempt(static fn() => Generic_Routes::unavailable($site, 'element.unbound_operation',
					__METHOD__, __LINE__, $context), $failure);
			return false;
		}
		if ($blocks || $temporaries || $lambdas) throw new \LogicException('Unbalanced body demands');
		return true;
	}

	/** A concrete entry contributes its environment, while its internal operations use ordinary storage. */
	private static function projected_entry(operation_requirements $contract, ast_lambda_expression $lambda): bool
	{
		// Bind the enclosing slots before any nested entry inherits their providers.
		$projected = false;
		foreach ($lambda->captures as $capture) {
			$origin = $capture->initializer->local_def();
			$capture->bind_provider($origin instanceof ast_closure_capture ? $origin->provider : $contract->capture_provider($capture->type_def()));
			if (Generic_Capabilities::symbolic($capture->type_def())) $projected = true;
		}
		$signature = $lambda->type_def()->invocation_signature();
		$entry = [];
		foreach ($signature->inputs + ['result'=>$signature->result] as $index => $type) {
			if ($provider = $contract->capture_provider($type)) $entry[$index] = $provider;
		}
		$lambda->bind_entry($entry);
		return $entry || $projected;
	}

	/** The initializer is delivered before the local itself is considered for staging. */
	private static function initializer(operation_requirements $contract, ast_local_declaration $local): bool
	{
		$contract->conversion($local->initializer, $local->initialization(), $local->type_def());
		if (!operation_requirements::local_storage($local->type_def())) return true;
		$local->use_ordinary_storage();
		return !$local->ordinary_storage || $contract->delivery($local->initializer);
	}

	/** A consumer can reuse this construction only after all of its operands have been accepted. */
	private static function literal(operation_requirements $contract, ast_collection_literal $literal): bool
	{
		if (!operation_requirements::local_storage($literal->type_def())) return true;
		if ($literal instanceof ast_keyed_collection_expression) {
			foreach ($literal->entries as $entry) {
				if (!$contract->delivery($entry->key) || !$contract->delivery($entry->value)) return false;
			}
		} else {
			foreach ($literal->elements as $element) if (!$contract->delivery($element)) return false;
		}
		$literal->publish_inputs();
		return true;
	}

	/** Bind one fallible use without changing its semantic operation or source identity. */
	private static function operation(operation_requirements $contract, demand_kind $kind, ast_node $site,
		ast_function_declaration $fn, ?ast_lambda_expression $lambda): bool
	{
		return match ($kind) {
			demand_kind::input, demand_kind::output => $contract->input($site),
			demand_kind::delivery => $contract->delivery($site),
			demand_kind::mutation => $contract->mutation_input($site),
			demand_kind::probe => $contract->probe_input($site),
			demand_kind::key_hash => $contract->key_input($site),
			demand_kind::binary => $contract->binary($site),
			demand_kind::initializer => self::initializer($contract, $site),
			demand_kind::literal => self::literal($contract, $site),
			demand_kind::lambda_exit => $contract->environment($site),
			demand_kind::iteration => $contract->iteration_operation($site),
			demand_kind::handler => $contract->handler_operation($site),
			demand_kind::local => $contract->local_operation($site, $lambda),
			demand_kind::field_replace, demand_kind::field_assign => $contract->field_write($site),
			demand_kind::index_replace => $contract->indexed_update($site),
			demand_kind::index_assign, demand_kind::append => $contract->index_write($site),
			demand_kind::write => $contract->write_operation($site),
			demand_kind::discard_call => $contract->call_operation($site),
			demand_kind::return_value => $contract->return_operation($site, $fn->return_type_def()),
			demand_kind::yield_value, demand_kind::base_call, demand_kind::alias, demand_kind::weak_release, demand_kind::suspend => false,
		};
	}

	/** Preserve the statement-specific diagnostic when a candidate declines without a provider reason. */
	private static function statement_context(demand_kind $kind): ?string
	{
		return match ($kind) {
			demand_kind::yield_value => 'generator frame',
			demand_kind::base_call => 'base initialization',
			demand_kind::iteration => 'iteration source and item lifetime',
			demand_kind::handler => 'exception cleanup',
			demand_kind::alias => 'local alias lifetime',
			demand_kind::local => 'local initialization',
			demand_kind::weak_release => 'weak field release',
			demand_kind::field_replace => 'field replacement',
			demand_kind::field_assign => 'field assignment',
			demand_kind::index_replace => 'indexed replacement',
			demand_kind::index_assign => 'indexed assignment',
			demand_kind::append => 'append storage',
			demand_kind::write => 'writable destination',
			demand_kind::suspend => 'suspension frame',
			demand_kind::discard_call => 'discarded call result',
			demand_kind::return_value => 'return delivery',
			default => null,
		};
	}
}
