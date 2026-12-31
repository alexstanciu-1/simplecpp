<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Complete public payload declarations for the models requested by a native C++ consumer. */
final class Cpp_Native_Models
{
	/** PROPERTIES */
	/** @var array<string,string> Lowered layout to absolute native payload name. */
	public private(set) array $names;
	/** @var array<string,array<string,string>> Native field paths used by lowered projections. */
	public private(set) array $projections;
	/** @var array<string,bool> Exported layouts with an authored constructor. */
	public private(set) array $authored;
	/** @var string[] SDK headers selected by the generated native model declarations. */
	public private(set) array $headers /** list<string> */;
	public private(set) string $header;
	public private(set) string $constructors;

	/** CONSTRUCTOR */
	/** @param list<string> $requested Qualified source model identities and explicitly exported function names ending in (). */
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
				[$declaration, $definition] = self::function_bridge($decl, $requested, $module, $application_scope, $forward);
				$text .= $declaration;
				$constructors .= $definition;
				$uses_model_fields = true;
				unset($pending[$decl->name() . '()']);
				continue;
			}
			if (!$decl instanceof ast_record_declaration || !isset($pending[$decl->name()])) continue;
			if ($decl->is_restricted_union) {
				throw new \RuntimeException("Restricted union native model export is unavailable: " . $decl->name());
			}
			$type = $decl->definition;
			if ($type->base() !== null || $decl->is_abstract || !in_array($decl->kind, [record_kind::class_type, record_kind::structure], true)) {
				throw new \RuntimeException("Expected a concrete record for native model " . $decl->name());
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
				$vector = native_index_layout::of($t) === native_index_layout::dense;
				$owner = $vector ? $t->collection_element() : $t;
				if (($payload = Resolved_Value::shared_payload($owner)) !== null) {
					if (!in_array($payload->declaration->name(), $requested, true)) {
						throw new \RuntimeException('Native model export also requires ' . $payload->declaration->name());
					}
					$qualified = ($module === '' ? '' : $module . '::') . $payload->cpp_type();
					$parts = Cpp_Identifier::split($qualified);
					$scope = $parts->scope;
					$local = $parts->local_name;
					$forward[$qualified] = Cpp_Namespace::body($scope, "struct $local;\n");
					$native = $vector ? "::scpp_ir::model_owner_vector<::$qualified>" : "::scpp_ir::model_owner<::$qualified>";
					$projections[$layout][$field->short_name] = $member . ($vector ? '.storage' : '.slot');
					$uses_model_fields = true;
				} elseif (value_projection::resolve($t) === value_projection::nullable && $t->operand_payload()->signed_word_scalar()) {
					$native = '::scpp_ir::model_nullable_int64';
					$uses_model_fields = true;
				} elseif ($t->scalar_kind() === value_kind::boolean) {
					$native = '::scpp::int64';
					$includes['scpp/core/scalars.hpp'] = true;
				} elseif ($t->signed_word_scalar() || in_array($t->scalar_kind(), [value_kind::string, value_kind::floating], true)
					|| Lowered_Declarations::native_vector_storage($t) !== null || carrier_storage::of($t) === carrier_storage::nullable_text) {
					foreach ($t->cpp_headers() as $header) $includes[$header] = true;
					$native = '::' . ltrim($t->cpp_type(), ':');
				} else throw new \RuntimeException("Unsupported native model field " . $decl->name() . '::' . $field->short_name);
				if ($field->initializer !== null && $type->constructor() === null) {
					throw new \RuntimeException("Native model field initializer requires a lowered constructor on " . $decl->name());
				}
				$members .= "    $native $member{};\n";
			}
			$name = ($module === '' ? '' : $module . '::') . $type->cpp_type();
			$parts = Cpp_Identifier::split($name);
			$scope = $parts->scope;
			$local = $parts->local_name;
			if (($constructor = $type->constructor()) !== null) {
				$authored[$layout] = true;
				$forward['scpp_ir::model_storage'] = "namespace scpp_ir { struct model_storage_tag; struct model_storage; }\n";
				if ($constructor->parameters) $includes[type_registry::STRING_PROVIDER['header']] = true;
				[$declaration, $definition] = self::constructor_bridge($constructor, $scope, $local, $name, $application_scope);
				$members .= $declaration;
				$constructors .= $definition;
			}
			$text .= Cpp_Namespace::body($scope, "struct $local {\n$members};\n");
			$names[$layout] = '::' . $name;
			unset($pending[$decl->name()]);
		}
		if ($pending) throw new \RuntimeException('Unknown native model ' . array_key_first($pending));
		ksort($includes, \SORT_STRING);
		$headers = "#pragma once\n";
		foreach ($includes as $header => $_) $headers .= "#include <$header>\n";
		if ($uses_model_fields) {
			$includes['scpp/carriers.hpp'] = true;
			$headers .= "#include <scpp/carriers.hpp>\n";
			foreach (['owner_support', 'sequence', 'model_fields'] as $support) {
				$headers .= file_get_contents(__DIR__ . '/../native/' . $support . '.hpp');
			}
			$names['ir_nullable_int64'] = '::scpp_ir::model_nullable_int64';
		}
		$this->headers = array_keys($includes);
		$this->authored = $authored;
		$this->projections = $projections;
		$this->names = $names;
		$this->header = $headers . implode('', $forward) . $text;
		$this->constructors = $constructors === '' ? '' : "#include \"native_models.hpp\"\n" . $constructors;
	}

	/** STATIC METHODS */
	/**
	 * Export a synchronous entry with scalar values or owning handles across the native boundary.
	 * @param list<string> $requested
	 * @param array<string,string> $forward
	 * @return array{string,string}
	 */
	private static function function_bridge(ast_function_declaration $fn, array $requested, string $module, string $application_scope,
		array &$forward): array
	{
		if ($fn->is_async || $fn->has_receiver() || $fn->returns_reference || $fn->variadic_slot() !== null) {
			throw new \RuntimeException('Unsupported native function signature on ' . $fn->name());
		}
		$output = $fn->return_type_def();
		$result = self::public_type($output, $requested, $module, $forward);
		$parameters = $arguments = [];
		$checks = '';
		foreach ($fn->parameters as $i => $p) {
			if ($p->mode !== passing_mode::value || $p->default_value !== null) {
				throw new \RuntimeException('Unsupported native parameter on ' . $fn->name());
			}
			$type = $p->type_def();
			$parameters[] = self::public_type($type, $requested, $module, $forward) . " arg$i";
			$shared = Resolved_Value::shared_payload($type) !== null;
			$arguments[] = $shared ? "arg$i.slot" : "arg$i";
			if ($shared && !Resolved_Value::allows_absence($type)) $checks .= "if (!arg$i) ::scpp::throw_empty_owner(); ";
		}
		$prefix = $module === '' ? '' : "$module::";
		$parts = Cpp_Identifier::split($prefix . Cpp_Identifier::function_name($fn));
		$scope = $parts->scope;
		$local = $parts->local_name;
		$contract = Scalar_Lowering::signature($fn);
		$lowered = 'fn_' . $contract->name;
		$public_signature = "$result $local(" . implode(', ', $parameters) . ')';
		$call = "::$application_scope::$lowered(" . implode(', ', $arguments) . ')';
		if (Resolved_Value::shared_payload($output) !== null) $call = $result . "{{$call}}";
		$declaration = Cpp_Namespace::body($scope, "$public_signature;\n");
		$definition = "namespace $application_scope { " . Scalar_Cpp::signature($contract) . "; }\n"
			. Cpp_Namespace::body($scope, "$public_signature { {$checks}return $call; }\n");
		return [$declaration, $definition];
	}

	/**
	 * Give unexported payloads distinct incomplete types so the host can own and observe them.
	 * @param list<string> $requested
	 * @param array<string,string> $forward
	 */
	private static function public_type(type_definition $type, array $requested, string $module, array &$forward): string
	{
		$payload = Resolved_Value::shared_payload($type);
		if ($payload !== null && !$payload->exception_descendant()) {
			$name = $payload->declaration->name();
			if (in_array($name, $requested, true)) {
				$qualified = ($module === '' ? '' : "$module::") . $payload->cpp_type();
				$parts = Cpp_Identifier::split($qualified);
				$scope = $parts->scope;
				$local = $parts->local_name;
			} else {
				$scope = 'scpp_ir::native_payload';
				$local = 'type_' . Lowered_Declarations::symbol($name);
				$qualified = "$scope::$local";
			}
			$forward[$qualified] = Cpp_Namespace::body($scope, "struct $local;\n");
			return "::scpp_ir::model_owner<::$qualified>";
		}
		return match (true) {
			$type->return_behavior() === return_behavior::no_value => 'void',
			$type->signed_word_scalar() => '::scpp::int64',
			$type->scalar_kind() === value_kind::boolean => 'bool',
			default => throw new \RuntimeException('Unsupported native function type ' . $type->name),
		};
	}

	/** @return array{string,string} Public declaration and bridge to the lowered body. */
	private static function constructor_bridge(ast_function_declaration $constructor, string $scope, string $local, string $name, string $application_scope): array
	{
		$parameters = $inputs = $arguments = [];
		foreach ($constructor->parameters as $i => $p) {
			if ($p->mode !== passing_mode::value || $p->type_def()->scalar_kind() !== value_kind::string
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
			. Cpp_Namespace::body($scope, "$local::$local($params) { ::$application_scope::$fn(" . implode(', ', $arguments) . "); }\n");
		return [$declaration, $definition];
	}
}
