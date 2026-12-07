<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/scalar_ir.php';
require_once __DIR__ . '/expressions.php';
require_once __DIR__ . '/declarations.php';
require_once __DIR__ . '/records.php';
require_once __DIR__ . '/calls.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/structured.php';
require_once __DIR__ . '/cleanup.php';

/** Lower a prepared function with its lexical bindings and control destinations. */
final class Scalar_Function_Lowering
{
	use Scalar_Expressions;
	use Scalar_Calls;
	use Structured_Lowering;
	use Lowered_Control;
	use Lowered_Records;

	/** PROPERTIES */
	private scalar_function $function;
	private int $next_guard /** uint32 */ = 0;
	/** @var array<int,scalar_place|int|string> Prepared binding identity to storage or immutable operand. */
	private array $locals = [];
	/** @var array<string,scalar_place> Visible lexical aliases. */
	private array $aliases = [];

	/** @var array<int,scalar_signature> Prepared declaration identity to unit signature. */
	private readonly array $signatures;

	/** CONSTRUCTOR */
	/** @param array<int,scalar_signature> $signatures */
	public function __construct(array $signatures, private readonly Lowered_Declarations $declarations)
	{
		$this->signatures = $signatures;
	}

	/** METHODS */
	/** Lower statements in order with storage owned by this invocation. */
	public function body(ast_function_declaration $fn): scalar_function
	{
		$body = $fn->body();
		$body->require_prepared();
		$this->function = new scalar_function($this->signatures[spl_object_id($fn)]);
		$this->signature_layouts($fn);
		foreach ($fn->parameters as $i => $p) {
			if ($p->mode === passing_mode::value && isset($this->function->signature->records[$i])) {
				$this->locals[spl_object_id($p)] = $this->function->place($this->function->signature->records[$i]);
			}
			if ($p->mode !== passing_mode::value) $this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->records[$i] ?? 'i64');
		}
		// Reserve local storage for assignments; incoming references already designate their storage.
		foreach ($body->statements as $statement) {
			if ($statement::class !== ast_assignment_statement::class) continue;
			if ($statement->conversion() !== value_conversion::identity
				|| (!Lowered_Declarations::integer($statement->local_def()->type_def()) && $statement->local_def()->type_def() !== type_bool::instance() && !($statement->local_def()->type_def() instanceof record_type_definition))) Scalar_Lowering::unsupported($statement);
			if (!($statement->local_def()->type_def() instanceof record_type_definition)) $this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
		}
		foreach ($fn->parameters as $i => $p) {
			if ($p->mode === passing_mode::value) $this->initialize($p, 'p' . $i);
		}
		$this->statements($body->statements);
		if ($this->next_guard > 0) $this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		if (!isset($this->function->return_kind) && $this->function->signature->void) $this->function->return_kind = scalar_return::absent;
		if (!isset($this->function->return_kind)) {
			if (!$fn->is_implicit_entry || !$body->implicit_zero_exit) {
				if (!$this->has_flow) Scalar_Lowering::unsupported($fn);
				$this->function->return_kind = scalar_return::unreachable;
				return $this->function;
			}
			$this->function->return_kind = scalar_return::proven;
			$this->function->return_value = 0;
		}
		return $this->function;
	}

	/** Lower the sequence in the current lexical environment. @param ast_statement[] $statements */
	private function statements(array $statements): void
	{
		foreach ($statements as $statement) {
			if (isset($this->function->return_kind)) Scalar_Lowering::unsupported($statement);
			if ($this->control_statement($statement)) continue;
			if ($statement instanceof ast_echo_statement) {
				foreach ($statement->values as $v) {
					if (!$v instanceof ast_string_expression) Scalar_Lowering::unsupported($v);
					$this->function->instructions[] = new lowered_output($v->bytes());
				}
				continue;
			}
			if ($statement instanceof ast_throw_statement) {
				$this->function->instructions[] = new lowered_throw($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration) unset($this->aliases[$statement->declaration_key()]);
			if ($statement::class === ast_local_declaration::class && (Lowered_Declarations::integer($statement->type_def()) || $statement->type_def() === type_bool::instance())
				&& $statement->initialization() === value_conversion::identity) {
				$this->initialize($statement, $this->value($statement->initializer));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof record_type_definition) {
				$record = $statement->type_def()->declaration;
				if (isset($this->declarations->destructors[$record->name()])) {
					if ($this->function->region === null || !$statement->initializer instanceof ast_struct_default) Scalar_Lowering::unsupported($statement);
					$drop = $this->declarations->destructors[$record->name()];
					$this->function->destructors[$drop->record] = $drop;
					$this->function->instructions[] = new lowered_cleanup_local($drop, 'guard' . $this->next_guard++);
					continue;
				}
				$layout = $this->declarations->layout($statement->type_def(), $this->function);
				$place = $this->function->place($layout->name);
				$this->locals[spl_object_id($statement)] = $place;
				$this->initialize_record($place, $statement->initializer);
			} elseif ($statement instanceof ast_field_assignment && $statement->conversion === value_conversion::identity) {
				$place = $this->reference($statement->target);
				$this->function->store($place, $this->value($statement->value));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_int64::instance()) {
				$this->locals[spl_object_id($statement)] = $this->pack_snapshot($statement->initializer);
			} elseif ($statement instanceof ast_local_alias && $statement->type_def() === type_int64::instance()) {
				$this->aliases[$statement->declaration_key()] = $this->reference($statement->initializer);
			} elseif ($statement::class === ast_assignment_statement::class) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				if ($statement->operator === null) $value = $this->value($statement->value);
				else {
					if ($statement->execution_type() !== type_int64::instance() || ($statement->left_conversion() | $statement->write_back()) !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
					$op = match ($statement->operator) {
						binary_operator::add => scalar_opcode::add,
						binary_operator::subtract => scalar_opcode::subtract,
						binary_operator::multiply => scalar_opcode::multiply,
						default => Scalar_Lowering::unsupported($statement),
					};
					$value = $this->function->define($op, [$this->function->load($place), $this->value($statement->value)]);
				}
				$this->function->store($place, $value);
			} elseif ($statement::class === ast_index_assignment::class && $statement->conversion() === value_conversion::identity) {
				$this->function->define(scalar_opcode::pack_set, [$this->pack($statement->receiver), $this->value($statement->index), $this->value($statement->value)]);
			} elseif ($statement instanceof ast_return_statement && $statement->value === null && $this->function->signature->void) {
				$this->function->return_kind = scalar_return::absent;
			} elseif ($statement instanceof ast_call_statement) {
				$this->call($statement->value);
			} elseif ($statement instanceof ast_return_statement && $statement->value !== null) {
				if ($this->function->signature->return_origin !== null) {
					$this->function->return_value = $this->reference($statement->value);
					$this->function->return_kind = scalar_return::reference;
					continue;
				}
				$this->function->return_value = $this->value($statement->value);
				$this->function->return_kind = match ($statement->conversion()) {
					value_conversion::identity => scalar_return::integer,
					value_conversion::integer_checked => scalar_return::checked,
					value_conversion::integer_proven => scalar_return::proven,
					default => Scalar_Lowering::unsupported($statement),
				};
			} else Scalar_Lowering::unsupported($statement);
		}
	}

	/** Initialize a named binding at its declaration or parameter entry. */
	private function initialize(ast_local_binding $binding, int|string $value): void
	{
		$id = spl_object_id($binding);
		$target = $this->locals[$id] ?? null;
		if ($this->has_flow && $target === null) $target = $this->locals[$id] = $this->function->place();
		if ($target instanceof scalar_place) $this->function->store($target, $value);
		else {
			$this->locals[$id] = $value;
			if (Lowered_Declarations::integer($binding->type_def()) || $binding->type_def() === type_bool::instance()) $this->unplaced[$id] = true;
		}
	}

}
