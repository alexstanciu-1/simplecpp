<?php
declare(strict_types=1);

namespace scpp\coverage;

use scpp\compiler\{ast_assignment_statement, ast_update_statement, Declaration_Diagnostics,
	diagnostic, diagnostic_group, entry_target, flavor, Lowering_Publication, Program_Preparation,
	source_file, Source_Frontend, Symbol_Publication, type_availability, value_conversion};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

/**
 * Read just the marked terminal write. Do not query eager facts for plain or lazy stores.
 *
 * @return mixed[]
 */
function write_facts(object $node, bool $prepared): array
{
	if ($node instanceof \scpp\compiler\ast_field_assignment) {
		return $prepared ? ['op' => 'assign', 'right' => value_conversion::name($node->conversion)] : ['op' => 'assign'];
	}
	if ($node instanceof ast_update_statement) {
		return ['op' => $node->operator->name, 'postfix' => $node->postfix];
	}
	check($node instanceof ast_assignment_statement, 'Missing write at target');
	$facts = ['op' => $node->operator?->name ?? 'assign'];
	if (!$prepared) return $facts;
	if (!$node->calculates_value()) $facts['right'] = value_conversion::name($node->conversion());
	else $facts['compound'] = [$node->execution_type()->name, value_conversion::name($node->left_conversion()),
		operand_conversion($node), value_conversion::name($node->write_back())];
	return $facts;
}

/**
 * Collect parse, preparation and lowering observations for one isolated write.
 * @param mixed[] $case
 * @return mixed[]
 */
function observe(array $case): array
{
	$result = [];
	$stage = 'parse';
	try {
		$publication = new Symbol_Publication();
		$file = new source_file('entry.phs', $case['source'], flavor::php);
		$availability = new type_availability($case['profile'] === 'numeric' ? ['runtime-numeric'] : []);
		$ast = (new Source_Frontend())->collect($file, $publication, $availability);
		if ($case['facts']) {
			$function = $ast->declarations['func:change'] ?? $ast->main();
			$body = $function->optional_body()->statements;
			$node = $body[array_key_last($body)];
			$result['span'] = [$node->byte_start(), $node->byte_end()];
			$result['parsed'] = write_facts($node, false);
		}
		$stage = 'symbols';
		$files = ['entry' => $ast];
		$symbols = $publication->publish($files);
		$errors = Declaration_Diagnostics::program($files, $symbols);
		if ($errors !== []) throw new diagnostic_group($errors);
		$stage = 'prepare';
		$entry = Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols)->entry;
		if ($case['facts']) {
			$result['prepared'] = write_facts($node, true);
		}
		$stage = 'lower';
		(new Lowering_Publication($entry))->finish();
		return $result + ['stage' => 'lowered'];
	} catch (diagnostic|diagnostic_group $failure) {
		return $result + ['stage' => $stage, 'diagnostic' => $failure->getMessage()];
	} catch (\Throwable $failure) {
		return $result + ['stage' => $stage, 'internal' => $failure->getMessage()];
	}
}

/** Aggregate success projects before conversion. Native result reads encode the check in EXTRACT. */
function operand_conversion(ast_assignment_statement $node): string
{
	$conversion = $node->conversion();
	if ($node->value->checked_result !== null) return 'result|' . value_conversion::name($conversion);
	if ($node->value->type_def()->result_protocol() !== null && ($conversion & value_conversion::EXTRACT) !== 0) {
		return 'result|' . value_conversion::name($conversion & ~value_conversion::EXTRACT);
	}
	return value_conversion::name($conversion);
}
