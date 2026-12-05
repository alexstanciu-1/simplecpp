<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Cross-unit functions pass source int by value as i64 and return strings through the caller frame. */
final class Llvm_Unit
{
	/** These established string-only entry points precede the general argument-frame ABI. */
	public static function string_abi(ast_function_declaration $function): bool
	{
		if ($function->returns_reference || $function->has_receiver()) return false;
		$parameters = $function->parameters;
		$result = $function->return_type_def();
		if ($parameters === []) return $result === type_string::instance();
		if (count($parameters) !== 1 || $parameters[0]->default_value !== null || $parameters[0]->type_def() !== type_string::instance()) return false;
		return $result === type_string::instance() || ($result instanceof type_void && $parameters[0]->mode === passing_mode::reference);
	}

	public static function register_int(ast_parameter_declaration $parameter): bool
	{
		return $parameter->type_def() === type_int64::instance() && $parameter->mode === passing_mode::value;
	}

	public static function frame_scalar(type_definition $type): bool
	{
		return Llvm_String_Abi::regex_capture($type) || $type instanceof type_exception || $type === type_null::instance() || $type instanceof carrier_type_definition || $type === type_float64::instance() || Llvm_String_Abi::small_scalar($type) || Llvm_Records::integer_enum($type) || Llvm_Records::string_enum($type);
	}

	/** Results whose runtime representation must be transferred before the callee frame expires. */
	public static function frame_result(type_definition $type): bool
	{
		return $type instanceof text_builder_type || $type instanceof type_segment_range || Llvm_String_Abi::provider($type) !== null || $type instanceof generator_type_definition || Llvm_Records::callable($type) || $type instanceof boxed_type_definition || self::frame_scalar($type) || $type === type_string::instance() || $type instanceof integer_owner_type
			|| Llvm_Records::representation($type) instanceof record_handle_definition || $type instanceof record_type_definition
			|| $type instanceof vector_type_definition || $type instanceof hash_type_definition;
	}

	/** Both caller and provider derive this symbol solely from the prepared declaration contract. */
	public static function symbol(ast_function_declaration $function): string
	{
		if ($function->parent instanceof ast_method_owner && !$function->parent instanceof ast_enum_declaration && !$function->parent instanceof ast_record_declaration) {
			throw new \RuntimeException('LLVM requires a direct instance method');
		}
		if ($function->parent instanceof ast_record_declaration && $function->parent->definition->name === Stringable_Contract::NAME
			&& $function->short_name === Stringable_Contract::METHOD) return 'scpp_llvm_stringable_format';
		if ($function->is_implicit_entry) {
			throw new \RuntimeException('LLVM requires a synchronous function returning by value');
		}
		$result = $function->return_type_def();
		$kinds = [];
		foreach ($function->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($type !== type_int64::instance() && !$type instanceof segment_type && !self::frame_result($type)) {
				throw new \RuntimeException('Unsupported LLVM parameter type or default');
			}
			$kinds[] = Llvm_String_Abi::type_id($type) . '_' . $parameter->mode->name;
		}
		$identity = $function->symbol_key();
		if ($function->instance !== null) $identity .= "\0" . $function->instance->called->declaration()->symbol_key();
		if ($result instanceof generator_type_definition) {
			$identity .= "\0" . $result->iteration_value_type()->name . "\0" . ($result->iteration_key_type()?->name ?? '');
		}
		$key = bin2hex($identity);
		if ($function->is_async) return 'scpp_task_' . bin2hex($result->name) . '_' . implode('_', $kinds) . '_' . $key;
		if ($function->returns_reference) return 'scpp_ref_' . implode('_', $kinds) . '_' . $key;
		if (self::string_abi($function)) {
			if ($result instanceof type_void) return 'scpp_void_str_ref_fn_' . $key;
			return ($kinds === [] ? 'scpp_str_fn_' : 'scpp_str_arg_fn_') . $key;
		}
		if ($result === type_int64::instance()) {
			foreach ($function->parameters as $i => $parameter) {
				if (self::register_int($parameter)) $kinds[$i] = 'int';
			}
			if ($kinds === []) return 'scpp_fn_' . $key;
			if (array_diff($kinds, ['int']) !== []) return 'scpp_fn_' . implode('_', $kinds) . '_' . $key;
			return (count($kinds) === 1 ? 'scpp_i64_fn_' : 'scpp_i64_' . count($kinds) . '_fn_') . $key;
		}
		if ($result instanceof type_void || self::frame_result($result)) {
			return 'scpp_ret_' . Llvm_String_Abi::type_id($result) . '_' . implode('_', $kinds) . '_' . $key;
		}
		throw new \RuntimeException('Unsupported LLVM result');

	}

	/** Emit external definitions from bodies belonging to this source only. @param ast_statement[]|null $entry_statements */
	public static function definitions(ast_file_node $file, ?array $entry_statements = null, Llvm_Module_Inputs $module_inputs = new Llvm_Module_Inputs()): string
	{
		$text = '';
		$defined = $declarations = [];
		$emitter = new Llvm_String_Body($module_inputs);
		$nodes = $file->declaration_nodes;
		foreach ($file->declaration_nodes as $node) {
			if (!$node instanceof ast_record_declaration || $node->trait_hooks === []) continue;
			foreach (array_diff_key($node->definition->effective_methods(), $node->methods) as $hook) $nodes[] = $hook;
		}
		foreach ($file->implementations() as $implementation) {
			if ($implementation->instance !== null) $nodes[] = $implementation;
		}
		foreach ($nodes as $function) {
			if ($function instanceof ast_function_declaration && $function->is_static && $function->instance === null) continue;
			if ($function instanceof ast_global_declaration) {
				if (!$function->parent instanceof ast_record_declaration) {
					$text .= $emitter->global_storage($function, $defined);
				}
				continue;
			}
			if ($function instanceof ast_enum_declaration || $function instanceof ast_constant_declaration || ($entry_statements !== null && $function === $file->main())) continue;
			if ($function instanceof ast_record_declaration) {
				$text .= Llvm_Records::emit($function, $defined, $declarations, $module_inputs, $emitter);
				foreach ($function->static_properties as $property) $text .= $emitter->global_storage($property, $defined);
				$constructor = $function->definition->constructor();
				if ($constructor !== null && $constructor->accepts_argument_count(0)) {
					$factory = Llvm_Records::symbol($function->definition) . '_default';
					$text .= $emitter->default_record($function->definition, $factory);
					$defined[$factory] = true;
				}
				continue;
			}
			if (!$function instanceof ast_function_declaration) throw new \RuntimeException('Expected an LLVM free function');
			$symbol = self::symbol($function);
			if ($function->has_receiver() && $function->parent instanceof ast_record_declaration && ($function->parent->kind === record_kind::interface_type || $function->has_virtual_dispatch())) {
				$interface = $function->parent->kind === record_kind::interface_type;
				$dispatch = $interface ? $symbol : $symbol . '_dispatch';
				$defined[$dispatch] = $defined[$symbol . '_slot'] = true;
				$declarations['scpp_llvm_record_method'] = "declare ptr @scpp_llvm_record_method(ptr, ptr)\n";
				$text .= Llvm_Records::dispatch_method($function, $dispatch);
				if ($interface || $function->is_abstract) continue;
			}
			$body = $function->body();
			$body->require_prepared();
			$defined[$symbol] = true;
			if (!$function->is_async && self::string_abi($function)) {
				$text .= $emitter->string_function($function, $symbol);
				continue;
			}
			$return = $body->statements[0] ?? null;
			$value = $return instanceof ast_return_statement ? $return->value : null;
			$operand = $value instanceof ast_integer_expression ? (string)$value->integer() : null;
			$inputs = [];
			$scalar_inputs = true;
			foreach ($function->parameters as $index => $parameter) {
				$name = "%arg$index";
				$scalar = self::register_int($parameter);
				$scalar_inputs = $scalar_inputs && $scalar;
				$inputs[] = ($scalar ? 'i64 ' : 'ptr ') . $name;
				if ($value instanceof ast_name_expression && $value->refers_to($parameter)) $operand = $name;
			}
			if ($function->is_async || $function->return_type_def() instanceof generator_type_definition) {
				$text .= $emitter->coroutine_function($function, $symbol, $inputs);
				continue;
			}
			if ($function->has_receiver()) $inputs[] = 'ptr %receiver';
			if (!$function->returns_reference && !$function->has_receiver() && $scalar_inputs && $operand !== null && $function->return_type_def() === type_int64::instance()
				&& count($body->statements) === 1 && $return->conversion() === value_conversion::identity) {
				$signature = implode(', ', $inputs);
				$text .= "define i64 @$symbol($signature) {\n  ret i64 $operand\n}\n";
			} else {
				if (Llvm_String_Body::expression_input($function) !== null) $defined[$symbol . '_expression'] = true;
				$text .= $emitter->framed_function($function, $symbol, $inputs);
			}
		}
		$header = $entry_statements === null ? $emitter->provider_header($defined + $declarations)
			: $emitter->emit($entry_statements, $defined + $declarations, $file->main()?->body()->implicit_zero_exit ?? true);
		return implode('', array_diff_key($declarations, $defined)) . $header . $text;
	}
}
