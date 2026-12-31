<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';

/** Parse without preparing an application or requiring a concrete caller. */
function policy_file(string $source): ast_file_node
{
	return (new Source_Frontend())->collect(new source_file('policy.phs', $source, flavor::php),
		availability: (new type_availability())->with_library('fixture', []));
}

/** The diagnostic must identify the offending marker, including the second duplicate. */
function reject_policy(string $source, string $reason): void
{
	try {
		policy_file($source);
	} catch (diagnostic $error) {
		if (!str_contains($error->message_text, $reason) || $error->offset !== strrpos($source, '#[Specialize]')) throw $error;
		return;
	}
	throw new \RuntimeException("Accepted misplaced policy in $source");
}

$record = <<<'PHS'
data struct Box<A> {
    public A $value;
    #[Specialize] public function read():A { return $this->value; }
    #[Specialize] public function fetch<B>(B $arg):B { return $arg; }
    public function ordinary():A { return $this->value; }
}
PHS;
$function = 'function keep<T>(T $x):T { return $x; }';
$file = policy_file("#[Specialize] $function\n$record");
$origin = $file->functions()[0];
$box = $file->declaration_nodes[1];
$int = type_registry::integer();
$instance = Parser::generic_instance($origin, 'bound', [$int]);
if (!$origin->physical_specialization || !$instance->physical_specialization || $file->reflection_attributes
	|| $instance->modifier_start !== $origin->modifier_start || $file->tokens->text_at($origin->start) !== 'function' || $file->tokens->text_at($origin->modifier_start) !== '#[') {
	throw new \RuntimeException('Expected separate policy and function header anchors');
}
Parser::generic_body($instance);
foreach (['read'=>null, 'fetch'=>$int, 'ordinary'=>null] as $name => $argument) {
	$method = $box->method($name);
	$header = Parser::generic_method_header($box, $method, $argument);
	if ($method->physical_specialization !== ($name !== 'ordinary') || $header->physical_specialization !== $method->physical_specialization
		|| $header->modifier_start !== $method->modifier_start || $file->tokens->text_at($method->start) !== 'function') throw new \RuntimeException("Lost method policy for $name");
}
$unchanged = policy_file($record)->declaration_nodes[0];
$edited = policy_file(str_replace('#[Specialize] public function read', 'public function read', $record))->declaration_nodes[0];
if (!$unchanged->reuse_specializations($box) || $edited->reuse_specializations($box)) {
	throw new \RuntimeException('Method policy edit must invalidate layout reuse');
}
$reflection = policy_file('#[Specialize()] data struct Plain { #[Specialize.field()] public int $n; }');
if (count($reflection->reflection_attributes) !== 2 || policy_file($function)->functions()[0]->physical_specialization) {
	throw new \RuntimeException('Reflection syntax or default policy changed');
}
reject_policy("#[Specialize] #[Specialize] $function", 'Duplicate');
reject_policy('data struct Box<T> { #[Specialize] #[Specialize] public function read(T $v):T { return $v; } }', 'Duplicate');
foreach (['#[Specialize]', '#[Specialize] function plain():int { return 1; }', '#[Specialize] data struct Box<T> {}',
	'#[Specialize] $x=1;', 'class C { #[Specialize] public function read():int { return 1; } }',
	'data struct Box<T> { #[Specialize] public T $value; }', 'data struct Box<T> { #[Specialize] public function __construct() {} }'] as $source) {
	reject_policy($source, 'requires a generic function');
}
reject_policy("#[Specialize] export $function", 'shared export');
foreach (["#[Specialize()] $function", "#[Specialize(value:1)] $function", 'data struct Box<A> { public #[Specialize] function read():int { return 1; } }'] as $source) {
	try {
		policy_file($source);
	} catch (diagnostic) {
		continue;
	}
	throw new \RuntimeException("Accepted malformed marker in $source");
}
try {
	policy_file("export $record");
	throw new \RuntimeException('Accepted a specialized shared record export');
} catch (diagnostic $error) {
	if (!str_contains($error->message_text, 'shared export')) throw $error;
}
try {
	$box->install([]);
	throw new \RuntimeException('Accepted a specialized installed method');
} catch (diagnostic $error) {
	if (!str_contains($error->message_text, 'shared export')) throw $error;
}
echo "Specialization placement, header policy and record reuse passed\n";
