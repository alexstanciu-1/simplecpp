<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Explicit namespace-owned storage, published independently of the file's executable body.
 * PHP example: global $count int = 10; publishes var:count, or var:App\count inside App.
 * The initializer owns its checked literal value; reads link through the stable symbol entry.
 */
class ast_global_declaration extends ast_literal_declaration
{
	public function name(): string
	{
		return ($this->parent ?? null) instanceof ast_record_declaration
			? $this->parent->name() . '::' . $this->short_name : parent::name();
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::global_declaration;
	}

	public function symbol_key(): string
	{
		return 'var:' . $this->name();
	}

	/** Return: token position of the declared name, independent of inferred/explicit type. */
	public function name_position(): int /** uint32 */
	{
		if ($this->parent instanceof ast_record_declaration) {
			return $this->type_reference->start === $this->start + 1 ? $this->type_reference->end : $this->start + 1;
		}
		return $this->start + ($this->source()->flavor === flavor::php ? 1 : 2);
	}
}

/** Namespace storage initialized by a case and invalidated by edits to its owning enum. */
final class ast_enum_global_declaration extends ast_global_declaration implements dependency_watcher
{
	private ?Dependency_Watches $watches = null;
	private ?symbol_entry $entry = null;
	public private(set) ?int $initial_tag = null;

	/** Replace case dependencies before resolving the initializer again. */
	public function begin_evaluation(scope $symbols, Dependency_Watches $dependencies): void
	{
		$this->watches?->forget($this);
		$this->watches = $dependencies;
		$this->entry = $symbols->entry($this->symbol_key());
	}

	/** Publish the normalized storage value alongside its exact nominal type. */
	public function settle_case(type_definition $type, int $tag): void
	{
		$this->settle_type($type);
		$this->initial_tag = $tag;
	}

	public function dependency_source_key(): string
	{
		return $this->source()->path;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->initial_tag = null;
	}

	public function invalidate_dependencies(): void
	{
		$this->reset_preparation();
		$this->watches->changed($this->entry);
	}
}
