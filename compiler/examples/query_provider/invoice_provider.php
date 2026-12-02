<?php

declare(strict_types=1);
namespace scpp\compiler;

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
		return new provider_syntax($opening_brace + strlen($match[0][0]), [$match['local'][1]], $match['field']);
	}

	/** Inspect settled field types before selecting the plan's source-declared factory. */
	public function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site): string
	{
		[$name,$offset] = $syntax->payload;
		$model = $symbols->resolve('class:Invoice');
		if (!$model instanceof ast_record_declaration || $model->definition->field($name)?->type_def() !== type_string::instance()
			|| $model->definition->field('Id')?->type_def() !== type_registry::integer()) {
			throw new diagnostic($site->source(),$offset,'Expected string projection and integer Id on Invoice');
		}
		return 'bind_invoice_' . $name . '_by_id';
	}
};
