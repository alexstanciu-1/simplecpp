<?php
declare(strict_types=1);
namespace scpp\compiler;

require 'compiler/boot.php';

// Exercise both payload kinds through the real record-layout memo.
foreach ([1, 2] as $count) {
    $text = 'class Bad {public Missing $first;' . ($count === 2 ? 'public Unknown $second;' : '') . '}';
    $source = new source_file('model', $text, flavor::php);
    $file = (new Source_Frontend())->collect($source);
    $symbols = Symbol_Publication::completed(['model' => $file]);
    $record = $symbols->resolve('class:Bad');
    $layout = $record->definition;
    $layout->bind_layout('model', $symbols->entry($record->symbol_key()), new Dependency_Watches());
    $active = $failed = [];
    for ($i = 0; $i < 2; ++$i) {
        try {
            $layout->prepare_layout($symbols, $active, null, $failed);
            throw new \LogicException('Expected invalid layout');
        } catch (compiler_diagnostic $error) {
            if ($failed[$layout->name] !== $error || $active !== []) throw new \LogicException('Failed-layout memo or cleanup');
            if ($i === 0) $first = $error;
            elseif ($error !== $first) throw new \LogicException('Layout failure replaced on retry');
            $items = $error instanceof diagnostic_group ? $error->diagnostics : [$error];
            if (count($items) !== $count) throw new \LogicException('Failure kind or grouping changed');
            foreach ($items as $index => $item) {
                $name = ['Missing', 'Unknown'][$index];
                if ($item->source !== $source || $item->offset !== strpos($text, $name)
                    || $item->message_text !== 'Unsupported instance field type: ' . $name) {
                    throw new \LogicException('Original source, offset, message or order changed');
                }
            }
        }
    }
}
echo "Single and grouped layout failure identity passed\n";
