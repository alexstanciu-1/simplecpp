<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Authored member syntax and lexical provenance for a declaration such as trait Counter { ... }. */
final class ast_trait_declaration extends ast_field_owner
{
	use ast_declaration;

	/** @var ast_type_reference[] Direct uses in authored order. */
	public private(set) array $uses /** array<string,ast_type_reference> */;
	public private(set) int $body_start /** uint32 */;
	/** @var ast_record_member[] Authored members in lexical order. */
	public private(set) array $members /** list<ast_record_member> */;

	/** @param ast_instance_field[] $fields @param ast_record_member[] $members @param ast_type_reference[] $uses */
	public function __construct(string $name, ?string $namespace, int $start /** uint32 */, int $end /** uint32 */,
		int $body_start /** uint32 */, array $fields /** array<string,ast_instance_field> */, array $members /** list<ast_record_member> */, array $uses /** array<string,ast_type_reference> */)
	{
		parent::__construct($start, $end, $fields);
		$this->short_name = $name;
		$this->namespace = $namespace;
		$this->body_start = $body_start;
		$this->members = $members;
		$this->uses = $uses;
		foreach ($uses as $use) $use->attach($this);
		ast_instance_field::attach_all($fields, $this);
		foreach ($members as $member) $member->attach($this);
	}
}

/** Sparse source-owned inventory. Only a source declaring or using a trait allocates one. */
final class trait_file_context
{
	/** Original parse of this file if recomposition preserves trait declarations from it. */
	public private(set) ?ast_file_node $authored_root = null;

	public function retain_origins(ast_file_node $input): void
	{
		$context = $input->trait_context;
		$this->origins = $context->origins;
		if ($this->origins !== []) $this->authored_root = $context->authored_root ?? $input;
	}

	/** @var ast_trait_declaration[] */
	public array $origins /** array<string,ast_trait_declaration> */ = [];
	/** @var ast_type_reference[] */
	public array $uses /** list<ast_type_reference> */ = [];
	/** @var array<string,array<string,ast_trait_declaration>> Direct spelling to reachable origins in composition order. */
	public array $bindings /** array<string,array<string,ast_trait_declaration>> */ = [];
}
