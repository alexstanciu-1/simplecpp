<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/invoice_syntax.php';

// Fixture grammar. The optional quoted label demonstrates provider-owned punctuation.
return new
/** Compile a small invoice query against prepared application records. */
class implements expression_provider {
	/** Parse one invoice projection and leave the following host expression untouched. */
	public function parse(source_file $source, int $opening_brace): provider_syntax
	{
		$grammar = '~\G\{\s*Invoices\.\{\s*(?<field>\w+)\s+WHERE\s+Id\s*=\s*(?<local>\$?[A-Za-z_]\w*)'
			. '(?:\s+LABEL\s+"[^"]*")?\s*\}\s*\}~';
		if (!preg_match($grammar,$source->content,$match,\PREG_OFFSET_CAPTURE,$opening_brace)) {
			throw new diagnostic($source,$opening_brace,'Expected Invoices.{field WHERE Id=local}');
		}
		return new invoice_syntax($opening_brace + strlen($match[0][0]), [$match['local'][1]], $match['field'][0], $match['field'][1]);
	}

	/** Inspect settled field types before selecting the plan's source-declared factory. */
	public function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site): string
	{
		if (!$syntax instanceof invoice_syntax) throw new \LogicException('Expected invoice syntax');
		$name = $syntax->field_name;
		$model = $symbols->resolve('class:Invoice');
		if (!$model instanceof ast_record_declaration || $model->definition->field($name)?->type_def() !== type_string::instance()
			|| $model->definition->field('Id')?->type_def() !== type_registry::integer()) {
			throw new diagnostic($site->source(),$syntax->field_offset,'Expected string projection and integer Id on Invoice');
		}
		return 'bind_invoice_' . $name . '_by_id';
	}
};
