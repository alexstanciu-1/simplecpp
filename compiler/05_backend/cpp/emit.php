<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Collects prerequisite statements when the caller provides a full-expression scope. */
final class cpp_statement_setup
{
	/** @var string[] */
	public array $steps /** list<string> */ = [];
}

/** C++ operand text and its ordered prerequisite statements at one evaluation point. */
final class cpp_staged_operand
{
	public private(set) string $expression;
	/** @var string[] */
	public private(set) array $prerequisites /** list<string> */;

	/** @param string[] $prerequisites */
	public function __construct(string $expression, array $prerequisites /** list<string> */)
	{
		$this->expression = $expression;
		$this->prerequisites = $prerequisites;
	}
}

/** C++ expressions for reading an indexed target and storing its updated value. */
final class cpp_indexed_mutation
{
	public private(set) string $read_expression;
	public private(set) string $write_back_statement;

	public function __construct(string $read_expression, string $write_back_statement)
	{
		$this->read_expression = $read_expression;
		$this->write_back_statement = $write_back_statement;
	}
}

/** Outer emission context restored after a synchronous closure body. */
final class cpp_closure_emission_state
{
	public private(set) ?Cpp_Finally_Exit $finally_exit;
	public private(set) ?Destination_Plan $destination;
	public private(set) ?ast_field_expression $byte_view;
	/** @var array<string,bool> */
	public private(set) array $transfer_labels /** array<string,bool> */;
	public private(set) bool $async_body;
	/** @var list<string> */
	public private(set) array $async_steps /** list<string> */;
	public private(set) int $async_owned_steps /** uint32 */;
	public private(set) int $suspensions /** uint32 */;

	/** Retain the enclosing function state while emitting a synchronous body.
	 * @param bool[] $transfer_labels
	 * @param string[] $async_steps
	 */
	public function __construct(?Cpp_Finally_Exit $finally_exit,
		?Destination_Plan $destination,
		?ast_field_expression $byte_view,
		array $transfer_labels /** array<string,bool> */,
		bool $async_body,
		array $async_steps /** list<string> */,
		int $async_owned_steps /** uint32 */,
		int $suspensions /** uint32 */)
	{
		$this->finally_exit = $finally_exit;
		$this->destination = $destination;
		$this->byte_view = $byte_view;
		$this->transfer_labels = $transfer_labels;
		$this->async_body = $async_body;
		$this->async_steps = $async_steps;
		$this->async_owned_steps = $async_owned_steps;
		$this->suspensions = $suspensions;
	}
}

/** Accumulates signature forward declarations in first-visit order for one emission. */
final class Cpp_Signature_Forwards
{
	/** @var array<string,string> */
	public private(set) array $declarations /** array<string,string> */ = [];

	/** Record the declaration needed to name this component before its definition. */
	public function visit(type_definition $type): void
	{
		if ($type instanceof intersection_type_definition) {
			$this->declarations[$type->name] = Cpp_Identifier::forward('struct', $type->cpp_type());
		} elseif ($type instanceof application_collection_type) {
			$this->declarations[$type->name] = Cpp_Identifier::forward('class', $type->cpp_type());
		} elseif ($type instanceof enum_type_definition) {
			$this->declarations[$type->name] = Cpp_Emitter::namespace_body($type->cpp_namespace(), 'enum class '
				. Cpp_Identifier::source($type->declaration->short_name) . ' : ' . $type->storage()->cpp_type() . ";\n");
		} elseif ($type instanceof record_type_definition) {
			$this->declarations[$type->name] = Cpp_Emitter::namespace_body($type->cpp_namespace(), 'struct ' . Cpp_Identifier::source($type->declaration->short_name) . ";\n");
		} elseif ($type instanceof record_handle_definition) $this->declarations[$type->name] = Cpp_Identifier::forward('struct', $type->cpp_type());
	}
}

/** Spells the already-selected entry exit conversion through the public runtime boundary. */
final class Cpp_Exit
{
	/** Rendering follows the settled conversion; it never infers or validates source semantics. */
	public static function expression(exit_conversion $conversion, string $value): string
	{
		return match ($conversion) {
			exit_conversion::proven => 'static_cast<int>(' . $value . ')',
				exit_conversion::checked => Cpp_Entry_Binding::checked($value),
		};
	}
}

/**
 * Lowers completed bodies to C++ using settled declaration links and value facts, without performing name resolution.
 */
final class Cpp_Emitter
{
	use Cpp_Record_Decoder;
	use Cpp_Record_Encoder;
	use Cpp_Generator;

	/** PROPERTIES */
	/** @var string[] Ordered definitions for source units eligible for private native partitions. */
	public array $partition_definitions /** array<int,string> */ = [];
	/** @var string[] Source namespaces indexed by partition definition position. */
	public array $partition_scopes /** array<int,string> */ = [];
	/** Complete preamble for partitions, independent of namespace grouping in the whole unit. */
	public string $partition_preamble = '';
	/** @var string[] Native signatures indexed by their position among definitions. */
	public array $partition_keys /** array<int,string> */ = [];
	/** @var string[] Native function names indexed by definition for split-unit exception lines. */
	public array $partition_names /** array<int,string> */ = [];
	/** Collect symbolic line operands only while lowering a potentially partitioned function. */
	private bool $partition_origins = false;
	/** Native non-owning; null keeps standalone single-file emission self-contained. */
	private ?Cpp_Headers $headers;
	private string $root;
	/** Origin for call temporaries. Earlier edits in a file must not rename a sibling's call operands. */
	private int $call_origin /** uint32 */ = 0;
	/** Set while lowering a function that calls a generated flavor adapter. */
	private ?string $adapter_flavor = null;
	/** Initializer expressions cannot use imports declared inside the constructor body. */
	private bool $qualified_adapters = false;
	/** Non-owning field whose checked descriptor is live in the current emitted function. */
	private ?ast_field_expression $byte_view = null;
	/** Non-owning receiver already evaluated by the enclosing nullsafe test. */
	private ?ast_expression $guarded_receiver = null;
	/** Count record/handle expressions during the existing walk to preserve observable temporary destruction. */
	private int $record_expressions = 0;
	/** Incremented when this recursive lowering walk emits a native suspension. */
	private int $suspensions = 0;
	/** A staged owner needs destruction at the end of its consuming operand before a sibling runs. */
	private int $async_owned_steps = 0;
	private bool $async_body = false;
	/**
	 * Ordered statements pending in the current coroutine full expression.
	 * @var list<string>
	 */
	private array $async_steps /** list<string> */ = [];
	/** Owning lowering context for the innermost protected callable collecting exits. */
	private ?Cpp_Finally_Exit $finally_exit = null;
	/** Labels requested only by emitted transfers and consumed at their lexical destinations. @var bool[] */
	private array $transfer_labels /** array<string,bool> */ = [];
	/** Private demand collected during this source unit’s existing lowering walk. */
	private Cpp_Adapters $inline_adapters;
	private bool $uses_source_path = false;
	private bool $uses_application_handles = false;
	/** @var string[] Typed owner declarations requested by this unit. */
	private array $owner_files /** array<string,string> */ = [];
	/** Native non-owning during emission of the selected function. */
	private ?Destination_Plan $destination = null;
	/** Private concrete type demand, sharing the source adapter publication and cleanup boundary. */
	private Cpp_Concrete_Collections $concrete_collections;
	/** Concrete task demand for the current unit. @var array<string,type_definition> */
	private array $async_results /** array<string,type_definition> */ = [];

	/** @var int[] Private lowering requirements; no prepared AST mutation. */
	private array $enum_helpers /** array<string,uint8> */ = [];

	/** @var cpp_generator_layout[] Source-owned layouts available after the lowering join. */
	private array $generator_layouts /** array<string,cpp_generator_layout> */;
	/** @var string[] Local storage names during one producer resume-body emission. */
	private array $generator_locals /** array<uint32,string> */ = [];

	/** @var string[] Emission-local native spelling per source binding, with a separate collision set per function. */
	private array $binding_names /** array<int,string> */ = [];
	/** @var array<int,array<string,bool>> */
	private array $used_binding_names /** array<int,array<string,bool>> */ = [];

	/** CONSTRUCTOR */
	/** @param cpp_generator_layout[] $generator_layouts
	 * @param Destination_Plan[] $destination_plans
	 */
	public function __construct(?Cpp_Headers $headers = null, string $root = 'App', array $generator_layouts /** array<string,cpp_generator_layout> */ = [],
		private array $destination_plans /** array<string,Destination_Plan> */ = [], private bool $reflection = false)
	{
		$this->headers = $headers;
		$this->root = $root;
		$this->generator_layouts = $generator_layouts;
		$this->inline_adapters = new Cpp_Adapters($root);
		$this->concrete_collections = new Cpp_Concrete_Collections($root, $headers?->source_root !== null);
	}

	/** METHODS */
	/** Imported default expressions may have token positions preceding the active body. */
	private function call_token(int $token /** uint32 */): string
	{
		$relative = $token - $this->call_origin;
		return $relative < 0 ? 'prior' . (-$relative) : (string) $relative;
	}

	/** Route prepared conversions through private adapter demand without changing ordinary type-owned lowering. */
	private function conversion(type_definition $type, int $conversion /** uint16 */, string $value,
		?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		if ($conversion === value_conversion::guarded_intersection) {
			$from = $syntax->type_def();
			$base = $from->payload === $type->base->payload ? $value
				: $this->inline_adapters->call(Cpp_Shared_View::request($from, $type->base, false), [$value]);
			return $type->cpp_type() . '{' . $base . ', scpp_guard_' . $syntax->guard()->start . '}';
		}
		return $type->lower_cpp_conversion($conversion, $value, $syntax, $source_type, $this->inline_adapters);
	}

	/**
	 * Lower a literal or apply the same prepared formatting for echo and string construction.
	 * @param array<string,ast_global_declaration> $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $required_headers
	 */
	private function interpolation_part(ast_expression $part, type_definition $type, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */): string
	{
		$value = $this->value($part, $global_references, $declarations, $required_headers);
		if ($part instanceof ast_interpolation_text) return $value;
		$conversion = $part->conversion();
		foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
		return $part->text_formatter === null ? $this->conversion($type, $conversion, $value, $part)
			: $this->formatted_text($part->text_formatter, $part, $value, $required_headers);
	}

	/** Keep a strong receiver through user code, including replacement of its original slot.
	 * @param array<string,bool> $required_headers
	 */
	private function formatted_text(callable_signature $target, ast_expression $site, string $operand, array &$required_headers /** array<string,bool> */): string
	{
		$type = $site->type_def();
		if ($type instanceof carrier_type_definition) $operand = $type->lower_cpp_extract($operand);
		if ($target instanceof runtime_function) {
			$required_headers[$target->header] = true;
			return $target->receiver_method ? '(' . $operand . ').' . $target->symbol . '()' : $target->symbol . '(' . $operand . ')';
		}
		if ($target->needs_receiver_control) {
			return '([&]() { auto owner = ' . $site->value_type()->cpp_type() . '(' . $operand . '); return owner->'
				. self::virtual_name($target) . '(owner.ptr); }())';
		}
		return $site->value_type()->cpp_type() . '(' . $operand . ')->' . self::virtual_name($target) . '()';
	}

	/**
	 * Apply the prepared conversions and publish the operation's runtime dependencies.
	 * @param array<string,bool> $required_headers
	 */
	private function binary_operands(ast_binary_expression $value, string &$left, string &$right, array &$required_headers /** array<string,bool> */): void
	{
		$type = $value->execution_type();
		if ($value->left_conversion !== value_conversion::identity) {
			$left = $this->conversion($type, $value->left_conversion, $left, $value->left);
			foreach ($type->conversion_headers($value->left_conversion) as $header) {
				$required_headers[$header] = true;
			}
		}
		if ($value->right_conversion !== value_conversion::identity) {
			$right = $this->conversion($type, $value->right_conversion, $right, $value->right);
			foreach ($type->conversion_headers($value->right_conversion) as $header) {
				$required_headers[$header] = true;
			}
		}
		$comparison = $value->peer_equality;
		if ($comparison !== null) {
			if ($comparison->observation !== null) {
				$left = $comparison->observation->lower_operand($value->left, $left);
				$right = $comparison->observation->lower_operand($value->right, $right);
			}
			$type = $comparison->execution;
			if ($type === null) return;
			foreach ([$comparison->left_conversion, $comparison->right_conversion] as $conversion) {
				foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
			}
		}
		foreach ($type->binary_headers($comparison?->operator ?? $value->operator) as $header) {
			$required_headers[$header] = true;
		}
	}

	/**
	 * Evaluate the needle once before the receiver. A chain already holds the needle.
	 * @param array<string,bool> $required_headers
	 */
	private function membership_test(ast_binary_expression $value, string $left, string $right, array &$required_headers /** array<string,bool> */, bool $key_captured): string
	{
		/** @var membership_type $type */
		$type = $value->execution_type();
		$literal = $value->left instanceof ast_integer_expression || $value->left instanceof ast_float_expression
			|| $value->left instanceof ast_keyword_expression;
		$local_pair = $value->left instanceof ast_name_expression && $value->left->local_binding() !== null
			&& $value->right instanceof ast_name_expression && $value->right->local_binding() !== null;
		$capture = !$key_captured && !$literal && !$local_pair;
		$key = $capture ? 'membership_key' : $left;
		$test = $type->lower_cpp_membership($value->left, $key, $right, $required_headers);
		if ($value->operator === binary_operator::key_not_in) $test = '!(' . $test . ')';
		return $capture ? '([&]() { const auto membership_key = ' . $left . '; return ' . $test . '; }())' : $test;
	}

	/**
	 * A chain can carry scalar literals verbatim. Capture other values before later operands can change them.
	 * @param array<string,ast_global_declaration> $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $required_headers
	 */
	private function chain_operand(ast_expression $operand, int $index, string &$steps, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */): string
	{
		$staged = $this->staged_operand($operand, $global_references, $declarations, $required_headers);
		if ($staged->prerequisites !== []) $steps .= implode(' ', $staged->prerequisites) . ' ';
		if ($operand instanceof ast_integer_expression || $operand instanceof ast_float_expression
			|| $operand instanceof ast_keyword_expression) return $staged->expression;
		$name = 'chain_' . $index;
		$steps .= 'const auto ' . $name . ' = ' . $staged->expression . '; ';
		return $name;
	}

	/** Concrete headers requested by the last source emission; no AST links escape into the output bundle. @return string[] */
	public function adapter_files(): array /** array<string,string> */
	{
		$files = $this->owner_files + $this->concrete_collections->files() + $this->inline_adapters->files();
		if ($this->uses_application_handles) $files['units/application_handles.hpp'] = self::application_handles();
		if ($this->uses_source_path) {
			$files[self::source_path_header()] = <<<'CPP'
#pragma once
#include <scpp/string.hpp>
#ifndef SCPP_SOURCE_ROOT_FROM_EXE
#define SCPP_SOURCE_ROOT_FROM_EXE "."
#endif
namespace scpp::php { string source_path(const char* suffix); }

CPP;
		}
		foreach ($this->async_results as $task => $type) {
			$path = async_task_binding::header_path($task);
			$files[$path] = $this->headers?->grouped_declaration($path) ?? \Scpp\Api\asyncTaskHeader(
				new cpp_concrete_type($type, $this->root), $task, $type !== type_void::instance(), $this->root);
		}
		return $files;
	}

	/** Spell an enum definition and its requested helper prototypes. @param bool[] $includes */
	public function enum_declaration(ast_enum_declaration $node, array &$includes /** array<string,bool> */): string
	{
		$type = $node->definition;
		$storage = $type->storage();
		foreach ($storage->cpp_headers() as $header) $includes[$header] = true;
		$lines = [];
		$ordinal = 0;
		foreach ($node->cases as $case) {
			$lines[] = "\t" . Cpp_Identifier::source($case->short_name) . ' = '
				. ($type->backing() === type_string::instance() ? $ordinal++ : self::integer_spelling($case->initializer->constant())) . ',';
		}
		$helper = '';
		foreach (dependency_use::enum_helper_uses as $use) {
			if (!$this->needs_enum_helper($node, $use)) continue;
			$binding = $type->helper_function($use);
			$includes[$binding->header] = true;
			foreach ($binding->return_type_def()->cpp_headers() as $header) $includes[$header] = true;
			$helper .= $this->enum_helper_signature($binding) . ";\n";
		}
		return self::namespace_body($type->cpp_namespace(), 'enum class ' . Cpp_Identifier::source($node->short_name)
			. ' : ' . $storage->cpp_type() . " {\n" . implode("\n", $lines) . "\n};\n") . $helper;
	}

	/** Hidden parameter of payload constructors that can publish a weak self. */
	private static function with_control(string $parameters): string
	{
		return '::scpp::application_control& scpp_control' . ($parameters === '' ? '' : ', ' . $parameters);
	}

	/** Spell the payload layout shared by private units and published headers. @param bool[] $includes */
	public function record_declaration(ast_record_declaration $node, array &$includes /** array<string,bool> */): cpp_scoped_declaration
	{
		$layout = [];
		$result_declaration = '';
		if ($node->kind === record_kind::structure && $this->record_demand($node, dependency_use::record_result)) {
			$result_declaration = $this->result_declaration($node->definition, $includes);
		}
		if ($node->kind === record_kind::structure && $this->record_demand($node, dependency_use::record_decode)) {
			$includes['scpp/decoder.hpp'] = true;
			$layout[] = "\tstatic " . Cpp_Identifier::source($node->short_name) . ' ' . self::decode_method($node->definition) . '(::scpp::Decoder&);';
		}
		if ($this->record_demand($node, dependency_use::record_encode)) {
			$includes['scpp/encoder.hpp'] = true;
			$layout[] = "\tvoid " . self::encode_method($node->definition) . "(::scpp::Encoder&) const;";
			$layout[] = "\tstatic void scpp_escape_encode_fields(const void*, ::scpp::Encoder&);";
		}
		if ($this->record_demand($node, dependency_use::record_json_encode)) {
			$name = Cpp_Identifier::source($node->short_name);
			$includes[runtime_functions::resolve('php:func:json_encode')->record_header] = true;
			$layout[] = "\tstatic ::scpp::result_string scpp_escape_json_encode(const $name&);";
		}
		$base = $node->definition->base();
		$has_local_constructor = isset($node->methods['__construct']);
		$inherited_constructor = $has_local_constructor ? null : $base?->constructor();
		foreach ($node->fields as $field) {
			foreach ($field->type_def()->cpp_headers() as $header) $includes[$header] = true;
			$type = $field->storage_type();
			$qualifier = ($type instanceof record_type_definition || $type instanceof record_handle_definition || $type instanceof enum_type_definition || $type instanceof application_collection_type) && $this->root !== '' ? '::' . $this->root : '';
			$default = $field->initializer === null ? '{}' : ' = ' . $this->declaration_initialization(
				$type, $field->initializer, $field->conversion, $includes);
			if ($type instanceof record_type_definition && $type->requires_constructor_inputs()) $default = '';
			if ($type instanceof fixed_array_type) {
				$layout[] = "\t" . $type->declarator(Cpp_Identifier::source($field->short_name)) . '{};';
				continue;
			}
			$layout[] = "\t" . $qualifier . '::' . ltrim($type->cpp_type(), ':') . ' ' . Cpp_Identifier::source($field->short_name) . $default . ';';
		}
		foreach ($node->static_properties as $property) {
			$type = $property->type_def();
			foreach ($type->cpp_headers() as $header) $includes[$header] = true;
			$layout[] = "\tstatic " . $type->cpp_type() . ' ' . self::property_name($property) . ';';
		}
		$owner_forward = '';
		$data = $node->definition->constructor() === null ? $node->data_constructor : null;
		if ($data !== null) {
			$name = Cpp_Identifier::source($node->short_name);
			$params = $this->data_parameters($data, $includes);
			if ($this->source_owner($node->definition) && !$node->is_abstract) {
				$owner_forward = Cpp_Identifier::forward('struct', $node->definition->shared->cpp_type());
				$layout[] = "\tstatic " . $this->member_type($node->definition->shared) . " scpp_escape_make_data($params);";
			}
			$base_arguments = [];
			$members = [];
			$initializers = [];
			$args = [];
			foreach ($data->parameters as $i => $field) {
				if ($this->reflection) {
					$type = $field->storage_type();
					$default = 'nullptr';
					if (!$field->required_data_input()) {
						$initial = $field->initializer === null ? '{}' : $this->declaration_initialization($type, $field->initializer, $field->conversion, $includes);
						$default = '[]() -> ' . $this->member_type($type) . " { return $initial; }";
					}
					$member = $this->member_type($field->parent->definition) . '::' . Cpp_Identifier::source($field->short_name);
					$sequence = '';
					if ($type instanceof native_sequence_type) {
						$count = $type->lower_cpp_cardinality(collection_cardinality::count, 'items');
						$read = $type->lower_cpp_element_read('items', 'index');
						$vector = $this->member_type($type);
						$element = $this->member_type($type->write_type());
						$append = $type->lower_cpp_append_value('items', 'std::move(value)');
						$sequence = ", [](const $vector& items) { return $count; }, "
							. "[](const $vector& items, ::scpp::int64 index) -> decltype(auto) { return $read; }, "
							. "[]($vector& items, $element value) { $append; }";
					}
					$members[] = 'std::make_tuple(' . Cpp_String_Literals::bytes($field->short_name) . ", &$member, $default$sequence)";
				}
				$argument = $this->data_argument($field, $i);
				$args[] = $argument;
				if ($field->parent !== $node) $base_arguments[] = $argument;
				else $initializers[] = Cpp_Identifier::source($field->short_name) . '(' . $argument . ')';
			}
			if ($base !== null) {
				$base_name = $this->member_type($base);
				array_unshift($base_arguments, $base_name . '::scpp_escape_data_tag{}');
				array_unshift($initializers, $base_name . '(' . implode(', ', $base_arguments) . ')');
			}
			if ($this->reflection) {
				$layout[] = "\tusing scpp_escape_schema_owner = $name;";
				$includes['tuple'] = true;
				$layout[] = "\tstatic auto scpp_escape_data_schema() { return std::make_tuple(" . implode(', ', $members) . '); }';
			}
			$layout[] = "\tstruct scpp_escape_data_tag {};";
			$layout[] = "\t$name(scpp_escape_data_tag" . ($params === '' ? '' : ', ' . $this->data_parameters($data, $includes, true)) . ')'
				. ($initializers === [] ? '' : ' : ' . implode(', ', $initializers)) . ' {}';
			$layout[] = "\tstatic $name scpp_escape_from_data($params) { return $name(scpp_escape_data_tag{}"
				. ($args === [] ? '' : ', ' . implode(', ', $args)) . '); }';
			if (!$node->definition->requires_constructor_inputs() && !$node->definition->polymorphic() && !isset($node->methods['__destruct'])) $layout[] = "\t$name() = default;";
		}
		$virtual = $node->definition->polymorphic();
		$authored = isset($node->methods['__destruct']);
		if ($virtual || $authored) {
			$name = Cpp_Identifier::source($node->short_name);
			$layout[] = "\t" . ($virtual ? 'virtual ' : '') . "~$name() noexcept" . ($authored ? ';' : ' = default;');
			if (!$has_local_constructor && !$node->definition->requires_constructor_inputs()) {
				$layout[] = "\t$name() = default;";
			}
			$layout[] = "\t$name(const $name&) = default;";
			$layout[] = "\t$name($name&&) = default;";
			$layout[] = "\t$name& operator=(const $name&) = default;";
			$layout[] = "\t$name& operator=($name&&) = default;";
		}
		foreach ($node->definition->effective_methods() as $method) {
			if (!$method->has_virtual_dispatch()) continue;
			if ($node->kind === record_kind::interface_type) {
				$inherited = self::exact_interface_slot($node, $method);
				if ($inherited !== null) {
					// Defaults belong to the source declaration. Reuse the slot without adding a final overrider.
					$layout[] = "\tusing " . $inherited->parent->definition->cpp_type() . '::' . self::virtual_name($method) . ';';
					continue;
				}
			}
			$type = $method->return_type_def();
			foreach ($type->cpp_headers() as $header) $includes[$header] = true;
			$result = $this->member_type($type);
			$layout[] = "\t" . (($method->is_virtual || $method->is_abstract || $method->introduces_slot) ? 'virtual ' : '') . $result . ' ' . self::virtual_name($method)
				. '(' . implode(', ', $this->parameters($method, $includes, false)) . ')'
				. ($method->is_override && !$method->introduces_slot ? ' override' : '') . ($method->is_final ? ' final' : '') . ($method->is_abstract ? ' = 0' : '') . ';';
		}
		foreach (self::variance_bridges($node) as $bridge) {
			foreach ($bridge->contract->return_type_def()->cpp_headers() as $header) $includes[$header] = true;
			$layout[] = "\t" . $this->member_type($bridge->contract->return_type_def()) . ' ' . self::virtual_name($bridge->contract)
				. '(' . implode(', ', $this->parameters($bridge->contract, $includes, false, true)) . ') override;';
		}
		$final_slots = [];
		foreach ($node->definition->interface_forwards as $method) {
			foreach ($method->return_type_def()->cpp_headers() as $header) $includes[$header] = true;
			$new_slot = !$method->has_virtual_dispatch() && !$base?->interface_dispatch($method->short_name)
				&& self::exact_interface_slot($node, $method) === null;
			$slot = "\t" . ($new_slot ? 'virtual ' : '') . $this->member_type($method->return_type_def()) . ' ' . self::virtual_name($method)
				. '(' . implode(', ', $this->parameters($method, $includes, false, true)) . ')' . ($new_slot ? '' : ' override');
			if ($method->is_final && $method->has_virtual_dispatch()) {
				$final_slots[] = $slot . ' final;';
				$layout[] = "\tusing " . $this->member_type($base) . '::' . self::virtual_name($method) . ';';
			} else {
				$layout[] = $slot . ';';
			}
		}
		if ($has_local_constructor) {
			$constructor = $node->methods['__construct'];
			$params = $this->constructor_parameters($constructor, $includes);
			$controlled = $node->definition->needs_construction_control();
			if (self::self_value_constructor($constructor)) $params = 'int, ' . $params;
			if ($controlled) {
				$includes['scpp/owner_access.hpp'] = true;
				$params = self::with_control($params);
			}
			$name = Cpp_Identifier::source($node->short_name);
			$layout[] = "\t" . $name . '(' . $params . ');';
			if ($constructor->parameters !== [] && $constructor->accepts_argument_count(0)) {
				$layout[] = "\t" . $name . '(' . ($controlled ? self::with_control('') : '') . ');';
			}
			if ($this->emits_reordered_base($constructor)) {
				// Both entry points construct the actual base subobject with the same parameter storage.
				$refs = $this->parameters($constructor, $includes, false, borrowed_inputs: true);
				$fields = array_map(static fn(int $slot) => 'values.slot_' . $slot, array_keys($refs));
				if ($controlled) {
					array_unshift($refs, self::with_control(''));
					array_unshift($fields, 'scpp_control');
				}
				$layout[] = "\tstruct scpp_escape_parameter_refs {};";
				$layout[] = "\t" . $name . '(scpp_escape_parameter_refs, ' . implode(', ', $refs) . ');';
				$layout[] = "\tstruct scpp_escape_named_base {};";
				$layout[] = "\ttemplate<class scpp_escape_values_type> " . $name . '(scpp_escape_named_base, ' . ($controlled ? self::with_control('') . ', ' : '') . 'scpp_escape_values_type&& values) : '
					. $name . '(scpp_escape_parameter_refs{}, ' . implode(', ', $fields) . ') {}';
			}
		}
		if ($inherited_constructor !== null) {
			$layout[] = "\tusing " . $this->member_type($base) . '::' . Cpp_Identifier::source($base->declaration->short_name) . ';';
		}
		$bases = $base === null ? [] : ['public ' . $this->member_type($base)];
		$exception = $node->definition->exception_base();
		if ($exception !== null) {
			foreach ($exception->cpp_headers() as $header) $includes[$header] = true;
			$bases[] = 'public ::scpp::exception_payload';
		}
		$interface_bases = [];
		foreach ($node->definition->interfaces() as $interface) {
			if ($final_slots === [] || !$base->derives_from($interface)) $interface_bases[] = 'public virtual ' . $this->member_type($interface);
		}
		$view = '';
		if ($final_slots !== []) {
			// A sibling base can implement the new interfaces without overriding the class's final slot.
			$name = self::final_view_name($node);
			$view = 'struct ' . $name . ' : ' . implode(', ', $interface_bases) . " {\n" . implode("\n", $final_slots) . "\n};\n";
			$interface_bases = ['public ::' . ($this->root === '' ? '' : $this->root . '::') . $name];
		}
		array_push($bases, ...$interface_bases);
		$pieces = [new cpp_scoped_declaration('', $owner_forward)];
		foreach ($this->record_signature_forwards($node) as $forward) $pieces[] = new cpp_scoped_declaration('', $forward);
		$pieces[] = new cpp_scoped_declaration('', $view);
		$scope = $node->definition->cpp_namespace();
		$pieces[] = new cpp_scoped_declaration($scope, self::namespace_body($scope, 'struct ' . Cpp_Identifier::source($node->short_name)
			. ($node->is_final ? ' final' : '') . ($bases === [] ? '' : ' : ' . implode(', ', $bases)) . " {\n" . implode("\n", $layout) . "\n};\n"));
		$pieces[] = new cpp_scoped_declaration('', $result_declaration);
		return self::join_scoped($pieces);
	}

	/** Spell a free prototype, including a generator layout when needed. @param bool[] $includes */
	public function function_declaration(ast_function_declaration $node, array &$includes /** array<string,bool> */): string
	{
		if ($node->has_virtual_dispatch()) return '';
		if ($node->is_async) {
			$lines = [];
			if ($this->headers === null || $this->headers->uses_helper($node, dependency_use::async_task)) $lines[] = $this->signature($node, $includes, prototype: true) . ';';
			if ($this->headers === null || $this->headers->uses_helper($node, dependency_use::async_wait)) $lines[] = $this->wait_signature($node, $includes, prototype: true) . ';';
			return implode("\n", $lines);
		}
		$input = $node->private_reader_input();
		$text = $this->signature($node, $includes, prototype: true) . ';';
		if ($input !== null) $text .= "\n" . $this->collection_reader_signature($node, $input) . ';';
		$scope = self::function_scope($node);
		if ($scope !== '') return self::namespace_body($scope, $this->scoped_spelling($text, $scope) . "\n");
		return ($node->return_type_def() instanceof generator_type_definition ? $this->generator_layout($node->return_type_def(), $includes) : '') . $text;
	}

	/** The private entry borrows the collection and receives any caller-supplied key by value. */
	private function collection_reader_signature(ast_function_declaration $function, ast_parameter_declaration $input): string
	{
		$parameters = 'const ' . $this->signature_type($input->type_def(), false) . '& ' . $this->name($input);
		if (isset($function->parameters[1])) {
			$key = $function->parameters[1];
			$parameters .= ', ' . $this->signature_type($key->type_def(), false) . ' ' . $this->name($key);
		}
		return $this->signature_type($function->return_type_def(), false) . ' ' . self::reader_name($function) . '(' . $parameters . ')';
	}

	/** An ordinary blocking entry shares the producer's prepared parameter declarations. @param bool[] $headers */
	private function wait_signature(ast_function_declaration $node, array &$headers /** array<string,bool> */, bool $prototype = false): string
	{
		foreach ($node->return_type_def()->cpp_headers() as $header) $headers[$header] = true;
		return $node->return_type_def()->cpp_type() . ' ' . self::function_name($node) . 'wait(' . implode(', ', $this->parameters($node, $headers, false, prototype: $prototype)) . ')';
	}

	/** Spell the extern declaration shared by private units and published headers. @param bool[] $includes */
	public function global_declaration(ast_global_declaration $node, array &$includes /** array<string,bool> */): string
	{
		foreach ($node->type_def()->cpp_headers() as $header) {
			$includes[$header] = true;
		}
		return 'extern ' . $this->signature_type($node->type_def(), false) . ' ' . self::global_name($node) . ';';
	}

	/** Record the helper required by an enum operation during standalone emission. */
	private function request_enum_helper(enum_type_definition $type, dependency_use $use): void
	{
		$usage = $type->helper_usage($use);
		if ($usage === 0) return;
		$key = $type->declaration->symbol_key();
		$this->enum_helpers[$key] = ($this->enum_helpers[$key] ?? 0) | $usage;
	}

	private function needs_enum_helper(ast_enum_declaration $enum, dependency_use $use): bool
	{
		return $this->headers?->uses_helper($enum, $use)
			?? ((($this->enum_helpers[$enum->symbol_key()] ?? 0) & $use->value) !== 0);
	}

	/** Each enum helper has one runtime operand and a concrete signature. */
	private function enum_helper_signature(runtime_function $binding): string
	{
		return $binding->return_type_def()->cpp_type() . ' ' . $binding->symbol . '(' . $binding->parameters[0]->cpp_type() . ' value)';
	}

	/** Emit from the single owning case inventory; preparation never builds another lookup table. */
	private function enum_helper(ast_enum_declaration $enum, dependency_use $use): string
	{
		$type = $enum->definition;
		$signature = $this->enum_helper_signature($type->helper_function($use));
		$nullable = $use === dependency_use::enum_try_from_value;
		$checked = $use === dependency_use::enum_from_value;
		$failure = 'throw std::runtime_error("Invalid value for enum helper");';
		if ($checked && $this->needs_enum_helper($enum, dependency_use::enum_try_from_value)) {
			$lookup = $type->helper_function(dependency_use::enum_try_from_value);
			return $signature . " {\n\tauto found = " . $lookup->symbol . "(std::move(value));\n\tif (found.has_value()) return *found;\n\t"
				. $failure . "\n}\n";
		}
		$lines = [];
		$string_lookup = $nullable || ($checked && $type->backing() === type_string::instance());
		foreach ($enum->cases as $case) {
			if ($string_lookup) {
				$literal = type_string::instance()->lower_cpp_literal($case->initializer);
				$comparison = type_string::instance()->lower_cpp_binary(binary_operator::equal, 'value', $literal, type_string::instance());
				$lines[] = "\tif (" . $comparison . ') return ' . $type->cpp_case($case) . ';';
				continue;
			}
			$match = $use === dependency_use::enum_from_value ? self::integer_spelling($case->initializer->constant()) : $type->cpp_case($case);
			$result = match ($use) {
				dependency_use::enum_name => type_string::instance()->cpp_type() . '{' . Cpp_String_Literals::bytes($case->short_name) . ', ' . strlen($case->short_name) . '}',
				dependency_use::enum_value => type_string::instance()->lower_cpp_literal($case->initializer),
				dependency_use::enum_from_value, dependency_use::enum_try_from_value => $type->cpp_case($case),
			};
			$lines[] = "\tcase " . $match . ': return ' . $result . ';';
		}
		$body = implode("\n", $lines);
		if ($nullable) $failure = 'return {};';
		$body = $string_lookup ? $body . "\n\t" . $failure : "\tswitch (value) {\n" . $body . "\n\tdefault: " . $failure . "\n\t}";
		return $signature . " {\n" . $body . "\n}\n";
	}

	/** Lower an approved declaration default and collect its public header dependencies. @param bool[] $headers */
	private function declaration_initialization(type_definition $type, ast_expression $literal, int $conversion /** uint16 */,
		array &$headers /** array<string,bool> */): string
	{
		foreach (array_merge($literal->type_def()->cpp_headers(), $type->conversion_headers($conversion)) as $header) {
			$headers[$header] = true;
		}
		if ($literal instanceof ast_name_expression && $type instanceof enum_type_definition) return $type->cpp_case($literal->declaration());
		if ($literal instanceof ast_collection_expression || $literal instanceof ast_keyed_collection_expression || $literal instanceof ast_name_expression) {
			$globals = [];
			$declarations = new cpp_declaration_requirements();
			return $this->conversion($type, $conversion, $this->value($literal, $globals, $declarations, $headers), $literal);
		}
		return self::plain_integer_literal($literal, $conversion)
			?? $this->conversion($type, $conversion, $literal->type_def()->lower_cpp_literal($literal), $literal);
	}

	/** Publish the pointer-sized owner independently of its payload layout. @param string[] $files */
	public function owner_header(shared_record_type_definition $type, array &$files /** array<string,string> */): string
	{
		$name = self::handle_header_name($type->payload);
		$path = 'units/' . $name;
		if (isset($files[$path])) return $name;
		$includes = [];
		$body = $this->owner_declaration($type, $includes);
		$text = "#pragma once\n#include \"application_handles.hpp\"\n";
		foreach ($includes as $include => $_) $text .= "#include <$include>\n";
		$files[$path] = $text . self::namespace_body($this->root, $body);
		return $name;
	}

	/** Two-pointer owner layout available before either the record or its counted allocation is complete. @param bool[] $includes */
	public function owner_declaration(shared_record_type_definition $type, array &$includes /** array<string,bool> */): string
	{
		$includes['scpp/owner_access.hpp'] = true;
		$payload = $type->payload;
		$name = Cpp_Identifier::source($payload->declaration->short_name);
		if ($this->source_owner($payload)) {
			$collector = new Cpp_Signature_Forwards();
			$collect = $collector->visit(...);
			foreach ($payload->constructor()?->parameters ?? [] as $parameter) self::visit_signature_type_dependencies($parameter->type_def(), $collect);
			$forwards = $collector->declarations;
		} else $forwards = $this->record_signature_forwards($payload->declaration);
		$pieces = [];
		foreach ($forwards as $forward) $pieces[] = new cpp_scoped_declaration('', $forward);
		$parts = Cpp_Identifier::split($type->cpp_type());
		$scope = $parts->scope;
		$owner = $parts->local_name;
		$weak = Cpp_Identifier::split($type->payload->weak->cpp_type())->local_name;
		$same_scope = $scope === $payload->cpp_namespace();
		$record = $same_scope ? $name : $payload->cpp_type();
		if (!$same_scope) $pieces[] = new cpp_scoped_declaration($payload->cpp_namespace(), self::namespace_body($payload->cpp_namespace(), "struct $name;\n"));
		$guard = $this->owner_guard($type) . '_DECL';
		$params = $this->constructor_parameters($payload->constructor(), $includes);
		$default_unavailable = $payload->constructor() === null && $payload->requires_constructor_inputs();
		$factory_declaration = $payload->declaration->is_abstract || $default_unavailable ? '' : "\tstatic $owner make($params);\n";
		$default_factory = $params !== '' && $payload->uses_helper(dependency_use::object_default_factory);
		if ($default_factory) $factory_declaration .= "\tstatic $owner make();\n";
		if ($payload->exception_descendant() && $factory_declaration !== '') {
			$includes['scpp/exception.hpp'] = true;
			$omitted = $default_factory ? "$owner make() const; " : '';
			$factory_declaration .= "\tstruct at { ::scpp::exception_site site; $owner make($params) const; {$omitted}};\n";
		}
		if (!$this->source_owner($payload) && $payload->constructor() === null && ($data = $payload->declaration->data_constructor) !== null && !$payload->declaration->is_abstract) {
			$data_params = $this->data_parameters($data, $includes);
			$factory_declaration .= "\tstatic $owner scpp_escape_from_data($data_params);\n";
		}
		$result = '';
		if ($payload->default_type() instanceof shared_record_type_definition && $this->record_demand($payload->declaration, dependency_use::record_result)) {
			$result = $this->result_declaration($payload, $includes);
		}
		if ($payload->default_type() instanceof shared_record_type_definition && $this->record_demand($payload->declaration, dependency_use::record_decode)) {
			$includes['scpp/decoder.hpp'] = true;
			$factory_declaration .= "\tstatic $owner " . self::decode_method($payload) . "(::scpp::Decoder&);\n";
		}
		if ($this->record_demand($payload->declaration, dependency_use::record_json_encode)) {
			$includes['scpp/encoder.hpp'] = true;
			$factory_declaration .= "\tstatic ::scpp::result_string scpp_escape_json_encode(const $owner&);\n";
		}
		$presence = $payload->declaration->kind !== record_kind::structure ? "\tstatic $owner require($owner value);\n" : '';
		$handles = <<<CPP
struct $owner : ::scpp::application_handle<$record, false> {
	struct allocation;
	$owner() noexcept = default;
$factory_declaration$presence	explicit operator bool() const noexcept { return ptr != nullptr; }
	$record* operator->() const { if (!ptr) ::scpp::throw_empty_owner(); return view; }
};
struct $weak : ::scpp::application_weak<$owner, $record> {
	using application_weak::application_weak;
};
CPP;
		$pieces[] = new cpp_scoped_declaration($scope, self::namespace_body($scope, ($same_scope ? "struct $name;\n" : '') . $handles . "\n"));
		return "#ifndef $guard\n#define $guard\n" . self::join_scoped($pieces)->declaration . $result . "\n#endif\n";
	}

	/** Class allocations in a project have one defining source. Standalone emission keeps header-only linkage. */
	public function source_owner(record_type_definition $record): bool
	{
		return $this->headers?->source_root !== null && $record->declaration->kind === record_kind::class_type;
	}

	/** Complete the typed allocation only after its inline payload layout is available. @param bool[] $includes */
	public function owner_methods(shared_record_type_definition $type, array &$includes /** array<string,bool> */, bool $defining_source = false): string
	{
		if (!$defining_source && $this->source_owner($type->payload)) return '';
		$linkage = $defining_source ? '' : 'inline ';
		$payload = $type->payload->cpp_type();
		$owner = $type->cpp_type();
		$guard = $this->owner_guard($type) . '_DEF';
		$constructor = $type->payload->constructor();
		$params = $this->constructor_parameters($constructor, $includes);
		$allocation_ctor = $constructor === null ? 'allocation() : ::scpp::application_control(ops_table), value{} {}' : "allocation($params);";
		if ($constructor?->parameters && $type->payload->uses_helper(dependency_use::object_default_factory)) {
			$allocation_ctor .= "\n\tallocation() : ::scpp::application_control(ops_table), value{} {}";
		}
		if ($constructor === null && $type->payload->requires_constructor_inputs()) $allocation_ctor = '';
		$factory = $constructor === null && $allocation_ctor !== '' && !$type->payload->declaration->is_abstract ? $this->allocation_factory($type, $includes, $linkage) : '';
		if ($constructor === null && ($data = $type->payload->declaration->data_constructor) !== null && !$type->payload->declaration->is_abstract) {
			$params = $this->data_parameters($data, $includes);
			$args = [];
			foreach ($data->parameters as $i => $field) $args[] = $this->data_argument($field, $i);
			$tail = $args === [] ? '' : ', ' . implode(', ', $args);
			$allocation_ctor .= "\n\tallocation(payload_type::scpp_escape_data_tag tag" . ($params === '' ? '' : ', ' . $this->data_parameters($data, $includes, true))
				. ") : ::scpp::application_control(ops_table), value(tag$tail) {}";
			$entry = $defining_source ? $payload . '::scpp_escape_make_data' : $owner . '::scpp_escape_from_data';
			$factory .= $this->owner_factory("{$linkage}$owner {$entry}($params)", $owner, "$payload::scpp_escape_data_tag{}$tail");
		}
		if ($type->payload->needs_construction_control()) $allocation_ctor = 'allocation() : ::scpp::application_control(ops_table) { count = 0; }';
		$encode = '';
		if ($this->record_demand($type->payload->declaration, dependency_use::record_json_encode)) {
			$contract = runtime_functions::resolve('php:func:json_encode');
			$includes[$contract->record_header] = true;
			$encode = "{$linkage}::scpp::result_string {$owner}::scpp_escape_json_encode(const $owner& value) {\n"
				. "\treturn ::scpp::json::encode_fields(value.view, &$payload::scpp_escape_encode_fields);\n}\n";
		}
		$presence = $type->payload->declaration->kind !== record_kind::structure
			? "{$linkage}$owner {$owner}::require($owner value) { if (!value.ptr) ::scpp::throw_empty_owner(); return value; }\n" : '';

		$allocation = $type->payload->declaration->is_abstract ? '' : <<<CPP
struct {$owner}::allocation : ::scpp::application_control {
	using payload_type = $payload;
	union { payload_type value; };
	$allocation_ctor
	~allocation() {} // The last strong owner ends the active union member's lifetime.
	static void destroy_value(::scpp::application_control* control) noexcept {
		static_cast<allocation*>(control)->value.~payload_type();
	}
	static void dispose_allocation(::scpp::application_control* control) noexcept {
		delete static_cast<allocation*>(control);
	}
	static inline constexpr lifecycle ops_table{destroy_value, dispose_allocation};
};
$factory
CPP;

		if ($defining_source) {
			$scope = Cpp_Identifier::split($owner)->scope;
			return self::namespace_body($scope, $this->scoped_spelling("$allocation\n$encode\n$presence\n", $scope));
		}
		return <<<CPP
#ifndef $guard
#define $guard
$allocation
$encode
$presence
#endif

CPP;
	}

	/** Define user-directed allocation in the payload source, where parameter types are complete. @param bool[] $headers */
	private function allocation_factory(shared_record_type_definition $type, array &$headers /** array<string,bool> */, string $default_linkage = 'inline ', bool $omit_inputs = false): string
	{
		$owner = $type->cpp_type();
		$constructor = $type->payload->constructor();
		$params = $omit_inputs ? '' : $this->constructor_parameters($constructor, $headers);
		$forward = $omit_inputs ? '' : implode(', ', array_map($this->forward_argument(...), $constructor?->parameters ?? []));
		$payload_args = !$omit_inputs && $constructor !== null && self::self_value_constructor($constructor) ? '0, ' . $forward : $forward;
		if ($type->payload->needs_construction_control()) {
			$headers['new'] = true;
			$args = '*storage' . ($payload_args === '' ? '' : ', ' . $payload_args);
			$factory = "$owner {$owner}::make($params) {\n\t$owner result;\n\tauto* storage = new {$owner}::allocation();\n"
				. "\ttry { ::new (static_cast<void*>(&storage->value)) {$type->payload->cpp_type()}($args); }\n"
				. "\tcatch (...) { storage->release_weak(); throw; }\n\tstorage->count = 1;\n"
				. "\tresult.ptr = storage;\n\tresult.view = &storage->value;\n\treturn result;\n}\n";
		} else {
			$prefix = $constructor === null ? $default_linkage : "{$owner}::allocation::allocation($params) : ::scpp::application_control(ops_table), value($payload_args) {}\n";
			if ($omit_inputs) $prefix = '';
			$factory = $this->owner_factory("{$prefix}$owner {$owner}::make($params)", $owner, $forward);
		}
		if ($type->payload->exception_descendant()) {
			$linkage = $constructor === null ? $default_linkage : '';
			$factory .= "{$linkage}$owner {$owner}::at::make($params) const { ::scpp::exception_site::scope active(site); return {$owner}::make($forward); }\n";
		}
		return $factory;
	}

	/** Install the initial strong owner after successful payload construction. */
	private function owner_factory(string $signature, string $owner, string $arguments): string
	{
		return "$signature {\n\t$owner result;\n\tauto* storage = new {$owner}::allocation($arguments);\n\tresult.ptr = storage;\n\tresult.view = &storage->value;\n\treturn result;\n}\n";
	}

	/** Spell the typed field inputs on the payload and shared allocation entry points. @param bool[] $headers */
	private function data_parameters(data_constructor_signature $signature, array &$headers /** array<string,bool> */, bool $forwarding = false): string
	{
		$params = [];
		foreach ($signature->parameters as $i => $field) {
			$type = $field->storage_type();
			foreach ($type->cpp_headers() as $header) $headers[$header] = true;
			$params[] = $this->member_type($type) . ($forwarding ? '&& input_' : ' input_') . $i;
		}
		return implode(', ', $params);
	}

	private function data_argument(ast_instance_field $field, int $index /** uint32 */): string
	{
		return 'static_cast<' . $this->member_type($field->storage_type()) . '&&>(input_' . $index . ')';
	}

	/** Public layouts and unit-local uses can independently request the same concrete owner. */
	private function owner_guard(shared_record_type_definition $type): string
	{
		return 'SCPP_OWNER_' . self::qualified_path($this->root . ":" . $type->payload->name);
	}

	/** Only a completed semantic program is accepted; output is assembled privately before publication. */
	public function emit(prepared_entry $program): string
	{
		return $this->entry_body($program) . Cpp_Program::main_adapter($this->root);
	}

	public function entry_body(prepared_entry $program): string
	{
		return $this->render($program, 'scpp_entry_body');
	}

	/** Emit this file's settled function and global definitions, including declaration-only source files. */
	public function source_definitions(ast_file_node $file): string
	{
		$file->prepared_revision();
		if ($file->published_declarations() === []) {
			return Cpp_Program::empty_unit();
		}
		return $this->unit(null, $file, '');
	}

	/** Render the selected entry, sharing concrete field publication with project builds. */
	private function render(prepared_entry $program, string $function): string
	{
		$program->require_prepared();
		if ($this->headers === null) {
			$headers = new Cpp_Headers();
			$headers->publish_layout_dependencies($program->file, $this, $this->root);
			if ($headers->files() !== []) {
				$emitter = new self($headers, $this->root, $this->generator_layouts, reflection: $this->reflection);
				$text = $emitter->unit($program, $program->file, $function);
				return self::inline_headers($text, $headers->files() + $emitter->adapter_files());
			}
		}
		return $this->unit($program, $program->file, $function);
	}

	/** Assemble local definitions and deterministic forward declarations without a shared naming registry. */
	private function unit(?prepared_entry $entry, ast_file_node $file, string $entry_name): string
	{
		$this->binding_names = [];
		$this->used_binding_names = [];
		$this->partition_keys = [];
		$this->partition_names = [];
		$this->partition_definitions = [];
		$this->enum_helpers = [];
		$this->inline_adapters = new Cpp_Adapters($this->root);
		$this->concrete_collections = new Cpp_Concrete_Collections($this->root, $this->headers?->source_root !== null);
		$this->async_results = [];
		$this->uses_source_path = false;
		$declarations = new cpp_declaration_requirements();
		$definitions = [];
		$definition_scopes = [];
		$keys = [];
		$eligible = $entry === null && $this->headers !== null;
		$global_references = [];
		$required_headers = [];
		foreach ($file->globals() as $global) {
			$eligible = false;
			$type = $global->type_def();
			if ($type instanceof application_collection_type) $this->concrete_collections->request($type);
			if ($type instanceof record_handle_definition) $declarations->type($type->name, $type);
			$initializer = $global->initializer === null ? '{}' : $this->declaration_initialization($type, $global->initializer, $global->initialization(), $required_headers);
			$qualifier = $global->initializer === null || ($global->initializer instanceof ast_string_expression || $global->initializer instanceof ast_collection_expression || $global->initializer instanceof ast_keyed_collection_expression) ? '' : 'constinit ';
			$definitions[] = $qualifier . $type->cpp_type() . ' ' . self::global_name($global)
				. ' = ' . $initializer . ";\n";
			foreach ($type->cpp_headers() as $header) {
				$required_headers[$header] = true;
			}
		}
		foreach ($file->declaration_nodes as $node) {
			if (!($node instanceof ast_type_declaration)) continue;
			$declarations->syntax($node->symbol_key(), $node);
			if (!($node instanceof ast_record_declaration)) continue;
			if ($this->record_demand($node, dependency_use::record_encode)) {
				$definitions[] = $this->encode_definition($node->definition, $declarations, $required_headers);
			}
			if ($this->record_demand($node, dependency_use::record_decode)) {
				$definitions[] = $this->decode_definition($node->definition, $declarations, $required_headers);
			}
			foreach (self::variance_bridges($node) as $bridge) {
				$this->collect_signature_types($bridge->contract, $declarations);
				$this->collect_signature_types($bridge->implementation, $declarations);
				$definitions[] = $this->variance_forward($node, $bridge->contract, $bridge->implementation, $required_headers);
			}
			foreach ($node->definition->interface_forwards as $method) {
				$method = $node->definition->forward_implementation($method);
				$declarations->syntax(self::function_name($method), $method);
				$this->collect_signature_types($method, $declarations);
				$definitions[] = $this->interface_forward($node, $method, $required_headers);
			}
			if ($this->source_owner($node->definition)) {
				$owner = $node->definition->shared;
				$declarations->type($owner->name, $owner);
				$definition_scopes[count($definitions)] = Cpp_Identifier::split($owner->cpp_type())->scope;
				$definitions[] = $this->owner_methods($owner, $required_headers, true);
			}
			$constructor = $node->definition->constructor();
			if ($constructor !== null && !$node->is_abstract) {
				// Each payload's source owns its factory, including inherited constructor contracts.
				$owner = $node->definition->shared;
				$declarations->type($owner->name, $owner);
				$this->collect_signature_types($constructor, $declarations);
				$definitions[] = $this->allocation_factory($owner, $required_headers);
				if ($constructor->parameters !== [] && $node->definition->uses_helper(dependency_use::object_default_factory)) {
					$definitions[] = $this->allocation_factory($owner, $required_headers, omit_inputs: true);
				}
			}
		}
		$unit_flavor = null;
		$file->visit_implementations(function (ast_function_declaration $function) use ($declarations, &$eligible, &$definitions, &$unit_flavor,
			&$global_references, &$required_headers, &$keys, &$definition_scopes): void {
			if ($function->is_abstract) return;
			$name = self::function_name($function);
			if ($function->is_constructor()) {
				$owner = $function->parent->definition->shared;
				// Embedded fields use native {}. Keep the prepared defaults in their defining unit.
				if ($function->parameters !== [] && $function->accepts_argument_count(0)) {
					$defaults = [];
					$ordered = false;
					foreach ($function->parameters as $parameter) {
						$type = $parameter->type_def();
						$default = $parameter->effective_default();
						if ($default instanceof ast_new_expression) {
							$ordered = true;
							$value = $this->value($default, $global_references, $declarations, $required_headers);
							$defaults[] = $this->conversion($type, $parameter->default_conversion(), $value, $default);
						} else {
							$defaults[] = $parameter->type_reference instanceof ast_variadic_type_reference ? $type->lower_cpp_empty()
								: $this->declaration_initialization($type, $default, $parameter->default_conversion(), $required_headers);
						}
					}
					$name = Cpp_Identifier::source($function->parent->short_name);
					$control = $owner->payload->needs_construction_control();
					if ($control) array_unshift($defaults, 'scpp_control');
					$args = implode(', ', $defaults);
					$delegation = $ordered ? '{' . $args . '}' : '(' . $args . ')';
					$definitions[] = $owner->payload->cpp_type() . '::' . $name . '(' . ($control ? self::with_control('') : '') . ') : ' . $name . $delegation . " {}\n";
				}
			} elseif (!$function->is_destructor()) {
				$declarations->syntax($name, $function);
			}
			$this->adapter_flavor = null;
			if ($function->return_type_def() instanceof generator_type_definition) {
				$eligible = false;
				$definitions[] = $this->generator_definition($function->return_type_def(), $declarations, $global_references, $required_headers);
				$unit_flavor ??= $this->adapter_flavor;
				return;
			}
			if ($function->is_async) $this->require_task($function->return_type_def(), $required_headers);
			$this->async_body = $function->is_async;
			$this->partition_origins = $eligible;
			$this->call_origin = $function->start;
			$lines = $this->statements($function->body(), $declarations, $global_references, $required_headers);
			$this->call_origin = 0;
			$this->async_body = false;
			if ($function->is_constructor() || $function->is_destructor() || $function->has_virtual_dispatch()) array_unshift($lines, "\t[[maybe_unused]] auto& scpp_self = *this;");
			if ($function->is_async) {
				$body = $function->body()->statements;
				$last = $body[array_key_last($body)] ?? null;
				// Even an empty, throw-only or nonterminating body must create a coroutine frame.
				if (!($last instanceof ast_return_statement)) {
					$lines[] = $function->return_type_def() === type_void::instance() ? "\tco_return;" : "\tco_return []() -> "
						. $this->signature_type($function->return_type_def(), false) . ' { __builtin_unreachable(); }();';
				}
			}
			$base_initializer = '';
			$first = $function->body()->statements[0] ?? null;
			if ($first instanceof ast_base_statement) {
				$this->qualified_adapters = true;
				try {
					$base_initializer = $this->base_initializer($first->value, $global_references, $declarations, $required_headers);
				} finally {
					$this->qualified_adapters = false;
				}
			}
			$this->partition_origins = false;
			$unit_flavor ??= $this->adapter_flavor;
			$signature = $this->signature($function, $required_headers, $this->adapter_flavor !== null && $this->root !== '');
			if ($function->is_constructor() && $this->emits_reordered_base($function)) {
				$name = Cpp_Identifier::source($function->parent->short_name);
				$names = array_map($this->name(...), $function->parameters);
				if ($function->parent->definition->needs_construction_control()) array_unshift($names, 'scpp_control');
				$definitions[] = $signature . ' : ' . $name . '(scpp_escape_parameter_refs{}, ' . implode(', ', $names) . ") {}\n";
				$refs = $this->parameters($function, $required_headers, false, borrowed_inputs: true);
				if ($function->parent->definition->needs_construction_control()) array_unshift($refs, self::with_control(''));
				$signature = $function->parent->definition->cpp_type() . '::' . $name . '(scpp_escape_parameter_refs, ' . implode(', ', $refs) . ')';
			}
			if ($function->is_constructor()) {
				$base = $function->parent->definition->base();
				if ($base_initializer === '' && $base?->needs_construction_control()) {
					$base_initializer = ' : ' . $this->member_type($base) . '(scpp_control)';
				}
				$inputs = [];
				foreach ($function->parameters as $parameter) {
					if ($parameter instanceof ast_field_parameter) $inputs[$parameter->short_name] = $this->name($parameter);
				}
				if ($inputs !== []) foreach ($function->parent->fields as $field) {
					if (isset($inputs[$field->short_name])) {
						$base_initializer .= ($base_initializer === '' ? ' : ' : ', ') . Cpp_Identifier::source($field->short_name) . '(' . $inputs[$field->short_name] . ')';
					}
				}
			}
			$scope = self::function_scope($function);
			$body_text = $this->scoped_spelling($this->local_imports() . implode("\n", $lines), $scope, body: true);
			$keys[count($definitions)] = $signature;
			if ($eligible) $this->partition_names[count($definitions)] = self::function_name($function);
			$definition_scopes[count($definitions)] = $scope;
			$definitions[] = self::namespace_body($scope, $this->scoped_spelling($signature, $scope) . $base_initializer . "\n{\n" . $body_text . "\n}\n");
			$reader_input = $function->private_reader_input();
			if ($reader_input !== null) {
				// A body edit that loses the proof resumes ordinary by-value parameter construction.
				$body = $function->body()->reads_parameter_without_copy($reader_input, $function->parameters[1] ?? null)
					? $body_text : "\treturn " . $name . '(' . implode(', ', array_map($this->name(...), $function->parameters)) . ');';
				$definition_scopes[count($definitions)] = $scope;
				$definitions[] = self::namespace_body($scope, $this->scoped_spelling($this->collection_reader_signature($function, $reader_input), $scope) . "\n{\n" . $body . "\n}\n");
			}
			if ($function->is_async && ($this->headers === null || $this->headers->uses_helper($function, dependency_use::async_wait))) {
				$arguments = array_map($this->forward_argument(...), $function->parameters);
				$definitions[] = $this->wait_signature($function, $required_headers) . "\n{\n\treturn sync_wait("
					. $name . '(' . implode(', ', $arguments) . "));\n}\n";
			}
		});
		if ($entry !== null) {
			$this->adapter_flavor = null;
			$body = $entry->body();
			$lines = $body === null ? [] : $this->statements($body, $declarations, $global_references, $required_headers);
			if (isset($this->headers?->files()['units/file_once.hpp'])) array_unshift($lines, "\tfile_invocation invocation;");
			if ($body === null || $body->implicit_zero_exit) $lines[] = "\treturn 0;";
			$unit_flavor ??= $this->adapter_flavor;
			$definitions[] = 'int ' . $entry_name . "()\n{\n" . $this->local_imports() . implode("\n", $lines) . "\n}\n";
		}
		$complete = [];
		$this->inline_adapters->append_dependencies($complete);
		foreach ($complete as $type) {
			if ($type instanceof application_collection_type) $this->concrete_collections->request($type);
		}
		$private_prototypes = [];
		$unit_headers = [];
		foreach ($declarations->syntax as $node) {
			if (!($node instanceof ast_function_declaration) || !($node->return_type_def() instanceof generator_type_definition)) continue;
			$this->visit_application_types($node, function (type_definition $type) use (&$unit_headers): void {
				if ($type instanceof application_collection_type) $unit_headers[$this->headers->collection_header($type, $this->root)] = true;
			});
		}
		// Calls and definitions need complete value and handle types even when only the signature names them.
		foreach ($declarations->syntax as $function) {
			if ($function instanceof ast_function_declaration) {
				$this->collect_signature_types($function, $declarations);
			}
		}
		$slot_headers = [];
		foreach ($this->async_results as $type) $complete[] = $type;
		foreach ($this->concrete_collections->requested_types() as $collection) foreach ($collection->concrete_types() as $type) {
			if ($type instanceof record_handle_definition && $this->source_owner($type->payload)) {
				$slot_headers[$this->owner_header($type->payload->shared, $this->owner_files)] = true;
			} else $complete[] = $type;
		}
		foreach ($complete as $type) {
			if ($type instanceof record_handle_definition || $type instanceof intersection_type_definition) $declarations->type($type->name, $type);
			elseif ($type instanceof record_type_definition || $type instanceof enum_type_definition) $declarations->syntax($type->declaration->symbol_key(), $type->declaration);
			foreach ($type->cpp_headers() as $include) $required_headers[$include] = true;
		}
		$unit_headers += $slot_headers;
		foreach ($global_references as $property) {
			$type = $property->type_def();
			if ($type instanceof record_handle_definition) $declarations->type($type->name, $type);
			if ($property->parent instanceof ast_record_declaration) $declarations->syntax($property->parent->symbol_key(), $property->parent);
		}
		foreach ($file->declaration_nodes as $node) {
			if (!($node instanceof ast_enum_declaration)) continue;
			foreach (dependency_use::enum_helper_uses as $use) {
				if (!$this->needs_enum_helper($node, $use)) continue;
				if ($use !== dependency_use::enum_try_from_value) $required_headers['stdexcept'] = true;
				if ($use === dependency_use::enum_from_value && $this->needs_enum_helper($node, dependency_use::enum_try_from_value)) {
					$required_headers['utility'] = true;
				}
				$required_headers[$node->definition->helper_function($use)->header] = true;
				$definitions[] = $this->enum_helper($node, $use);
			}
		}
		$declaration_keys = $declarations->ordered_keys();
		$records = [];
		$layouts = [];
		$intersections = '';
		$owners = [];
		foreach ($declaration_keys as $key) {
			$node = $declarations->syntax[$key] ?? null;
			if (!($node instanceof ast_enum_declaration)) continue;
			$this->type_prototypes($node, $records, $unit_headers, $required_headers, $layouts, $owners);
		}
		foreach ($declaration_keys as $key) {
			$type = $declarations->types[$key] ?? null;
			if ($type instanceof intersection_type_definition) {
				$owners[$type->base->payload->name] = $type->base;
				$owners[$type->capability->payload->name] = $type->capability;
				$intersections .= 'struct ' . $type->cpp_type() . ' { ' . $type->base->cpp_type() . ' base; '
					. $type->capability->payload->cpp_type() . "* capability{}; };\n";
				continue;
			}
			if ($type instanceof record_handle_definition) {
				$owners[$type->payload->name] = $type->payload->shared;
				continue;
			}
			$function = $declarations->syntax[$key];
			if ($function instanceof ast_enum_declaration) continue;
			if ($function instanceof ast_member_table_constant) {
				$type = $function->type_def();
				$cases = [];
				foreach ($function->initializer->elements as $item) {
					if ($item instanceof ast_string_expression) {
						$cases[] = 'std::string_view{' . Cpp_String_Literals::bytes($item->bytes()) . ', ' . strlen($item->bytes()) . '}';
					} else $cases[] = $type->element->cpp_case($item->declaration());
				}
				if ($type->element === type_string::instance()) $required_headers['string_view'] = true;
				$required_headers['array'] = true;
				$layouts[] = new cpp_scoped_declaration('', 'inline constexpr ' . $type->cpp_type() . ' scpp_table_'
					. self::qualified_name($function) . '{' . implode(', ', $cases) . "};\n");
				continue;
			}
			if ($function instanceof ast_record_declaration) {
				$this->type_prototypes($function, $records, $unit_headers, $required_headers, $layouts, $owners);
				continue;
			}
			$include = $this->headers?->declaration_header($function);
			if ($include !== null) {
				$unit_headers[$include] = true;
			}
			else {
				$prototype = $this->function_declaration($function, $required_headers);
				if ($prototype !== '') {
					$private_prototypes[] = new cpp_scoped_declaration(self::function_scope($function), $prototype);
				}
			}
		}

		$owner_types = '';
		$owner_methods = '';
		$done = [];
		while ($owners !== []) {
			$pending = $owners;
			$owners = [];
			foreach ($pending as $key => $owner) {
				if (isset($done[$key])) continue;
				$done[$key] = true;
				// Hierarchy conversions can require native base offsets. Plain class handles carry their own view.
				if (!$this->source_owner($owner->payload) || $owner->payload->base() !== null || $owner->payload->interfaces() !== []) {
					$this->type_prototypes($owner->payload->declaration, $records, $unit_headers, $required_headers, $layouts, $owners);
				}
				if ($this->headers === null) $owner_types .= $this->owner_declaration($owner, $required_headers);
				else $unit_headers[$this->owner_header($owner, $this->owner_files)] = true;
				$owner_methods .= $this->owner_methods($owner, $required_headers);
				$required_headers['scpp/owner_access.hpp'] = true;
			}
		}
		ksort($global_references, \SORT_STRING);
		foreach ($global_references as $name => $global) {
			if ($global->parent instanceof ast_record_declaration) continue;
			$include = $this->headers?->declaration_header($global);
			if ($include !== null) {
				$unit_headers[$include] = true;
			}
			else {
				$private_prototypes[] = new cpp_scoped_declaration('', $this->global_declaration($global, $required_headers) . "\n");
			}
		}
		foreach ($file->globals() as $global) {
			$include = $this->headers?->declaration_header($global);
			if ($include !== null) {
				$unit_headers[$include] = true;
			}
		}
		if (($entry !== null && isset($this->headers?->files()['units/file_once.hpp']))
			|| array_any($file->file_calls, static fn(ast_file_call $call): bool => $call->once)) $unit_headers['file_once.hpp'] = true;
		$header = "// Generated from completed source-owned bodies.\n";
		if ($entry !== null) {
			$header .= '#include <' . Cpp_Entry_Binding::header() . ">\n";
			$header .= 'SCPP_REQUIRE_ENTRY_TARGET(' . $entry->target->digits . ");\n\n";
		}
		ksort($required_headers, \SORT_STRING);
		foreach ($required_headers as $include => $unused) {
			$header .= '#include <' . $include . ">\n";
		}
		$this->uses_application_handles = $done !== [] || $slot_headers !== [];
		if ($this->uses_application_handles && $this->headers === null) $header .= str_replace("#pragma once\n", '', self::application_handles());
		ksort($unit_headers, \SORT_STRING);
		foreach ($unit_headers as $include => $_) {
			$header .= '#include "' . $include . "\"\n";
		}
		$imports = $unit_flavor !== null && $this->root !== '' ? self::imports($unit_flavor) : '';
		if ($eligible && count($keys) >= 4) {
			$this->partition_definitions = $definitions;
			$this->partition_keys = $keys;
			$this->partition_scopes = $definition_scopes;
		}
		$adapter_files = $this->adapter_files();
		unset($adapter_files['units/application_handles.hpp']);
		$adapter_files = array_diff_key($adapter_files, $this->owner_files);
		$preamble = [];
		if ($adapter_files !== []) {
			foreach ($this->concrete_collections->forwards() as $forward) $preamble[] = new cpp_scoped_declaration('', $forward);
		}
		$preamble[] = new cpp_scoped_declaration('', $imports . $owner_types);
		array_push($preamble, ...$layouts);
		$preamble[] = new cpp_scoped_declaration('', $owner_methods . $intersections);
		array_push($preamble, ...$private_prototypes);
		$text = $header . self::namespace_body($this->root, self::join_scoped($preamble)->declaration);
		$bodies = $adapter_files === [] ? $preamble : [];
		unset($preamble);
		foreach ($definitions as $index => $definition) {
			$bodies[] = new cpp_scoped_declaration($definition_scopes[$index] ?? '', Cpp_Partitions::literal_lines($definition));
		}
		if ($adapter_files === []) {
			$this->partition_preamble = $text;
			return $header . self::namespace_body($this->root, self::join_scoped($bodies)->declaration);
		}
		$adapter_includes = '';
		foreach ($adapter_files as $path => $_) {
			$adapter_includes .= '#include "' . basename($path) . "\"\n";
		}
		$text .= $this->headers === null ? self::inline_headers($adapter_includes, $adapter_files) : $adapter_includes;
		$this->partition_preamble = $text;
		return $text . self::namespace_body($this->root, self::join_scoped($bodies)->declaration);
	}

	/**
	 * Emit private definitions once, with complete embedded types before their parents.
	 * @param list<cpp_scoped_declaration> $layouts
	 * @param bool[] $seen
	 * @param bool[] $unit_headers
	 * @param shared_record_type_definition[] $owners
	 * @param bool[] $runtime_headers
	 */
	private function type_prototypes(ast_type_declaration $record, array &$seen /** array<string,bool> */,
		array &$unit_headers /** array<string,bool> */, array &$runtime_headers /** array<string,bool> */, array &$layouts /** list<cpp_scoped_declaration> */,
		array &$owners /** array<string,shared_record_type_definition> */): void
	{
		$key = $record->symbol_key();
		if (isset($seen[$key])) return;
		$seen[$key] = true;
		$header = $this->headers?->declaration_header($record);
		if ($header !== null) {
			$unit_headers[$header] = true;
			return;
		}
		if ($record instanceof ast_enum_declaration) {
			$layouts[] = new cpp_scoped_declaration('', $this->enum_declaration($record, $runtime_headers));
			return;
		}
		if ($record->definition->base() !== null) {
			$this->type_prototypes($record->definition->base()->declaration, $seen, $unit_headers, $runtime_headers, $layouts, $owners);
		}
		foreach ($record->definition->interfaces() as $interface) {
			$this->type_prototypes($interface->declaration, $seen, $unit_headers, $runtime_headers, $layouts, $owners);
		}
		foreach ($record->fields as $field) {
			$type = $field->storage_type();
			if ($type instanceof application_optional_type) $type = $type->payload_type;
			if ($type instanceof record_type_definition || $type instanceof enum_type_definition) {
				$this->type_prototypes($type->declaration, $seen, $unit_headers, $runtime_headers, $layouts, $owners);
			} elseif ($type instanceof record_handle_definition) {
				$owners[$type->payload->name] = $type->payload->shared;
			}
		}
		$layouts[] = $this->record_declaration($record, $runtime_headers);
	}

	/**
	 * Render the admitted test through its generated type handler; no backend type admission.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function condition(ast_expression $condition, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$type = $condition->type_def();
		$direct = false;
		$logical_parent = $condition->parent;
		$negated = $logical_parent instanceof ast_not_expression;
		$operand = $this->value_with_order($condition, $global_references, $declarations, $headers, $direct,
			logical_root: true, bare_comparison: !$negated);
		if ($condition instanceof ast_binary_expression && $condition->operator->lazy()
			&& ($negated || ($logical_parent instanceof ast_binary_expression && $logical_parent->operator->lazy()
				&& $logical_parent->operator !== $condition->operator))) {
			// Mixed && and || need explicit grouping for precedence or Clang's -Wlogical-op-parentheses.
			$operand = '(' . $operand . ')';
		}
		elseif (!$negated && $direct && ($condition instanceof ast_binary_expression) && ($type === type_bool::instance())) {
			// Direct boolean comparisons already have one outer pair. A negated comparison needs it.
			$operand = substr($operand, 1, -1);
		}
		return $this->operand_condition($type, $operand, $negated, $headers);
	}

	/** Apply the source truth test to an emitted expression or a saved selection operand.
	 * @param bool[] $headers
	 */
	private function operand_condition(type_definition $type, string $operand, bool $negated, array &$headers /** array<string,bool> */): string
	{
		foreach ($type->condition_headers() as $header) {
			$headers[$header] = true;
		}
		if ($type instanceof carrier_type_definition && $type->payload_type instanceof runtime_handle_type && $type->false_only_sentinel()) {
			return $type->lower_cpp_presence($operand);
		}
		return $type->lower_cpp_condition($operand, $negated);
	}

	/**
	 * Keep an operand's prerequisite statements together until its evaluation point.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function staged_operand(ast_expression $operand, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		bool $condition = false, ?Cpp_Staged_Result $destination = null): cpp_staged_operand
	{
		$start = count($this->async_steps);
		$text = $condition ? $this->condition($operand, $globals, $declarations, $headers)
			: $this->value($operand, $globals, $declarations, $headers, inside_scope: $destination !== null, destination: $destination);
		return new cpp_staged_operand($text, count($this->async_steps) === $start ? [] : array_splice($this->async_steps, $start));
	}

	/**
	 * Construct one string snapshot. Inner scopes release a call's arguments or a
	 * concatenation's operands before its sibling runs. Empty string construction
	 * and moving a returned string into its destination are both nonthrowing.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param list<string> $steps
	 */
	private function append_string_operand(ast_expression $value, string $slot, int $depth, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, array &$steps /** list<string> */): void
	{
		$inner = [];
		if (self::string_concat($value)) {
			$left = 'concat_left_' . $depth;
			$right = 'concat_right_' . $depth;
			$this->append_string_operand($value->left, $left, $depth + 1, $globals, $declarations, $headers, $inner);
			$this->append_string_operand($value->right, $right, $depth + 1, $globals, $declarations, $headers, $inner);
			$this->binary_operands($value, $left, $right, $headers);
			$text = $value->execution_type()->lower_prepared_binary($value, $left, $right);
		} else {
			$setup = new cpp_statement_setup();
			$text = $this->value($value, $globals, $declarations, $headers, statement_setup: $setup);
			$inner = $setup->steps;
			if (!$inner) {
				$steps[] = "const auto $slot = $text;";
				return;
			}
		}
		$steps[] = $value->type_def()->cpp_type() . " {$slot}{};";
		$inner[] = "$slot = $text;";
		$steps[] = self::string_append_block($inner);
	}

	/** Keep staged values in the full expression's scope on success and exception. */
	private function async_statement(string $statement): string
	{
		if ($this->async_steps === []) return "\t" . $statement;
		$steps = implode("\n\t\t", $this->async_steps);
		$this->async_steps = [];
		return "\t{\n\t\t" . $steps . "\n\t\t" . $statement . "\n\t}";
	}

	/**
	 * Lower already resolved statements and retain only contract-derived external declarations.
	 *
	 * @param cpp_declaration_requirements $declarations
	 * @param ast_global_declaration[] $global_references
	 * @param bool[] $required_headers
	 * @return string[]
	 * Producer context is private lowering state; ordinary functions retain native automatic cleanup.
	 */
	private function statements(ast_statement_block $body, cpp_declaration_requirements $declarations,
		array &$global_references /** array<string,ast_global_declaration> */,
		array &$required_headers /** array<string,bool> */, ?statement_return_target $function = null,
		?cpp_resume_context $resume = null, ?string $first_initializer = null): array /** list<string> */
	{
		$borrowed_snapshot = null;
		if ($body instanceof ast_function_body) {
			$body->require_prepared();
			$borrowed_snapshot = $body->borrowed_snapshot();
			$this->byte_view = null;
			/** @var ast_function_declaration $function */
			$function = $body->parent;
			$this->destination = $this->destination_plans[$function->name()] ?? null;
		}
		$lines = [];
		foreach ($body->scope->declarations as $slot) {
			if (!$slot instanceof ast_produced_binding || !$slot->parent instanceof ast_take_expression) continue;
			$type = $slot->type_def();
			foreach ($type->cpp_headers() as $header) $required_headers[$header] = true;
			if ($slot === $slot->parent->outputs[0]) {
				$required_headers['optional'] = true;
				$lines[] = "\tstd::optional<" . $type->cpp_type() . '> take_slot_' . $slot->id . ';';
			} else {
				$lines[] = "\t[[maybe_unused]] " . $type->cpp_type() . ' ' . $this->name($slot) . '{};';
			}
		}
		if ($resume !== null) $resume->scopes[] = $body;
		foreach ($body->statements as $statement)
		{
			if (($writes = $this->destination?->writes($statement)) !== null) {
				if ($writes !== []) {
					$inputs = [];
					foreach ($writes as $write) $inputs[] = $this->value($write->value, $global_references, $declarations, $required_headers);
					$receiver = $this->value($statement->receiver, $global_references, $declarations, $required_headers);
					$lines[] = "\t" . $this->concrete_collections->destination_append($statement->receiver->type_def(), $writes, $receiver, $inputs) . ';';
				}
				continue;
			}
			if ($statement instanceof ast_take_statement) {
				$lines[] = "\t" . $this->value($statement->value, $global_references, $declarations, $required_headers) . ';';
				continue;
			}
			if ($statement instanceof ast_base_statement) continue;
			if ($statement instanceof ast_local_alias) {
				if ($statement->initializer instanceof ast_call_expression) {
					$call = $this->value($statement->initializer, $global_references, $declarations, $required_headers, borrow_result: true);
					$lines[] = $this->async_statement($call . ';');
				}
				continue;
			}
			if ($statement instanceof ast_block_statement) {
				$lines[] = "\t{";
				foreach ($this->statements($statement->body, $declarations, $global_references, $required_headers, $function, $resume) as $line) {
					$lines[] = "\t" . $line;
				}
				$lines[] = "\t}";
				continue;
			}
			$leaf = $resume !== null && !($statement instanceof ast_if_statement || $statement instanceof ast_loop_statement
				|| $statement instanceof ast_yield_statement || $statement instanceof ast_destructure_source);
			if ($leaf) $lines[] = '{';
			if ($statement instanceof ast_yield_statement) {
				$lines[] = $this->generator_yield($statement, $function->return_type_def(), $resume, $declarations, $global_references, $required_headers);
			}
			elseif ($statement instanceof ast_loop_transfer) {
				$continuing = $statement instanceof ast_continue_statement;
				$transfer = $continuing ? 'continue;' : 'break;';
				if (($statement->numbered() && $statement->depth() > 1)
					|| (!$continuing && $statement->target instanceof ast_while_else_statement)) {
					if ($resume !== null) {
						$loop = $resume->loops[array_key_last($resume->loops)];
						$lines[] = $this->generator_cleanup($resume, $loop->scope_depth);
					}
					$transfer = $this->labelled_transfer($statement);
				}
				elseif ($this->finally_exit !== null && $this->finally_exit->transfer_target($continuing ? statement_completion::continues : statement_completion::breaks) === $statement->target) {
					$transfer = $this->finally_exit->save($continuing ? statement_completion::continues : statement_completion::breaks);
				}
				elseif ($resume !== null) {
					$loop = $resume->loops[array_key_last($resume->loops)];
					$lines[] = $this->generator_cleanup($resume, $loop->scope_depth);
					if ($continuing && $loop->update_label !== null) $transfer = 'goto ' . $loop->update_label . ';';
				}
				$lines[] = "\t" . $transfer;
			}
			elseif ($statement instanceof ast_foreach_statement && $statement->value instanceof ast_writable_element) {
				$source = $statement->source_value;
				$owner = $this->name($source->local_def());
				$index = 'iteration_index_' . $statement->start;
				$type = $source->type_def();
				$type->lower_cpp_writable_iteration_open($lines, $owner, $statement->start);
				if ($statement->key !== null) $lines[] = '[[maybe_unused]] auto ' . $this->name($statement->key) . ' = ' . $index . ';';
				foreach ($this->loop_body_lines($statement, $declarations, $global_references, $required_headers, $function, null) as $line) $lines[] = "\t" . $line;
				$lines[] = $type->lower_cpp_writable_iteration_close();
			}
			elseif ($statement instanceof ast_foreach_statement && ($source_type = $statement->source_value->type_def()) instanceof segment_type
				&& $source_type->key !== null) {
				$receiver = $this->value($statement->source_value, $global_references, $declarations, $required_headers);
				$lines[] = "{ const auto hash_view = $receiver; int64_t hash_cursor = 0; while (hash_view.next(hash_cursor)) {";
				$key = $statement->keys_only ? $statement->value : $statement->key;
				if ($key !== null) $lines[] = '[[maybe_unused]] const auto& ' . $this->name($key) . ' = *static_cast<const '
					. $source_type->key->cpp_type() . '*>(hash_view.key(hash_cursor));';
				if (!$statement->keys_only) {
					$method = $source_type->read_only ? 'value' : 'writable_value';
					$qualifier = $source_type->read_only ? 'const ' : '';
					$lines[] = '[[maybe_unused]] auto& ' . $this->name($statement->value) . ' = *static_cast<' . $qualifier
						. $source_type->element->cpp_type() . "*>(hash_view.$method(hash_cursor));";
				}
				array_push($lines, ...$this->loop_body_lines($statement, $declarations, $global_references, $required_headers, $function, $resume));
				$lines[] = '} }';
			}
			elseif ($statement instanceof ast_foreach_statement) {
				$source_type = $statement->source_value->type_def();
				$type = $source_type->iteration();
				$python_box = $type instanceof boxed_type_definition && $statement->source()->flavor === flavor::python;
				if ($source_type instanceof generator_type_definition) {
					$producer = $source_type->producer();
					$declarations->syntax(self::function_name($producer), $producer);
				}
				foreach ([$source_type, $statement->value->type_def(), $statement->destination->type_def(), $statement->key?->type_def()] as $used) {
					if ($used !== null) foreach ($used->cpp_headers() as $header) $required_headers[$header] = true;
				}
				$prefix = '';
				$iteration_source = 'iteration_source';
				$lines[] = "\t{";
				if ($resume !== null) {
					$slot = 'iteration_' . $statement->start;
					$prefix = $slot . '.value.';
					$capture = $this->generator_iteration_capture($statement->source_value);
					$initial = $capture === null ? '' : $this->value($capture, $global_references, $declarations, $required_headers);
					$lines[] = "{ new (&$slot.value) {$slot}_type{ $initial }; live_$slot = true; }";
					$iteration_source = $this->generator_iteration_receiver($statement, $prefix, $global_references, $declarations, $required_headers);
					$resume->scopes[] = $statement;
				} else {
					$steps = [];
					$receiver = $this->retained_place($statement->source_value, $global_references, $declarations, $required_headers, $steps);
					foreach ($this->async_steps as $step) $lines[] = "\t" . $step;
					$this->async_steps = [];
					foreach ($steps as $step) $lines[] = "\t" . $step;
					$lines[] = ($python_box ? "\tconst auto iteration_source = " : "\tauto&& iteration_source = ") . $receiver . ';';
				}
				$destination = $statement->destination;
				$method = $type->iteration_method();
				$direct = $this->iteration_direct($statement);
				$output_type = $statement->keys_only ? null : $type->iteration_output_type();
				if (!$direct) foreach ($destination->type_def()->conversion_headers($statement->conversion) as $header) $required_headers[$header] = true;
				$output = $output_type !== null ? ($resume === null ? 'iteration_output' : $prefix . 'output')
					: ($direct ? $this->name($destination) : ($resume === null ? 'iteration_value' : $prefix . 'output'));
				if ($resume === null && $output_type !== null) {
					$lines[] = "\t" . $output_type . ' ' . $output . ';';
				} elseif ($resume === null && (!$direct || $destination === $statement->value)) {
					$lines[] = "\t" . $statement->value->type_def()->cpp_type() . ' ' . $output . '{};';
				}
				$key = $statement->key === null ? null : $this->name($statement->key);
				if ($resume === null && $key !== null) $lines[] = "\t" . $statement->key->type_def()->cpp_type() . ' ' . $key . '{};';
				$lines[] = ($resume === null ? $type->lower_cpp_iteration_storage($key !== null) : '')
					. $type->lower_cpp_iteration_initialize($iteration_source, $prefix);
				if ($method !== null) {
					$name = self::function_name($method);
					$declarations->syntax($name, $method);
					if ($key === null && $type->iteration_key_type() !== null) {
						$key = $resume === null ? 'iteration_key' : $prefix . 'key';
						$key_type = $type->iteration_key_type();
						foreach ($key_type->cpp_headers() as $header) $required_headers[$header] = true;
						if ($resume === null) $lines[] = "\t" . $key_type->cpp_type() . ' ' . $key . '{};';
					}
					$next = $name . '(' . $iteration_source . ', ' . $output . ($key === null ? '' : ', ' . $key) . ')';
				} elseif ($statement->keys_only) {
					$next = $type->lower_cpp_iteration_next_key($iteration_source, $output, $prefix);
				} elseif ($python_box) {
					$next = '(' . $iteration_source . ').python_next(' . $prefix . 'iteration_position, ' . $prefix . 'iteration_limit, ' . $output . ')';
				} else $next = $type->lower_cpp_iteration_next($iteration_source, $output, $key, $prefix);
				$lines[] = "\twhile (" . $next . ') {';
				if ($output_type !== null) {
					if ($destination === $statement->value) {
						if ($resume === null) $lines[] = "\t[[maybe_unused]] auto& " . $this->name($destination) . ' = ' . $output . '.value;';
					} else {
						$operand = 'static_cast<' . $statement->value->type_def()->cpp_type() . '&&>(' . $output . '.value)';
						$lines[] = "\t" . $this->name($destination) . ' = ' . $this->conversion($destination->type_def(), $statement->conversion, $operand, $statement->value) . ';';
					}
				} elseif (!$direct) {
					$operand = $method !== null && $statement->conversion === value_conversion::identity
						? 'static_cast<' . $statement->value->type_def()->cpp_type() . '&&>(' . $output . ')' : $output;
					$converted = $this->conversion($destination->type_def(), $statement->conversion, $operand, $statement->value);
					$lines[] = "\t" . $this->name($destination) . ' = ' . $converted . ';';
				}
				if ($resume !== null) $resume->loops[] = new cpp_resume_loop(count($resume->scopes), null);
				$first_initializer = $resume === null && $statement->keys_only && $type instanceof key_iterable_type
					&& $this->matches_first_hash_read($statement) ? $type->lower_cpp_iteration_current_value($iteration_source) : null;
				foreach ($this->loop_body_lines($statement, $declarations, $global_references, $required_headers, $function, $resume, $first_initializer) as $line) $lines[] = "\t" . $line;
				$lines[] = "\t}";
				if ($resume !== null) {
					array_pop($resume->loops);
					$lines[] = $this->generator_cleanup($resume, count($resume->scopes) - 1);
					array_pop($resume->scopes);
				}
				$lines[] = "\t}";
			}
			elseif ($statement instanceof ast_loop_statement) {
				$cursor = $statement instanceof ast_while_statement ? $statement->append_cursor : null;
				if ($cursor !== null) {
					$required_headers['scpp/detail/trivial_append_cursor.hpp'] = true;
					$lines[] = "\t{ auto scpp_cursor = ::scpp::detail::vector_cursor_access::borrow(" . $this->name($cursor) . ');';
				}
				$post_test = $statement instanceof ast_do_while_statement;
				$update_label = null;
				$header_scope = false;
				$resume_updates = [];
				if ($statement instanceof ast_for_statement) {
					$tests = [];
					$staged_tests = [];
					$last = array_key_last($statement->conditions);
					foreach ($statement->conditions as $i => $test) {
						$tests[$i] = $i === $last ? $this->condition($test, $global_references, $declarations, $required_headers)
							: '(void)(' . $this->value($test, $global_references, $declarations, $required_headers) . ')';
						if ($this->async_steps !== []) {
							$staged_tests[$i] = $this->async_statement($i === $last ? "if (!($tests[$i])) break;" : "$tests[$i];");
						}
					}
					$condition = $staged_tests === [] ? implode(', ', $tests) : '';
					$init = [];
					$separate_init = $resume !== null;
					foreach ($statement->initializers as $item) {
						$text = $this->for_action($item, $global_references, $declarations, $required_headers, $snapshot);
						// A coroutine header declaration can include a scoped assignment from binding().
						if ($snapshot !== null || ($item instanceof ast_local_declaration && ($function?->is_async || count($statement->initializers) > 1))) $separate_init = true;
						if ($this->async_steps !== []) {
							$separate_init = true;
							$text = $this->async_statement($text . ';');
						}
						$init[] = $snapshot === null ? $text : "{ const auto $snapshot; $text; }";
					}
					$initializer = $separate_init ? '' : implode(', ', $init);
					$prelude = $separate_init ? array_map(static fn(string $text): string => $text . ';', $init) : [];
					$updates = [];
					$staged_updates = [];
					foreach ($statement->updates as $index => $item) {
						$name = $index === 0 ? 'compound_previous' : 'compound_previous_' . $index;
						$text = $this->for_action($item, $global_references, $declarations, $required_headers, $snapshot, $name);
						if ($resume !== null) $resume_updates[] = $snapshot === null ? "$text;" : "{ const auto $snapshot; $text; }";
						elseif ($this->async_steps !== []) {
							$staged_updates[$index] = $this->async_statement("$text;");
							$updates[] = $text;
						} elseif ($snapshot === null) $updates[] = $text;
						else {
							$prelude[] = $item->local_def()->type_def()->cpp_type() . " $name;";
							$updates[] = "($snapshot, $text)";
						}
					}
					if ($staged_updates !== []) $prelude[] = 'bool scpp_first = true;';
					$header_scope = $prelude !== [];
					if ($header_scope) {
						$lines[] = "\t{";
						foreach ($prelude as $text) $lines[] = "\t" . $text;
					}
					if ($resume !== null) {
						if ($resume_updates !== []) $update_label = 'loop_update_' . ++$resume->loop_id;
						$lines[] = "\twhile (" . ($condition === '' ? 'true' : $condition) . ') {';
					} elseif ($staged_updates !== []) {
						$lines[] = "\tfor (" . $initializer . ';; scpp_first = false) {';
						$lines[] = "\t\tif (!scpp_first) {";
						foreach ($updates as $i => $update) $lines[] = "\t\t" . ($staged_updates[$i] ?? "$update;");
						$lines[] = "\t\t}";
						if ($condition !== '') $lines[] = "\t\tif (!(" . $condition . ")) break;";
					} else $lines[] = "\tfor (" . $initializer . ';' . ($condition === '' ? '' : ' ' . $condition) . ';'
						. ($updates === [] ? '' : ' ' . implode(', ', $updates)) . ') {';
					if ($staged_tests !== []) {
						foreach ($tests as $i => $test) {
							$lines[] = "\t" . ($staged_tests[$i] ?? ($i === $last ? "if (!($test)) break;" : "$test;"));
						}
					}
				} else {
					$condition = $this->condition($statement->condition, $global_references, $declarations, $required_headers);
					if ($this->async_steps !== []) {
						// Native continue runs the update before re-entering the condition. Break bypasses both.
						$lines[] = $post_test ? "\tfor (bool scpp_first = true; ; scpp_first = false) {" : "\twhile (true) {";
						if ($post_test) $lines[] = "\t\tif (!scpp_first)";
						$post_test = false;
						$lines[] = "\t" . $this->async_statement("if (!($condition)) break;");
					} else $lines[] = "\t" . ($post_test ? 'do' : 'while (' . $condition . ')') . ' {';
				}
				if ($resume !== null) $resume->loops[] = new cpp_resume_loop(count($resume->scopes), $update_label);
				foreach ($this->loop_body_lines($statement, $declarations, $global_references, $required_headers, $function, $resume) as $line) {
					$lines[] = "\t" . $line;
				}
				if ($resume !== null) {
					array_pop($resume->loops);
					if ($update_label !== null) {
						$lines[] = "goto $update_label;\n$update_label:;";
						foreach ($resume_updates as $text) $lines[] = $text;
					}
				}
				$lines[] = "\t}" . ($post_test ? ' while (' . $condition . ');' : '');
				if ($resume !== null && $statement instanceof ast_for_statement) {
					foreach (array_reverse($statement->initializers) as $item) {
						if ($item instanceof ast_local_declaration) $lines[] = $this->generator_destroy($item);
					}
				}
				if ($header_scope || $cursor !== null) $lines[] = "\t}";
				if ($statement instanceof ast_while_else_statement) {
					$lines[] = "\t{";
					foreach ($this->statements($statement->otherwise, $declarations, $global_references, $required_headers, $function, $resume) as $line) {
						$lines[] = "\t" . $line;
					}
					$lines[] = "\t}";
				}
			}
			elseif ($statement instanceof ast_rethrow_statement) {
				// A nested finally may execute under a different native unwind. Use the lexical transport there.
				$rethrow = 'throw;';
				for ($node = $statement; !($node instanceof ast_catch_clause); $node = $node->parent) {
					if ($node->parent instanceof ast_try_statement && $node === $node->parent->finalizer) {
						$rethrow = 'throw caught_exception;';
						break;
					}
				}
				if ($node instanceof ast_catch_clause && $node->parent->suspending_handlers) $rethrow = 'throw caught_exception;';
				$lines[] = "\t" . $rethrow;
			}
			elseif ($statement instanceof ast_throw_statement) {
				$raise = $this->throw_call($statement->operation, $global_references, $declarations, $required_headers);
				$lines[] = $this->async_statement($raise . ';');
			}
			elseif ($statement instanceof ast_try_statement) {
				array_push($lines, ...$this->exception_region($statement, $function, $declarations, $global_references, $required_headers));
			}
			elseif ($statement instanceof ast_switch_statement) {
				array_push($lines, ...$this->switch_lines($statement, $function, $declarations, $global_references, $required_headers));
			}
			elseif ($statement instanceof ast_if_statement) {
				$nested_else_blocks = 0;
				foreach ($statement->arms as $index => $arm) {
					$head = $index === 0 ? 'if' : 'else';
					if ($arm->condition !== null) {
						$guard = $arm->condition instanceof ast_not_expression ? $arm->condition->operand : $arm->condition;
						if ($guard instanceof ast_object_access_expression && $guard->used_as_guard) {
							$operand = $this->value($guard->operand, $global_references, $declarations, $required_headers);
							$request = Cpp_Object_Access::request($guard->operand->type_def(), $guard->target_type(), true, $guard->dynamic_check(), true);
							$slot = 'scpp_guard_' . $guard->start;
							$init = 'auto* ' . $slot . ' = ' . $this->inline_adapters->call($request, [$operand]);
							$test = $slot . ($guard === $arm->condition ? ' != nullptr' : ' == nullptr');
							if ($index === 0) {
								$lines[] = "\t" . $init . ';';
								$head = 'if (' . $test . ')';
							} else $head = 'else if (' . $init . '; ' . $test . ')';
						} else {
							$test = $this->condition($arm->condition, $global_references, $declarations, $required_headers);
							if ($this->async_steps !== []) {
								if ($index !== 0) {
									$lines[] = "\telse {";
									++$nested_else_blocks;
								}
								$head = 'if';
								$guard_name = 'condition_' . $arm->start;
								$lines[] = "\tbool $guard_name;";
								$lines[] = $this->async_statement("$guard_name = $test;");
								$test = $guard_name;
							} elseif ($index !== 0) $head = 'else if';
							$head .= ' (' . $test . ')';
						}
					}
					$lines[] = "\t" . $head . ' {';
					foreach ($this->statements($arm->body, $declarations, $global_references, $required_headers, $function, $resume) as $line) {
						$lines[] = "\t" . $line;
					}
					$lines[] = "\t}";
				}
				while ($nested_else_blocks-- > 0) $lines[] = "\t}";
			}
			elseif (($statement instanceof ast_index_assignment && $statement->prepared_root?->type_def() instanceof boxed_type_definition)
				|| ($statement instanceof ast_field_assignment && $statement->target instanceof ast_field_expression && $statement->target->key_write_root !== null)) {
				if ($statement instanceof ast_index_assignment) {
					$root = $statement->prepared_root;
					$receiver = $statement->receiver;
					$key = $statement;
					$conversion = $statement->conversion();
				} else {
					$root = $statement->target->key_write_root;
					$receiver = $statement->target->receiver;
					$key = $statement->target;
					$conversion = $statement->conversion;
				}
				$type = $receiver->type_def();
				$steps = [];
				$place = $this->collection_root_place($root, $global_references, $declarations, $required_headers, $steps);
				$parents = $this->boxed_path_keys($receiver, $key, $global_references, $declarations, $required_headers, $steps);
				$rhs = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
				array_push($steps, ...$rhs->prerequisites);
				foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
				$steps[] = 'auto element_value = ' . $type->lower_cpp_exact_argument($statement->value, $conversion, $rhs->expression, $this->inline_adapters) . ';';
				$steps[] = $type->lower_cpp_path_store($place, $parents, 'element_index', 'element_value');
				$lines[] = $this->async_statement('{ ' . implode(' ', $steps) . ' }');
			}
			elseif ($statement instanceof ast_field_unset) {
				$field = $this->value($statement->target, $global_references, $declarations, $required_headers);
				$lines[] = $this->async_statement($field . ' = ' . $statement->target->type_def()->cpp_type() . '{};');
			}
			elseif ($statement instanceof ast_field_assignment) {
				$before = $this->suspensions;
				$value = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
				if ($statement->target instanceof ast_qualified_data) {
					$qualifier = $this->discard_qualifier($statement->target->receiver, $global_references, $declarations, $required_headers);
					$lines[] = $this->async_statement($qualifier . ';');
					$reorderable = false;
					$field = $this->name_value($statement->target, $global_references, $declarations, $required_headers, $reorderable);
				} elseif (($element = $statement->selected_record_element()) !== null) {
					$field = $this->name($element, reference: true) . '.' . Cpp_Identifier::source($statement->target->field);
				} elseif ($statement->target instanceof ast_field_expression && ($statement->retain_selected_owner || $before !== $this->suspensions)) {
					$steps = [];
					$owner = $this->retained_place($statement->target->receiver, $global_references, $declarations, $required_headers, $steps);
					array_push($this->async_steps, ...$steps);
					$this->async_steps[] = 'auto&& field_owner = ' . $owner . ';';
					$this->async_steps[] = 'auto& write_target = field_owner.' . Cpp_Identifier::source($statement->target->field) . ';';
					$field = 'write_target';
				} else $field = $this->value($statement->target, $global_references, $declarations, $required_headers);
				array_push($this->async_steps, ...$value->prerequisites);
				$type = $statement->target->type_def();
				foreach ($type->conversion_headers($statement->conversion) as $header) $required_headers[$header] = true;
				if ($statement->transfer) {
					$required_headers['utility'] = true;
					$rhs = 'std::move(' . $value->expression . ')';
				} else {
					$rhs = $this->conversion($type, $statement->conversion, $value->expression, $statement->value);
				}
				$lines[] = $this->async_statement($field . ' = ' . $rhs . ';');
			}
			elseif ($statement instanceof ast_index_assignment) {
				/** @var index_write_type $type */
				$type = $statement->receiver->type_def();
				$root = $statement->prepared_root;
				if ($root !== null) {
					$steps = [];
					$row_place = $this->nested_collection_place($root, $statement->receiver, $global_references, $declarations, $required_headers, $steps);
					$inner = $this->staged_operand($statement->index, $global_references, $declarations, $required_headers);
					array_push($steps, ...$inner->prerequisites);
					$steps[] = 'const auto element_index = ' . $type->lower_cpp_key($statement->index, $inner->expression) . ';';
					$staged = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
					$value = $staged->expression;
					array_push($steps, ...$staged->prerequisites);
					$element = $type->write_type();
					foreach ($element->conversion_headers($statement->conversion()) as $header) $required_headers[$header] = true;
					$value = $element->lower_cpp_exact_argument($statement->value, $statement->conversion(), $value, $this->inline_adapters);
					$steps[] = 'auto element_value = ' . $value . ';';
					$required_headers['utility'] = true;
					$steps[] = $type->lower_cpp_write($row_place, 'element_index', 'std::move(element_value)') . ';';
					$lines[] = $this->async_statement('{ ' . implode(' ', $steps) . ' }');
					continue;
				}
				if ($type instanceof boxed_type_definition && $statement->source()->flavor === flavor::python) {
					// Python evaluates the RHS before the subscript target. Keep the selected dynamic owner through key effects.
					$staged = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
					$value = $staged->expression;
					$steps = $staged->prerequisites;
					$conversion = $statement->conversion();
					foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
					$value = $type->lower_cpp_exact_argument($statement->value, $conversion, $value, $this->inline_adapters);
					$steps[] = 'const auto slot_value = ' . $value . ';';
					if ($type->mutates_referenced_value()) {
						$receiver = $this->staged_operand($statement->receiver, $global_references, $declarations, $required_headers);
						array_push($steps, ...$receiver->prerequisites);
						$steps[] = 'auto target = ' . $receiver->expression . ';';
					} else {
						$receiver = $this->write_receiver($statement->receiver, $global_references, $declarations, $required_headers, $steps);
						$steps[] = 'auto& target = ' . $receiver . ';';
					}
					$key = $this->staged_operand($statement->index, $global_references, $declarations, $required_headers);
					array_push($steps, ...$key->prerequisites);
					$steps[] = 'target.python_set(' . $key->expression . ', slot_value);';
					$lines[] = $this->async_statement('{ ' . implode(' ', $steps) . ' }');
					continue;
				}
				$steps = [];
				$before = $this->suspensions;
				$receiver = $this->write_receiver($statement->receiver, $global_references, $declarations, $required_headers, $steps);
				$key = $this->staged_operand($statement->index, $global_references, $declarations, $required_headers);
				$value = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
				$suspends = $before !== $this->suspensions;
				if ($suspends) {
					$steps[] = 'auto&& write_target = ' . $receiver . ';';
					$receiver = 'write_target';
					array_push($steps, ...$key->prerequisites);
				}
				$conversion = $statement->conversion();
				$destination = $type->write_type();
				foreach ($destination->conversion_headers($conversion) as $header) {
					$required_headers[$header] = true;
				}
				$store = $type->lower_cpp_store($statement, $receiver, $key->expression, $value->expression, $this->inline_adapters, $suspends ? implode(' ', $value->prerequisites) : null);
				$lines[] = $this->async_statement($steps === [] ? $store : '{ ' . implode(' ', $steps) . ' ' . $store . ' }');
			}
			elseif ($statement instanceof ast_append_statement) {
				$loop = $statement->parent->parent;
				if ($loop instanceof ast_while_statement && $loop->append_cursor !== null) {
					$key = $this->value($statement->value->index, $global_references, $declarations, $required_headers);
					$lines[] = "\tscpp_cursor.append_from_index($key);";
					continue;
				}
				/** @var appendable_collection_type $type */
				$type = $statement->receiver->type_def();
				$steps = [];
				$root = $statement->prepared_root;
				$boxed_path = $root?->type_def() instanceof boxed_type_definition;
				if ($boxed_path) {
					$receiver = $this->collection_root_place($root, $global_references, $declarations, $required_headers, $steps);
					$parent_keys = $this->boxed_path_keys($statement->receiver, null, $global_references, $declarations, $required_headers, $steps);
				} elseif ($root !== null) {
					$receiver = $this->nested_collection_place($root, $statement->receiver, $global_references, $declarations, $required_headers, $steps);
				} else {
					$receiver = $statement->receiver instanceof ast_field_expression
						? $this->retained_place($statement->receiver, $global_references, $declarations, $required_headers, $steps)
						: $this->value($statement->receiver, $global_references, $declarations, $required_headers);
				}
				$before = $this->suspensions;
				$scoped_concat = !$this->async_body && $root === null && $statement->receiver instanceof ast_name_expression
					&& $statement->receiver->local_binding() !== null && self::string_concat($statement->value);
				if ($scoped_concat) {
					$rhs_steps = [];
					$this->append_string_operand($statement->value, 'append_text', 0, $global_references, $declarations, $required_headers, $rhs_steps);
					$value = 'static_cast<' . $statement->value->type_def()->cpp_type() . '&&>(append_text)';
				} else {
					$staged = $this->staged_operand($statement->value, $global_references, $declarations, $required_headers);
					$value = $staged->expression;
					$rhs_steps = $staged->prerequisites;
				}
				if ($root === null && $before !== $this->suspensions) {
					$steps[] = 'auto&& write_target = ' . $receiver . ';';
					$receiver = 'write_target';
				}
				array_push($steps, ...$rhs_steps);
				$conversion = $statement->conversion();
				$element = $type->write_type();
				foreach ($element->conversion_headers($conversion) as $header) $required_headers[$header] = true;
				$value = $element->lower_cpp_exact_argument($statement->value, $conversion, $value, $this->inline_adapters);
				if ($root !== null) {
					$steps[] = 'auto append_value = ' . $value . ';';
					$required_headers['utility'] = true;
					$value = 'std::move(append_value)';
				}
				$append = $boxed_path ? $type->lower_cpp_path_store($receiver, $parent_keys, null, $value)
					: $type->lower_cpp_append_value($receiver, $value) . ';';
				if ($scoped_concat) {
					$steps[] = $append;
					$lines[] = "\t" . str_replace("\n", "\n\t", self::string_append_block($steps));
				} else {
					$lines[] = $this->async_statement($steps === [] ? $append : '{ ' . implode(' ', $steps) . ' ' . $append . ' }');
				}
			}
			elseif ($statement instanceof ast_assignment_statement && $statement->operator === binary_operator::coalesce) {
				$lines[] = $this->conditional_assignment($statement, $global_references, $declarations, $required_headers);
			}
			elseif ($statement instanceof ast_destructure_source) {
				$name = $this->name($statement);
				$type = $statement->type_def();
				$value = $this->value($statement->initializer, $global_references, $declarations, $required_headers);
				// Cursor output locals live in the frame. The receiver ends before any later yield.
				if ($resume !== null) $lines[] = "\t{";
				if ($statement->borrow) {
					$lines[] = "\tconst auto& $name = $value;";
				} elseif ($type instanceof fixed_array_type) {
					$lines[] = "\t" . $type->declarator($name) . ';';
					$lines[] = $this->async_statement("__builtin_memmove($name, $value, sizeof($name));");
				} elseif ($resume !== null) {
					$lines[] = "\tauto $name = $value;";
				} else {
					$slot = 'scpp_storage_' . $name;
					$storage = new Cpp_Staged_Result($type, $slot);
					$lines[] = "\t" . $storage->declaration($required_headers);
					$lines[] = $this->async_statement($storage->initialize($value));
					$lines[] = "\tconst auto& $name = $slot.value;";
					$required_headers['memory'] = true;
				}
			}
			elseif (($statement instanceof ast_local_declaration) || ($statement instanceof ast_storage_write)) {
				if ($body instanceof ast_function_body && $statement === $body->byte_view_length) {
					$this->byte_view = $statement->initializer->arguments[0];
					/** @var scoped_byte_read_type $type */
					$type = $this->byte_view->type_def();
					$required_headers[$type->byte_view_header()] = true;
					$field = $this->value($this->byte_view, $global_references, $declarations, $required_headers);
					$lines[] = "\tconst auto scpp_byte_view = " . $field . '.checked_bytes();';
				}
				$write = $this->binding($statement, $global_references, $declarations, $required_headers, $snapshot,
					operand_override: $first_initializer !== null && $statement === $body->statements[0] ? $first_initializer : null,
					borrow_snapshot: $statement === $borrowed_snapshot);
				$lines[] = $this->async_statement($snapshot === null ? $write . ';' : '{ const auto ' . $snapshot . '; ' . $write . '; }');
				$read = $statement instanceof ast_local_declaration ? $statement->initializer : ($statement instanceof ast_assignment_statement ? $statement->value : null);
				if ($read instanceof ast_destructure_read && $read->last) {
					$source = $read->receiver->local_def();
					if ($resume !== null) $lines[] = "\t}";
					elseif (!$source->borrow && !($source->type_def() instanceof fixed_array_type)) {
						$slot = 'scpp_storage_' . $this->name($source);
						$lines[] = "\t$slot.live = false; std::destroy_at(&$slot.value);";
					}
				}
			}
			elseif ($statement instanceof ast_return_statement && ($statement->value === null || $statement->value->type_def() === type_void::instance())) {
				if ($statement->value !== null) {
					$lines[] = $this->async_statement($this->value($statement->value, $global_references, $declarations, $required_headers) . ';');
				}
				$lines[] = $resume === null ? "\t" . ($this->finally_exit?->save(statement_completion::returns) ?? ($function->is_async ? 'co_return;' : 'return;')) : "close(); return false;";
			}
			elseif ($statement instanceof ast_return_statement) {
				$conversion = $statement->conversion();
				if (!$function->is_async && $this->finally_exit === null && $statement->value instanceof ast_match_expression && $conversion === value_conversion::identity) {
					$lines[] = "\t" . $this->match_selection($statement->value, $global_references, $declarations, $required_headers);
					continue;
				}
				if ($function->is_implicit_entry) {
					$value = self::plain_integer_literal($statement->value, $conversion)
						?? Cpp_Exit::expression(exit_conversion::from($conversion),
							$this->value($statement->value, $global_references, $declarations, $required_headers));
				}
				else {
					$value = $this->value($statement->value, $global_references, $declarations, $required_headers,
						logical_root: $conversion === value_conversion::identity, borrow_result: $function->returns_reference);
					$type = $function->return_type_def();
					$value = $this->conversion($type, $conversion, $value, $statement->value);
					foreach ($type->conversion_headers($conversion) as $header) {
						$required_headers[$header] = true;
					}
				}
				$lines[] = $this->async_statement($this->finally_exit?->save(statement_completion::returns, $value) ?? (($function->is_async ? 'co_return ' : 'return ') . $value . ';'));
			}
			elseif ($statement instanceof ast_echo_statement)
			{
				foreach ($statement->values as $index => $value) {
					$formatter = $statement->formatters[$index] ?? null;
					$type = $formatter === null ? $value->type_def() : type_string::instance();
					foreach ($type->output_headers() as $header) {
						$required_headers[$header] = true;
					}
					if ($value instanceof ast_interpolated_string && $value->source()->flavor === flavor::php) {
						// Complete every lookup and conversion before the first byte of this operand is visible.
						$setup = $output = [];
						$last_call = -1;
						foreach ($value->parts as $i => $part) {
							if (!($part instanceof ast_interpolation_text) && $part->text_formatter instanceof ast_function_declaration) $last_call = $i;
						}
						foreach ($value->parts as $i => $part) {
							$operand = null;
							if (!($part instanceof ast_interpolation_text)) {
								$operand = 'scpp_text_' . $i;
								// A later user formatter can mutate or release a previously borrowed string.
								$binding = $i < $last_call && $part->type_def() === $type ? 'const auto ' : 'const auto& ';
								$setup[] = $binding . $operand . ' = ' . $this->interpolation_part($part, $type,
									$global_references, $declarations, $required_headers) . ';';
							}
							$output[] = $type->lower_cpp_output($part, $operand);
						}
						$lines[] = $this->async_statement('{ ' . implode(' ', $setup) . ' ' . implode(' ', $output) . ' }');
						continue;
					}
					$operand = $value instanceof ast_string_expression ? null
						: $this->value($value, $global_references, $declarations, $required_headers);
					if ($formatter !== null) $operand = $this->formatted_text($formatter, $value, $operand, $required_headers);
					$lines[] = $this->async_statement($type->lower_cpp_output($value, $operand));
				}
			}
			elseif ($statement instanceof ast_delay_statement) {
				$required_headers['scpp/async_timer.hpp'] = true;
				$lines[] = $this->async_statement('co_await ::scpp::async::delay_ms(' . $this->value($statement->value, $global_references, $declarations, $required_headers) . ');');
			}
			elseif ($statement instanceof ast_call_statement || $statement instanceof ast_discard_statement) {
				// A discarded owning result can outlive the staged operands in expression form.
				$type = $statement->value->type_def();
				$setup = $statement instanceof ast_call_statement && ($type instanceof type_never || $type === type_void::instance() || $type->cpp_trivial_value()) ? new cpp_statement_setup() : null;
				$call = $this->value($statement->value, $global_references, $declarations, $required_headers, statement_setup: $setup) . ';';
				$lines[] = $this->async_statement($setup?->steps ? '{ ' . implode(' ', $setup->steps) . ' ' . $call . ' }' : $call);
			}
			else {
				throw new \LogicException('Unhandled prepared statement');
			}
			if ($this->transfer_labels !== [] && ($statement instanceof ast_repeating_statement || $statement instanceof ast_switch_statement)
				&& isset($this->transfer_labels[$label = 'scpp_break_' . $statement->start])) {
				$lines[] = $label . ':;';
				unset($this->transfer_labels[$label]);
			}
			if ($leaf) $lines[] = '}';
		}
		if ($resume !== null) {
			$lines[] = $this->generator_cleanup($resume, count($resume->scopes) - 1);
			array_pop($resume->scopes);
		}
		if ($body instanceof ast_function_body) $this->byte_view = null;
		return $lines;
	}

	/** Emit a jump only once its intervening finalizers have replayed the transfer. */
	private function labelled_transfer(ast_loop_transfer $statement): string
	{
		$label = ($statement instanceof ast_continue_statement ? 'scpp_continue_' : 'scpp_break_') . $statement->target->start;
		if ($this->finally_exit?->crosses($statement)) return $this->finally_exit->save_route($label, $statement);
		$this->transfer_labels[$label] = true;
		return 'goto ' . $label . ';';
	}

	/** Match just the first initializer using settled local identities, before any body effect. */
	private function matches_first_hash_read(ast_foreach_statement $loop): bool
	{
		$first = $loop->body->statements[0] ?? null;
		if (!$first instanceof ast_local_declaration || $first->initialization() !== value_conversion::identity
			|| !($first->initializer instanceof ast_index_expression) || $loop->destination !== $loop->value) return false;
		$source = $loop->source_value;
		$read = $first->initializer;
		return $source instanceof ast_name_expression && ($local = $source->local_binding()) instanceof ast_local_declaration
			&& $read->receiver instanceof ast_name_expression && $read->receiver->local_binding() === $local
			&& $read->index instanceof ast_name_expression && $read->index->local_binding() === $loop->value;
	}

	/** Keep a continue landing outside body locals, immediately before the native update or test.
	 * @param cpp_declaration_requirements $declarations
	 * @param ast_global_declaration[] $globals
	 * @param bool[] $headers
	 * @return string[]
	 */
	private function loop_body_lines(ast_repeating_statement $loop, cpp_declaration_requirements $declarations, array &$globals /** array<string,ast_global_declaration> */, array &$headers /** array<string,bool> */,
		statement_return_target $function, ?cpp_resume_context $resume, ?string $first_initializer = null): array /** list<string> */
	{
		$body = $this->statements($loop->body, $declarations, $globals, $headers, $function, $resume, $first_initializer);
		if ($this->transfer_labels === []) return $body;
		$label = 'scpp_continue_' . $loop->start;
		if (!isset($this->transfer_labels[$label])) return $body;
		unset($this->transfer_labels[$label]);
		return ['{', ...$body, '}', $label . ':;'];
	}

	/**
	 * Lower entry selection independently of clause order, then let native switch handle transfers.
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,ast_global_declaration> $globals
	 * @param array<string,bool> $headers
	 * @return list<string>
	 */
	private function switch_lines(ast_switch_statement $syntax, statement_return_target $function,
		cpp_declaration_requirements $declarations, array &$globals /** array<string,ast_global_declaration> */, array &$headers /** array<string,bool> */): array /** list<string> */
	{
		$type = $syntax->subject->type_def();
		$labels = $type->dispatch_label_type();
		$dispatch = $labels->constant_dispatch();
		$subject = $this->value($syntax->subject, $globals, $declarations, $headers);
		if ($syntax->arms === []) return [$this->async_statement('(void)(' . $subject . ');')];
		$lines = [];
		$staged = $this->async_steps !== [];
		if ($staged) {
			$selected = new Cpp_Staged_Result($syntax->subject->type_def(), 'selected_' . $syntax->start);
			$lines[] = "\t{";
			$lines[] = $selected->declaration($headers);
			$lines[] = $this->async_statement($selected->initialize($subject));
			$subject = $selected->operand();
		}
		$owns_subject = false;
		if ($labels !== $type) {
			$subject = $this->carrier_clause_index($type, $dispatch, $subject, $syntax->arms, $globals, $declarations, $headers);
		} elseif ($dispatch === constant_dispatch::byte_equality) {
			$local = $syntax->subject instanceof ast_name_expression && $syntax->subject->local_binding() !== null;
			$place = $local ? $subject : 'switch_subject';
			$tests = [];
			foreach ($syntax->arms as $i => $arm) {
				if ($arm->condition === null) continue;
				$bytes = constant_dispatch::string_label_bytes($arm->condition);
				$tests[] = Cpp_String_Literals::equal_bytes($place, $bytes, $headers) . ' ? ' . $i . ' : ';
			}
			if ($tests === []) $lines[] = "\t(void)(" . $subject . ');';
			elseif (!$local) {
				$owns_subject = true;
				$lines[] = "\t{";
				$lines[] = "\tconst auto switch_subject = " . $subject . ';';
			}
			$subject = implode('', $tests) . '-1';
		}
		$head = count($lines);
		$lines[] = "\tswitch (" . $subject . ') {';
		$has_default = false;
		foreach ($syntax->arms as $i => $arm) {
			if ($arm->condition === null) {
				$has_default = true;
				$label = 'default';
			} else {
				$label = 'case ' . ($labels !== $type || $dispatch === constant_dispatch::byte_equality ? $i
					: $this->native_case($arm->condition, $dispatch, $globals, $declarations, $headers));
			}
			if ($arm->body->statements === []) {
				$lines[] = "\t" . $label . ($i === count($syntax->arms) - 1 ? ':;' : ':');
				continue;
			}
			$lines[] = "\t" . $label . ': {';
			foreach ($this->statements($arm->body, $declarations, $globals, $headers, $function) as $line) $lines[] = "\t" . $line;
			$lines[] = "\t}";
			if ($arm->falls_through && $i < count($syntax->arms) - 1) $lines[] = "\t[[fallthrough]];";
		}
		// A synthetic miss also keeps native constant and partial enum switches warning-safe.
		if (!$has_default) $lines[$head] .= ' default: break;';
		$lines[] = "\t}";
		if ($owns_subject) $lines[] = "\t}";
		if ($staged) $lines[] = "\t}";
		return $lines;
	}

	/**
	 * Select a clause before executing its body. A miss index is outside the clause index domain.
	 * @param list<ast_dispatch_clause> $arms
	 * @param array<string,ast_global_declaration> $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $headers
	 */
	private function carrier_clause_index(carrier_type_definition $carrier, constant_dispatch $dispatch, string $operand,
		array $arms /** list<ast_dispatch_clause> */, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$cases = [];
		foreach ($arms as $index => $arm) {
			foreach ($arm->case_labels() as $label) {
				if ($dispatch === constant_dispatch::byte_equality) {
					$test = Cpp_String_Literals::equal_bytes('payload', constant_dispatch::string_label_bytes($label), $headers);
					$cases[] = 'if (' . $test . ') return ' . $index . ';';
				} else {
					$cases[] = 'case ' . $this->native_case($label, $dispatch, $globals, $declarations, $headers) . ': return ' . $index . ';';
				}
			}
		}
		if ($cases === []) return '((void)(' . $operand . '), -1)';
		$selection = implode(' ', $cases);
		if ($dispatch !== constant_dispatch::byte_equality) $selection = 'switch (payload) { ' . $selection . ' default: break; }';
		// The call keeps a temporary field receiver alive while the selector borrows its carrier.
		return '([](const ' . $carrier->cpp_type() . ' &carrier_subject) { if (!' . $carrier->lower_cpp_presence('carrier_subject')
			. ') return -1; const auto &payload = ' . $carrier->lower_cpp_extract('carrier_subject') . '; '
			. $selection . ' return -1; }(' . $operand . '))';
	}

	/**
	 * @param array<string,ast_global_declaration> $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $headers
	 */
	private function native_case(ast_expression $label, constant_dispatch $dispatch, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		if ($dispatch === constant_dispatch::enum_switch) return $this->value($label, $globals, $declarations, $headers);
		$integer = constant_dispatch::integer_label($label) ?? throw new \LogicException('Invalid prepared integer label');
		return self::integer_spelling($integer);
	}

	/**
	 * Enclose the entire protected operation. A finalizer thrown from the outer handler replaces its pending exception.
	 * @param cpp_declaration_requirements $declarations
	 * @param ast_global_declaration[] $globals
	 * @param bool[] $headers
	 * @return string[]
	 */
	private function exception_region(ast_try_statement $syntax, statement_return_target $function,
		cpp_declaration_requirements $declarations,
		array &$globals /** array<string,ast_global_declaration> */, array &$headers /** array<string,bool> */): array /** list<string> */
	{
		if ($syntax->finalizer === null) {
			return $this->protected_region($syntax, $function, $declarations, $globals, $headers);
		}
		$lines = ["\t{"];
		$finalizer = $this->statements($syntax->finalizer, $declarations, $globals, $headers, $function);
		if ($function->is_async) {
			$headers['exception'] = true;
			$lines[] = "\t\tstd::exception_ptr scpp_pending_exception;";
		} else {
			$lines[] = "\t\tauto scpp_finalizer = [&]() {";
			foreach ($finalizer as $line) $lines[] = "\t\t" . $line;
			$lines[] = "\t\t};";
		}
		$outer = $this->finally_exit;
		$pending = null;
		$returns = ($syntax->protected_completion & statement_completion::returns) !== 0;
		if ($returns || ($syntax->protected_completion & (statement_completion::loop_transfers | statement_completion::numbered))) {
			$result = $function->return_type_def();
			$type = !$returns || $result === type_void::instance() ? null
				: ($function->is_implicit_entry ? 'int' : $this->signature_type($result, false));
			if ($function->is_async && $type !== null) $headers['new'] = true;
			$pending = new Cpp_Finally_Exit($syntax, $type, $function->is_async);
			$declaration_line = count($lines);
			$lines[] = '';
			$lines[] = "\t\t" . $pending->start();
		}
		$lines[] = "\t\ttry {";
		$this->finally_exit = $pending ?? $outer;
		try {
			foreach ($this->protected_region($syntax, $function, $declarations, $globals, $headers) as $line) {
				$lines[] = "\t\t" . $line;
			}
		} finally {
			$this->finally_exit = $outer;
		}
		$lines[] = $function->is_async ? "\t\t} catch (...) { scpp_pending_exception = std::current_exception(); }"
			: "\t\t} catch (...) { scpp_finalizer(); throw; }";
		if ($pending !== null) {
			$lines[$declaration_line] = "\t\t" . $pending->declaration();
			if ($function->is_async) {
				$lines[] = "\t\t[[maybe_unused]] " . $pending->cleanup_label() . ":;";
			} else {
				$lines[] = "\t\t" . (($syntax->protected_completion & statement_completion::fallthrough) !== 0
					? 'return {};' : '__builtin_trap();');
				$lines[] = "\t\t}();";
			}
		}
		if ($function->is_async) {
			$lines[] = "\t\t{";
			foreach ($finalizer as $line) $lines[] = "\t\t" . $line;
			$lines[] = "\t\t}";
			$lines[] = "\t\tif (scpp_pending_exception) std::rethrow_exception(scpp_pending_exception);";
		} else $lines[] = "\t\tscpp_finalizer();";
		if ($pending !== null) {
			if ($syntax->completion & statement_completion::numbered) {
				foreach ($pending->routes as $label => $route) $lines[] = "\t\t" . $pending->selected($label) . $this->labelled_transfer($route);
			}
			foreach ([statement_completion::returns, statement_completion::breaks, statement_completion::continues] as $exit) {
				if (($syntax->completion & $exit) !== 0) $lines[] = "\t\t" . $pending->replay($exit, $outer);
			}
		}
		if (($syntax->completion & statement_completion::fallthrough) === 0) $lines[] = "\t\t__builtin_trap();";
		$lines[] = "\t}";
		return $lines;
	}

	/**
	 * Lower sibling native blocks; only the typed handler binds the language exception transport.
	 * @param cpp_declaration_requirements $declarations
	 * @param ast_global_declaration[] $globals
	 * @param bool[] $headers
	 * @return string[]
	 */
	private function protected_region(ast_try_statement $syntax, statement_return_target $function,
		cpp_declaration_requirements $declarations,
		array &$globals /** array<string,ast_global_declaration> */, array &$headers /** array<string,bool> */): array /** list<string> */
	{
		$saved = 'saved_exception_' . $syntax->start;
		$lines = $syntax->suspending_handlers ? ["\t{", "\t" . type_registry::exception()->cpp_type() . " $saved;"] : [];
		$lines[] = $syntax->handlers === [] ? "\t{" : "\ttry {";
		foreach ($this->statements($syntax->body, $declarations, $globals, $headers, $function) as $line) {
			$lines[] = "\t" . $line;
		}
		if ($syntax->handlers !== []) {
			$root = type_registry::exception();
			foreach ($root->cpp_headers() as $header) $headers[$header] = true;
			$lines[] = "\t} catch (const " . $root->cpp_type() . '& caught_exception) {';
			if ($syntax->suspending_handlers) {
				$lines[] = "\t\t$saved = caught_exception;";
				$lines[] = "\t}";
				$lines[] = "\tif ($saved.ptr) {";
				$lines[] = "\t\tconst auto& caught_exception = $saved;";
			}
			foreach ($syntax->handlers as $index => $handler) {
				$binding = $this->name($handler->binding);
				$type = $handler->binding->type_def();
				$branch = $index === 0 ? '' : 'else ';
				if ($type === $root) {
					$lines[] = "\t\t" . $branch . '{';
					$lines[] = "\t\t\t[[maybe_unused]] auto " . $binding . ' = caught_exception;';
				} else {
					$match = $this->inline_adapters->call(Cpp_Exception_Catch::request($root, $type), ['caught_exception']);
					$lines[] = "\t\t" . $branch . "if (auto $binding = $match) {";
				}
				foreach ($this->statements($handler->body, $declarations, $globals, $headers, $function) as $line) {
					$lines[] = "\t\t" . $line;
				}
				$lines[] = "\t\t}";
			}
			if ($type !== $root) $lines[] = $syntax->suspending_handlers ? "\t\telse throw caught_exception;" : "\t\telse throw;";
		}
		$lines[] = "\t}";
		if ($syntax->suspending_handlers) {
			if (($syntax->protected_completion & statement_completion::fallthrough) === 0) $lines[] = "\t__builtin_trap();";
			$lines[] = "\t}";
		}
		return $lines;
	}

	/** Read a selected element or identify the native local storage. */
	private function name(ast_local_binding $binding, bool $reference = false): string
	{
		if ($binding instanceof ast_produced_binding && $binding->is_take_payload()) {
			return '(*take_slot_' . $binding->id . ')';
		}
		if ($binding instanceof ast_writable_element) {
			$loop = $binding->parent;
			$source = $loop->source_value;
			$owner = $this->name($source->local_def());
			$type = $source->type_def();
			if ($reference) return $type->lower_cpp_iteration_reference($owner, $loop->start);
			return $type->lower_cpp_iteration_read($owner, $loop->start);
		}
		if (isset($this->generator_locals[$binding->storage_id()])) return $this->generator_locals[$binding->storage_id()];
		$id = spl_object_id($binding);
		if (isset($this->binding_names[$id])) return $this->binding_names[$id];
		$owner = $binding->parent;
		while ($owner->parent !== null && !($owner instanceof ast_function_declaration)) $owner = $owner->parent;
		$scope = spl_object_id($owner);
		$base = 'var_' . self::name_component($binding->declaration_key());
		$name = $base;
		for ($i = 1; isset($this->used_binding_names[$scope][$name]); ++$i) $name = $base . '_' . $i;
		$this->used_binding_names[$scope][$name] = true;
		return $this->binding_names[$id] = $name;
	}

	/** Write immediately through the same collection setter as an indexed assignment. */
	private function iteration_store(ast_writable_element $element, string $value): string
	{
		$loop = $element->parent;
		$source = $loop->source_value;
		$value = 'static_cast<' . $element->type_def()->cpp_type() . '>(' . $value . ')';
		return $source->type_def()->lower_cpp_iteration_replace($this->name($source->local_def()), $loop->start, $value);
	}

	/**
	 * Keep the selected field alive through the presence test and stage fallback work inside its branch.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function conditional_assignment(ast_assignment_statement $statement, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		if ($statement instanceof ast_index_compound) {
			$entry = $statement->target;
			$collection = $entry->receiver->type_def();
			$steps = [];
			$row = $entry->receiver;
			$parents = [];
			if ($statement->prepared_root?->type_def() instanceof boxed_type_definition) {
				$receiver = $this->collection_root_place($statement->prepared_root, $globals, $declarations, $headers, $steps);
				$parents = $this->boxed_path_keys($row, null, $globals, $declarations, $headers, $steps);
			} else {
				$receiver = $statement->prepared_root !== null
					? $this->nested_collection_place($statement->prepared_root, $row, $globals, $declarations, $headers, $steps)
					: $this->collection_root_place($row, $globals, $declarations, $headers, $steps);
			}
			array_push($this->async_steps, ...$steps);
			$key = $this->value($entry->index, $globals, $declarations, $headers);
			$this->async_steps[] = 'const auto coalesce_key = ' . $collection->lower_cpp_key($entry->index, $key) . ';';
			$present = $parents === [] ? $collection->lower_cpp_entry_presence($receiver, 'coalesce_key')
				: $collection->lower_cpp_path_presence($receiver, $parents, 'coalesce_key');
			$element = $collection->write_type();
			$staged = $this->staged_operand($statement->value, $globals, $declarations, $headers);
			$value = $staged->expression;
			$rhs = $staged->prerequisites;
			$conversion = $statement->conversion();
			foreach ($element->conversion_headers($conversion) as $header) $headers[$header] = true;
			$value = $element->lower_cpp_exact_argument($statement->value, $conversion, $value, $this->inline_adapters);
			if ($parents !== [] || $row instanceof ast_index_expression) {
				// Complete fallback effects and conversion before resolving the parent again.
				$rhs[] = 'auto coalesce_value = ' . $value . ';';
				$headers['utility'] = true;
				$value = 'std::move(coalesce_value)';
			}
			$rhs[] = $parents === [] ? $collection->lower_cpp_write($receiver, 'coalesce_key', $value) . ';'
				: $collection->lower_cpp_path_store($receiver, $parents, 'coalesce_key', $value);
			return $this->async_statement('if (!(' . $present . ')) { ' . implode(' ', $rhs) . ' }');
		}
		$field = $statement instanceof ast_property_compound;
		$destination = $field ? $statement->target : $statement->local_def();
		/** @var carrier_type_definition $type */
		$type = $destination->type_def();
		if ($field) {
			$steps = [];
			$place = $this->retained_place($destination, $globals, $declarations, $headers, $steps);
			array_push($this->async_steps, ...$steps);
			$this->async_steps[] = 'auto& coalesce_target = ' . $place . ';';
			$name = 'coalesce_target';
		} else $name = $this->name($destination);
		$staged = $this->staged_operand($statement->value, $globals, $declarations, $headers);
		$rhs = $staged->prerequisites;
		$conversion = $statement->conversion();
		foreach ($type->conversion_headers($conversion) as $header) $headers[$header] = true;
		if (!$field && $conversion === value_conversion::identity && $statement->value instanceof ast_name_expression && $statement->value->refers_to($destination)) {
			$rhs[] = '(void)' . $name . ';';
		} else $rhs[] = $name . ' = ' . $this->conversion($type, $conversion, $staged->expression, $statement->value) . ';';
		return $this->async_statement('if (!(' . $type->lower_cpp_presence($name) . ')) { ' . implode(' ', $rhs) . ' }');
	}

	/**
	 * A statement owns its snapshot locally. A for update assigns to storage supplied by its loop.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function compound(ast_assignment_statement $statement,
		array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, ?string &$snapshot, string $snapshot_name = 'compound_previous'): string
	{
		if ($statement instanceof ast_index_compound || ($statement instanceof ast_property_compound && $statement->target instanceof ast_field_expression && $statement->target->key_write_root !== null)) return $this->indexed_compound($statement, $global_references, $declarations, $headers);
		$property = $statement instanceof ast_property_compound;
		$destination = $property ? $statement->target : $statement->local_def();
		$type = $destination->type_def();
		$simple_rhs = $statement->simple_compound_rhs();
		$steps = [];
		if ($destination instanceof ast_qualified_data) {
			$steps[] = $this->discard_qualifier($destination->receiver, $global_references, $declarations, $headers) . ';';
			$reorderable = false;
			$name = $this->name_value($destination, $global_references, $declarations, $headers, $reorderable);
		} elseif ($destination instanceof ast_field_expression && (!$simple_rhs || $type instanceof carrier_type_definition)) {
			$place = $this->retained_place($destination, $global_references, $declarations, $headers, $steps);
			$steps[] = 'auto& compound_target = ' . $place . ';';
			$name = 'compound_target';
		} else {
			$name = $property ? $this->value($destination, $global_references, $declarations, $headers) : $this->name($destination);
		}
		if ($destination instanceof ast_writable_element) {
			$snapshot = $snapshot_name . ' = ' . $this->compound_left($statement, $type, $name, $headers);
			$right = $this->value($statement->value, $global_references, $declarations, $headers);
			return $this->iteration_store($destination, $this->compound_result($statement, $type, $snapshot_name, $right, $headers));
		}
		$execution = $statement->execution_type();
		$before = $this->suspensions;
		$staged = $this->staged_operand($statement->value, $global_references, $declarations, $headers);
		$right = $staged->expression;
		if ($before !== $this->suspensions) {
			$old = $this->compound_left($statement, $type, $name, $headers);
			$steps[] = 'const auto ' . $snapshot_name . ' = ' . $old . ';';
			array_push($this->async_steps, ...$steps, ...$staged->prerequisites);
			return $name . ' = ' . $this->compound_result($statement, $type, $snapshot_name, $right, $headers);
		}
		$conversion = $statement->conversion();
		if (($type === $execution) && ($destination instanceof ast_local_binding || $destination instanceof ast_field_expression)
			&& ($conversion === value_conversion::identity) && ($statement->left_conversion() === value_conversion::identity)
			&& ($statement->write_back() === value_conversion::identity)) {
			$operator = $execution->cpp_compound_operator($statement->operator);
			if ($operator !== null && ($simple_rhs || ($destination instanceof ast_local_binding
				&& self::constant_compound_operand($statement->value)))) {
				return $name . ' ' . $operator . ' ' . $right;
			}
		}
		if (($statement->left_conversion() & value_conversion::EXTRACT) !== 0) {
			$old = $this->compound_left($statement, $type, $name, $headers);
			$result = $this->compound_result($statement, $type, $snapshot_name, $right, $headers);
			if ($steps !== []) {
				$steps[] = "const auto $snapshot_name = $old;";
				$steps[] = "$name = $result;";
				return "{\n\t\t" . implode("\n\t\t", $steps) . "\n\t}";
			}
			$snapshot = "$snapshot_name = $old";
			return "$name = $result";
		}
		$direct_read = $simple_rhs && ($destination instanceof ast_field_expression
			|| ($destination instanceof ast_local_binding && $type->cpp_trivial_value()));
		$left = $this->compound_left($statement, $type, $direct_read ? $name : $snapshot_name, $headers);
		$result = $this->compound_result($statement, $type, $left, $right, $headers);
		if ($direct_read) return $name . ' = ' . $result;
		if ($steps !== []) {
			$steps[] = 'const auto ' . $snapshot_name . ' = ' . $name . ';';
			$steps[] = $name . ' = ' . $result . ';';
			return "{\n\t\t" . implode("\n\t\t", $steps) . "\n\t}";
		}
		$snapshot = $snapshot_name . ' = ' . $name;
		return $name . ' = ' . $result;
	}

	/** Convert the old value at the read, before a suspending RHS can have effects. @param bool[] $headers */
	private function compound_left(ast_assignment_statement $statement, type_definition $type, string $left, array &$headers /** array<string,bool> */): string
	{
		$execution = $statement->execution_type();
		if ($statement->left_conversion() !== value_conversion::identity) {
			$left = $this->conversion($execution, $statement->left_conversion(), $left, source_type: $type);
			foreach ($execution->conversion_headers($statement->left_conversion()) as $header) {
				$headers[$header] = true;
			}
		}
		return $left;
	}

	/** Lower the settled operation and checked write-back identically for locals, properties and indexed elements. @param bool[] $headers */
	private function compound_result(ast_assignment_statement $statement, type_definition $type, string $left, string $right,
		array &$headers /** array<string,bool> */): string
	{
		$execution = $statement->execution_type();
		$conversion = $statement->conversion();
		if ($conversion !== value_conversion::identity) {
			$right = $this->conversion($execution, $conversion, $right, $statement->value);
			foreach ($execution->conversion_headers($conversion) as $header) {
				$headers[$header] = true;
			}
		}
		foreach ($execution->binary_headers($statement->operator) as $header) {
			$headers[$header] = true;
		}
		$result = $execution->lower_prepared_compound($statement, $left, $right);
		if ($statement->write_back() !== value_conversion::identity) {
			$result = $this->conversion($type, $statement->write_back(), $result, source_type: $execution);
			foreach ($type->conversion_headers($statement->write_back()) as $header) {
				$headers[$header] = true;
			}
		}
		return $result;
	}

	/**
	 * Snapshot the selected collection/key/value, never an element address across a potentially mutating RHS.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function indexed_compound(ast_index_compound|ast_property_compound $statement, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$target = $statement->target;
		$steps = [];
		$mutation = $this->indexed_mutation($statement, 'compound_result', true, $globals, $declarations, $headers, $steps);
		$steps[] = 'const auto compound_previous = ' . $this->compound_left($statement, $target->type_def(), $mutation->read_expression, $headers) . ';';
		$right = $this->staged_operand($statement->value, $globals, $declarations, $headers);
		array_push($steps, ...$right->prerequisites);
		$result = $this->compound_result($statement, $target->type_def(), 'compound_previous', $right->expression, $headers);
		// Runtime setters enforce exact C++ representations, including native literal/arithmetic result spellings.
		$result = 'static_cast<' . $target->type_def()->cpp_type() . '>(' . $result . ')';
		// Existing-element compounds must not recreate a key removed by RHS replacement.
		$steps[] = 'const auto compound_result = ' . $result . ';';
		$steps[] = $mutation->write_back_statement;
		return '{ ' . implode(' ', $steps) . ' }';
	}

	/** Select the field before key effects and keep its owner alive through write-back.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function collection_root_place(ast_storage_root $root, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, array &$steps /** list<string> */): string
	{
		if ($root instanceof ast_field_expression) {
			$field = $this->retained_place($root, $globals, $declarations, $headers, $steps);
			$steps[] = 'auto& collection_field = ' . $field . ';';
			return 'collection_field';
		}
		return $this->value($root, $globals, $declarations, $headers);
	}

	/** Stage indices from the root outward. The returned slot expression rechecks the path at each access.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function nested_collection_place(ast_storage_root $root, ast_index_expression $row, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, array &$steps /** list<string> */): string
	{
		$owner = $row->receiver;
		if ($owner instanceof ast_index_expression) {
			$place = $this->nested_collection_place($root, $owner, $globals, $declarations, $headers, $steps);
		} else {
			$place = $this->collection_root_place($root, $globals, $declarations, $headers, $steps);
		}
		$outer = $this->staged_operand($row->index, $globals, $declarations, $headers);
		array_push($steps, ...$outer->prerequisites);
		$key = 'row_index_' . $row->end;
		$steps[] = 'const auto ' . $key . ' = ' . $owner->type_def()->lower_cpp_key($row->index, $outer->expression) . ';';
		return $owner->type_def()->lower_cpp_slot($place, $key);
	}

	/** Save each normalized boxed key before evaluating the next operand.
	 * @return string[] Saved intermediate key names in root-to-leaf order.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function boxed_path_keys(ast_expression $row, ?boxed_key_site $leaf, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, array &$steps /** list<string> */): array /** list<string> */
	{
		$keys = [];
		while ($row instanceof ast_index_expression || ($row instanceof ast_field_expression && $row->is_dynamic_key())) {
			$keys['parent_key_' . $row->end] = $row;
			$row = $row->receiver;
		}
		$keys = array_reverse($keys, true);
		$parent_keys = array_keys($keys);
		if ($leaf !== null) $keys['element_index'] = $leaf;
		foreach ($keys as $name => $site) {
			$index = $site->index_operand();
			if ($index === null) {
				$key = self::dynamic_field_key($site->field);
			} else {
				$operand = $this->staged_operand($index, $globals, $declarations, $headers);
				array_push($steps, ...$operand->prerequisites);
				$key = $row->type_def()->lower_cpp_key($index, $operand->expression);
			}
			$steps[] = "const auto $name = $key;";
		}
		return $parent_keys;
	}

	/**
	 * Share owner retention and single key evaluation for indexed compounds and updates.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function indexed_mutation(ast_index_compound|ast_index_update|ast_property_compound|ast_property_update $statement, string $result, bool $recheck, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		array &$steps /** list<string> */): cpp_indexed_mutation
	{
		$target = $statement->target;
		$collection = $target->receiver->type_def();
		$root = $target instanceof ast_field_expression ? $target->key_write_root : $statement->prepared_root;
		if ($root?->type_def() instanceof boxed_type_definition) {
			$place = $this->collection_root_place($root, $globals, $declarations, $headers, $steps);
			$parent_keys = $this->boxed_path_keys($target->receiver, $target, $globals, $declarations, $headers, $steps);
			return new cpp_indexed_mutation($collection->lower_cpp_path_read($place, $parent_keys, 'element_index'),
				$collection->lower_cpp_path_store($place, $parent_keys, 'element_index', $result, true));
		}
		if ($root !== null) {
			$place = $this->nested_collection_place($root, $target->receiver, $globals, $declarations, $headers, $steps);
		} else {
			$receiver = $this->write_receiver($target->receiver, $globals, $declarations, $headers, $steps);
			$steps[] = 'auto&& compound_collection = ' . $receiver . ';';
			$place = 'compound_collection';
		}
		$staged = $this->staged_operand($target->index, $globals, $declarations, $headers);
		$key = $staged->expression;
		array_push($steps, ...$staged->prerequisites);
		if (!($target->index instanceof ast_integer_expression)) {
			$steps[] = 'const auto compound_key = ' . $key . ';';
			$key = 'compound_key';
		}
		$read = $collection->lower_cpp_mutation_read($target->index, $place, $key);
		$store = $collection->lower_cpp_replace($target->index, $place, $key, $result);
		return new cpp_indexed_mutation($read, ($recheck ? '(void)' . $read . '; ' : '') . $store);
	}

	/**
	 * Select each destination subscript before evaluating the next key.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function write_receiver(ast_expression $receiver, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		array &$steps /** list<string> */): string
	{
		if (!($receiver instanceof ast_index_expression)) {
			return $this->retained_place($receiver, $globals, $declarations, $headers, $steps);
		}
		$base = $this->write_receiver($receiver->receiver, $globals, $declarations, $headers, $steps);
		$name = 'write_dimension_' . $receiver->end;
		$steps[] = 'auto&& ' . $name . ' = ' . $base . ';';
		$key = $this->staged_operand($receiver->index, $globals, $declarations, $headers);
		array_push($steps, ...$key->prerequisites);
		return $receiver->receiver->type_def()->lower_cpp_index($receiver->index, $name, $key->expression);
	}

	/**
	 * Apply generated updates to a copied element, then store it; no element address escapes.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function indexed_update(ast_index_update|ast_property_update $statement, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$target = $statement->target;
		$steps = [];
		$mutation = $this->indexed_mutation($statement, 'updated_element', false, $globals, $declarations, $headers, $steps);
		$steps[] = 'auto updated_element = ' . $mutation->read_expression . ';';
		$steps[] = $target->type_def()->lower_cpp_update($statement->operator, 'updated_element', $statement->postfix) . ';';
		$steps[] = $mutation->write_back_statement;
		return '{ ' . implode(' ', $steps) . ' }';
	}

	/**
	 * Emit one subject evaluation and lazy return arms; the surrounding context owns any result conversion.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function match_selection(ast_match_expression $match, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, ?Cpp_Staged_Result $result = null): string
	{
		$conditional = ast_match_expression::is_condition_subject($match->subject);
		$type = $match->subject->type_def();
		$labels = $type->dispatch_label_type();
		$dispatch = $labels->constant_dispatch();
		if ($conditional || ($labels === $type && $dispatch === constant_dispatch::byte_equality)) {
			$code = '';
			$scope = false;
			if (!$conditional) {
				$subject = $this->value($match->subject, $globals, $declarations, $headers);
				if (count($match->arms) === 1) $code = '(void)(' . $subject . '); ';
				elseif (!($match->subject instanceof ast_name_expression && $match->subject->local_binding() !== null)) {
					$scope = true;
					// A field may borrow a temporary receiver that dies at this semicolon. Own the selected bytes.
					$code = 'const auto dispatch_subject = ' . $subject . '; ';
					$subject = 'dispatch_subject';
				}
			}
			$default = null;
			foreach ($match->arms as $arm) {
				if ($arm->labels === []) {
					$default = $arm;
					continue;
				}
				if ($conditional) {
					$staged = $this->staged_operand($arm->labels[0], $globals, $declarations, $headers, condition: true);
					$test = $staged->expression;
					if ($staged->prerequisites !== []) {
						$name = 'match_condition_' . $arm->start;
						$code .= "bool $name; { " . implode(' ', $staged->prerequisites) . " $name = $test; } ";
						$test = $name;
					}
				}
				else {
					$tests = [];
					foreach ($arm->labels as $label) {
						$bytes = constant_dispatch::string_label_bytes($label);
						$tests[] = '(' . Cpp_String_Literals::equal_bytes($subject, $bytes, $headers) . ')';
					}
					$test = implode(' || ', $tests);
				}
				$code .= 'if (' . $test . ') { '
					. $this->selection_exit($arm->result, $globals, $declarations, $headers, $result) . ' } ';
			}
			$code .= $this->selection_exit($default->result, $globals, $declarations, $headers, $result);
			return $scope ? '{ ' . $code . ' }' : $code;
		}
		$subject = $this->value($match->subject, $globals, $declarations, $headers);
		if ($labels !== $type) $subject = $this->carrier_clause_index($type, $dispatch, $subject, $match->arms, $globals, $declarations, $headers);
		$code = 'switch (' . $subject . ') { ';
		foreach ($match->arms as $index => $arm) {
			if ($arm->labels === []) $code .= 'default: ';
			elseif ($labels !== $type) $code .= 'case ' . $index . ': ';
			else foreach ($arm->labels as $label) {
				$code .= 'case ' . $this->native_case($label, $dispatch, $globals, $declarations, $headers) . ': ';
			}
			$code .= $this->selection_exit($arm->result, $globals, $declarations, $headers, $result) . ' ';
		}
		return $code . '}';
	}

	/**
	 * Use the prepared root view and unified native transport for all throws.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function throw_call(ast_throw_expression $throw, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$root = type_registry::exception();
		foreach ($root->cpp_headers() as $header) $headers[$header] = true;
		$operand = $this->value($throw->operand, $globals, $declarations, $headers);
		return '::scpp::throw_exception(' . $this->conversion($root, $throw->conversion, $operand, $throw->operand) . ')';
	}

	/**
	 * Exit only the selected lazy branch, with its value or the language throw.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function selection_exit(ast_expression $branch, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, ?Cpp_Staged_Result $result = null): string
	{
		if ($branch instanceof ast_throw_expression) {
			$start = count($this->async_steps);
			$raise = $this->throw_call($branch, $globals, $declarations, $headers) . ';';
			if ($start === count($this->async_steps)) return $raise;
			return '{ ' . implode(' ', array_splice($this->async_steps, $start)) . ' ' . $raise . ' }';
		}
		if ($result !== null) {
			$staged = $this->staged_operand($branch, $globals, $declarations, $headers, destination: $result);
			$steps = $staged->prerequisites;
			$steps[] = $result->initialize($staged->expression);
			return '{ ' . implode(' ', $steps) . ' break; }';
		}
		return 'return ' . $this->value($branch, $globals, $declarations, $headers) . ';';
	}

	/** Lower one discarded header action with the ordinary call or binding emitter.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function for_action(ast_statement $item, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		?string &$snapshot, string $snapshot_name = 'compound_previous'): string
	{
		$snapshot = null;
		return $item instanceof ast_call_statement ? $this->value($item->value, $globals, $declarations, $headers)
			: $this->binding($item, $globals, $declarations, $headers, $snapshot, $snapshot_name);
	}

	/**
	 * Render a binding without its delimiter and report any required prior read to its enclosing statement or loop.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function binding(ast_local_declaration|ast_storage_write $statement,
		array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, ?string &$snapshot, string $snapshot_name = 'compound_previous',
		?string $operand_override = null, bool $borrow_snapshot = false): string
	{
		$snapshot = null;
		if (($statement instanceof ast_assignment_statement) && $statement->calculates_value()) {
			return $this->compound($statement, $global_references, $declarations, $headers, $snapshot, $snapshot_name);
		}
		if ($statement instanceof ast_index_update || ($statement instanceof ast_property_update && $statement->target instanceof ast_field_expression && $statement->target->key_write_root !== null)) {
			return $this->indexed_update($statement, $global_references, $declarations, $headers);
		}
		if ($statement instanceof ast_property_update) {
			$target = $this->value($statement->target, $global_references, $declarations, $headers);
			return $statement->target->type_def()->lower_cpp_update($statement->operator, $target, $statement->postfix);
		}
		if ($statement instanceof ast_reset_statement) {
			$local = $statement->local_def();
			$empty = $local->type_def()->cpp_type() . '{}';
			return $local instanceof ast_writable_element ? $this->iteration_store($local, $empty) : $this->name($local) . ' = ' . $empty;
		}
		if ($statement instanceof ast_update_statement) {
			return $this->local_update($statement);
		}
		if ($statement instanceof ast_local_declaration) {
			$type = $statement->type_def();
			$storage = $type instanceof application_optional_type ? $type->payload_type : $type;
			if ($storage instanceof application_collection_type) $this->concrete_collections->request($storage);
			if ($type instanceof record_type_definition) {
				$declarations->syntax($type->declaration->symbol_key(), $type->declaration);
			}
			if ($type instanceof record_handle_definition) $declarations->type($type->name, $type);
			$conversion = $statement->initialization();
			$value = $statement->initializer;
			if ($type instanceof fixed_array_type) {
				foreach ($type->cpp_headers() as $header) $headers[$header] = true;
				if ($value instanceof ast_collection_expression && $value->suspends) {
					$name = $this->name($statement);
					$fill = $this->initialize_fixed_elements($value, $name, $global_references, $declarations, $headers);
					return '[[maybe_unused]] ' . $type->declarator($name) . '; { ' . implode(' ', $fill) . ' }';
				}
				$initializer = $value instanceof ast_struct_default ? '{}' : $this->value($value, $global_references, $declarations, $headers);
				$name = $this->name($statement);
				$storage = '[[maybe_unused]] ' . $type->declarator($name);
				if ($value instanceof ast_struct_default || $value instanceof ast_collection_expression) return $storage . ' = ' . $initializer;
				$copy = '__builtin_memmove(' . $name . ', ' . $initializer . ', sizeof(' . $name . '))';
				return $storage . '; ' . ($this->async_steps === [] ? $copy : $this->async_statement($copy . ';'));
			}
			if ($type instanceof owned_callable_type) $this->callable_dependencies($type->signature, $declarations);
			$native = $type instanceof lambda_type_definition ? 'auto' : $type->cpp_type();
			if ($borrow_snapshot) $native = 'const auto&';
			$prefix = '[[maybe_unused]] ' . $native . ' ' . $this->name($statement);
			foreach ($type->cpp_headers() as $header) {
				$headers[$header] = true;
			}
			$literal = self::plain_integer_literal($value, $conversion);
			if ($literal !== null) {
				return $this->binding_initialization($statement, $prefix, $literal);
			}
		}
		else {
			$type = $statement->local_def()->type_def();
			$conversion = $statement->conversion();
			$value = $statement->value;
			$slot = $statement->local_def();
			$prefix = $slot instanceof ast_produced_binding && $slot->is_take_payload() ? 'take_slot_' . $slot->id : $this->name($slot);
			if (($conversion === value_conversion::identity) && ($value instanceof ast_name_expression)
				&& $value->refers_to($statement->local_def())) {
				return '(void)' . $prefix;
			}
		}
		// A staged choice can construct either arm directly in an identity initializer's final storage.
		$destination = $this->async_body && $statement instanceof ast_local_declaration && ($value instanceof ast_ternary_expression || $value instanceof ast_match_expression)
			&& $conversion === value_conversion::identity && !$type->cpp_trivial_value()
			? new Cpp_Staged_Result($type, 'scpp_storage_' . $this->name($statement)) : null;
		$operand = $operand_override ?? $this->value($value, $global_references, $declarations, $headers,
			typed_initializer: ($statement instanceof ast_local_declaration) && ($conversion === value_conversion::identity),
			logical_root: $conversion === value_conversion::identity, destination: $destination);
		if ($type instanceof fixed_array_type) return '__builtin_memmove(' . $prefix . ', ' . $operand . ', sizeof(' . $prefix . '))';
		foreach ($type->conversion_headers($conversion) as $header) {
			$headers[$header] = true;
		}
		if ($statement instanceof ast_local_declaration && $this->async_steps !== []) {
			if (!$type->cpp_trivial_value()) {
				$name = $this->name($statement);
				$result = $destination ?? new Cpp_Staged_Result($type, 'scpp_storage_' . $name);
				$initialize = $result->initialize($this->conversion($type, $conversion, $operand, $value));
				return $result->declaration($headers) . "\n" . $this->async_statement($initialize)
					. "\n\t[[maybe_unused]] auto& $name = " . 'scpp_storage_' . $name . '.value';
			}
			// Scalar storage lives in the source scope; operand temporaries end immediately after assignment.
			$assignment = $this->name($statement) . ' = ' . $this->conversion($type, $conversion, $operand, $value) . ';';
			return $prefix . ";\n" . $this->async_statement($assignment);
		}
		$converted = $this->conversion($type, $conversion, $operand, $value);
		if ($statement instanceof ast_storage_write && $statement->local_def() instanceof ast_writable_element) {
			return $this->iteration_store($statement->local_def(), $converted);
		}
		return $this->binding_initialization($statement, $prefix, $converted);
	}

	/** Preserve prefix or postfix results while writing through a selected element. */
	private function local_update(ast_update_statement $update, bool $snapshot = false): string
	{
		$local = $update->local_def();
		if ($local instanceof ast_writable_element) {
			$type = $local->type_def();
			$operation = $type instanceof carrier_type_definition
				? $type->lower_cpp_carrier_update($update->operator, 'element', $update->postfix, true)
				: $type->lower_cpp_update($update->operator, 'element', $update->postfix);
			return '([&]() { auto element = ' . $this->name($local) . '; auto result = ' . $operation . '; '
				. $this->iteration_store($local, 'element') . '; return result; }())';
		}
		$type = $local->type_def();
		if ($type instanceof carrier_type_definition) {
			return $type->lower_cpp_carrier_update($update->operator, $this->name($local), $update->postfix, $snapshot);
		}
		return $type->lower_cpp_update($update->operator, $this->name($local), $update->postfix);
	}

	/** A suspended declaration starts its lifetime only after its checked initializer succeeds. */
	private function binding_initialization(ast_local_declaration|ast_storage_write $statement, string $prefix, string $value): string
	{
		if ($statement instanceof ast_local_declaration && isset($this->generator_locals[$statement->storage_id()])) {
			$id = $statement->storage_id();
			return 'new (&local_' . $id . '.value) local_' . $id . '_type(' . $value . '); live_' . $id . ' = true';
		}
		return $prefix . ' = ' . $value;
	}

	/**
	 * Fill inline dimensions in their enclosing declaration, in source order. Only byte leaves hold values.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @return string[]
	 */
	private function initialize_fixed_elements(ast_collection_expression $literal, string $target,
		array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): array /** list<string> */
	{
		$element_type = $literal->type_def()->element;
		$steps = [];
		foreach ($literal->elements as $i => $element) {
			$slot = $target . '[' . $i . ']';
			if ($element_type instanceof fixed_array_type && $element instanceof ast_collection_expression) {
				array_push($steps, ...$this->initialize_fixed_elements($element, $slot, $globals, $declarations, $headers));
				continue;
			}
			$staged = $this->staged_operand($element, $globals, $declarations, $headers);
			$operand = $staged->expression;
			$before = $staged->prerequisites;
			$conversion = $literal->element_conversion($i);
			foreach ($element_type->conversion_headers($conversion) as $header) $headers[$header] = true;
			$before[] = $element_type instanceof fixed_array_type ? "__builtin_memmove($slot, $operand, sizeof($slot));"
				: $slot . ' = ' . $element_type->lower_cpp_exact_argument($element, $conversion, $operand, $this->inline_adapters) . ';';
			$steps[] = '{ ' . implode(' ', $before) . ' }';
		}
		return $steps;
	}

	/**
	 * Populate private input in the coroutine so each conversion finishes before the next entry starts.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function suspending_collection(ast_collection_literal $literal,
		array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$type = $literal->type_def();
		$keyed = $literal instanceof ast_keyed_collection_expression;
		$entries = $keyed ? $literal->entries : $literal->elements;
		$binding = $keyed ? $type->keyed_initialization() : $type->list_initialization();
		if ($literal instanceof ast_tuple_expression) $binding = $type->tuple_initialization();
		$name = 'input_' . $literal->start . '_' . $literal->end;
		$count = count($entries);
		if ($type instanceof application_collection_type) $this->concrete_collections->request($type);
		if ($binding === null) {
			$this->async_steps[] = $type->cpp_type() . " $name = " . $type->lower_cpp_empty() . ';';
		} else {
			$headers['new'] = true;
			$this->async_steps[] = Cpp_List_Initialization::staged_input($binding, $count, $name);
		}
		foreach ($entries as $i => $entry) {
			$step = [];
			if ($keyed) {
				$staged = $this->staged_operand($entry->key, $globals, $declarations, $headers);
				$step = $staged->prerequisites;
				$step[] = 'const auto input_key = ' . $type->lower_cpp_key($entry->key, $staged->expression) . ';';
			}
			$element = $keyed ? $entry->value : $entry;
			$conversion = $keyed ? $entry->conversion : $literal->element_conversion($i);
			$staged = $this->staged_operand($element, $globals, $declarations, $headers);
			array_push($step, ...$staged->prerequisites);
			foreach ($type->write_type()->conversion_headers($conversion) as $header) $headers[$header] = true;
			if ($binding === null) {
				$step[] = $type->lower_cpp_sequence_append($element, $conversion, $name, $staged->expression, $this->inline_adapters) . ';';
			} else {
				$converted = $type->write_type()->lower_cpp_exact_argument($element, $conversion, $staged->expression, $this->inline_adapters);
				$initializer = $keyed ? '{input_key, ' . $converted . '}' : '(' . $converted . ')';
				$step[] = "::new (static_cast<void*>($name.data + $i)) $binding->element" . $initializer . "; ++$name.live;";
			}
			$this->async_steps[] = '{ ' . implode(' ', $step) . ' }';
		}
		++$this->async_owned_steps;
		return $binding === null ? 'static_cast<' . $type->cpp_type() . "&&>($name)" : "$binding->factory($name.data, $count)";
	}

	/**
	 * Release a nested operand's staged owners before evaluating the next sibling.
	 * @param array<string,ast_global_declaration> $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $required_headers
	 */
	private function scoped_async_operand(ast_expression $value, array &$global_references /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */,
		bool &$reorderable, bool $typed_initializer, bool $logical_root, bool $bare_comparison, ?Cpp_Staged_Result $destination): string
	{
		$start = count($this->async_steps);
		$owned = $this->async_owned_steps;
		$operand = $this->value_with_order($value, $global_references, $declarations, $required_headers, $reorderable,
			$typed_initializer, $logical_root, $bare_comparison, inside_scope: true);
		if ($owned === $this->async_owned_steps || $start === count($this->async_steps)) return $operand;
		$name = 'result_' . $value->start . '_' . $value->end;
		$inner = array_splice($this->async_steps, $start);
		$result = $destination ?? new Cpp_Staged_Result($value->type_def(), $name);
		if ($destination === null) $this->async_steps[] = $result->declaration($required_headers);
		$this->async_steps[] = '{ ' . implode(' ', $inner) . ' ' . $result->initialize($operand) . ' }';
		$this->async_owned_steps = $owned + ($value->type_def()->cpp_trivial_value() ? 0 : 1);
		$reorderable = false;
		return $destination === null ? $result->operand() : '';
	}

	/** Emit an operand when its caller only needs the C++ expression.
	 * @param ast_global_declaration[] $global_references
	 * @param bool[] $required_headers
	 */
	private function value(ast_expression $value, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */,
		bool $typed_initializer = false, bool $logical_root = false, bool $borrow_result = false, bool $inside_scope = false, ?Cpp_Staged_Result $destination = null, ?cpp_statement_setup $statement_setup = null): string
	{
		$reorderable = false;
		return $this->value_with_order($value, $global_references, $declarations, $required_headers, $reorderable,
			$typed_initializer, $logical_root, borrow_result: $borrow_result, inside_scope: $inside_scope,
			destination: $destination, statement_setup: $statement_setup);
	}

	/**
	 * A staged operand with a supplied destination returns an empty operand after constructing that destination.
	 * Only the root of an identity initializer may rely on its destination for the native result type.
	 * Typed values carry normalized constants or settled bindings; no source-name lookup occurs here.
	 * $logical_root: the caller supplies any required grouping for a logical expression.
	 * $bare_comparison: the condition accepts an unparenthesized comparison (not the operand of !).
	 * $reorderable: output proof for this subtree, computed during lowering, never retained in preparation.
	 * True permits unsequenced evaluation only alongside other proven subtrees; calls always remain false.
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $required_headers
	 * @param ast_global_declaration[] $global_references
	 */
	private function value_with_order(ast_expression $value, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */,
		bool &$reorderable, bool $typed_initializer = false, bool $logical_root = false, bool $bare_comparison = false, bool $borrow_result = false, bool $inside_scope = false, ?Cpp_Staged_Result $destination = null, ?cpp_statement_setup $statement_setup = null): string
	{
		if ($value === $this->guarded_receiver) {
			$reorderable = true;
			return 'owner';
		}
		if ($this->async_body && !$inside_scope && ($value->parent instanceof ast_expression || $value->parent instanceof ast_foreach_statement)
			&& ($value instanceof ast_call_expression || $value instanceof ast_binary_expression || $value instanceof ast_await_expression || $value instanceof ast_construction_expression)) {
			return $this->scoped_async_operand($value, $global_references, $declarations, $required_headers, $reorderable,
				$typed_initializer, $logical_root, $bare_comparison, $destination);
		}
		$reorderable = false;
		$value_type = $value->type_def();
		if ($value_type instanceof record_handle_definition) $declarations->type($value_type->name, $value_type);
		if ($value instanceof ast_take_expression) {
			$input = $this->value($value->input, $global_references, $declarations, $required_headers);
			$slot = $value->slots[0];
			$store = $slot instanceof ast_produced_binding && $slot->is_take_payload()
				? 'take_slot_' . $slot->id . '.emplace(source.value());' : $this->name($slot) . ' = source.value();';
			$body = 'const auto ok = source.has_value(); if (ok) ' . $store;
			$count = count($value->slots);
			if ($count > 1 && $value->slots[1]->type_def() === type_registry::exception()) $body .= ' ' . $this->name($value->slots[1]) . ' = ok ? scpp::exception{} : source.error();';
			if ($count > 1 && $value->slots[$count - 1]->type_def() === type_bool::instance()) $body .= ' ' . $this->name($value->slots[$count - 1]) . ' = ok;';
			return '([&](const auto& source) { ' . $body . ' return ok; }(' . $input . '))';
		}
		if ($value_type instanceof record_result_type_definition) {
			$payload = $value_type->payload_type;
			if ($payload instanceof shared_record_type_definition) $declarations->type($payload->name, $payload);
			$record = $payload instanceof shared_record_type_definition ? $payload->payload : $payload;
			$declarations->syntax($record->declaration->symbol_key(), $record->declaration);
		}
		if ($value_type instanceof enum_type_definition || $value_type instanceof nullable_enum_type_definition) {
			$enum = $value_type instanceof nullable_enum_type_definition ? $value_type->payload_type : $value_type;
			$declarations->syntax($enum->declaration->symbol_key(), $enum->declaration);
		}
		if ($value_type instanceof record_handle_definition || $value_type instanceof record_type_definition) {
			++$this->record_expressions;
		}
		foreach ($value_type->cpp_headers() as $header) {
			$required_headers[$header] = true;
		}
		if ($this->byte_view !== null && $value === $this->byte_view->parent) return 'scpp_byte_view.size()';
		$producer = $value instanceof ast_await_expression ? $value->operand
			: ($value instanceof ast_call_expression ? $value->blocking_producer() : null);
		if ($producer !== null) {
			$suspends = $value instanceof ast_await_expression && $value->suspends;
			if ($suspends) ++$this->suspensions;
			$callee = $producer->function_def();
			$name = self::function_name($callee);
			$task_name = $suspends ? $this->require_task($callee->return_type_def(), $required_headers) : null;
			$declarations->syntax($name, $callee);
			$call = $this->invocation($producer, $callee, $suspends ? $name : $name . 'wait',
				$callee->return_type_def(), $global_references, $declarations, $required_headers,
				$task_name, $statement_setup);
			return $suspends ? '(co_await ' . $call . ')' : $call;
		}
		if ($value instanceof ast_update_expression) {
			return $this->local_update($value->update, true);
		}
		if ($value instanceof ast_condition_assignment) {
			$local = $value->target->local_def();
			$name = $this->name($local);
			if ($value->conversion === value_conversion::identity && $value->value instanceof ast_name_expression
				&& $value->value->refers_to($local)) return $name;
			foreach ($value_type->conversion_headers($value->conversion) as $header) $required_headers[$header] = true;
			$rhs = $this->value($value->value, $global_references, $declarations, $required_headers);
			return '(' . $name . ' = ' . $this->conversion($value_type, $value->conversion, $rhs, $value->value) . ')';
		}
		if ($value instanceof ast_ternary_expression) {
			$short = $value->when_true === null;
			$before = $this->suspensions;
			if ($short) {
				$condition_operand = $this->staged_operand($value->condition, $global_references, $declarations, $required_headers);
				$operand = $condition_operand->expression;
				$setup = $condition_operand->prerequisites;
				$input = $value->condition->type_def();
				$saved = 'tested_' . $value->start . '_' . $value->end;
				$binding = $input->cpp_type() . ($value->condition instanceof ast_name_expression ? ' const& ' : ' ') . $saved;
				$test = $this->operand_condition($input, $saved, false, $required_headers);
			} else $test = $this->condition($value->condition, $global_references, $declarations, $required_headers);
			if ($this->async_body) {
				$outer_owned = $this->async_owned_steps;
				$result = $destination ?? new Cpp_Staged_Result($value_type, 'selection_' . $value->start . '_' . $value->end);
				$true_operand = $short ? new cpp_staged_operand($saved, []) : $this->staged_operand($value->when_true, $global_references, $declarations, $required_headers, destination: $value->true_conversion === value_conversion::identity ? $result : null);
				$yes = $true_operand->expression;
				$true_steps = $true_operand->prerequisites;
				$false_operand = $this->staged_operand($value->when_false, $global_references, $declarations, $required_headers, destination: $value->false_conversion === value_conversion::identity ? $result : null);
				$no = $false_operand->expression;
				$false_steps = $false_operand->prerequisites;
			} else {
				$yes = $short ? $saved : $this->value($value->when_true, $global_references, $declarations, $required_headers);
				$no = $this->value($value->when_false, $global_references, $declarations, $required_headers);
			}
			if ($value->true_conversion !== value_conversion::identity) {
				$yes = $this->conversion($value_type, $value->true_conversion, $yes, $value->when_true ?? $value->condition);
				foreach ($value_type->conversion_headers($value->true_conversion) as $header) $required_headers[$header] = true;
			}
			if ($value->false_conversion !== value_conversion::identity) {
				$no = $this->conversion($value_type, $value->false_conversion, $no, $value->when_false);
				foreach ($value_type->conversion_headers($value->false_conversion) as $header) $required_headers[$header] = true;
			}
			if ($this->async_body && ($true_steps !== [] || $false_steps !== [] || ($short && $this->suspensions !== $before))) {
				if ($destination === null) $this->async_steps[] = $result->declaration($required_headers);
				$true_steps[] = $result->initialize($yes);
				$false_steps[] = $result->initialize($no);
				$branches = "if ($test) { " . implode(' ', $true_steps) . ' } else { ' . implode(' ', $false_steps) . ' }';
				$this->async_steps[] = $short ? '{ ' . implode(' ', $setup) . " $binding = $operand; $branches }" : $branches;
				$this->async_owned_steps = $outer_owned + ($value_type->cpp_trivial_value() ? 0 : 1);
				return $destination === null ? $result->operand() : '';
			}
			$selection = '(' . $test . ' ? ' . $yes . ' : ' . $no . ')';
			if ($short) {
				$result_type = $this->signature_type($value_type, false);
				// The parameter keeps temporaries alive through the test and reads a local without copying it.
				if ($setup === []) return '([&](' . $input->cpp_type() . " const& $saved) -> $result_type { return $selection; }($operand))";
				return "([&]() -> $result_type { " . implode(' ', $setup) . " $binding = $operand; if ($test) return $yes; return $no; }())";
			}
			// Two native lvalue arms can yield a reference. Publish an owned value at an untyped use site.
			return !$typed_initializer && !$value_type->cpp_trivial_value()
				? $this->signature_type($value_type, false) . $selection : $selection;
		}
		if ($value instanceof ast_match_expression) {
			if ($this->async_body && $value->suspends) {
				$result = $destination ?? new Cpp_Staged_Result($value_type, 'matched_' . $value->start . '_' . $value->end);
				if ($destination === null) $this->async_steps[] = $result->declaration($required_headers);
				$body = $this->match_selection($value, $global_references, $declarations, $required_headers, $result);
				$this->async_steps[] = 'do { ' . $body . ' } while (false);';
				if (!$value_type->cpp_trivial_value()) ++$this->async_owned_steps;
				return $destination === null ? $result->operand() : '';
			}
			return '([&]() -> ' . $this->signature_type($value_type, false) . ' { ' . $this->match_selection($value, $global_references, $declarations, $required_headers) . ' }())';
		}
		if ($value instanceof ast_object_access_expression) {
			$operand = $this->value($value->operand, $global_references, $declarations, $required_headers);
			$request = Cpp_Object_Access::request($value->operand->type_def(), $value->target_type(), $value->test, $value->dynamic_check());
			return $this->inline_adapters->call($request, [$operand]);
		}
		if ($value instanceof ast_ownership_expression) {
			$type = $value->type_def();
			$declarations->type($type->name, $type);
			if (!$value->lock && $value->operand instanceof ast_this_expression && $value->operand->type_def() instanceof record_type_definition) {
				return '([&]() { ' . $type->cpp_type() . ' observer; observer.ptr = &scpp_control; observer.view = this; scpp_control.retain_weak(); return observer; }())';
			}
			$operand = $this->value($value->operand, $global_references, $declarations, $required_headers);
			return $value->lock ? '(' . $operand . ').lock()' : $type->cpp_type() . '(' . $operand . ')';
		}
		if ($value instanceof ast_this_expression) {
			$type = $value->type_def();
			if ($type instanceof shared_record_type_definition) {
				$declarations->type($type->name, $type);
				return '([&]() { if (!scpp_receiver_control) ::scpp::throw_empty_owner(); ' . $type->cpp_type() . ' owner; owner.view = &scpp_self; owner.ptr = scpp_receiver_control; owner.ptr->retain_strong(); return owner; }())';
			}
			return 'scpp_self';
		}
		if ($value instanceof ast_construction_expression || ($value instanceof ast_call_expression && $value->constructed_record() !== null)) {
			$type = $value->type_def();
			$shared = $value instanceof ast_new_expression || $value instanceof ast_call_expression;
			if ($value instanceof ast_new_expression && $type instanceof runtime_handle_type) {
				$factory = runtime_functions::resolve($value->source()->flavor->name . ':new:' . $type->name);
				if ($factory instanceof runtime_function) {
					$required_headers[$factory->header] = true;
					return $this->invocation($value, $factory, $factory->symbol, $type, $global_references, $declarations, $required_headers);
				}
			}
			if ($shared && $type instanceof type_exception) {
				$message = $this->value($value->arguments[0], $global_references, $declarations, $required_headers);
				return $type->factory->symbol . '(' . $message . ', ' . $this->exception_origin($value) . ')';
			}
			if ($shared) $declarations->type($type->name, $type);
			if ($value->arguments === [] && !$shared) return '{}';
			$record = $shared ? $type->payload : $type;
			$constructor = $record->constructor();
			$factory = $type->cpp_type() . ($shared ? '::make' : '');
			if ($shared && $record->exception_descendant()) {
				$factory = $type->cpp_type() . '::at{{' . $this->exception_origin($value) . '}}.make';
			}
			if ($value instanceof ast_new_expression && $value->parent instanceof ast_parameter_declaration) {
				// Only the factory call site constructs a default; explicit arguments bypass it.
				return $factory . '()';
			}
			if ($constructor === null) return $factory . '()';
			$this->collect_signature_types($constructor, $declarations);
			return $this->invocation($value, $constructor, $factory, $type,
				$global_references, $declarations, $required_headers);
		}
		if ($value instanceof ast_nullsafe_member) {
			$member = $value->operand;
			$receiver = $value->guarded_member->receiver;
			$owner = $receiver->type_def();
			$operand = $this->value($receiver, $global_references, $declarations, $required_headers);
			foreach ($value_type->conversion_headers($value->conversion) as $header) $required_headers[$header] = true;
			$test = $receiver->member_borrow?->lower_cpp_presence('owner') ?? $owner->lower_cpp_condition('owner');
			$result_type = $value_type->cpp_type();
			if (!$value->has_suffix() && $member instanceof ast_field_expression) {
				if ($value->enum_property !== null) {
					$type = $owner->payload_type;
					$helper = $type->helper_function($value->enum_property);
					$this->request_enum_helper($type, $value->enum_property);
					$required_headers[$helper->header] = true;
					$read = $helper->symbol . '(' . $owner->lower_cpp_extract('owner') . ')';
				} else {
					$receiver_type = $receiver->member_type();
					if ($receiver_type instanceof shared_record_type_definition) $declarations->syntax($receiver_type->payload->declaration->symbol_key(), $receiver_type->payload->declaration);
					$read = 'owner->' . Cpp_Identifier::source($member->field);
				}
				$present = $this->conversion($value_type, $value->conversion, $read, $member);
				return '([](const ' . $owner->cpp_type() . "& owner) -> $result_type { if ($test) return $present; return {}; }($operand))";
			}
			$before = $this->suspensions;
			$start = count($this->async_steps);
			if ($value->has_suffix() || $receiver->member_borrow !== null) {
				$outer_receiver = $this->guarded_receiver;
				$this->guarded_receiver = $receiver;
				try {
					$selected = $this->value($member, $global_references, $declarations, $required_headers, inside_scope: $value_type === type_void::instance());
				} finally {
					$this->guarded_receiver = $outer_receiver;
				}
			} else {
				$method = $member->implementation();
				$name = self::function_name($method);
				$declarations->syntax($name, $method);
				$selected = $this->invocation($member, $method, $name, $member->type_def(), $global_references, $declarations, $required_headers,
					selected_receiver: '*owner.operator->()');
			}
			$argument_steps = implode(' ', array_splice($this->async_steps, $start));
			if ($value_type === type_void::instance()) return "if (auto owner = $operand; $test) { $argument_steps $selected; }";
			$present = $this->conversion($value_type, $value->conversion, $selected, $member);
			if ($before === $this->suspensions) {
				return '([&](' . $owner->cpp_type() . " owner) -> $result_type { if ($test) { $argument_steps return $present; } return {}; }($operand))";
			}
			$result = $destination ?? new Cpp_Staged_Result($value_type, 'nullsafe_' . $value->start . '_' . $value->end);
			if ($destination === null) $this->async_steps[] = $result->declaration($required_headers);
			$this->async_steps[] = "{ auto owner = $operand; if ($test) { $argument_steps " . $result->initialize($present)
				. ' } else { ' . $result->initialize($result_type . '{}') . ' } }';
			if (!$value_type->cpp_trivial_value()) ++$this->async_owned_steps;
			return $destination === null ? $result->operand() : '';
		}
		if ($value instanceof ast_field_expression) {
			if ($value->is_dynamic_key()) {
				$receiver = $this->value($value->receiver, $global_references, $declarations, $required_headers);
				return '(' . $receiver . ').source_read(' . self::dynamic_field_key($value->field) . ')';
			}
			if ($value_type instanceof fixed_array_type) {
				$steps = [];
				return $this->retained_place($value, $global_references, $declarations, $required_headers, $steps, full_expression: true);
			}
			if ($value->receiver instanceof ast_name_expression && $value->receiver->member_type() instanceof shared_record_type_definition
				&& ($local = $value->receiver->local_binding()) !== null && $local->type_def() instanceof class_union_type_definition) {
				$pointer = $this->union_pointer($value->receiver, $local, $declarations);
				if ($pointer !== null) return $pointer . '->' . Cpp_Identifier::source($value->field);
			}
			$receiver = $this->member_operand($value->receiver, $global_references, $declarations, $required_headers);
			if ($value->receiver->member_type() instanceof runtime_handle_type) {
				$property = runtime_functions::resolve($value->source()->flavor->name . ':property:' . $value->receiver->member_type()->name . ':' . $value->field);
				if ($property instanceof runtime_function) {
					$required_headers[$property->header] = true;
					return $property->symbol . '(' . $receiver . ')';
				}
			}
			$access = $value->receiver->member_type() instanceof shared_record_type_definition ? '->' : '.';
			return '(' . $receiver . ')' . $access . Cpp_Identifier::source($value->field)
				. ($value->receiver->member_type() instanceof runtime_field_getters ? '()' : '');
		}
		if (($value instanceof ast_collection_expression || $value instanceof ast_keyed_collection_expression) && $value->record_call !== null) {
			$record = $value_type instanceof shared_record_type_definition ? $value_type->payload : $value_type;
			if ($value_type instanceof shared_record_type_definition) $declarations->type($value_type->name, $value_type);
			$declarations->syntax($record->declaration->symbol_key(), $record->declaration);
			$constructor = $record->constructor();
			$name = $value_type->cpp_type();
			if ($constructor !== null) {
				$this->collect_signature_types($constructor, $declarations);
				if ($value_type instanceof shared_record_type_definition) $name .= '::make';
			} else {
				$name = $value_type instanceof shared_record_type_definition && $this->source_owner($record)
					? $record->cpp_type() . '::scpp_escape_make_data' : $name . '::scpp_escape_from_data';
			}
			return $this->invocation($value->record_call, $constructor ?? $record->declaration->data_constructor, $name, $value_type,
				$global_references, $declarations, $required_headers);
		}
		if (($value instanceof ast_collection_expression || $value instanceof ast_keyed_collection_expression)
			&& !($value instanceof ast_tuple_expression) && $value_type instanceof boxed_type_definition && $value->source()->flavor === flavor::python) {
			$list = $value instanceof ast_collection_expression;
			$factory = $value_type->cpp_type() . ($list ? '::python_list()' : '::container()');
			$items = $list ? $value->elements : $value->entries;
			if ($items === []) return $factory;
			$box = $value->suspends ? 'boxed_' . $value->start . '_' . $value->end : 'boxed';
			$code = "auto $box = $factory; ";
			if ($value->suspends) $this->async_steps[] = $code;
			foreach ($items as $i => $item) {
				$operand = $list ? $item : $item->value;
				$conversion = $list ? $value->element_conversion($i) : $item->conversion;
				foreach ($value_type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
				$steps = [];
				if (!$list) {
					$staged = $this->staged_operand($item->key, $global_references, $declarations, $required_headers);
					$key = $staged->expression;
					$steps = $staged->prerequisites;
					$key = $item->key->type_def()->lower_cpp_exact_argument($item->key, value_conversion::identity, $key);
					$steps[] = "const auto key = $key;";
				}
				$staged = $this->staged_operand($operand, $global_references, $declarations, $required_headers);
				$input = $staged->expression;
				array_push($steps, ...$staged->prerequisites);
				$input = $value_type->lower_cpp_exact_argument($operand, $conversion, $input, $this->inline_adapters);
				$steps[] = $list ? "$box.append($input);" : "$box.set(key, $input);";
				$entry = '{ ' . implode(' ', $steps) . ' } ';
				if ($value->suspends) $this->async_steps[] = $entry;
				else $code .= $entry;
			}
			if ($value->suspends) {
				++$this->async_owned_steps;
				return 'static_cast<' . $value_type->cpp_type() . "&&>($box)";
			}
			return '([&]() { ' . $code . 'return boxed; }())';
		}
		if (($value instanceof ast_keyed_collection_expression || $value instanceof ast_collection_expression) && $value->suspends) {
			return $this->suspending_collection($value, $global_references, $declarations, $required_headers);
		}
		if ($value instanceof ast_keyed_collection_expression) {
			$type = $value->type_def();
			if ($value->entries === []) return $type->lower_cpp_empty();
			/** @var type_definition&keyed_initializer_type $type */
			$elements = [];
			foreach ($value->entries as $entry) {
				$key = $this->value($entry->key, $global_references, $declarations, $required_headers);
				$operand = $this->value($entry->value, $global_references, $declarations, $required_headers);
				$conversion = $entry->conversion ?? throw new \LogicException('Unprepared keyed entry');
				foreach ($type->write_type()->conversion_headers($conversion) as $header) $required_headers[$header] = true;
				$elements[] = '{' . $type->lower_cpp_key($entry->key, $key) . ', '
					. $type->write_type()->lower_cpp_exact_argument($entry->value, $conversion, $operand, $this->inline_adapters) . '}';
			}
			return Cpp_List_Initialization::expression($type->keyed_initialization(), $elements, !($value->parent instanceof ast_literal_declaration || $value->parent instanceof ast_instance_field));
		}
		if ($value instanceof ast_collection_expression) {
			/** @var indexed_collection_type $type */
			$type = $value->type_def();
			if ($value->elements === []) return $value instanceof ast_tuple_expression ? $type->cpp_type() . '::from_tuple(nullptr, 0)' : $type->lower_cpp_empty();
			if ($type instanceof fixed_array_type) {
				$items = [];
				foreach ($value->elements as $i => $element) {
					$operand = $this->value($element, $global_references, $declarations, $required_headers);
					$conversion = $value->element_conversion($i);
					foreach ($type->element->conversion_headers($conversion) as $header) $required_headers[$header] = true;
					$items[] = $type->element instanceof fixed_array_type ? $operand
						: $type->element->lower_cpp_exact_argument($element, $conversion, $operand, $this->inline_adapters);
				}
				return '{' . implode(', ', $items) . '}';
			}
			if (!($type instanceof sequence_initializer_type)) throw new \LogicException('Unprepared sequence initializer');
			if ($type instanceof application_collection_type) $this->concrete_collections->request($type);
			$binding = $value instanceof ast_tuple_expression ? $type->tuple_initialization() : $type->list_initialization();
			$elements = [];
			$capture_locals = !($value->parent instanceof ast_literal_declaration || $value->parent instanceof ast_instance_field);
			$capture = $capture_locals ? '[&]' : '[]';
			$code = $binding === null ? $capture . '() { ' . $type->cpp_type() . ' sequence = ' . $type->lower_cpp_empty() . '; ' : '';
			foreach ($value->elements as $position => $element) {
				$operand = $this->value($element, $global_references, $declarations, $required_headers);
				$conversion = $value->element_conversion($position);
				foreach ($type->write_type()->conversion_headers($conversion) as $header) $required_headers[$header] = true;
				if ($binding !== null) {
					$elements[] = $type->write_type()->lower_cpp_exact_argument($element, $conversion, $operand, $this->inline_adapters);
				} else $code .= $type->lower_cpp_sequence_append($element, $conversion, 'sequence', $operand, $this->inline_adapters) . '; ';
			}
			return $binding !== null ? Cpp_List_Initialization::expression($binding, $elements, $capture_locals) : $code . 'return sequence; }()';
		}
		if ($value instanceof ast_index_expression) {
			/** @var index_read_type $type */
			$type = $value->receiver->type_def();
			$field = $value->receiver;
			if ($this->byte_view !== null && $field instanceof ast_field_expression
				&& $field->field === $this->byte_view->field && $field->receiver instanceof ast_name_expression
				&& $field->receiver->refers_to($this->byte_view->receiver->local_def())) {
				return 'scpp_byte_view.read(' . $this->value($value->index, $global_references, $declarations, $required_headers) . ')';
			}
			$before = $this->suspensions;
			$index = $this->staged_operand($value->index, $global_references, $declarations, $required_headers);
			if ($before !== $this->suspensions) {
				$steps = [];
				$receiver = 'indexed_receiver_' . $value->start . '_' . $value->end;
				$place = $this->retained_place($field, $global_references, $declarations, $required_headers, $steps, owner_name: $receiver . '_owner');
				$snapshot = $value->source()->flavor === flavor::python && $type instanceof python_snapshot_index_read_type;
				$steps[] = ($snapshot ? 'const auto ' : 'auto&& ') . $receiver . ' = ' . $place . ';';
				array_push($this->async_steps, ...$steps, ...$index->prerequisites);
			} else {
				$base = $field;
				while ($base instanceof ast_field_expression && $base->member_borrow === null) $base = $base->receiver;
				$steps = [];
				// A key can replace the last shared owner of a selected field inside the guard.
				$guarded_field = $this->guarded_receiver !== null && $field instanceof ast_field_expression
					&& $field->receiver !== $this->guarded_receiver && $value->in_nullsafe_index_run();
				$receiver = ($guarded_field || $base->member_borrow !== null || ($value->coalescing_lookup !== null && $field instanceof ast_field_expression)) && !$value->index->is_effect_free_literal()
					? $this->retained_place($field, $global_references, $declarations, $required_headers, $steps, full_expression: true)
					: $this->value($field, $global_references, $declarations, $required_headers);
			}
			if ($value->coalescing_lookup !== null) {
				return $value->coalescing_lookup->lower_cpp_coalescing_lookup($value->index, $receiver, $index->expression);
			}
			return $type->lower_cpp_index($value->index, $receiver, $index->expression);
		}
		if ($value instanceof ast_interpolated_string) {
			$type = $value->type_def();
			$code = '';
			foreach ($value->parts as $part) {
				$operand = $this->interpolation_part($part, $type, $global_references, $declarations, $required_headers);
				if ($code === '') {
					if (count($value->parts) === 1) {
						return $type->cpp_type() . '(' . $operand . ')';
					}
					$code = '([&]() { ' . $type->cpp_type() . ' result = ' . $operand . ';';
				}
				else {
					$code .= ' result.append(' . $operand . ');';
				}
			}
			return $code . ' return result; }())';
		}
		if ($value instanceof ast_cast_expression) {
			$type = $value->type_def();
			$conversion = $value->conversion();
			$operand_safe = false;
			$operand = $this->value_with_order($value->operand, $global_references, $declarations, $required_headers, $operand_safe);
			foreach (array_merge($type->cpp_headers(), $value->operand->type_def()->cpp_headers(),
				$type->conversion_headers($conversion)) as $header) {
				$required_headers[$header] = true;
			}
			if ($conversion === value_conversion::stringable_text) return $this->formatted_text($value->text_formatter, $value->operand, $operand, $required_headers);
			$reorderable = $operand_safe && $type->cpp_trivial_value() && ($conversion === value_conversion::identity);
			return '(' . $this->conversion($type, $conversion, $operand, $value->operand) . ')';
		}
		if ($value instanceof ast_unary_expression) {
			$operand_safe = false;
			$operand = $this->value_with_order($value->operand, $global_references, $declarations, $required_headers, $operand_safe);
			$type = $value->operand->value_type();
			if ($value->operand->type_def() instanceof carrier_type_definition) {
				$operand = $value->operand->type_def()->lower_cpp_extract($operand);
				$operand_safe = false;
			}
			$reorderable = $operand_safe && $type->cpp_unary_reorderable($value->operator);
			return $type->lower_cpp_unary($value->operator, $operand);
		}
		if ($value instanceof ast_isset_expression) {
			if (($entry = $value->indexed_entry) !== null) {
				$provider = $entry->receiver->type_def();
				$provider->require_entry_probe($this->concrete_collections, $required_headers);
				$receiver = $this->value($entry->receiver, $global_references, $declarations, $required_headers);
				$key = $this->value($entry->index, $global_references, $declarations, $required_headers);
				$key = $provider->lower_cpp_key($entry->index, $key);
				return '::scpp::php::isset(' . $receiver . ', ' . $key . ')';
			}
			if ($value->operand instanceof ast_index_expression && $value->operand->type_def() instanceof owned_callable_type) {
				return $this->indexed_callable_presence($value, $global_references, $declarations, $required_headers);
			}
			/** @var presence_test_type $type */
			$type = $value->operand->type_def();
			return $type->lower_cpp_presence($this->value($value->operand, $global_references, $declarations, $required_headers));
		}
		if ($value instanceof ast_not_expression) {
			$expression = '!' . $this->condition($value->operand, $global_references, $declarations, $required_headers);
			return $logical_root ? $expression : '(' . $expression . ')';
		}
		if ($value instanceof ast_comparison_chain) {
			$steps = '';
			$result = 'chain_result_' . $value->start . '_' . $value->end;
			$middle = $this->chain_operand($value->links[0]->left, 0, $steps, $global_references, $declarations, $required_headers);
			$last = array_key_last($value->links);
			foreach ($value->links as $index => $link) {
				$left = $middle;
				$membership = $link->operator->membership();
				$middle = !$value->suspends && $membership && $index === $last
					? $this->value($link->right, $global_references, $declarations, $required_headers)
					: $this->chain_operand($link->right, $index + 1, $steps, $global_references, $declarations, $required_headers);
				$right = $middle;
				if ($membership) {
					$test = $this->membership_test($link, $left, $right, $required_headers, true);
				} else {
					$this->binary_operands($link, $left, $right, $required_headers);
					$test = $link->execution_type()->lower_prepared_binary($link, $left, $right);
				}
				if ($value->suspends) {
					$steps .= "$result = $test; ";
					if ($index !== $last) $steps .= "if (!$result) break; ";
					continue;
				}
				$steps .= $index === $last ? 'return ' . $test . ';' : 'if (!(' . $test . ')) return false; ';
			}
			if ($value->suspends) {
				$this->async_steps[] = "bool $result; do { $steps } while (false);";
				return $result;
			}
			return '([&]() -> bool { ' . $steps . ' }())';
		}
		if ($value instanceof ast_key_comparison && $value->tests_key()) {
			$index = $value->left;
			$receiver = $this->value($index->receiver, $global_references, $declarations, $required_headers);
			$key_safe = false;
			$key = $this->value_with_order($index->index, $global_references, $declarations, $required_headers, $key_safe);
			$type = $index->receiver->type_def();
			// Capture the boxed value before a key call can replace its source storage.
			if (!$key_safe) $receiver = $type->cpp_type() . '(' . $receiver . ')';
			$test = $type->lower_cpp_key_presence($receiver, $key);
			return $value->operator === binary_operator::identical ? '(!' . $test . ')' : $test;
		}
		if ($value instanceof ast_binary_expression) {
			if ($value->operator === binary_operator::coalesce) {
				$left_type = $value->left->type_def();
				$before = $this->suspensions;
				$start = count($this->async_steps);
				$steps = [];
				if ($value->left instanceof ast_call_expression && ($lookup = $value->left->runtime_binding()) instanceof position_lookup_function) {
					$setup = new cpp_statement_setup();
					$slot = $this->invocation($value->left, $lookup, $lookup::SLOT, $value_type,
						$global_references, $declarations, $required_headers, statement_setup: $setup);
					$steps = $setup->steps;
					$required_headers[$lookup->header] = true;
					$steps[] = 'const auto position = ' . $slot . ';';
					$presence = 'position != UINT32_MAX';
					$present = 'position';
				} elseif ($value->left instanceof ast_index_expression && $value->left->coalescing_lookup !== null) {
					$lookup = $this->value($value->left, $global_references, $declarations, $required_headers);
					$steps[] = 'auto entry = ' . $lookup . ';';
					$presence = 'entry.found';
					$required_headers['utility'] = true;
					$present = 'std::move(entry.value)';
					if ($left_type instanceof carrier_type_definition && $left_type->supports_coalescing()) {
						$presence .= ' && ' . $left_type->lower_cpp_presence('entry.value');
						$present = $left_type->lower_cpp_extract('entry.value');
					} elseif ($left_type instanceof shared_record_type_definition) {
						$presence .= ' && ' . $left_type->lower_cpp_condition('entry.value');
					}
				} elseif ($left_type instanceof shared_record_type_definition) {
					$left = $this->value($value->left, $global_references, $declarations, $required_headers);
					$steps[] = 'auto coalesce_value = ' . $left . ';';
					$presence = $left_type->lower_cpp_condition('coalesce_value');
					$present = 'coalesce_value';
				} else {
					$left = $this->retained_place($value->left, $global_references, $declarations, $required_headers, $steps);
					$steps[] = 'const auto& coalesce_value = ' . $left . ';';
					$presence = $left_type->lower_cpp_presence('coalesce_value');
					$present = $left_type->lower_cpp_extract('coalesce_value');
				}
				$steps = [...array_splice($this->async_steps, $start), ...$steps];
				$throws = $value->right instanceof ast_throw_expression;
				$fallback = $throws ? $this->throw_call($value->right, $global_references, $declarations, $required_headers)
					: $this->value($value->right, $global_references, $declarations, $required_headers, inside_scope: true);
				if ($left_type instanceof carrier_type_definition && $left_type->supports_coalescing() && !$throws && $value->right->type_def() === $left_type) {
					$required_headers['stdexcept'] = true;
					$fallback = '([](const auto& backup) { if (!' . $left_type->lower_cpp_presence('backup')
						. ') throw std::domain_error("coalesce_selected_branch_has_no_usable_value_domain"); return '
						. $left_type->lower_cpp_extract('backup') . '; }(' . $fallback . '))';
				}
				if ($before === $this->suspensions) {
					return '([&]() -> ' . $this->signature_type($value_type, false) . ' { ' . implode(' ', $steps)
						. " if ($presence) { return $present; } " . ($throws ? '' : 'return ') . $fallback . '; }())';
				}
				$absent = array_splice($this->async_steps, $start);
				$result = $destination ?? new Cpp_Staged_Result($value_type, 'coalesced_' . $value->start . '_' . $value->end);
				if ($destination === null) $this->async_steps[] = $result->declaration($required_headers);
				$absent[] = $throws ? $fallback . ';' : $result->initialize($fallback);
				$steps[] = "if ($presence) { " . $result->initialize($present) . ' } else { ' . implode(' ', $absent) . ' }';
				$this->async_steps[] = '{ ' . implode(' ', $steps) . ' }';
				if (!$value_type->cpp_trivial_value()) ++$this->async_owned_steps;
				return $destination === null ? $result->operand() : '';
			}
			$before = $this->suspensions;
			if ($value->operator->logical()) {
				$left = $this->condition($value->left, $global_references, $declarations, $required_headers);
				if ($this->async_body) {
					$staged = $this->staged_operand($value->right, $global_references, $declarations, $required_headers, condition: true);
					$right = $staged->expression;
					if ($before !== $this->suspensions && (!$value->operator->lazy() || $staged->prerequisites !== [])) {
						$temp = 'logical_' . $value->start . '_' . $value->end;
						$this->async_steps[] = "bool $temp = $left;";
						if ($value->operator->lazy()) {
							$guard = $value->operator === binary_operator::logical_and ? $temp : '!' . $temp;
							$this->async_steps[] = "if ($guard) { " . implode(' ', $staged->prerequisites) . " $temp = $right; }";
							return $temp;
						}
						array_push($this->async_steps, ...$staged->prerequisites);
						return "($temp != ($right))";
					}
				} else $right = $this->condition($value->right, $global_references, $declarations, $required_headers);
				if (!$value->operator->lazy()) {
					if ($value->left instanceof ast_name_expression && $value->right instanceof ast_name_expression
						&& $value->left->local_binding() !== null && $value->right->local_binding() !== null
						&& $value->left->type_def() === type_bool::instance() && $value->right->type_def() === type_bool::instance()
						&& $left !== $right) {
						return '(' . $left . ' != ' . $right . ')';
					}
					return '([&]() -> bool { const bool logical_left = ' . $left
						. '; const bool logical_right = ' . $right . '; return logical_left != logical_right; }())';
				}
				$expression = $left . ($value->operator === binary_operator::logical_and ? ' && ' : ' || ') . $right;
				return $logical_root ? $expression : '(' . $expression . ')';
			}
			$type = $value->execution_type();
			$left_safe = false;
			$right_safe = false;
			$left = $this->value_with_order($value->left, $global_references, $declarations, $required_headers, $left_safe);
			$right_start = count($this->async_steps);
			$right = $this->value_with_order($value->right, $global_references, $declarations, $required_headers, $right_safe);
			if ($value->operator->membership() && $before === $this->suspensions) {
				return $this->membership_test($value, $left, $right, $required_headers, false);
			}
			$this->binary_operands($value, $left, $right, $required_headers);
			if ($before !== $this->suspensions) {
				$rhs = array_splice($this->async_steps, $right_start);
				if (!$value->left->type_def()->cpp_trivial_value() || !$value->right->type_def()->cpp_trivial_value()
					|| !$type->cpp_trivial_value()) ++$this->async_owned_steps;
				$prefix = 'operand_' . $value->start . '_' . $value->end;
				$this->async_steps[] = "[[maybe_unused]] const auto {$prefix}_left = $left;";
				array_push($this->async_steps, ...$rhs);
				$this->async_steps[] = "[[maybe_unused]] const auto {$prefix}_right = $right;";
				if ($value->operator->membership()) return $this->membership_test($value, $prefix . '_left', $prefix . '_right', $required_headers, true);
				return $type->lower_prepared_binary($value, $prefix . '_left', $prefix . '_right', $typed_initializer, $bare_comparison);
			}
			$same_spelling = $left === $right;
			$operands_safe = $left_safe && $right_safe;
			$native = $type->cpp_binary_reorderable($value->operator, $same_spelling);
			$reorderable = $operands_safe && $native;
			// A plain scalar local read has no effects for the checked field access to observe.
			$scalar_field_peer = $value->left::class === ast_field_expression::class
				&& $value->left->receiver instanceof ast_name_expression
				&& $value->left->receiver->local_binding() !== null
				&& $value->left->receiver->member_type() instanceof shared_record_type_definition
				&& self::plain_local_read($value->right) && $value->left->type_def() === $value->right->type_def()
				&& $value->left->type_def()->cpp_trivial_value() && $value_type === type_bool::instance();
			$literal_peer = $value->left instanceof ast_integer_expression || $value->right instanceof ast_integer_expression;
			// Direct spelling does not make a checked result reorderable in its parent.
			if ($reorderable || $type->cpp_value_helper($value->operator) || ($value->left_conversion === value_conversion::identity
				&& $value->right_conversion === value_conversion::identity
				&& ((($literal_peer || $scalar_field_peer) && $native)
					|| ($scalar_field_peer && ($value->operator === binary_operator::identical || $value->operator === binary_operator::not_identical)
						&& $type->cpp_binary_reorderable(binary_operator::equal)) || $type->cpp_direct_binary($value, $operands_safe, $same_spelling)))) {
				return $type->lower_prepared_binary($value, $left, $right, $typed_initializer, $bare_comparison);
			}
			// Snapshot before RHS effects, including writes through reference parameters. Nested lambdas own their names.
			return '([&]() -> ' . $value->type_def()->cpp_type() . ' { const auto binary_left = ' . $left
				. '; const auto binary_right = ' . $right . '; return '
				. $type->lower_prepared_binary($value, 'binary_left', 'binary_right', $typed_initializer) . '; }())';
		}
		if ($value instanceof ast_lambda_expression) {
			$reorderable = true;
			return $this->lambda($value, $global_references, $declarations, $required_headers);
		}
		if ($value instanceof ast_callable_reference) {
			$function = $value->implementation();
			$name = self::function_name($function);
			$declarations->syntax($name, $function);
			$reorderable = true;
			return '&' . $name;
		}
		if ($value instanceof ast_call_expression) {
			if ($value->qualifier === call_qualifier::stored_value) {
				$target = $value->receiver;
				$signature = $target->type_def()->signature;
				$this->callable_dependencies($signature, $declarations);
				$operand = $this->value($target, $global_references, $declarations, $required_headers);
				$call = $this->invocation($value, $signature, $operand, $value->type_def(), $global_references, $declarations, $required_headers);
				return $signature->reference_origin !== null && !$borrow_result ? 'static_cast<' . $value->type_def()->cpp_type() . '>(' . $call . ')' : $call;
			}
			$callback = $value->callable_binding();
			if ($callback !== null) {
				$type = $callback->type_def();
				if ($type instanceof callback_view_type) return $type->lower_cpp_invoke($this->name($callback));
				$target = $type instanceof lambda_type_definition ? $callback->initializer : ($type instanceof owned_callable_type ? $type->signature : $type);
				$call = $this->invocation($value, $target, $this->name($callback), $value->type_def(), $global_references, $declarations, $required_headers, statement_setup: $statement_setup);
				$reference = $target instanceof ast_lambda_expression ? $target->returns_reference : $target->reference_origin !== null;
				return $reference && !$borrow_result
					? 'static_cast<' . $value->type_def()->cpp_type() . '>(' . $call . ')' : $call;
			}
			if ($value->mt_operation === 'mt_join') return $this->joined_batch($value, $global_references, $declarations, $required_headers);
			if ($value->cardinality !== null) {
				$receiver = $value->arguments[0];
				/** @var counted_collection_type $type */
				$type = $receiver->type_def();
				return $type->lower_cpp_cardinality($value->cardinality,
					$this->value($receiver, $global_references, $declarations, $required_headers));
			}
			$function = $value->implementation();
			if ($function instanceof runtime_function) {
				if ($value_type instanceof application_collection_type) $this->concrete_collections->request($value_type);
				if ($function instanceof record_decode_function || $function instanceof record_encode_function) {
					$target = $function->target;
					$declarations->syntax($target->declaration->symbol_key(), $target->declaration);
					$owner = $function instanceof record_encode_function ? $function->parameters[0] : $target->default_type();
					if ($owner instanceof shared_record_type_definition) $declarations->type($owner->name, $owner);
				}
				if ($function instanceof dump_function) {
					$type = $function->parameters[0];
					foreach ($type->cpp_headers() as $header) $required_headers[$header] = true;
					$required_headers[$function->header] = true;
					$arg = $this->value($value->arguments[0], $global_references, $declarations, $required_headers);
					$walk = $this->encode_value($type, 'item', $declarations);
					return "::scpp::dump_value($arg, +[](const " . $type->cpp_type() . "& item, ::scpp::Encoder& out) { $walk })";
				}
				if ($function instanceof prepared_kind_predicate) {
					$arg = $this->value($value->arguments[0], $global_references, $declarations, $required_headers);
					if ($function->answer !== null) return '(static_cast<void>(' . $arg . '), ' . ($function->answer ? 'true' : 'false') . ')';
					$provider = $function->parameters[0];
					foreach ($provider->cpp_headers() as $header) $required_headers[$header] = true;
					return $provider->lower_cpp_kind_test($arg, $function->kind);
				}
				if ($function instanceof collection_membership_function) {
					[$needle, $source] = $value->arguments;
					$element = $needle->type_def();
					$type = $source->type_def();
					$args = [];
					$steps = [];
					foreach ($value->arguments as $arg) {
						$args[] = $arg === $source
							? $this->retained_place($arg, $global_references, $declarations, $required_headers, $steps, full_expression: true)
							: $this->value($arg, $global_references, $declarations, $required_headers);
					}
					foreach ($element->binary_headers(binary_operator::equal) as $header) $required_headers[$header] = true;
					$item = $type->iteration_output_type();
					$cursor = $type->lower_cpp_value_cursor('source');
					$required_headers[$function->header] = true;
					$match = $element->lower_cpp_binary(binary_operator::equal, 'needle', $item === null ? 'item' : 'item.value', $element);
					$params = 'const auto& needle, const auto& source' . (count($args) === 3 ? ', bool' : '');
					return '[](' . $params . ') { return ' . $function->symbol . '<' . ($item ?? $element->cpp_type())
						. ">($cursor, [&](const auto& item) { return $match; }); }(" . implode(', ', $args) . ')';
				}
				if ($function instanceof collection_transform_function) {
					return $this->collection_transform($value, $function, $global_references, $declarations, $required_headers);
				}
				$use = match ($function->name()) {
					'enum_from_value' => dependency_use::enum_from_value,
					'enum_try_from_value' => dependency_use::enum_try_from_value,
					'enum_name' => dependency_use::enum_name,
					'enum_value' => dependency_use::enum_value,
					default => null,
				};
				if ($use !== null) {
					$type = match ($use) {
						dependency_use::enum_from_value => $value_type,
						dependency_use::enum_try_from_value => $value_type->payload_type,
						default => $value->arguments[0]->type_def(),
					};
					$this->request_enum_helper($type, $use);
				}
				$required_headers[$function->header] = true;
				$symbol = $function->symbol;
				if ($function->adapter_flavor !== null) {
					// A contributed body can use a different flavor from its C++ translation unit.
					$foreign = $function->adapter_flavor !== $value->root()->tokens->source->flavor->value;
					if (!$foreign) $this->adapter_flavor = $function->adapter_flavor;
					$short = substr($symbol, strrpos($symbol, '::') + 2);
					// Generated app declarations and locals are encoded. A namespace component can still hide the spelling.
					$symbol = $foreign || $this->qualified_adapters || in_array($short, explode('::', $this->root), true) ? '::' . $symbol : $short;
				}
				if ($function->type_qualified && $function === type_registry::exception()?->factory) {
					$argument = $value->arguments[0];
					$message = $this->value($argument, $global_references, $declarations, $required_headers);
					$type = $function->parameters[0];
					$conversion = $value->conversion(0);
					foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
					$message = $this->conversion($type, $conversion, $message, $argument);
					return $symbol . '(' . $message . ', ' . $this->exception_origin($value) . ')';
				}
				$borrow_receiver = $value->receiver?->member_borrow !== null;
				// Slot binding only takes addresses after the format. A literal format can share the call expression with the pin.
				$inline_pin = $borrow_receiver && $function instanceof borrowed_slot_function && $value->arguments[0] instanceof ast_string_expression;
				$stage_receiver = $borrow_receiver && !$inline_pin && $value->has_nonliteral_arguments();
				if ($stage_receiver || $value->suspending_operands || $value instanceof ast_named_call
					|| ($function->receiver_method && $value->has_runtime_conversions())) {
					return $this->invocation($value, $function, $symbol, $function->return_type_def(), $global_references, $declarations, $required_headers, statement_setup: $statement_setup);
				}
				$operands = $value->runtime_operands();
				if ($function->receiver_method) {
					$arguments = [];
					$direct = true;
					foreach (array_slice($operands, 1) as $index => $argument) {
						$safe = false;
						$operand = $this->value_with_order($argument, $global_references, $declarations, $required_headers, $safe);
						$arguments[] = $function->parameters[$index + 1]->lower_cpp_exact_argument($argument, value_conversion::identity, $operand);
						$direct = $direct && ($safe || $argument instanceof ast_string_expression
							|| ($argument instanceof ast_name_expression && $argument->local_binding() !== null));
					}
					$steps = [];
					$receiver = $direct
						? $this->member_operand($operands[0], $global_references, $declarations, $required_headers)
						: $this->retained_place($operands[0], $global_references, $declarations, $required_headers, $steps);
					if ($steps !== []) {
						// Retain the selected shared allocation if argument evaluation can replace its owner.
						$steps[] = 'auto&& method_receiver = ' . $receiver . ';';
						$receiver = 'method_receiver';
					}
					$access = $function->parameters[0] instanceof type_exception
						&& $operands[0]->type_def() instanceof shared_record_type_definition ? '->' : '.';
					$call = '(' . $receiver . ')' . $access . $symbol . '(' . implode(', ', $arguments) . ')';
					return self::staged_call($call, $steps, '', $statement_setup);
				}
				if (count($operands) === 1 && !$function->overloaded_first) {
					$operand = $borrow_receiver ? $this->member_operand($operands[0], $global_references, $declarations, $required_headers)
						: $this->value($operands[0], $global_references, $declarations, $required_headers);
					$conversion = $value->conversion(0);
					if ($conversion !== value_conversion::identity) {
						$type = $function->parameters[0];
						foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
						$operand = $this->conversion($type, $conversion, $operand, $operands[0]);
					} elseif ($function->exact_arguments) {
						$operand = $function->parameters[0]->lower_cpp_exact_argument($operands[0], $conversion, $operand, $this->inline_adapters);
					}
					return $symbol . '(' . $operand . ')';
				}
				$arguments = [];
				$direct = true;
				$capture_indices = [];
				$inline_index = null;
				$records_before = $this->record_expressions;
				foreach ($operands as $index => $argument) {
					$operand_records_before = $this->record_expressions;
					$safe = false;
					if ($inline_pin && $index === 0) {
						$steps = [];
						$operand = $this->retained_place($argument, $global_references, $declarations, $required_headers, $steps, full_expression: true);
					} else {
						$operand = $borrow_receiver && $index === 0 ? $this->member_operand($argument, $global_references, $declarations, $required_headers)
							: $this->value_with_order($argument, $global_references, $declarations, $required_headers, $safe);
					}
					$conversion = $value->conversion($index);
					if ($conversion !== value_conversion::identity) {
						$type = $function->parameters[$index];
						foreach ($type->conversion_headers($conversion) as $header) $required_headers[$header] = true;
						$operand = $this->conversion($type, $conversion, $operand, $argument);
					} elseif ($function->exact_arguments) $operand = $function->parameters[$index]->lower_cpp_exact_argument($argument, value_conversion::identity, $operand, $this->inline_adapters);
					$arguments[] = $index === 0 && $function->overloaded_first
						? 'static_cast<' . $function->parameters[0]->cpp_type() . '>(' . $operand . ')' : $operand;
					// A borrowed local names its wrapper. Native code reads its storage after all operands run.
					if ($function->borrowed_local === $index && self::plain_local_read($argument, true) && $conversion === value_conversion::identity) continue;
					// A prepared writable reference names stable storage; binding it does not read its value.
					if (!$function->is_reference($index) && !self::inert_literal_argument(
						$argument, $function->parameters[$index], $conversion)) {
						$capture_indices[] = $index;
						// Only the last order-sensitive operand can execute after the earlier captures.
						$type = $function->parameters[$index];
						$can_bind = $type->cpp_trivial_value() || ($function->is_const_reference($index)
							&& $type instanceof type_string && $argument instanceof ast_call_expression);
						$inline_index = $can_bind && $this->record_expressions === $operand_records_before ? $index : null;
					}
					// Reading a local string or literal cannot mutate another argument.
					$direct = $direct && $conversion === value_conversion::identity && ($safe || $argument instanceof ast_string_expression
						|| ($argument instanceof ast_name_expression && $argument->local_binding() !== null));
				}
				$steps = [];
				$direct = $direct || (count($capture_indices) <= 1 && $this->record_expressions === $records_before);
				if (!$direct && count($arguments) > 1) {
					foreach ($capture_indices as $index) {
						if ($index === $inline_index) break;
						$operand = $arguments[$index];
						$arguments[$index] = 'argument_' . $this->call_token($value->start) . '_' . $index;
						$steps[] = 'const auto ' . $arguments[$index] . ' = ' . $operand . ';';
					}
				}
				if ($function->full_arity_argument !== null && count($arguments) === count($function->parameters)) {
					$arguments[] = $function->full_arity_argument;
				}
				$call = $function instanceof regex_callback_function
					? $this->inline_adapters->call($function->adapter(count($arguments)), $arguments)
					: $symbol . '(' . implode(', ', $arguments) . ')';
				return self::staged_call($call, $steps, '', $statement_setup);
			}
			$name = self::function_name($function);
			$declarations->syntax($name, $function);
			$result = $function->return_type_def();
			if ($value instanceof ast_file_call && $value->once) {
				// Keep every operand, including a suspension, inside the once guard.
				$before = count($this->async_steps);
				$setup = new cpp_statement_setup();
				$call = $this->invocation($value, $function, $name, $result, $global_references, $declarations, $required_headers, statement_setup: $setup);
				$steps = array_merge(array_splice($this->async_steps, $before), $setup->steps);
				$field = 'file_invocation::current->' . substr($function->short_name, 1);
				$guard = "if ($field != 2) { file_attempt attempt($field); " . implode(' ', $steps) . " $call; attempt.complete(); }";
				if ($value->suspending_operands) {
					$this->async_steps[] = $guard;
					return '(void)0';
				}
				if ($statement_setup !== null) {
					$statement_setup->steps[] = $guard;
					return '(void)0';
				}
				return '([&]() { ' . $guard . ' }())';
			}
			// For a complete two-argument call the prepared slots form their own inverse.
			$reversed = count($value->arguments) === 2 && count($function->parameters) === 2 && ($value->named->slots[0] ?? 0) === 1;
			$argument = $value->arguments[$reversed ? 1 : 0] ?? null;
			if (self::plain_local_read($argument, collection_operand: true)
				&& ($input = $function->private_reader_input()) !== null && $argument->type_def() === $input->type_def()) {
				if (count($function->parameters) === 1) {
					$name = self::reader_name($function);
				} else {
					$position = $reversed ? 0 : 1;
					$parameter = $function->parameters[1];
					$key = $value->arguments[$position] ?? $parameter->effective_default();
					$conversion = isset($value->arguments[$position]) ? $value->conversion($position) : $parameter->default_conversion();
					if ($conversion === value_conversion::identity && $key->type_def() === $parameter->type_def()
						&& ($key->is_effect_free_literal() || self::plain_local_read($key))) {
						// Both operands are inert. Binding the collection directly avoids a by-value staging temporary.
						return self::reader_name($function) . '(' . $this->name($argument->local_def()) . ', '
							. $this->value($key, $global_references, $declarations, $required_headers) . ')';
					}
				}
			}
			// The value read through a returned reference follows argument cleanup.
			if ($function->returns_reference) $statement_setup = null;
			$call = $this->invocation($value, $function, $name, $result, $global_references, $declarations, $required_headers, statement_setup: $statement_setup);
			return $function->returns_reference && !$borrow_result ? 'static_cast<' . $result->cpp_type() . '>(' . $call . ')' : $call;
		}
		if (($value instanceof ast_integer_expression) || ($value instanceof ast_float_expression)
			|| ($value instanceof ast_keyword_expression) || ($value instanceof ast_string_expression)) {
			$reorderable = $value->type_def()->cpp_trivial_value();
			return $value->type_def()->lower_cpp_literal($value);
		}
		if ($value instanceof ast_name_expression) {
			$member = $this->name_value($value, $global_references, $declarations, $required_headers, $reorderable);
			if (!($value instanceof ast_qualified_data)) return $member;
			$reorderable = false;
			$steps = [];
			$before = $this->suspensions;
			$member = $this->qualified_operand($value->receiver, $member, $steps, $global_references, $declarations, $required_headers);
			if ($before !== $this->suspensions) {
				array_push($this->async_steps, ...$steps);
				return $member;
			}
			return $steps === [] ? $member : '([&]() -> decltype(auto) { ' . implode(' ', $steps) . ' return (' . $member . '); }())';
		}
		throw new \LogicException('Unhandled prepared value');
	}

	/**
	 * Emit the bound declaration independently of its written qualifier.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $required_headers
	 */
	private function name_value(ast_name_expression $value, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */,
		bool &$reorderable): string
	{
		$declaration = $value->declaration();
		$reorderable = $value->type_def()->cpp_trivial_value() && ast_writable_element::origin($value->local_binding()) === null;
		if ($declaration instanceof ast_enum_case) {
			return $declaration->parent->definition->cpp_case($declaration);
		}
		if ($declaration instanceof php_source_path) {
			$this->uses_source_path = true;
			$path = $value->source()->path;
			$root = $this->headers?->source_root;
			if (str_starts_with($path, '/')) {
				$path = $root ? Program_Loader::displacement($root, $path) : basename($path);
			}
			if ($declaration === php_source_path::directory) $path = dirname($path);
			return '::scpp::php::source_path(SCPP_SOURCE_ROOT_FROM_EXE "/" ' . Cpp_String_Literals::bytes($path) . ')';
		}
		if ($declaration instanceof runtime_integer_constant) {
			return $declaration->value . 'LL';
		}
		if ($declaration instanceof ast_member_table_constant) {
			$element = $declaration->type_def()->element;
			if ($element instanceof enum_type_definition) $declarations->syntax($element->declaration->symbol_key(), $element->declaration);
			$declarations->syntax($declaration->symbol_key(), $declaration);
			return 'scpp_table_' . self::qualified_name($declaration);
		}
		if ($declaration instanceof ast_computed_integer_constant) return self::integer_spelling($declaration->constant());
		if ($declaration instanceof ast_constant_declaration) {
			$type = $declaration->type_def();
			$conversion = $declaration->initialization();
			$reorderable = $reorderable && ($conversion === value_conversion::identity);
			$literal = $this->value($declaration->initializer, $global_references, $declarations, $required_headers);
			foreach (array_merge($type->cpp_headers(), $declaration->initializer->type_def()->cpp_headers(),
				$type->conversion_headers($conversion)) as $header) {
				$required_headers[$header] = true;
			}
			return $this->conversion($type, $conversion, $literal, $declaration->initializer);
		}
		if ($declaration instanceof ast_global_declaration) {
			$name = self::global_name($declaration);
			$global_references[$name] = $declaration;
			return '::' . ($this->root === '' ? '' : $this->root . '::') . $name;
		}
		$name = $this->name($declaration);
		$type = $declaration->type_def();
		if ($type instanceof class_union_type_definition && ($pointer = $this->union_pointer($value, $declaration, $declarations)) !== null) {
			return $this->inline_adapters->call(Cpp_Object_Access::guarded_owner($type->base, $value->type_def()), [$name, '*' . $pointer]);
		}
		if ($type instanceof shared_record_type_definition && ($guard = $value->guard()) !== null && $value->type_def() === $guard->target_type()) {
			return $this->inline_adapters->call(Cpp_Object_Access::guarded_owner($type, $value->type_def()), [$name, '*scpp_guard_' . $guard->start]);
		}
		if ($type instanceof intersection_type_definition && $value->type_def() !== $type) {
			if ($value->type_def() === $type->base) return $name . '.base';
			return $this->inline_adapters->call($type->project($type->capability, value_conversion::intersection_capability), [$name]);
		}
		return $name;
	}

	/** Project a prepared union read through the successful guard or its proven complement. @param cpp_declaration_requirements $declarations */
	private function union_pointer(ast_name_expression $value, ast_local_binding $local, cpp_declaration_requirements $declarations): ?string
	{
		if (($guard = $value->guard()) !== null) return 'scpp_guard_' . $guard->start;
		$arm = $value->type_def();
		if (!($arm instanceof shared_record_type_definition) || $arm === $local->type_def()->base) return null;
		$record = $arm->payload->declaration;
		$declarations->syntax($record->symbol_key(), $record);
		return 'static_cast<' . $arm->payload->cpp_type() . '*>(' . $this->name($local) . '.view)';
	}

	/**
	 * End an effectful qualifier's full expression before the selected read or call.
	 * @param string[] $steps
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function qualified_operand(ast_expression $receiver, string $operand, array &$steps /** list<string> */,
		array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations,
		array &$headers /** array<string,bool> */): string
	{
		$discard = $this->discard_qualifier($receiver, $globals, $declarations, $headers);
		if (($receiver instanceof ast_name_expression && !($receiver instanceof ast_qualified_data)) || $receiver instanceof ast_this_expression) {
			return '(' . $discard . ', ' . $operand . ')';
		}
		$steps[] = $discard . ';';
		return $operand;
	}

	/**
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function discard_qualifier(ast_expression $receiver, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		return 'static_cast<void>(' . $this->value($receiver, $globals, $declarations, $headers) . ')';
	}

	/** Probe each index once, evaluating later keys only inside successful outer lookups.
	 * @param ast_global_declaration[] $globals @param cpp_declaration_requirements $declarations @param bool[] $headers */
	private function indexed_callable_presence(ast_isset_expression $test, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$path = [];
		$base = $test->operand;
		while ($base instanceof ast_index_expression) {
			$path[] = $base;
			$base = $base->receiver;
		}
		$before = $this->suspensions;
		$steps = [];
		$prefix = 'probe_' . $test->start . '_';
		$place = $this->retained_place($base, $globals, $declarations, $headers, $steps, owner_name: $prefix . 'owner');
		$receiver = $prefix . 'base';
		$steps[] = 'const auto& ' . $receiver . ' = ' . $place . ';';
		$result = $prefix . 'present';
		$steps[] = 'bool ' . $result . ' = false;';
		foreach (array_reverse($path) as $i => $access) {
			$key = $this->staged_operand($access->index, $globals, $declarations, $headers);
			array_push($steps, ...$key->prerequisites);
			$index = $prefix . 'key_' . $i;
			$steps[] = 'const auto ' . $index . ' = ' . $access->receiver->type_def()->lower_cpp_key($access->index, $key->expression) . ';';
			$steps[] = 'if (' . $receiver . '.has(' . $index . ')) {';
			$read = $receiver . '.at(' . $index . ')';
			$receiver = $prefix . 'item_' . $i;
			if ($access === $test->operand) $steps[] = $result . ' = ' . $access->type_def()->lower_cpp_presence($read) . ';';
			else $steps[] = 'const auto& ' . $receiver . ' = ' . $read . ';';
		}
		$steps[] = str_repeat('}', count($path));
		if ($before !== $this->suspensions) {
			array_push($this->async_steps, ...$steps);
			return $result;
		}
		return '([&]() { ' . implode(' ', $steps) . ' return ' . $result . '; }())';
	}

	/** Emit a direct checked borrow at a source member access. @param bool[] $headers @param ast_global_declaration[] $globals @param cpp_declaration_requirements $declarations */
	private function member_operand(ast_expression $receiver, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$receiver_type = $receiver->member_type();
		if ($receiver_type instanceof shared_record_type_definition) {
			$payload = $receiver_type->payload->declaration;
			$declarations->syntax($payload->symbol_key(), $payload);
		}
		$raw = $this->value($receiver, $globals, $declarations, $headers, borrow_result: true);
		return $receiver->member_borrow?->lower_cpp_borrow($raw) ?? $raw;
	}

	/**
	 * Select a receiver or writable field and retain its nearest enclosing allocation across operand effects.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function retained_place(ast_expression $receiver, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		array &$steps /** list<string> */, string $owner_name = 'receiver_owner', bool $full_expression = false): string
	{
		$inline_storage = false;
		return $this->retained_place_with_storage($receiver, $globals, $declarations, $headers, $steps,
			$inline_storage, $owner_name, $full_expression);
	}

	/**
	 * Report whether the selected place can serve directly as a method receiver.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param string[] $steps
	 */
	private function retained_place_with_storage(ast_expression $receiver, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */,
		array &$steps /** list<string> */, bool &$inline_storage, string $owner_name = 'receiver_owner', bool $full_expression = false): string
	{
		if ($receiver instanceof ast_index_expression && $receiver->receiver->type_def() instanceof fixed_array_type) {
			// The checked index must be evaluated before later method arguments.
			$inline_storage = false;
			$type = $receiver->receiver->type_def();
			$place = $this->retained_place($receiver->receiver, $globals, $declarations, $headers, $steps, owner_name: $owner_name, full_expression: $full_expression);
			$key = $this->value($receiver->index, $globals, $declarations, $headers);
			return $type->lower_cpp_index($receiver->index, $place, $key);
		}
		$fields = [];
		$base = $receiver;
		while ($base instanceof ast_field_expression && $base->shares_receiver_storage()) {
			$fields[] = Cpp_Identifier::source($base->field);
			$base = $base->receiver;
		}
		// Inline fields share the storage duration of their root. A temporary record
		// still needs the named receiver binding for the non-const reference parameter.
		$inline_storage = $base->type_def() instanceof record_type_definition
			&& ($base instanceof ast_this_expression || ($base instanceof ast_name_expression
				&& $base->local_binding() !== null));
		if ($base->retain_member_borrow) {
			// Hold the selected storage through later operands, even if they replace its carrier.
			$raw = $this->value($base, $globals, $declarations, $headers, borrow_result: true);
			$pin = '(' . $raw . ').pin()';
			if (!$full_expression) {
				$steps[] = 'auto ' . $owner_name . '_guard = ' . $pin . ';';
				$pin = $owner_name . '_guard';
			}
			$operand = '(*' . $pin . ')';
		} else {
			$operand = $this->member_operand($base, $globals, $declarations, $headers);
		}
		if ($base->member_type() instanceof shared_record_type_definition) {
			$owner = $owner_name;
			if ($full_expression) {
				// Keep the payload alive through the final index or array copy in this expression.
				$owner = $base->member_type()->cpp_type() . '(' . $operand . ')';
			} else {
				$steps[] = 'auto ' . $owner_name . ' = ' . $operand . ';';
			}
			if ($fields === []) return '*' . $owner . '.operator->()';
			$operand = $owner . '->' . array_pop($fields);
		}
		foreach (array_reverse($fields) as $field) $operand .= '.' . $field;
		return $operand;
	}

	/**
	 * Emit one prepared source invocation with the ordinary conversion and left-to-right argument rules.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $required_headers
	 */
	private function invocation(ast_invocation_expression $value, ast_function_declaration|ast_lambda_expression|callback_type_definition|runtime_function|data_constructor_signature $function,
		string $name, type_definition $result, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */, ?string $native_result = null, ?cpp_statement_setup $statement_setup = null,
		?string $selected_receiver = null): string
	{
		$steps = [];
		$arguments = [];
		$callback = $function instanceof callback_type_definition;
		$runtime = $function instanceof runtime_function;
		$operands = $runtime && $value instanceof ast_call_expression ? $value->runtime_operands() : $value->arguments;
		$parameters = $callback ? $function->inputs : $function->parameters;
		$variadic = $callback ? $function->variadic_slot : ($runtime || $function instanceof data_constructor_signature ? null : $function->variadic_slot());
		// An unpacked operand already supplies the native by-value vector parameter.
		if ($value->unpacked ?? false) $variadic = null;
		$slots = $value->named->slots ?? null;
		$end = count($slots ?? $parameters);
		if ($runtime) $end = min($end, count($operands));
		if ($variadic !== null) {
			if ($slots === null) $end = $variadic;
			$last = $parameters[$variadic];
			$pack = $callback ? $last : $last->type_def();
		}
		$first = 0;
		$before = $this->suspensions;
		$suspending = $value instanceof ast_data_construction ? $value->parent->suspends : ($value instanceof ast_call_expression && $value->suspending_operands);
		// An immediately invoked result shares its factory's start token in the coroutine frame.
		$call_position = $this->call_token($value->start);
		if ($suspending) $call_position .= '_' . $this->call_token($value->end);
		$suffix = $suspending ? '_' . $call_position : '';
		$receiver_reorderable = true;
		$method = $runtime ? $function->receiver_method : $function instanceof ast_function_declaration && $value instanceof ast_call_expression && ($function->has_receiver() || $value->interface_dispatch) && !$function->is_constructor();
		if (!$runtime && $value instanceof ast_call_expression && $value->expression_qualified() && !$value->interface_dispatch) {
			$name = $this->qualified_operand($value->receiver, $name, $steps, $global_references, $declarations, $required_headers);
		}
		if ($callback && $value->qualifier === call_qualifier::stored_value) {
			$selected = 'selected_callable_' . $call_position;
			$steps[] = 'const auto ' . $selected . ' = ' . $name . ';';
			$name = $selected;
		} elseif ($callback && $value->callable_binding()->type_def() instanceof owned_callable_type) {
			foreach ($operands as $index => $argument) {
				if ($argument instanceof ast_name_expression) continue;
				$input = $index < $end ? $parameters[$index] : $pack->write_type();
				if (self::inert_literal_argument($argument, $input, $value->conversion($index))) continue;
				// An argument can replace the slot through a closure that borrows it.
				$selected = 'selected_callable_' . $call_position;
				$steps[] = 'const auto ' . $selected . ' = ' . $name . ';';
				$name = $selected;
				break;
			}
		}
		if ($runtime && $function->free_receiver && $value->receiver?->member_borrow !== null) {
			$place = $this->retained_place($operands[0], $global_references, $declarations, $required_headers, $steps, owner_name: 'receiver_owner' . $suffix);
			$steps[] = 'auto&& method_receiver' . $suffix . ' = ' . $place . ';';
			$arguments[] = 'method_receiver' . $suffix;
			$first = 1;
		} elseif ($runtime && $method) {
			$receiver = $this->retained_place($operands[0], $global_references, $declarations, $required_headers, $steps, owner_name: 'receiver_owner' . $suffix);
			$place = 'method_receiver' . $suffix;
			$steps[] = 'auto&& ' . $place . ' = ' . $receiver . ';';
			$name = $place . '.' . $name;
			$first = 1;
		} elseif ($method && $function->parent instanceof ast_enum_declaration) {
			// Enum receivers are values; capture only when argument evaluation cannot be emitted directly.
			$receiver = $this->value_with_order($value->receiver, $global_references, $declarations, $required_headers, $receiver_reorderable, borrow_result: true);
			if ($value->receiver->member_borrow !== null) {
				$receiver = $value->receiver->member_borrow->lower_cpp_borrow($receiver);
				$receiver_reorderable = false;
			}
			if ($function->parameters === []) return $name . '(' . $receiver . ')';
			$arguments[] = $receiver;
		} elseif ($method) {
			$inline_storage = $value->ancestor_dispatch;
			$direct_borrow = !$function->needs_receiver_control && $value->receiver?->member_borrow !== null && !$value->has_nonliteral_arguments();
			$control = 'nullptr';
			if ($function->needs_receiver_control && ($value->ancestor_dispatch || $value->receiver instanceof ast_this_expression)) {
				$control = 'scpp_receiver_control';
			} elseif ($function->needs_receiver_control && $selected_receiver !== null) {
				$control = 'owner.ptr';
			} elseif ($function->needs_receiver_control && $value->receiver->member_type() instanceof shared_record_type_definition) {
				$owner = 'receiver_owner' . $suffix;
				$steps[] = 'auto ' . $owner . ' = ' . $this->member_operand($value->receiver, $global_references, $declarations, $required_headers) . ';';
				$selected_receiver = 'receiver_payload' . $suffix;
				$steps[] = 'auto&& ' . $selected_receiver . ' = *' . $owner . '.operator->();';
				$control = $owner . '.ptr';
			}
			$place = $selected_receiver ?? ($value->ancestor_dispatch ? 'scpp_self' : $this->retained_place_with_storage($value->receiver,
				$global_references, $declarations, $required_headers, $steps, $inline_storage, 'receiver_owner' . $suffix, full_expression: $direct_borrow));
			if ($selected_receiver === null && !$inline_storage && !$direct_borrow) {
				$steps[] = 'auto&& receiver_payload' . $suffix . ' = ' . $place . ';';
				$place = 'receiver_payload' . $suffix;
			}
			if ($function->has_virtual_dispatch() || $value->interface_dispatch) $name = '(' . $place . ').'
				. ($value->ancestor_dispatch ? $function->parent->definition->cpp_type() . '::' : '') . self::virtual_name($function);
			else $arguments[] = $place;
			if ($function->needs_receiver_control) $arguments[] = $control;
		} elseif ($variadic === null && $end === 0 && $steps === []) {
			return $name . '()';
		}
		// PHP arrays retain insertion order. Reserve declaration slots before filling them in written order.
		$direct_arguments = $slots === null ? [] : array_fill(0, $end, '');
		$parameter_count = $end - $first;
		$direct = $steps === [] && $receiver_reorderable;
		$has_reference = false;
		$order_sensitive = [];
		$inline_index = null;
		if ($suspending && $steps !== []) ++$this->async_owned_steps;
		$argument_steps = [];
		$constructed_arguments = [];
		for ($index = $first; $index < $end; ++$index) {
			$slot = $slots[$index] ?? $index;
			$parameter = $parameters[$slot];
			if ($parameter instanceof ast_instance_field && !isset($operands[$index])) {
				$type = $parameter->type_def();
				// An absent runtime carrier has no payload to construct, retain or destroy.
				if ($parameter->initializer === null && (($type instanceof default_reset_type && $type->cpp_trivial_value())
					|| $type instanceof type_nullable_int64 || $type instanceof type_nullable_float64 || $type instanceof type_nullable_string)) {
					$direct_arguments[$slot] = $type->cpp_type() . '{}';
					continue;
				}
				$default = $parameter->initializer === null ? '{}' : $this->declaration_initialization($type, $parameter->initializer, $parameter->conversion, $required_headers);
				$temp = 'data_default_' . $this->call_token($value->start) . '_' . $index;
				$argument_steps[$index][] = $type->cpp_type() . " $temp = $default;";
				$constructed_arguments[$index] = true;
				$direct_arguments[$slot] = 'static_cast<' . $type->cpp_type() . "&&>($temp)";
				$inline_index = null;
				$direct = false;
				continue;
			}
			$argument = $operands[$index] ?? $parameter->effective_default();
			$conversion = isset($operands[$index]) ? $value->conversion($index) : $parameter->default_conversion();
			$type = $callback || $runtime ? $parameter : $parameter->type_def();
			$by_value = $parameter instanceof ast_instance_field || ($runtime ? !$function->is_reference($slot) : ($callback ? $function->input_mode($index) : $parameter->mode) === passing_mode::value);
			$operand_safe = false;
			$records_before = $this->record_expressions;
			$step_start = count($this->async_steps);
			$destination = $this->async_body && $parameter_count > 1 && $by_value
				&& !$type->cpp_trivial_value() && $conversion === value_conversion::identity && $argument->type_def() === $type
				? new Cpp_Staged_Result($type, 'argument_' . $call_position . '_' . $index) : null;
			if (!$by_value && $argument instanceof ast_field_expression) {
				// Bind in written order. Keep the selected owner alive until the call completes.
				$field_steps = [];
				$place = $this->retained_place($argument->receiver, $global_references, $declarations, $required_headers,
					$field_steps, owner_name: 'field_owner_' . $call_position . '_' . $index);
				$operand = 'field_slot_' . $call_position . '_' . $index;
				$field_steps[] = 'auto& ' . $operand . ' = (' . $place . ').' . Cpp_Identifier::source($argument->field) . ';';
				$argument_steps[$index] = $field_steps;
				if ($suspending && !($argument->receiver instanceof ast_this_expression)) ++$this->async_owned_steps;
				$inline_index = null;
			} else {
				$operand = $by_value ? $this->value_with_order($argument, $global_references, $declarations, $required_headers, $operand_safe,
					logical_root: $conversion === value_conversion::identity, destination: $destination) : $this->name($argument->local_def(), reference: true);
			}
			if ($argument instanceof ast_field_expression && $function instanceof ast_function_declaration
				&& getenv('SCPP_EXPLAIN_FIELD_BORROWS') === '1') {
				$source = $argument->source();
				$line = $source->location($argument->byte_start())->line;
				$reason = $by_value ? 'by-value parameter, ordinary value conversion' : 'explicit reference, no field value copy, '
					. ($argument->receiver instanceof ast_this_expression ? 'receiver already live' : 'retained shared owner');
				if ($by_value && $conversion === value_conversion::identity) {
					$reason = $type instanceof shared_record_type_definition ? 'by-value handle, retains shared owner' : 'by-value parameter, copies field value';
				}
				fwrite(\STDERR, "$source->path:$line: " . $argument->source_text() . " — $reason\n");
			}
			if (($variadic !== null || $parameter_count > 1 || $method || $steps !== []) && count($this->async_steps) !== $step_start) {
				$argument_steps[$index] = array_splice($this->async_steps, $step_start);
				if ($operand === '' && $destination !== null) {
					array_unshift($argument_steps[$index], $destination->declaration($required_headers));
					$operand = $destination->operand();
					$constructed_arguments[$index] = true;
				}
			}
			foreach ($type->conversion_headers($conversion) as $header) {
				$required_headers[$header] = true;
			}
			if ($by_value) {
				$operand = $runtime
					? $type->lower_cpp_exact_argument($argument, $conversion, $operand, $this->inline_adapters)
					: $this->conversion($type, $conversion, $operand, $argument);
			}
			// Preparation already validated stable, exact storage for a reference parameter.
			if ($variadic === null && !$method && $steps === [] && $parameter_count === 1 && $argument_steps === []) {
				$tag = ($value instanceof ast_struct_default || ($value instanceof ast_data_construction && $result instanceof record_type_definition && $function instanceof ast_function_declaration)) && self::self_value_constructor($function) ? '0, ' : '';
				return $name . '(' . $tag . $operand . ')';
			}
			$direct_arguments[$slot] = $operand;
			if ($runtime && $function->borrowed_local === $slot && self::plain_local_read($argument, true) && $conversion === value_conversion::identity) continue;
			$direct = $direct && $operand_safe && $type->cpp_trivial_value()
				&& ($conversion === value_conversion::identity) && $by_value;
			// A prepared reference binds a stable named slot without reading its value.
			if (!$by_value) {
				$has_reference = true;
			} elseif (!self::inert_literal_argument($argument, $type, $conversion)) {
				$order_sensitive[$index] = true;
				$inline_index = $type->cpp_trivial_value() && $this->record_expressions === $records_before ? $index : null;
			}
		}
		if ($method && !$runtime && $function->parent instanceof ast_enum_declaration && !$direct && $order_sensitive !== []) {
			$steps[] = 'const auto enum_receiver' . $suffix . ' = ' . $arguments[0] . ';';
			$arguments[0] = 'enum_receiver' . $suffix;
			$direct = false;
		}
		if ($variadic === null && $argument_steps === [] && ($direct || ($steps === [] && !$method && $value instanceof ast_call_expression && (!($function instanceof ast_function_declaration) || !$function->is_constructor())
			&& !$has_reference && count($order_sensitive) <= 1))) {
			return $name . '(' . implode(', ', $arguments ? [...$arguments, ...$direct_arguments] : $direct_arguments) . ')';
		}
		// Literal peers cannot observe effects. The last remaining scalar can run in the call
		// after its predecessors, unless its expression needs a record destruction boundary.
		for ($index = $first; $index < $end; ++$index) {
			$slot = $slots[$index] ?? $index;
			$parameter = $parameters[$slot];
			$type = $callback || $runtime ? $parameter : $parameter->type_def();
			$operand = $direct_arguments[$slot];
			if (isset($argument_steps[$index])) array_push($steps, ...$argument_steps[$index]);
			if (isset($constructed_arguments[$index]) || !isset($order_sensitive[$index]) || ($index === $inline_index && $variadic === null)) {
				continue;
			}
			// Position-derived names can shadow outer lambda snapshots during nested calls; use source positions.
			$temporary = 'argument_' . $call_position . '_' . $index;
			$declaration = $type instanceof callback_type_definition ? $type->cpp_declarator($temporary) : $type->cpp_type() . ' ' . $temporary;
			$steps[] = $declaration . ' = ' . $operand . ';';
			if ($before !== $this->suspensions && !$type->cpp_trivial_value()) ++$this->async_owned_steps;
			$direct_arguments[$slot] = $type->cpp_trivial_value() ? $temporary
				: 'static_cast<' . $type->cpp_type() . '&&>(' . $temporary . ')';
		}
		array_push($arguments, ...$direct_arguments);
		if ($variadic !== null) {
			$name_pack = $this->variadic_pack($value, $variadic, $pack, $global_references, $declarations, $required_headers, $steps);
			$arguments[] = 'static_cast<' . $pack->cpp_type() . "&&>($name_pack)";
			if ($before !== $this->suspensions) ++$this->async_owned_steps;
		}
		$call = $name . '(' . implode(', ', $arguments) . ')';
		if ($before !== $this->suspensions) {
			array_push($this->async_steps, ...$steps);
			return $call;
		}
		$return_reference = $callback ? $function->result_suffix() : ($function instanceof statement_return_target && $function->returns_reference ? '&' : '');
		if ($steps === []) return $call;
		return self::staged_call($call, $steps, ' -> ' . ($native_result ?? $result->cpp_type() . $return_reference), $statement_setup);
	}

	/**
	 * Consume the selected typed traversal; its operand temporaries live through the entire loop.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function collection_transform(ast_call_expression $call, collection_transform_function $function,
		array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$callback_first = $function->name() === 'array_map';
		$input = $call->arguments[$callback_first ? 1 : 0];
		$callback = $call->arguments[$callback_first ? 0 : 1] ?? null;
		$type = $input->type_def();
		$out = $function->return_type_def();
		$owner_steps = [];
		$receiver = $this->retained_place($input, $globals, $declarations, $headers, $owner_steps, full_expression: true);
		$callable = $callback === null ? null : $this->value($callback, $globals, $declarations, $headers);
		if (!$function->filter) {
			$headers['scpp/collection_map.hpp'] = true;
			$element = $type->iteration_value_type()->cpp_type();
			$slot = $type->iteration_output_type();
			$item = $slot === null ? 'item' : 'item.value';
			$insert = $out->lower_cpp_insert_entry('result', 'key', 'static_cast<decltype(mapped)&&>(mapped)');
			$params = $callback_first ? 'auto callback, const auto& source' : 'const auto& source, auto callback';
			$args = $callback_first ? "$callable, $receiver" : "$receiver, $callable";
			return "[]($params) { auto result = " . $out->lower_cpp_empty()
				. '; ::scpp::detail::map_entries<' . $type->cpp_entry_key_type() . ', ' . ($slot ?? $element) . '>(' . $type->lower_cpp_entry_cursor('source')
				. ", [&](auto& item) { return callback(static_cast<$element&&>($item)); }, "
				. "[&]([[maybe_unused]] auto& key, auto&& mapped) { $insert; }); return result; }($args)";
		}
		$headers['scpp/collection_filter.hpp'] = true;
		$slot = $type->iteration_output_type();
		$item = $slot === null ? 'item' : 'item.value';
		$element = $type->iteration_value_type();
		$test = "callback($item)";
		if ($callback === null) {
			foreach ($element->condition_headers() as $header) $headers[$header] = true;
			$test = $element->lower_cpp_condition($item);
		}
		$store = $out->lower_cpp_insert_entry('result', 'key', 'static_cast<' . $element->cpp_type() . '&&>(' . $item . ')');
		$params = $callback === null ? 'const auto& source' : 'const auto& source, auto callback';
		$args = $callback === null ? $receiver : "$receiver, $callable";
		return "[]($params) { auto result = " . $out->lower_cpp_empty() . '; ::scpp::detail::filter_entries<'
			. $type->cpp_entry_key_type() . ', ' . ($slot ?? $element->cpp_type()) . '>(' . $type->lower_cpp_entry_cursor('source')
			. ", [&](auto& item) { return $test; }, [&]([[maybe_unused]] auto& key, auto& item) { $store; }); return result; }($args)";
	}

	/**
	 * Fill one owned pack in source order, sharing append and conversion lowering with base construction.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 * @param list<string> $steps
	 */
	private function variadic_pack(ast_invocation_expression $site, int $start, sequence_initializer_type $pack,
		array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */, array &$steps /** list<string> */): string
	{
		$name = 'pack_' . $site->start . '_' . $site->end;
		$steps[] = $pack->lower_cpp_empty_local($name) . ';';
		if ($pack instanceof application_collection_type) $this->concrete_collections->request($pack);
		for ($i = $start; $i < count($site->arguments); ++$i) {
			$element = $site->arguments[$i];
			$operand = $this->staged_operand($element, $globals, $declarations, $headers);
			array_push($steps, ...$operand->prerequisites);
			$conversion = $site->conversion($i);
			foreach ($pack->write_type()->conversion_headers($conversion) as $header) $headers[$header] = true;
			$steps[] = $pack->lower_cpp_sequence_append($element, $conversion, $name, $operand->expression, $this->inline_adapters) . ';';
		}
		return $name;
	}

	/** Collect declarations for a callable's result and inputs even when the local starts absent. @param cpp_declaration_requirements $declarations */
	private function callable_dependencies(callback_type_definition $signature, cpp_declaration_requirements $declarations): void
	{
		self::visit_signature_type_dependencies($signature, function (type_definition $component) use ($declarations): void {
			if ($component instanceof application_collection_type) $this->concrete_collections->request($component);
			elseif ($component instanceof enum_type_definition || $component instanceof record_type_definition) $declarations->syntax($component->declaration->symbol_key(), $component->declaration);
			else $declarations->type($component->name, $component);
		});
	}

	/**
	 * Snapshot caller operands, materialize grants with stable storage, then submit one joined batch.
	 * @param ast_global_declaration[] $global_references
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $required_headers
	 */
	private function joined_batch(ast_call_expression $value, array &$global_references /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$required_headers /** array<string,bool> */): string
	{
		$required_headers['scpp/mt_segments.hpp'] = true;
		$jobs = [];
		$snapshots = [];
		$lines = [];
		$dynamic = false;
		$entries = [];
		$capped = false;
		foreach ($value->arguments as $launch) {
			if ($launch instanceof ast_inline_job && $launch->iteration !== null) {
				$dynamic = true;
				if ($launch->arguments[0] instanceof ast_job_repetition) $capped = true;
			}
		}
		$cap = '';
		if ($value instanceof ast_parallel_expression && $value->receiver !== null) {
			$expression = $this->value($value->receiver, $global_references, $declarations, $required_headers);
			$required_headers['stdexcept'] = true;
			$snapshots[] = "const auto workers = $expression;";
			$snapshots[] = 'if (workers <= 0) throw std::invalid_argument("Group workers must be positive");';
			$cap = ', workers';
		}
		if ($dynamic) {
			$required_headers['vector'] = true;
			$required_headers['stdexcept'] = true;
			$lines[] = 'std::vector<::scpp::mt::job> jobs;';
		}
		foreach ($value->arguments as $i => $launch) {
			$index = $launch instanceof ast_inline_job && $launch->iteration !== null ? $this->name($launch->iteration) : null;
			if ($launch instanceof ast_inline_job) {
				$name = $this->lambda($launch->receiver, $global_references, $declarations, $required_headers);
			} else {
				$worker = $launch->implementation();
				$name = self::function_name($worker);
				$declarations->syntax($name, $worker);
				$this->collect_signature_types($worker, $declarations);
			}
			$args = [];
			$forwarded = [];
			$fields = [];
			$initializers = [];
			$scalar_inputs = false;
			foreach ($launch->arguments as $slot => $input) {
				if ($launch instanceof ast_inline_job && in_array($launch->binding_kinds[$slot], ['each', 'value'], true)) {
					$scalar_inputs = true;
					$fields[] = $input->type_def()->cpp_type() . " v$slot;";
					$initializers[] = $launch->binding_kinds[$slot] === 'each' ? $index : $this->value($input, $global_references, $declarations, $required_headers);
					$forwarded[] = "static_cast<const values_$i*>(context)->v$slot";
					continue;
				}
				$operands = [];
				foreach ($input->arguments as $arg) $operands[] = $this->value($arg, $global_references, $declarations, $required_headers);
				$owner = $operands[0];
				if ($index !== null || count($operands) === 2) {
					$fields[] = "::scpp::mt::segment_range range$slot;";
					$initializers[] = count($operands) === 2 ? $operands[1] : '{' . $operands[1] . ', ' . $operands[2] . '}';
					$offset = "snapshot_$i.range$slot.offset";
					$length = "snapshot_$i.range$slot.length";
				} else [, $offset, $length] = $operands;
				$forwarded[] = 'inputs[' . count($args) . ']';
				$borrow = $input->segment_borrow ?? throw new \LogicException('Segment borrow is not settled');
				$args[] = "{$borrow}($owner, $offset, $length)";
			}
			$grant_list = implode(', ', $args);
			$context = $scalar_inputs ? "snapshot_$i, " : '';
			$parameter = $scalar_inputs ? ', const void* context' : '';
			$worker_call = "[](const ::scpp::mt::segment* inputs$parameter) { return $name(" . implode(', ', $forwarded) . '); }';
			$layout = "struct values_$i { " . implode(' ', $fields) . ' }';
			$values = '{' . implode(', ', $initializers) . '}';
			if ($index !== null) {
				$settings = $launch->arguments[0];
				$bound_expr = $settings instanceof ast_job_repetition ? $settings->arguments[0] : $settings;
				$bound = $this->value($bound_expr, $global_references, $declarations, $required_headers);
				$snapshots[] = "const auto count_$i = $bound;";
				$snapshots[] = "if (count_$i < 0) throw std::invalid_argument(\"each bound must be nonnegative\");";
				$limit = 'INT64_MAX';
				if ($settings instanceof ast_job_repetition) {
					$limit = "workers_$i";
					$expression = $this->value($settings->arguments[1], $global_references, $declarations, $required_headers);
					$snapshots[] = "const auto $limit = $expression;";
					$snapshots[] = "if ($limit <= 0) throw std::invalid_argument(\"Job workers must be positive\");";
				}
				if ($capped) $entries[] = "{values_list_$i.size(), $limit}";
				$snapshots[] = "$layout; std::vector<values_$i> values_list_$i; values_list_$i.reserve(count_$i);";
				$snapshots[] = "for (::scpp::int64 $index = 0; $index < count_$i; ++$index) values_list_$i.push_back($values);";
				// Reserve all grant storage before publishing pointers into it. Snapshots are already complete.
				$lines[] = "struct grants_$i { ::scpp::mt::segment slots[" . count($args) . "]; }; std::vector<grants_$i> grants_list_$i; grants_list_$i.reserve(values_list_$i.size());";
				$lines[] = "for (const auto& snapshot_$i : values_list_$i) { grants_list_$i.push_back({{$grant_list}}); jobs.push_back({grants_list_$i.back().slots, $context$worker_call}); }";
			} else {
				if ($capped) $entries[] = '{1, 1}';
				if ($fields !== []) $snapshots[] = "const $layout snapshot_$i$values;";
				$lines[] = "::scpp::mt::segment grants_{$i}[]{ $grant_list };";
				$job = "{grants_$i, $context$worker_call}";
				if ($dynamic) $lines[] = "jobs.push_back($job);";
				else $jobs[] = $job;
			}
		}
		if ($capped) {
			$lines[] = 'const ::scpp::mt::job_entry entries[]{' . implode(', ', $entries) . '};';
			$group = $cap === '' ? 'INT64_MAX' : 'workers';
			$lines[] = "::scpp::mt::join(jobs.data(), jobs.size(), $group, entries, " . count($entries) . ');';
		} elseif ($dynamic) $lines[] = "::scpp::mt::join(jobs.data(), jobs.size()$cap);";
		else {
			$lines[] = '::scpp::mt::job jobs[]{' . implode(', ', $jobs) . '};';
			$lines[] = '::scpp::mt::join(jobs, ' . count($jobs) . "$cap);";
		}
		$lines[] = type_registry::MT_JOIN_COLLECT;
		return '([&]() { ' . implode(' ', [...$snapshots, ...$lines]) . ' }())';
	}

	/**
	 * Emit the concrete closure in place, with its own expression and result conversion.
	 * @param array<string,ast_global_declaration> $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param array<string,bool> $headers
	 */
	private function lambda(ast_lambda_expression $lambda, array &$globals /** array<string,ast_global_declaration> */, cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		$type = $lambda->type_def();
		$signature = $type->signature;
		foreach ($signature->cpp_headers() as $header) $headers[$header] = true;
		$this->callable_dependencies($signature, $declarations);
		foreach ($signature->result->conversion_headers($lambda->conversion) as $header) $headers[$header] = true;
		$parameters = [];
		foreach ($lambda->parameters as $parameter) {
			$parameters[] = '[[maybe_unused]] ' . $parameter->mode->qualify($this->signature_type($parameter->type_def(), false)) . ' ' . $this->name($parameter);
		}
		$environment = $type->borrows_receiver ? ['&scpp_self'] : [];
		$capture_uses = $type->borrows_receiver ? ["\t(void)scpp_self;"] : [];
		foreach ($lambda->captures as $capture) {
			$name = $this->name($capture);
			$source = $this->name($capture->initializer->local_def(), reference: $capture->by_reference);
			$environment[] = $capture->by_reference ? '&' . $name . ' = ' . $source
				: $name . ' = ' . $this->conversion($capture->type_def(), $capture->initialization(), $source, $capture->initializer);
			// An explicit capture may be unused in the source body.
			$capture_uses[] = "\t(void)" . $name . ';';
		}
		$header = '[' . implode(', ', $environment) . '](' . implode(', ', $parameters) . ') -> ' . $this->signature_type($signature->result, false) . ($lambda->returns_reference ? '&' : '');
		// Both closure forms lower in a synchronous context, independent of the enclosing operand.
		$outer = new cpp_closure_emission_state($this->finally_exit, $this->destination, $this->byte_view, $this->transfer_labels,
			$this->async_body, $this->async_steps, $this->async_owned_steps, $this->suspensions);
		$this->finally_exit = null;
		$this->destination = null;
		$this->byte_view = null;
		$this->transfer_labels = [];
		$this->async_body = false;
		$this->async_steps = [];
		$this->async_owned_steps = 0;
		$this->suspensions = 0;
		try {
			if ($lambda->body instanceof ast_block) {
				$lines = $this->statements($lambda->body, $declarations, $globals, $headers, $lambda);
				if ($capture_uses !== []) array_unshift($lines, ...$capture_uses);
				return $header . " {\n" . implode("\n", $lines) . "\n}";
			}
			$body = $this->value($lambda->body, $globals, $declarations, $headers, logical_root: $lambda->conversion === value_conversion::identity, borrow_result: $lambda->returns_reference);
			$result = $this->conversion($signature->result, $lambda->conversion, $body, $lambda->body);
			return $header . ' { return ' . $result . '; }';
		} finally {
			$this->finally_exit = $outer->finally_exit;
			$this->destination = $outer->destination;
			$this->byte_view = $outer->byte_view;
			$this->transfer_labels = $outer->transfer_labels;
			$this->async_body = $outer->async_body;
			$this->async_steps = $outer->async_steps;
			$this->async_owned_steps = $outer->async_owned_steps;
			$this->suspensions = $outer->suspensions;
		}
	}

	/** Calls and definitions use complete record types. @param cpp_declaration_requirements $declarations */
	private function collect_signature_types(ast_function_declaration $function, cpp_declaration_requirements $declarations): void
	{
		$collect = function (type_definition $type, bool $collection_slot = false) use ($declarations): void {
			if ($collection_slot && $type instanceof record_handle_definition && $this->source_owner($type->payload)) return;
			if ($type instanceof application_collection_type) $this->concrete_collections->request($type);
			elseif ($type instanceof record_type_definition || $type instanceof enum_type_definition) $declarations->syntax($type->declaration->symbol_key(), $type->declaration);
			else $declarations->type($type->name, $type);
		};
		if ($this->headers?->declaration_header($function) !== null) {
			self::visit_signature_application_types($function, $collect);
		} else {
			$this->visit_application_types($function, $collect);
		}
	}

	/** Project emission only generates a reference entry for an observed base argument permutation. */
	private function emits_reordered_base(ast_function_declaration $constructor): bool
	{
		return !$constructor->parent->is_final && count($constructor->parameters) > 1
			&& ($this->headers?->uses_helper($constructor, dependency_use::reordered_base) ?? true);
	}

	/**
	 * Braced base initialization sequences converted arguments without a temporary base payload.
	 * @param ast_global_declaration[] $globals
	 * @param cpp_declaration_requirements $declarations
	 * @param bool[] $headers
	 */
	private function base_initializer(ast_base_initialization $site, array &$globals /** array<string,ast_global_declaration> */,
		cpp_declaration_requirements $declarations, array &$headers /** array<string,bool> */): string
	{
		if ($site->type_def() === type_void::instance()) return '';
		/** @var record_type_definition $base */
		$base = $site->type_def();
		$constructor = $base->constructor();
		$arguments = [];
		if ($constructor !== null) {
			$this->collect_signature_types($constructor, $declarations);
			if (self::self_value_constructor($constructor)) $arguments[] = '0';
			$slots = $site->named->slots ?? null;
			$count = count($slots ?? $constructor->parameters);
			$fields = [];
			$reordered = $site->named?->reordered();
			for ($index = 0; $index < $count; ++$index) {
				$slot = $slots[$index] ?? $index;
				$parameter = $constructor->parameters[$slot];
				if (!$site->unpacked && $parameter->type_reference instanceof ast_variadic_type_reference) {
					$pack = $parameter->type_def();
					if (!isset($site->arguments[$index])) $arguments[] = $pack->lower_cpp_empty();
					else {
						$steps = [];
						$name = $this->variadic_pack($site, $index, $pack, $globals, $declarations, $headers, $steps);
						$arguments[] = '[&]() { ' . implode(' ', $steps) . ' return ' . $name . '; }()';
					}
					continue;
				}
				$argument = $site->arguments[$index] ?? $parameter->effective_default();
				$conversion = isset($site->arguments[$index]) ? $site->conversion($index) : $parameter->default_conversion();
				$type = $parameter->type_def();
				foreach ($type->conversion_headers($conversion) as $header) $headers[$header] = true;
				$value = $parameter->mode === passing_mode::value
					? $this->conversion($type, $conversion, $this->value($argument, $globals, $declarations, $headers), $argument)
					: $this->name($argument->local_def());
				if ($reordered) {
					$field = 'slot_' . $slot;
					$fields[] = ($type instanceof callback_type_definition ? $type->cpp_declarator($field) : $parameter->mode->qualify($this->member_type($type)) . ' ' . $field) . ';';
				}
				$arguments[] = $value;
			}
			// With labels alone the binder selects the fixed prefix and the tail defaults to empty.
			if ($site->named !== null && !$site->unpacked && ($tail = $constructor->variadic_slot()) !== null) {
				$type = $constructor->parameters[$tail]->type_def();
				$arguments[] = $type->lower_cpp_empty();
				if ($reordered) $fields[] = $this->member_type($type) . ' slot_' . $tail . ';';
			}
			if ($reordered) {
				// Aggregate fields preserve each parameter’s passing mode and written evaluation order.
				// Their lifetime ends after base initialization, before the derived fields and body.
				$values = '[&]() { struct scpp_escape_inputs { ' . implode(' ', $fields) . ' }; return scpp_escape_inputs{' . implode(', ', $arguments) . '}; }()';
				$arguments = [$this->member_type($base) . '::scpp_escape_named_base{}', $values];
			}
		}
		if ($base->needs_construction_control()) array_splice($arguments, $site->named?->reordered() ? 1 : 0, 0, ['scpp_control']);
		return ' : ' . $this->member_type($base) . '{' . implode(', ', $arguments) . '}';
	}

	/** Adapt agreed value positions and dispatch once through the implementation slot. @param bool[] $headers */
	private function variance_forward(ast_record_declaration $record, ast_function_declaration $contract,
		ast_function_declaration $method, array &$headers /** array<string,bool> */): string
	{
		$arguments = [];
		foreach ($contract->parameters as $i => $parameter) {
			$type = $parameter->type_def();
			$value = $this->forward_argument($parameter);
			$target = $method->parameters[$i]->type_def();
			$arguments[] = $target === $type ? $value : $this->conversion($target, value_conversion::owner_view, $value, null, $type);
		}
		if ($method->needs_receiver_control) array_unshift($arguments, 'scpp_receiver_control');
		$result = 'this->' . self::virtual_name($method) . '(' . implode(', ', $arguments) . ')';
		$type = $contract->return_type_def();
		if ($type !== $method->return_type_def()) $result = $this->conversion($type, value_conversion::owner_view, $result, null, $method->return_type_def());
		return $this->member_type($type) . ' ' . $record->definition->cpp_type() . '::' . self::virtual_name($contract)
			. '(' . implode(', ', $this->parameters($contract, $headers, false, true)) . ') { return ' . $result . "; }\n";
	}

	private function forward_argument(ast_parameter_declaration $parameter): string
	{
		$value = $this->name($parameter);
		return $parameter->mode !== passing_mode::value || $parameter->type_def()->cpp_trivial_value() ? $value
			: 'static_cast<' . $this->member_type($parameter->type_def()) . '&&>(' . $value . ')';
	}

	/** Emit only a settled bridge; forward values by move and references unchanged, without visiting the source body. @param bool[] $headers */
	private function interface_forward(ast_record_declaration $record, ast_function_declaration $method, array &$headers /** array<string,bool> */): string
	{
		$arguments = [];
		foreach ($method->parameters as $parameter) {
			$arguments[] = $this->forward_argument($parameter);
		}
		$owner = $record->definition->cpp_type();
		if ($method->needs_receiver_control) array_unshift($arguments, 'scpp_receiver_control');
		$receiver = 'this';
		if ($method->is_final && $method->has_virtual_dispatch()) {
			$receiver = 'static_cast<' . $owner . '*>(this)';
			$owner = self::final_view_name($record);
		}
		if ($method->has_virtual_dispatch()) $target = $receiver . '->' . $method->parent->definition->cpp_type() . '::' . self::virtual_name($method);
		else {
			$target = self::function_name($method);
			if (!$method->is_static) array_unshift($arguments, '*this');
		}
		foreach ($method->return_type_def()->cpp_headers() as $header) $headers[$header] = true;
		return $this->member_type($method->return_type_def()) . ' ' . $owner . '::' . self::virtual_name($method)
			. '(' . implode(', ', $this->parameters($method, $headers, false, true)) . ') { return ' . $target . '(' . implode(', ', $arguments) . "); }\n";
	}

	/** @return string[] Parameter types need only forward declarations in the native payload and owner declarations. */
	private function record_signature_forwards(ast_record_declaration $record): array /** array<string,string> */
	{
		$collector = new Cpp_Signature_Forwards();
		$collect = $collector->visit(...);
		foreach ($record->fields as $field) {
			$type = $field->type_def();
			if ($record->is_data || $type instanceof owned_callable_type) self::visit_signature_type_dependencies($type, $collect);
		}
		foreach ($record->static_properties as $property) {
			$type = $property->type_def();
			if ($type instanceof application_collection_type || $type instanceof record_handle_definition) $collect($type);
			elseif ($type instanceof owned_callable_type) self::visit_signature_type_dependencies($type, $collect);
		}
		foreach ($record->definition->constructor()?->parameters ?? [] as $parameter) {
			self::visit_signature_type_dependencies($parameter->type_def(), $collect);
		}
		foreach (self::variance_bridges($record) as $bridge) {
			self::visit_signature_application_types($bridge->contract, $collect);
		}
		foreach (array_merge($record->definition->effective_methods(), $record->definition->interface_forwards) as $method) {
			if (!$method->has_virtual_dispatch() && !isset($record->definition->interface_forwards[$method->short_name])) continue;
			self::visit_signature_application_types($method, $collect);
		}
		return $collector->declarations;
	}

	/** Request the complete promise through the resolved type's task publication. @param bool[] $headers */
	private function require_task(type_definition $result, array &$headers /** array<string,bool> */): string
	{
		return $result->async_task()->require_definition($this->root, $result, $headers, $this->async_results);
	}

	/** Format a native constructor declaration or allocation factory. @param bool[] $headers */
	private function constructor_parameters(?ast_function_declaration $constructor, array &$headers /** array<string,bool> */): string
	{
		return $constructor === null ? '' : implode(', ', $this->parameters($constructor, $headers, false));
	}

	/**
	 * Emit declarations from settled signatures, without looking inside foreign bodies.
	 * @param bool[] $headers
	 */
	private function signature(ast_function_declaration $function, array &$headers /** array<string,bool> */, bool $short_types = false, bool $prototype = false): string
	{
		if ($function->is_async) {
			$task = $function->return_type_def()->async_task()->forward_name($this->root);
			return $task . ' ' . self::function_name($function) . '(' . implode(', ', $this->parameters($function, $headers, $short_types, prototype: $prototype)) . ')';
		}
		if ($function->is_destructor()) return $function->parent->definition->cpp_type() . '::~' . Cpp_Identifier::source($function->parent->short_name) . '() noexcept';
		$parameters = $this->parameters($function, $headers, $short_types, prototype: $prototype);
		if ($function->is_constructor()) {
			if (self::self_value_constructor($function)) array_unshift($parameters, 'int');
			if ($function->parent->definition->needs_construction_control()) array_unshift($parameters, self::with_control(''));
			return $function->parent->definition->cpp_type() . '::' . Cpp_Identifier::source($function->parent->short_name)
				. '(' . implode(', ', $parameters) . ')';
		}
		if ($function->has_receiver() && !$function->has_virtual_dispatch()) {
			array_unshift($parameters, ($prototype ? '' : '[[maybe_unused]] ') . $function->parent->definition->cpp_type()
				. ($function->parent instanceof ast_enum_declaration ? ' scpp_self' : '& scpp_self'));
		}
		foreach ($function->return_type_def()->cpp_headers() as $header) $headers[$header] = true;
		return ($function->return_type_def() instanceof type_never ? '[[noreturn]] ' : '') . $this->signature_type($function->return_type_def(), $short_types) . ($function->returns_reference ? '& ' : ' ') . ($function->has_virtual_dispatch() ? $function->parent->definition->cpp_type() . '::' . self::virtual_name($function) : self::function_name($function))
			. '(' . implode(', ', $parameters) . ')';
	}

	/** Payload member declarations live inside scpp_records; qualify application signature types. */
	private function member_type(type_definition $type): string
	{
		if ($type instanceof class_union_type_definition) $type = $type->base;
		return ($type instanceof record_handle_definition || $type instanceof record_type_definition || $type instanceof enum_type_definition || $type instanceof application_collection_type)
			? '::' . ($this->root === '' ? '' : $this->root . '::') . $type->cpp_type() : $this->signature_type($type, false);
	}

	/** Share native parameter names, types, passing modes and includes. @param bool[] $headers @return string[] */
	private function parameters(ast_function_declaration $function, array &$headers /** array<string,bool> */, bool $short_types, bool $member = false, bool $borrowed_inputs = false, bool $prototype = false): array /** list<string> */
	{
		$parameters = [];
		if ($function->needs_receiver_control) {
			$headers['scpp/owner_access.hpp'] = true;
			$parameters[] = '[[maybe_unused]] ::scpp::application_control* scpp_receiver_control';
		}
		foreach ($function->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($type instanceof class_union_type_definition) $type = $type->base;
			$native = $type instanceof callback_type_definition ? null : $this->signature_type($type, $short_types);
			if (($member || $function->is_constructor() || $function->has_virtual_dispatch()) && ($type instanceof record_handle_definition || $type instanceof record_type_definition || $type instanceof enum_type_definition || $type instanceof intersection_type_definition)) {
				$native = '::' . ($this->root === '' ? '' : $this->root . '::') . $native;
			}
			if ($parameter->mode === passing_mode::readonly_reference) $native = 'const ' . $native;
			$name = $this->name($parameter);
			$parameters[] = ($prototype ? '' : '[[maybe_unused]] ') . ($type instanceof callback_type_definition
				? $type->cpp_declarator(($borrowed_inputs ? '&' : '') . $name) : $native . ' ' . ($borrowed_inputs || $parameter->mode !== passing_mode::value ? '&' : '') . $name);
			foreach ($type->cpp_headers() as $header) {
				$headers[$header] = true;
			}
		}
		return $parameters;
	}

	/** Public headers qualify runtime names; private adapter units may use provider-exported type names. */
	private function signature_type(type_definition $type, bool $short): string
	{
		$name = $type->cpp_type();
		if (!str_starts_with($name, 'scpp::')) {
			return $name;
		}
		$word = substr($name, 6);
		if ($short && type_registry::has_cpp_type_alias($word) && !in_array($word, explode('::', $this->root), true)) {
			return $word;
		}
		return '::' . $name;
	}

	private function local_imports(): string
	{
		return $this->root === '' && $this->adapter_flavor !== null ? self::imports($this->adapter_flavor) : '';
	}

	/** The private marker survives only in the emitter's partition recipe. */
	private function exception_origin(ast_node $site): string
	{
		$source = $site->source();
		$line = $source->location($site->byte_start())->line;
		$operand = $this->partition_origins ? "\0L" . $line . "\0" : (string) $line;
		return $operand . ', ' . Cpp_String_Literals::bytes($source->logical_path ?? $source->path);
	}

	/** Render resolved application names in a native declaration or body. Literal contents remain byte-exact. */
	private function scoped_spelling(string $code, string $scope, bool $body = false): string
	{
		if ($scope === '') return $code;
		$root = '::' . ($this->root === '' ? '' : $this->root . '::');
		$local = $scope . '::';
		$tokens = '~(?:"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'(?:\\\\.|[^\'\\\\])*\'|//[^\n]*|/\*[\s\S]*?\*/)(*SKIP)(*F)|'
			. '(?<![a-zA-Z0-9_:])((?:::)?(?:[a-zA-Z_]\w*::)+[a-zA-Z_]\w*)(\(\)|\()?~';
		return preg_replace_callback($tokens, function (array $match /** list<string> */) use ($root, $local, $body): string {
			$name = $match[1];
			$relative = str_starts_with($name, $root) ? substr($name, strlen($root)) : $name;
			$call = $match[2] ?? '';
			if (str_starts_with($relative, $local)) {
				$short = substr($relative, strlen($local));
				// Parenthesized ordinary lookup selects the prepared function even for arguments from another namespace.
				if ($body && $call === '(' && !str_contains($short, '::') && (str_starts_with($short, 'fn_') || str_starts_with($short, 'method_'))) {
					return '(' . $short . ')(';
				}
				return $short . $call;
			}
			if (!str_starts_with($name, '::') && !str_starts_with($name, 'scpp::') && !str_starts_with($name, 'std::')
				&& (preg_match('/::(?:fn|method|owner|weak|vector|hash)_/', $name)
				|| $this->headers?->names_nominal($name) || $this->headers?->names_nominal(Cpp_Identifier::split($name)->scope))) {
				return $root . $name . $call;
			}
			return $match[0];
		}, $code);
	}

	/** STATIC METHODS */
	public static function handle_header_name(record_type_definition $type): string
	{
		return 'handle_' . self::qualified_name($type->declaration) . '.hpp';
	}

	/** Typed lifetime operations are requested only by application owner declarations. */
	public static function application_handles(): string
	{
		static $header = null;
		return $header ??= \Scpp\Api\template('ownership/application_handles');
	}

	/** Shared private declaration for units using executable-relative PHP source paths. */
	public static function source_path_header(): string
	{
		return 'units/' . 'source_path' . '.hpp';
	}

	private static function dynamic_field_key(string $name): string
	{
		return 'scpp::boxed_key(scpp::string{' . Cpp_String_Literals::bytes($name) . '})';
	}

	/** Lower exact string concatenation into nested scopes at a synchronous statement boundary. */
	private static function string_concat(ast_expression $value): bool
	{
		return $value instanceof ast_binary_expression && $value->operator === binary_operator::concatenate
			&& $value->execution_type() instanceof type_string && $value->left_conversion === value_conversion::identity
			&& $value->right_conversion === value_conversion::identity;
	}

	/** @param list<string> $statements */
	private static function string_append_block(array $statements /** list<string> */): string
	{
		return "{\n\t" . str_replace("\n", "\n\t", implode("\n", $statements)) . "\n}";
	}

	/** @param list<string> $steps */
	private static function staged_call(string $call, array $steps /** list<string> */, string $return_clause, ?cpp_statement_setup $statement_setup): string
	{
		if ($statement_setup !== null) {
			$statement_setup->steps = $steps;
			return $call;
		}
		return $steps === [] ? $call : '([&]()' . $return_clause . ' { ' . implode(' ', $steps) . ' return ' . $call . '; }())';
	}

	private static function integer_spelling(int $integer /** int64 */): string
	{
		return $integer === \PHP_INT_MIN ? '(-9223372036854775807LL - 1LL)' : (string)$integer . 'LL';
	}
	/** First bridge for each inherited signature, in implementation order. @return method_adaptation[] */
	private static function variance_bridges(ast_record_declaration $record): array /** array<string,method_adaptation> */
	{
		$bridges = [];
		foreach ($record->definition->interface_adaptations as $bridge) {
			$bridges[self::virtual_name($bridge->contract)] ??= $bridge;
		}
		foreach ($record->methods as $method) {
			if ($method->adapted_base !== null) {
				$bridges[self::virtual_name($method->adapted_base)] ??= new method_adaptation($method->adapted_base, $method);
			}
		}
		return $bridges;
	}

	/** An inherited ordinary implementation may introduce its own dispatch slot alongside an adapted interface. */
	private static function exact_interface_slot(ast_record_declaration $record, ast_function_declaration $method): ?ast_function_declaration
	{
		foreach ($record->definition->interface_requirements($method->short_name) as $contract) {
			if (self::virtual_name($contract) === self::virtual_name($method)) return $contract;
		}
		return null;
	}

	/** Standalone inspection uses the same publication plan, embedding each generated header once. @param string[] $files */
	private static function inline_headers(string $text, array $files /** array<string,string> */): string
	{
		$seen = [];
		$expand = static function (string $body) use (&$expand, &$seen, $files): string {
			return preg_replace_callback('/^#include "([A-Za-z0-9_.-]+\.hpp)"$/m', static function (array $match /** list<string> */) use (&$expand, &$seen, $files): string {
				$path = 'units/' . $match[1];
				if (!isset($files[$path])) return $match[0];
				if (isset($seen[$path])) return '';
				$seen[$path] = true;
				return $expand(str_replace("#pragma once\n", '', $files[$path]));
			}, $body);
		};
		return $expand($text);
	}

	/** The descendant owns one native interface view for its inherited final virtual slots. */
	private static function final_view_name(ast_record_declaration $record): string
	{
		return 'scpp_final_view_' . self::qualified_name($record);
	}

	/** A virtual slot has the same native member name throughout its inheritance chain. */
	private static function virtual_name(ast_function_declaration $method): string
	{
		$name = self::name_component($method->short_name);
		$result = $method->return_type_def();
		$variant = $result instanceof shared_record_type_definition || $result instanceof class_union_type_definition;
		foreach ($method->parameters as $parameter) {
			if ($parameter->mode === passing_mode::value && ($parameter->type_def() instanceof shared_record_type_definition
				|| $parameter->type_def() instanceof class_union_type_definition)) $variant = true;
		}
		if (!$variant) return 'scpp_virtual_' . $name;
		$parts = [$result->name];
		foreach ($method->parameters as $parameter) $parts[] = $parameter->mode->name . ':' . $parameter->type_def()->name;
		return 'scpp_slot_' . $name . '_' . bin2hex(implode("\0", $parts));
	}

	/** Distinguish an explicit self-value constructor from native memberwise copy construction. */
	private static function self_value_constructor(ast_function_declaration $constructor): bool
	{
		return count($constructor->parameters) === 1 && $constructor->parameters[0]->type_def() === $constructor->parent->definition;
	}

	/** @return string[] Forwards for a callable whose arguments can include its enclosing collection. */
	public static function callable_forwards(owned_callable_type $type): array /** array<string,string> */
	{
		$collector = new Cpp_Signature_Forwards();
		self::visit_signature_type_dependencies($type, $collector->visit(...));
		return $collector->declarations;
	}

	/** Visit the receiver and outputs, then signature parameters in declaration order. @param \Closure(type_definition,bool=):void $visit */
	public static function visit_signature_application_types(ast_function_declaration $function, \Closure $visit): void
	{
		if ($function->has_receiver() && $function->parent instanceof ast_enum_declaration) $visit($function->parent->type_definition());
		$type = $function->return_type_def();
		if ($type instanceof generator_type_definition) {
			foreach ([$type->iteration_value_type(), $type->iteration_key_type()] as $output) {
				if ($output instanceof record_handle_definition || $output instanceof record_type_definition || $output instanceof enum_type_definition) $visit($output);
			}
		}
		self::visit_signature_type_dependencies($type, $visit);
		foreach ($function->parameters as $parameter) {
			self::visit_signature_type_dependencies($parameter->type_def(), $visit);
		}
	}

	/** Visit concrete and nominal dependencies at their position in the signature. @param \Closure(type_definition,bool=):void $visit */
	private static function visit_signature_type_dependencies(type_definition $type, \Closure $visit, bool $collection_slot = false): void
	{
		if ($type instanceof class_union_type_definition) {
			$visit($type->base);
			return;
		}
		if ($type instanceof owned_callable_type) $type = $type->signature;
		if ($type instanceof callback_type_definition) {
			self::visit_signature_type_dependencies($type->result, $visit);
			foreach ($type->inputs as $input) self::visit_signature_type_dependencies($input, $visit);
			return;
		}
		if ($type instanceof intersection_type_definition) {
			$visit($type);
			$visit($type->base);
			$visit($type->capability);
			return;
		}
		if ($type instanceof application_collection_type) {
			$visit($type);
			foreach ($type->concrete_types() as $argument) self::visit_signature_type_dependencies($argument, $visit, true);
			return;
		}
		if ($type instanceof segment_type) self::visit_signature_type_dependencies($type->element, $visit);
		if ($type instanceof application_optional_type || $type instanceof record_result_type_definition) self::visit_signature_type_dependencies($type->payload_type, $visit);
		if ($type instanceof record_handle_definition || $type instanceof record_type_definition || $type instanceof enum_type_definition) $visit($type, $collection_slot);
	}

	/** Follow only prepared casts of literal values and immutable constant declarations. */
	private static function constant_compound_operand(ast_expression $value): bool
	{
		while ($value instanceof ast_cast_expression) {
			if (!self::inert_scalar_conversion($value->type_def(), $value->conversion())) return false;
			$value = $value->operand;
		}
		if ($value instanceof ast_name_expression && !($value instanceof ast_qualified_data)) {
			$constant = $value->declaration();
			return $constant instanceof runtime_integer_constant || ($constant instanceof ast_constant_declaration
				&& self::inert_literal_argument($constant->initializer, $constant->type_def(), $constant->initialization()));
		}
		return $value instanceof ast_integer_expression || $value instanceof ast_float_expression || $value instanceof ast_keyword_expression;
	}

	/** Literal initialization cannot observe a sibling when the prepared scalar conversion cannot fail. */
	private static function inert_literal_argument(ast_expression $argument, type_definition $type, int $conversion): bool
	{
		// An owning conversion can allocate, and a lambda can snapshot a sibling's mutable storage.
		if ($type instanceof owned_callable_type) return false;
		return $argument instanceof ast_callable_reference || $argument instanceof ast_lambda_expression || (($argument instanceof ast_integer_expression || $argument instanceof ast_float_expression
			|| $argument instanceof ast_keyword_expression) && self::inert_scalar_conversion($type, $conversion));
	}

	/** A synchronous reader can borrow a reference parameter as its collection operand. */
	private static function plain_local_read(?ast_expression $argument, bool $collection_operand = false): bool
	{
		if (!$argument instanceof ast_name_expression) return false;
		$binding = $argument->local_binding();
		if ($binding instanceof ast_parameter_declaration) {
			if ($binding->type_reference instanceof ast_variadic_type_reference) return $collection_operand;
			return $collection_operand || $binding->mode === passing_mode::value;
		}
		return $binding !== null && $binding::class === ast_local_declaration::class;
	}

	/** Only plain, nonthrowing scalar conversions can move across an old-value read. */
	private static function inert_scalar_conversion(type_definition $type, int $conversion): bool
	{
		if (!$type->cpp_trivial_value()) return false;
		return match ($conversion) {
			value_conversion::identity, value_conversion::boolean_integer, value_conversion::integer_boolean,
			value_conversion::integer_widen, value_conversion::integer_proven, value_conversion::numeric_floating,
			value_conversion::floating_boolean, value_conversion::floating_integer_proven => true,
			default => false,
		};
	}

	private static function imports(string $flavor): string
	{
		return "using namespace ::scpp::types;\nusing namespace ::scpp::$flavor;\n";
	}

	/** Join adjacent emitter-owned namespace blocks in publication order. @param list<cpp_scoped_declaration> $fragments */
	public static function join_scoped(array $fragments /** list<cpp_scoped_declaration> */): cpp_scoped_declaration
	{
		$chunks = [];
		$only_scope = '';
		$previous = '';
		foreach ($fragments as $entry) {
			$fragment = $entry->declaration;
			if ($fragment === '') continue;
			$scope = $entry->scope;
			// A forward declaration is a single emitter-owned statement with no nested body.
			if ($scope === '' && str_starts_with($fragment, 'namespace ')
				&& preg_match('/^namespace ([\w:]+) \{\n(?:enum class|struct|class) [^{};\n]+;\n\}\s*$/D', $fragment, $match)) $scope = $match[1];
			if ($chunks === []) $only_scope = $scope;
			elseif ($scope !== $previous) $only_scope = '';
			if ($scope !== $previous && $previous !== '') $chunks[] = "}\n";
			if ($chunks !== [] && ($scope === '' || $scope !== $previous)) $chunks[] = "\n";
			if ($scope !== '') {
				$opening = "namespace $scope {\n";
				if ($scope !== $previous) $chunks[] = $opening;
				$fragment = substr(rtrim($fragment), strlen($opening), -1);
			}
			$chunks[] = str_ends_with($fragment, "\n") ? $fragment : $fragment . "\n";
			$previous = $scope;
		}
		if ($previous !== '') $chunks[] = "}\n";
		return new cpp_scoped_declaration($only_scope, implode('', $chunks));
	}

	public static function namespace_body(string $root, string $body): string
	{
		if ($body === '' || $body === "\n") return '';
		return $root === '' ? $body : "namespace $root {\n" . $body . "}\n";
	}

	/** The typed destination supplies the native type. Leave the signed minimum to the literal renderer. */
	private static function plain_integer_literal(ast_expression $value, int $conversion /** uint16 */): ?string
	{
		if (!($value instanceof ast_integer_expression)
			|| ($conversion !== value_conversion::identity && $conversion !== value_conversion::integer_proven)) {
			return null;
		}
		$integer = $value->integer();
		return $integer === \PHP_INT_MIN ? null : (string)$integer;
	}

	/** Escape individual bytes as Zhh. Keep C++ reserved underscores and our namespace delimiter out of components. */
	private static function name_component(string $name): string
	{
		return preg_replace_callback('/Z|[^A-Za-z0-9_]|^[_0-9]|_(?=_|$|(?:ns|m|by)(?:_|$))/',
			static fn(array $match /** list<string> */): string => 'Z' . bin2hex($match[0]), $name);
	}

	public static function qualified_name(ast_declaration_interface $declaration): string
	{
		return self::qualified_path($declaration->name());
	}

	public static function qualified_path(string $name): string
	{
		return implode('_ns_', array_map(self::name_component(...), explode('\\', $name)));
	}

	private static function property_name(ast_global_declaration $property): string
	{
		// A C++ member with the record's own name conflicts with an explicit constructor.
		return $property->short_name === $property->parent->short_name ? 'scpp_escape_static_self' : Cpp_Identifier::source($property->short_name);
	}

	public static function global_name(ast_global_declaration $declaration): string
	{
		if ($declaration->parent instanceof ast_record_declaration) {
			return $declaration->parent->definition->cpp_type() . '::' . self::property_name($declaration);
		}
		return 'var_' . self::qualified_name($declaration);
	}

	/** Ordinary direct calls can use the owning namespace; generated cursor and task entry points have their own ABI. */
	public static function function_scope(ast_function_declaration $method): string
	{
		$parent = $method->parent;
		if (!($parent instanceof ast_record_declaration)) {
			return !($parent instanceof ast_enum_declaration) && $method->namespace !== null && !$method->is_async && !($method->return_type_def() instanceof generator_type_definition)
				? Cpp_Identifier::application_namespace($method->namespace) : '';
		}
		if ($parent->namespace === null
			|| $method->is_constructor() || $method->is_destructor() || $method->has_virtual_dispatch()
			|| $method->is_async || $method->return_type_def() instanceof generator_type_definition
			|| ($method->instance !== null && $method->instance->called->declaration() !== $parent)) return '';
		return Cpp_Identifier::application_namespace($parent->namespace);
	}

	/** Ordinary scoped functions cannot end in an underscore; reserve it for the borrowed reader entry. */
	private static function reader_name(ast_function_declaration $function): string
	{
		$name = self::function_name($function);
		return $function->parent instanceof ast_record_declaration || self::function_scope($function) === ''
			? $name . 'collection_reader' : $name . '_collection_reader_';
	}

	/** Encode the native callable identity once for declarations, definitions and references. */
	public static function function_name(ast_function_declaration $declaration): string
	{
		if ($declaration->parent instanceof ast_record_declaration) {
			$scope = self::function_scope($declaration);
			if ($scope !== '') {
				$owner = str_replace('_', 'Z5f', self::name_component($declaration->parent->short_name));
				return $scope . '::method_' . $owner . '_' . self::name_component($declaration->short_name);
			}
			$owner = self::qualified_name($declaration->parent);
			if ($declaration->instance !== null && $declaration->instance->called->declaration() !== $declaration->parent) {
				$called = self::qualified_name($declaration->instance->called->declaration());
				return 'called_' . $called . '_m_' . $owner . '_m_' . self::name_component($declaration->short_name);
			}
			return 'method_' . $owner . '_m_' . self::name_component($declaration->short_name);
		}
		$scope = self::function_scope($declaration);
		return $scope === '' ? self::qualified_name($declaration) . '_' : $scope . '::fn_' . self::name_component($declaration->short_name);
	}
}
