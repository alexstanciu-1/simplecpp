<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../tools/expression_dependency_scan.php';

$sites = expression_dependency_sites(<<<'SOURCE'
<?php
use scpp\compiler\{ast_call_expression as CallSite, ast_expression as Expr};
final class Consumer {
	function accept(Expr $source) {
		$ignored = "quoted } instanceof ast_call_expression";
		// $source->parent
		if ($source instanceof CallSite) return $source?->parent;
		if ($source instanceof CallSite) return $source->local_binding();
		$a = new \scpp\compiler\ast_name_expression();
		$b = CallSite::class;
		return $a->is_effect_free_literal();
	}
}
function tail() { return $x->postfix; }
SOURCE);
if ($sites !== [
	[4, 'Consumer::accept', 'typed', 'ast_expression'],
	[7, 'Consumer::accept', 'dispatch', 'ast_call_expression'],
	[7, 'Consumer::accept', 'context', 'parent'],
	[8, 'Consumer::accept', 'dispatch', 'ast_call_expression'],
	[8, 'Consumer::accept', 'access', 'local_binding'],
	[9, 'Consumer::accept', 'construction', 'ast_name_expression'],
	[10, 'Consumer::accept', 'static', 'ast_call_expression'],
	[11, 'Consumer::accept', 'effects', 'is_effect_free_literal'],
	[14, 'tail', 'context', 'postfix'],
]) throw new \RuntimeException(var_export($sites, true));
