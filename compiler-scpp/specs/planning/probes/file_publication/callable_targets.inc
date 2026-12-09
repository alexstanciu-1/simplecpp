class ast_function_declaration extends Node implements callable_signature {
	public function optional_body():?reference_call_node { return null; }
	public override function return_type_def():type_definition { return new type_definition(); }
}
class runtime_function implements callable_signature {
	public override function name():string { return "dump"; }
	public override function return_type_def():type_definition { return new type_definition(); }
}
class collection_cardinality {}
class shared_record_type_definition extends type_definition {}
class class_union_type_definition extends type_definition {
	public function receiver_view(ast_expression $receiver):?shared_record_type_definition { return null; }
}

function runtime_descriptor(ast_call_expression $call):weak<runtime_function> {
	$descriptor = new runtime_function();
	$call->settle_runtime($descriptor, []);
	return weak($descriptor);
}
function temporary_producer(ast_call_expression $wait):void {
	$producer = new ast_call_expression();
	$wait->settle_blocking_wait($producer);
	if ($wait->blocking_producer() !== $producer) { throw new Exception("Lost producer"); }
}

class callback_type_definition extends type_definition {}

function unresolved(ast_callable_reference $reference): bool {
	try { $reference->implementation(); } catch (Exception $e) { return true; }
	return false;
}
function callable_targets(scope $root): int {
	$call = new ast_call_expression();
	$observed = runtime_descriptor($call);
	if ($call->function_def() !== lock($observed) || $call->function_def()->name() !== "dump") { return 39; }
	$call->reset_preparation();
	if (lock($observed) !== null || $call->runtime_binding() !== null) { return 40; }
	temporary_producer($call);
	if ($call->blocking_producer() !== null) { return 41; }
	$ref = new ast_callable_reference("f", 0, 1);
	$sig = new callback_type_definition();
	$old = new File();
	$first = new ast_function_declaration("f");
	$old->nodes[] = $first;
	$root->publish($old->nodes);
	$symbol = $root->entry("f");
	$ref->settle_target($symbol, $sig);
	$call->settle_function($symbol, []);
	if ($call->function_def() !== $first) { return 42; }
	if ($ref->implementation() !== $first) { return 31; }
	$edit = new File();
	$second = new ast_function_declaration("f");
	$edit->nodes[] = $second;
	$root->publish($edit->nodes);
	if ($call->function_def() !== $second || $old->nodes[0] !== $first || $ref->implementation() !== $second) { return 32; }
	$empty vector<ast_declaration_interface> = [];
	$root->publish($empty);
	if (!unresolved($ref)) { return 33; }
	$root->publish($old->nodes);
	if ($ref->implementation() !== $first) { return 34; }
	$ref->reset_preparation();
	if (!unresolved($ref)) { return 35; }

	$left ?called_method_instance = new called_method_instance($symbol, $root->entry("Left"));
	$right = new called_method_instance($symbol, $root->entry("Right"));
	$ref->settle_target($left, $sig);
	if (!unresolved($ref)) { return 36; }
	$right_ref = new ast_callable_reference("Right::f", 0, 1);
	$right_ref->settle_target($right, $sig);
	called_method_instance::replace_implementation($left, $first);
	called_method_instance::replace_implementation($right, $second);
	$call->reset_preparation();
	$call->settle_function($symbol, [], false, $right);
	if ($call->function_def() !== $first || $call->implementation() !== $second) { return 43; }
	if ($ref->implementation() !== $first || $right_ref->implementation() !== $second) { return 37; }
	$left = null;
	if (!unresolved($ref) || $right_ref->implementation() !== $second) { return 38; }
	return 0;
}
