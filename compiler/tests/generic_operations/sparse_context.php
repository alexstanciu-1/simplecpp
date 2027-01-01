<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';

/** Prepare an unused provider so a missing physical implementation cannot mask source diagnostics. */
function sparse_context(string $source, bool $trusted = true): ast_file_node
{
	$publication = new Symbol_Publication();
	$types = new type_availability();
	$file = (new Source_Frontend())->collect(new source_file('sparse.phs', $source, flavor::php),
		$publication, $trusted ? $types->with_buffer_operations() : $types);
	$files = ['entry'=>$file];
	Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	return $file;
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
data struct Table<K> where K:HashKey {
    private sparse_buffer<K> $items;
    public function count_key(K $key, int $start):int {
        $read_key function<K(int)> = fn(int $ignored):K => $key;
        $count = 0; $i = $start;
        while ($i > 0) {
            $item = __runtime_sparse_read($this->items, $i - 1);
            if (__scpp_key_equal($item, $key)) { $count = $count + 1; }
            $i = $i - 1;
        }
        return $count;
    }
}
return 8;
PHS;

// The explicitly typed symbolic closure ends physical collection before the loop. Sparse reads still borrow the key.
$file = sparse_context($source);
$family = array_find($file->declaration_nodes, static fn($node) => $node instanceof ast_generic_record_declaration);
$method = $family->methods['count_key']->shared_body;
$read = $method->body()->statements[3]->body->statements[0]->initializer;
if (!$read->borrowed || $read->type_def() !== $method->parameters[0]->type_def()
	|| !str_starts_with($method->generic_failure ?? '', 'element.callback_signature ')) {
	throw new \RuntimeException('Physical collection changed sparse key preparation');
}

foreach ([
	[str_replace('$i - 1', '"bad"', $source), true, 'Expected integer operand'],
	[str_replace('$this->items', '$i', $source), true, 'Expected a private sparse owner'],
	[$source, false, 'sparse_buffer'],
	['data struct Raw { private sparse_buffer<int> $items;
		public function size():int { return __runtime_sparse_count($this->items); } } return 8;', true, 'shared record projection'],
] as [$candidate, $trusted, $reason]) {
	try {
		sparse_context($candidate, $trusted);
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $reason)) throw $error;
		continue;
	}
	throw new \RuntimeException("Missing rejection for $reason");
}
