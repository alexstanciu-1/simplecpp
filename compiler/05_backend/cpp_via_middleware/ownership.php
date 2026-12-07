<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ uses a lexical scope to release the saved owner on both exits. */
final class Cpp_Ownership implements Ownership_Backend
{
	/** PROPERTIES */
	public string $body = '';

	/** CONSTRUCTOR */
	public function __construct(private \Closure $operand, private string $name = '', private ?\Closure $field_place = null)
	{
	}

	/** METHODS */
	public function read_operand(ast_expression $source): string
	{
		return ($this->operand)($source);
	}

	public function capture_owner(ast_name_expression $source): string
	{
		$this->body = 'auto selected_owner = ' . $this->read_operand($source) . '; auto& selected_payload = *selected_owner.operator->(); ';
		return 'selected_payload';
	}

	public function capture_argument(ast_expression $argument, int $slot, bool $reference): string
	{
		$name = 'selected_argument_' . $slot;
		$this->body .= ($reference ? 'auto& ' : 'const auto ') . $name . ' = ' . $this->read_operand($argument) . '; ';
		return $name;
	}

	/** Keep the field's selected owner alive in the same scope as the method receiver. */
	public function capture_field_reference(ast_field_expression $field, int $slot): string
	{
		$steps = [];
		$place = ($this->field_place)($field, $slot, $steps);
		$name = 'selected_argument_' . $slot;
		$steps[] = "auto& $name = $place;";
		$this->body .= implode(' ', $steps) . ' ';
		return $name;
	}

	/** @param list<mixed> $arguments */
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, array $arguments): string
	{
		$args = implode(', ', [$receiver, ...$arguments]);
		return "([&]() { {$this->body}return {$this->name}($args); }())";
	}

	public function store_and_return(ast_field_expression $target, mixed $value): void
	{
		$this->body = "\tconst auto stored_value = $value;\n\t" . $this->read_operand($target) . " = stored_value;\n\treturn stored_value;";
	}

	/** STATIC METHODS */
	/** Select the native adapter for an implicit view using the shared lifetime decision. */
	public static function implicit(ast_expression $syntax, type_definition $from, type_definition $to, int $conversion, string $value, Cpp_Adapters $adapters): ?string
	{
		$intersection = $from instanceof intersection_type_definition || $to instanceof intersection_type_definition;
		if ($intersection) {
			if (!in_array($conversion, [value_conversion::owner_view, value_conversion::intersection_base, value_conversion::intersection_capability], true)) return null;
		} elseif (!$from instanceof shared_record_type_definition || !$to instanceof shared_record_type_definition
			|| $to->payload->declaration->kind !== record_kind::interface_type
			|| !in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view], true)) return null;

		return Owning_View::implicit($syntax, $conversion, static function(View_Input $input, View_Result $result, bool $required) use ($intersection, $from, $to, $conversion, $adapters, $value): string {
			$request = $intersection ? Cpp_Intersection_View::request($from, $to, $conversion, $result === View_Result::acquire)
				: Cpp_Shared_View::implicit($from, $to, $required, $result);
			return $adapters->call($request, [$value]);
		});
	}

	/** Ask for the same typed adapter used by the direct C++ emitter. */
	public static function access(ast_object_access_expression $site, \Closure $operand, Cpp_Adapters $adapters, bool $guard = false): string
	{
		return Owning_View::access($site, $operand, static function(ast_object_access_expression $source, string $value, View_Input $input, View_Result $result) use ($adapters, $guard): string {
			$request = Cpp_Object_Access::request($source->operand->type_def(), $source->target_type(), $source->test, $source->dynamic_check(), borrow: $guard, preserve: $result === View_Result::acquire);
			return $adapters->call($request, [$value]);
		});
	}

	/** Keep selection fixed for the resident process. */
	public static function enabled(): bool
	{
		static $selected = null;
		return $selected ??= match (getenv('SCPP_CPP_BACKEND')) {
			false, '', 'cpp' => false, 'cpp_via_middleware' => true,
			default => throw new \RuntimeException('Unknown SCPP_CPP_BACKEND'),
		};
	}
}

/** C++ holds an early write target in the statement scope, including through exceptions. */
trait Cpp_Selected_Field_Write
{
	/** Keep receiver evaluation and the field presence check ahead of any staged RHS work.
	 * @param array<string,mixed> $globals @param array<string,mixed> $declarations @param array<string,bool> $headers
	 */
	private function selected_field_write(ast_field_assignment $write, array &$globals, array &$declarations, array &$headers): string
	{
		$selection = [];
		return Selected_Field_Write::emit($write, function(ast_field_expression $field) use (&$globals, &$declarations, &$headers, &$selection): string {
			$place = $this->retained_place($field->receiver, $globals, $declarations, $headers, $selection);
			$selection[] = 'auto& write_target = (' . $place . ').' . Cpp_Identifier::source($field->field) . ';';
			return 'write_target';
		}, function(ast_expression $rhs, int $conversion, type_definition $type) use (&$globals, &$declarations, &$headers, &$selection): string {
			[$value, $steps] = $this->staged_operand($rhs, $globals, $declarations, $headers);
			array_push($this->async_steps, ...$selection, ...$steps);
			foreach ($type->conversion_headers($conversion) as $header) $headers[$header] = true;
			return $this->conversion($type, $conversion, $value, $rhs);
		}, fn(string $target, string $value): string => $this->async_statement("$target = $value;"));
	}
}
