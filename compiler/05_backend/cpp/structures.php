<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source-owned cursor layout published after private lowering; no executable AST retained. */
final readonly class cpp_generator_layout
{
	public string $text;
	/** @var bool[] Required public headers. */
	public array $headers /** array<string,bool> */;
	/** @var type_definition[] Non-owning application type dependencies. */
	public array $types /** list<type_definition> */;

	/** @param bool[] $headers @param type_definition[] $types */
	public function __construct(string $text, array $headers /** array<string,bool> */, array $types /** list<type_definition> */)
	{
		$this->text = $text;
		$this->headers = $headers;
		$this->types = $types;
	}
}

/** Private resume emission state; scope links are non-owning and disappear after one function is lowered. */
final class cpp_resume_context
{
	public int $state /** uint32 */ = 0;
	public int $loop_id /** uint32 */ = 0;
	/** @var (ast_statement_block|ast_foreach_statement)[] Lexical scopes and suspended traversal resources. */
	public array $scopes /** list<ast_statement_block|ast_foreach_statement> */ = [];
	/** @var array[] Nearest loop supplies the scopes to leave and an optional for-update label. */
	public array $loops /** list<array{depth:int,update:?string}> */ = [];
}
