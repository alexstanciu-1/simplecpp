<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] . '/boot.php');

/** A one-shot plan over prepared nodes for the isolated shared-storage compiler trial. */
final class Append_Trial
{
	public static bool $native = false;
	public static array $loops = [];
	public static array $cursor_appends = [];
	public static array $locals = [];
	public static array $appends = [];
	public static array $reads = [];

	private static function local(ast_expression $expr): ast_local_declaration
	{
		$local = $expr instanceof ast_name_expression ? $expr->local_binding() : null;
		if (!$local instanceof ast_local_declaration || !isset(self::$locals[spl_object_id($local)])) {
			throw new \DomainException('Trial requires a direct trial vector local');
		}
		return $local;
	}

	private static function read(ast_expression $expr, bool $borrow = false): void
	{
		if (self::independent_int($expr)) return;
		if ($expr instanceof ast_call_expression && $expr->arguments === [] && $expr->receiver === null
			&& $expr->type_def() === type_int64::instance()) return;
		if ($expr instanceof ast_index_expression) {
			self::local($expr->receiver);
			self::read($expr->index);
			self::$reads[spl_object_id($expr)] = $borrow;
		} elseif ($expr instanceof ast_field_expression) {
			self::read($expr->receiver);
		} elseif ($expr instanceof ast_binary_expression) {
			self::read($expr->left);
			self::read($expr->right);
		} else throw new \DomainException('Expression outside the append trial');
	}

	private static function trivial(type_definition $element): bool
	{
		if ($element === type_int64::instance()) return true;
		if (!$element instanceof record_type_definition) return false;
		$r = $element->declaration;
		if (!$r->is_data || $r->kind !== record_kind::structure || $r->base_reference !== null
			|| $r->methods !== [] || $r->interface_references !== []) return false;
		foreach ($r->fields as $field) {
			if ($field->type_def() !== type_int64::instance() || $field->initializer !== null) return false;
		}
		return true;
	}

	private static function independent_int(ast_expression $v): bool
	{
		return $v instanceof ast_integer_expression || ($v instanceof ast_name_expression
			&& $v->local_binding() instanceof ast_local_declaration && !($v->local_binding() instanceof ast_local_alias) && $v->type_def() === type_int64::instance());
	}

	// Trial slice: the condition and key read independent scalar locals/literals.
	// The body contains just the checked self-borrow and an independent scalar update.
	private static function prepare_cursor(ast_while_statement $loop): void
	{
		$body = $loop->body->statements;
		if (count($body) !== 2 || !($body[0] instanceof ast_append_statement)
			|| get_class($body[1]) !== ast_update_statement::class) return;
		$condition = $loop->condition;
		if (!($condition instanceof ast_binary_expression) || !self::independent_int($condition->left)
			|| !self::independent_int($condition->right)) return;
		$append = $body[0];
		$read = $append->value;
		if (!$read instanceof ast_index_expression || !self::independent_int($read->index)) return;
		$local = self::local($append->receiver);
		if (self::local($read->receiver) !== $local) return;
		self::$loops[spl_object_id($loop)] = $local;
		self::$cursor_appends[spl_object_id($append)] = true;
	}

	public static function prepare(ast_statement_block $block, string $fresh_kind): void
	{
		foreach ($block->statements as $s) {
			if (get_class($s) === ast_local_declaration::class) {
				$type = $s->type_def();
				if ($type === type_int64::instance()) {
					self::read($s->initializer);
					continue;
				}
				if (!$type instanceof vector_type_definition || !self::trivial($type->element_type)
					|| !$s->initializer instanceof ast_collection_expression || $s->initializer->elements !== []) {
					throw new \DomainException('Trial requires an empty trivial-element vector local');
				}
				self::$locals[spl_object_id($s)] = $type->element_type;
			} elseif ($s instanceof ast_append_statement) {
				self::local($s->receiver);
				$v = $s->value;
				if ($s->conversion() !== value_conversion::identity) throw new \DomainException('Trial requires exact elements');
				if (self::independent_int($v)) $kind = 'fresh';
				elseif ($v instanceof ast_keyed_collection_expression && $v->record_call !== null) {
					$kind = 'fresh';
					foreach ($v->record_call->arguments as $arg) {
						if (!self::independent_int($arg)) {
							// Preserve RHS effects, exceptions and any reads before growing.
							$kind = 'owned';
							self::read($arg);
						}
					}
				} else {
					$kind = $v instanceof ast_index_expression ? 'borrow' : 'owned';
					self::read($v, $kind === 'borrow');
				}
				self::$appends[spl_object_id($s)] = $kind === 'fresh' ? $fresh_kind : $kind;
			} elseif ($s instanceof ast_while_statement) {
				self::read($s->condition);
				self::prepare($s->body, $fresh_kind);
				if (self::$native) self::prepare_cursor($s);
			} elseif (get_class($s) === ast_update_statement::class && $s->local_def()->type_def() === type_int64::instance()) {
				continue;
			} elseif ($s instanceof ast_return_statement) self::read($s->value);
			else throw new \DomainException('Statement outside the append trial');
		}
	}
}

Append_Trial::$native = in_array('--writer', $argv, true);
$source = new source_file($argv[2], file_get_contents($argv[2]), flavor::php);
$entry = (new Source_Frontend())->prepare($source, new entry_target(31));
if (!in_array('--baseline', $argv, true)) Append_Trial::prepare($entry->body(), match ($argv[3] ?? '') {
	'--copy-only' => 'owned', '--trivial' => 'trivial', default => 'fresh',
});
echo (new Cpp_Emitter())->emit($entry);
