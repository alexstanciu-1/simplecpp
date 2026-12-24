<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualified LP64 offsets shared by both emitters and checked in the physical provider. */
final class sparse_header
{
	public const int DATA /** uint8 */ = 0;
	public const int CONTROLS /** uint8 */ = 8;
	public const int LIVE /** uint8 */ = 16;
	public const int LIMIT /** uint8 */ = 20;
	public const int EMPTY /** uint8 */ = 128;
	public const int DELETED /** uint8 */ = 254;
	public const int FIELDS /** uint8 */ = 56;
	public const int FIELD_BYTES /** uint8 */ = 32;
	public const int CHILD /** uint8 */ = 8;
	public const int COPY /** uint8 */ = 16;
}

/** One checked physical mutation with materialized words and borrowed input addresses. */
final class sparse_mutation implements lowered_operation
{
	/** PROPERTIES */
	public private(set) string $name;
	public private(set) string $layout;
	/** @var (scalar_place|string|int)[] Non-owning places or evaluated words. */
	public private(set) array $args /** list<scalar_place|string|int64> */;
	/** @var scalar_place[] Non-owning input places in declaration order. */
	public private(set) array $fields /** list<scalar_place> */;
	/** Non-owning destination in the current function. */
	public private(set) scalar_place $out;
	public private(set) ?int $member /** uint32 */;
	public private(set) bool $direct;

	/** CONSTRUCTOR */
	/**
	 * Keep whole-value transfer separate from projection, including projection of member zero.
	 * @param (scalar_place|string|int)[] $args
	 * @param scalar_place[] $fields
	 */
	public function __construct(string $name, string $layout, array $args /** list<scalar_place|string|int64> */,
		array $fields /** list<scalar_place> */, scalar_place $out, ?int $member /** uint32 */)
	{
		$this->name = $name;
		$this->layout = $layout;
		$this->args = $args;
		$this->fields = $fields;
		$this->out = $out;
		$this->member = $member;
		$this->direct = ($name === 'replace_live') && Generic_Policy::sparse_direct();
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return true;
	}
}

/** Translate prepared sparse operations into ordered projections, snapshots and physical mutations. */
trait Lowered_Sparse
{
	private function sparse_layout(ast_field_expression $base): string
	{
		return 'layout' . $this->function->signature->shared->record->storage_slot($base->field);
	}

	/** Keep the slot valid only through the immediate observer, acquisition or replacement. */
	private function sparse_slot(ast_probe_word $value): scalar_place
	{
		[$base, $index] = $value->args;
		$owner = $this->reference($base);
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf('sparse_slot', $owner, $this->value($index),
			slot: $slot, buffer: $this->sparse_layout($base), member: $value->member);
		return $slot;
	}

	/** All structural calls receive the current header after ordered argument evaluation. */
	private function sparse_operation(ast_probe_word $value): string
	{
		$base = $value->args[0];
		$name = substr($value->op, strlen('__runtime_'));
		$out = $this->function->place();
		if ($name === 'sparse_read') {
			$this->function->instructions[] = new collection_leaf('sparse_word', $this->sparse_slot($value), output: $out);
			return $this->function->load($out);
		}
		if (in_array($name, ['sparse_count', 'sparse_capacity', 'sparse_control'], true)) {
			$owner = $this->reference($base);
			$index = isset($value->args[1]) ? $this->value($value->args[1]) : 0;
			$this->function->instructions[] = new collection_leaf($name, $owner, $index, output: $out);
			return $this->function->load($out);
		}
		$fields = [];
		if ($name === 'sparse_replace') {
			$args = [$this->sparse_slot($value), $this->reference($value->args[$value->whole ? 2 : 3])];
			$name = 'replace_live';
		}
		elseif (($name === 'sparse_clear') || ($name === 'sparse_reset')) {
			$args = [$this->reference($base), (int)($name === 'sparse_reset')];
			$name = 'sparse_retire';
		}
		else
		{
			$args = [];
			foreach ($value->args as $i => $argument)
			{
				$role = $value->role($i);
				if (($role === '*') && !$value->whole) {
					$fields[] = $this->reference($argument);
				}
				else {
					$args[] = $role === 'i' ? $this->value($argument) : $this->reference($argument);
				}
			}
			if ($value->whole) $name = 'sparse_insert_value';
		}
		$this->function->instructions[] = new sparse_mutation($name, $this->sparse_layout($base), $args,
			$fields, $out, $value->member);
		return $this->function->load($out);
	}
}
