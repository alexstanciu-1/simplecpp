<?php
declare(strict_types=1);
namespace scpp\compiler;
require 'compiler/boot.php';

$text = <<<'PHS'
/* é */ $list vector<int>=[];
echo "é $name {$rows['id']} {$row->title}!";
PHS;
$file = (new Source_Frontend())->parse(new source_file('spans', $text, flavor::php));
[$local, $echo] = $file->main()->body()->statements;
$joined = $local->type_reference;
if (!($joined instanceof ast_joined_type_reference)) throw new \LogicException('Expected joined >= token');
$nodes = [];
// Read expected results through the base API. The native fixture receives lexical inputs separately.
$visit = function (ast_node $node) use (&$visit, &$nodes): int {
    $kind = (new \ReflectionClass($node))->getShortName();
    $row = ['kind' => $kind, 'start' => $node->start, 'end' => $node->end];
    if ($node instanceof ast_string_token_slice || $node instanceof ast_interpolation_name) {
        $row += ['offset' => $node->offset, 'length' => $node->length];
    } elseif ($node instanceof ast_interpolation_index || $node instanceof ast_interpolation_field) {
        $row['receiver'] = $visit($node->receiver);
        if ($node instanceof ast_interpolation_index) $row['index'] = $visit($node->index);
        else $row['field'] = $node->field;
    }
    $row['expected'] = [$node->byte_start(), $node->byte_end(), $node->source_text()];
    $nodes[] = $row;
    return array_key_last($nodes);
};
$visit($echo);
$visit($joined);
foreach ($echo->values[0]->parts as $part) $visit($part);
echo json_encode(['source' => $text, 'tokens' => array_map(static fn(token $t) => [$t->offset, $t->length], $file->tokens->tokens),
    'nodes' => $nodes], JSON_THROW_ON_ERROR);
