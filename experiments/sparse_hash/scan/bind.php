<?php
declare(strict_types=1);

$method = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR)['records']['Samples']['methods']['first'];
if ($method['projection']['places'] !== [[0,null],['this','items']]) throw new RuntimeException('Scan places changed');
$context = 'ctx_' . substr($method['symbol'], 7);
echo "namespace scpp_scalar {\nstruct $context {\n";
$args = [];
foreach ($method['projection']['providers'] as $name => [$slot, $kind]) {
    if ($slot !== 0) throw new RuntimeException('Unexpected binder');
    [$type, $args[]] = match ($kind) {
        'stride', 'element' => ['const scpp_generic::descriptor*', '&map_element<T>'],
        'buffer' => ['const scpp::detail::element_layout*', '&scpp_ir::buffer_owner<T>::layout'],
        'equality' => ['scpp_generic::equal_fn', 'eq'],
    };
    echo "    $type $name;\n";
}
echo "};\n}\nusing scpp_scalar::$context;\n#define SCAN_CALL {$method['symbol']}\n";
echo "extern \"C\" void SCAN_CALL(const $context*, const void*, const void*, void*);\n";
echo "template<class T> $context context(scpp_generic::equal_fn eq){return {" . implode(',', $args) . "};}\n";
