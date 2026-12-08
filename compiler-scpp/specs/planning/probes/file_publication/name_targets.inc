class ast_expression {
	public function __construct(int $start = 0, int $end = 0) {}
	public function type_def():type_definition { return new type_definition(); }
	protected function settle_value(type_definition $type, constant_fact $constant): void {}
	public virtual function reset_preparation(): void {}
}
class ast_storage_root extends ast_expression {
	public function __construct(int $start, int $end) {}
}
class ast_assignment_statement {}
class type_definition { public virtual function tag():int { return 0; } }
interface ast_local_binding extends name_binding {}
class Local implements ast_local_binding {
	public override function symbol_key(): string { return "var:x"; }
}
class ast_enum_case extends Node implements name_binding {}
class runtime_integer_constant implements name_binding {
	public override function symbol_key(): string { return "const:sample"; }
}

function temporary_local(ast_name_expression $read): void {
	$local = new Local();
	$read->settle_local($local);
}
function unavailable(ast_name_expression $read): bool {
	try { $read->declaration(); } catch (Exception $e) { return true; }
	return false;
}
function name_targets(scope $root): int {
	$read = new ast_name_expression("k", 0, 1);
	$old = new File();
	$old->nodes[] = new ast_literal_declaration("k");
	$root->publish($old->nodes);
	$read->settle_constant($root->entry("k"));
	$before = $read->declaration();
	$newFile = new File();
	$newFile->nodes[] = new ast_literal_declaration("k");
	$root->publish($newFile->nodes);
	if ($read->declaration() === $before || $read->declaration() !== object_cast($newFile->nodes[0],name_binding::class)) { return 21; }
	$empty vector<ast_declaration_interface> = [];
	$root->publish($empty);
	if (!unavailable($read)) { return 22; }
	$root->publish($old->nodes);
	if ($read->declaration() !== $before) { return 23; }

	$child = new scope($root);
	$read->settle_source_path($child->source_paths()->file);
	if ($read->declaration() !== $root->source_paths()->file || $read->declaration()->symbol_key() !== "const:__FILE__") { return 24; }
	$read->settle_source_path($root->source_paths()->directory);
	if ($read->declaration() !== $child->source_paths()->directory || $read->declaration()->symbol_key() !== "const:__DIR__") { return 25; }

	$local = new Local();
	$operand = new ast_name_expression("x", 0, 1);
	$operand->settle_local($local);
	$guard = new ast_object_access_expression($operand);
	$read->settle_guard($guard);
	if ($read->guard() !== $guard || !$guard->used_as_guard || !$read->refers_to($local) || $read->declaration() !== $local || $read->local_def() !== $local) { return 26; }
	$read->reset_preparation();
	if (!unavailable($read) || $read->local_binding() !== null || $read->guard() !== null) { return 27; }
	temporary_local($read);
	if (!unavailable($read) || $read->local_binding() !== null) { return 28; }
	return 0;
}
