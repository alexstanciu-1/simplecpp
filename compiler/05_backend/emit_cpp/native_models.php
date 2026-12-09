<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Complete public payload declarations for the models requested by a native C++ consumer. */
final class Cpp_Native_Models
{
	/** PROPERTIES */
	/** @var array<string,string> Lowered layout to absolute native payload name. */
	public readonly array $names;
	/** @var array<string,array<string,string>> Native field paths used by lowered projections. */
	public readonly array $projections;
	/** @var array<string,bool> Exported layouts with an authored constructor. */
	public readonly array $authored;
	public readonly string $header;
	public readonly string $constructors;

	/** CONSTRUCTOR */
	/** @param list<string> $requested Qualified source model identities and explicitly exported factory names ending in (). */
	public function __construct(prepared_program $program, array $requested, string $application_scope = 'scpp_scalar')
	{
		$pending = array_fill_keys($requested, true);
		$module = $program->session?->cpp_namespace ?? 'App';
		$includes = [];
		$text = '';
		$constructors = '';
		$names = [];
		$projections = [];
		$authored = [];
		$forward = [];
		$uses_model_fields = false;
		foreach ($program->files as $file) foreach ($file->declarations as $decl) {
			if ($decl instanceof ast_function_declaration && isset($pending[$decl->name() . '()'])) {
				$output = $decl->return_type_def();
				if (!$output instanceof shared_record_type_definition || $decl->parameters || $decl->returns_reference
					|| !in_array($output->payload->declaration->name(), $requested, true)) {
					throw new \RuntimeException('Expected a zero-argument native model factory for ' . $decl->name());
				}
				$qualified = ($module === '' ? '' : $module . '::') . $output->payload->cpp_type();
				[$scope, $local] = Cpp_Identifier::split($qualified);
				$forward[$qualified] = Cpp_Emitter::namespace_body($scope, "struct $local;\n");
				$result = "::scpp_ir::model_owner<::$qualified>";
				[$scope, $local] = Cpp_Identifier::split(($module === '' ? '' : $module . '::') . Cpp_Emitter::function_name($decl));
				$fn = 'fn_' . Scalar_Lowering::signature($decl)->name;
				$text .= Cpp_Emitter::namespace_body($scope, "$result $local();\n");
				$constructors .= "namespace $application_scope { ::scpp_ir::control* $fn(); }\n"
					. Cpp_Emitter::namespace_body($scope, "$result $local() { return {$result}{::$application_scope::$fn()}; }\n");
				$uses_model_fields = true;
				unset($pending[$decl->name() . '()']);
				continue;
			}
			if (!$decl instanceof ast_record_declaration || !isset($pending[$decl->name()])) continue;
			$type = $decl->definition;
			if ($type->base() !== null || $decl->is_abstract || $decl->kind !== record_kind::class_type) {
				throw new \RuntimeException("Expected a concrete class for native model " . $decl->name());
			}
			foreach ($decl->methods as $method) {
				if ($method->has_virtual_dispatch() || $method->is_destructor()) {
					throw new \RuntimeException("Unsupported native model method " . $method->name());
				}
			}
			$layout = 'r_' . Lowered_Declarations::symbol($decl->name());
			$members = '';
			foreach ($decl->fields as $field) {
				$t = $field->type_def();
				$member = Cpp_Identifier::source($field->short_name);
				$owner = $t instanceof vector_type_definition ? $t->element_type : $t;
				if ($owner instanceof shared_record_type_definition) {
					$payload = $owner->payload;
					if (!in_array($payload->declaration->name(), $requested, true)) {
						throw new \RuntimeException('Native model export also requires ' . $payload->declaration->name());
					}
					$qualified = ($module === '' ? '' : $module . '::') . $payload->cpp_type();
					[$scope, $local] = Cpp_Identifier::split($qualified);
					$forward[$qualified] = Cpp_Emitter::namespace_body($scope, "struct $local;\n");
					$vector = $owner !== $t;
					$native = $vector ? "::scpp_ir::model_owner_vector<::$qualified>" : "::scpp_ir::model_owner<::$qualified>";
					$projections[$layout][$field->short_name] = $member . ($vector ? '.storage' : '.slot');
					$uses_model_fields = true;
				} elseif ($t instanceof carrier_type_definition && $t->family === 'nullable' && $t->payload_type === type_int64::instance()) {
					$native = '::scpp_ir::model_nullable_int64';
					$uses_model_fields = true;
				} elseif ($t === type_bool::instance()) {
					$native = '::scpp::int64';
					$includes['scpp/core/scalars.hpp'] = true;
				} elseif (in_array($t, [type_string::instance(), type_int64::instance(), type_float64::instance(),
					type_vector_int64::instance(), type_vector_string::instance()], true) || $t instanceof type_nullable_string) {
					foreach ($t->cpp_headers() as $header) $includes[$header] = true;
					$native = '::' . ltrim($t->cpp_type(), ':');
				} else throw new \RuntimeException("Unsupported native model field " . $decl->name() . '::' . $field->short_name);
				if ($field->initializer !== null && $type->constructor() === null) {
					throw new \RuntimeException("Native model field initializer requires a lowered constructor on " . $decl->name());
				}
				$members .= "    $native $member{};\n";
			}
			$name = ($module === '' ? '' : $module . '::') . $type->cpp_type();
			[$scope, $local] = Cpp_Identifier::split($name);
			if (($constructor = $type->constructor()) !== null) {
				$authored[$layout] = true;
				$forward['scpp_ir::model_storage'] = "namespace scpp_ir { struct model_storage_tag; struct model_storage; }\n";
				if ($constructor->parameters) foreach (type_string::instance()->cpp_headers() as $header) $includes[$header] = true;
				[$declaration, $definition] = self::constructor_bridge($constructor, $scope, $local, $name, $application_scope);
				$members .= $declaration;
				$constructors .= $definition;
			}
			$text .= Cpp_Emitter::namespace_body($scope, "struct $local {\n$members};\n");
			$names[$layout] = '::' . $name;
			unset($pending[$decl->name()]);
		}
		if ($pending) throw new \RuntimeException('Unknown native model ' . array_key_first($pending));
		ksort($includes, \SORT_STRING);
		$headers = "#pragma once\n";
		foreach ($includes as $header => $_) $headers .= "#include <$header>\n";
		if ($uses_model_fields) {
			$headers .= "#include <scpp/carriers.hpp>\n";
			foreach (['owner_support', 'sequence', 'model_fields'] as $support) {
				$headers .= file_get_contents(__DIR__ . '/../native/' . $support . '.hpp');
			}
			$names['ir_nullable_int64'] = '::scpp_ir::model_nullable_int64';
		}
		$this->authored = $authored;
		$this->projections = $projections;
		$this->names = $names;
		$this->header = $headers . implode('', $forward) . $text;
		$this->constructors = $constructors === '' ? '' : "#include \"native_models.hpp\"\n" . $constructors;
	}

	/** STATIC METHODS */
	/** @return array{string,string} Public declaration and bridge to the lowered body. */
	private static function constructor_bridge(ast_function_declaration $constructor, string $scope, string $local, string $name, string $application_scope): array
	{
		$parameters = $inputs = $arguments = [];
		foreach ($constructor->parameters as $i => $p) {
			if ($p->mode !== passing_mode::value || $p->type_def() !== type_string::instance()
				|| $p->default_value !== null || $constructor->variadic_slot() !== null) {
				throw new \RuntimeException('Unsupported native constructor parameter on ' . $name);
			}
			$parameters[] = "::scpp::string arg$i";
			$inputs[] = '::scpp::string&';
			$arguments[] = "arg$i";
		}
		$params = implode(', ', $parameters);
		$inputs[] = "::$name&";
		$arguments[] = '*this';
		$fn = 'fn_' . Scalar_Lowering::signature($constructor)->name;
		$declaration = "    $local($params);\nprivate:\n    friend struct ::scpp_ir::model_storage;\n"
			. "    explicit $local(const ::scpp_ir::model_storage_tag&) {}\n";
		$definition = "namespace $application_scope { void $fn(" . implode(', ', $inputs) . "); }\n"
			. Cpp_Emitter::namespace_body($scope, "$local::$local($params) { ::$application_scope::$fn(" . implode(', ', $arguments) . "); }\n");
		return [$declaration, $definition];
	}
}
