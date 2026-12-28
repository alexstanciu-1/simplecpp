<?php
declare(strict_types=1);
namespace scpp\compiler;
[, $stage, $project] = $argv;
require_once "$stage/compiler/boot.php";
require_once "$stage/compiler/host/compilation.php";
require_once "$stage/compiler/05_backend/emit_llvm_2/target.php";
require_once "$stage/compiler/05_backend/emit_llvm_2/renderer.php";
Generic_Policy::select_projected_locals(true);
Generic_Policy::select_compact(true);
$load = static function () use ($project, $stage): compilation_session {
    $session = (new Module_Loader("$stage/runtime_2", null, Llvm2_Target::abi(), [], false))->load($project);
    $session->select_scalar_target();
    return $session;
};
/** Compare all emitted unit digests from the published LLVM bundle. */
$products = static function (string $path): array {
    $manifest = json_decode(file_get_contents("$path/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
    return $manifest['artifacts'];
};
$compiler = new Incremental_Project($project, "$project/retained", new entry_target(31), llvm: true);
$base = file_get_contents("$project/type.phs");
$mtime = time();
$root = null;
foreach ([$base, str_replace('Blue=20', 'Blue=21', $base),
    'enum Color:int {case Red=12;}', str_replace('Blue=20', 'Blue=22', $base)] as $i => $contents) {
    file_put_contents("$project/type.phs", $contents);
    touch("$project/type.phs", ++$mtime);
    clearstatcache();
    $previous = is_file("$project/retained/llvm-manifest.json") ? $products("$project/retained") : null;
    $fresh = new Incremental_Project($project, "$project/fresh", new entry_target(31), llvm: true);
    if ($i === 2) {
        $messages = [];
        foreach ([$compiler, $fresh] as $client) {
            try {
                $client->run(candidate: $load());
                throw new \RuntimeException('Expected missing enum case');
            } catch (diagnostic|diagnostic_group $error) {
                $messages[] = $error->getMessage();
            }
        }
        if ($messages[0] !== $messages[1] || !str_contains($messages[0], 'Unknown enum case')
            || $previous !== $products("$project/retained")) throw new \RuntimeException('Unexpected failed generation');
        continue;
    }
    $compiler->run(candidate: $load());
    $fresh->run(candidate: $load());
    $root ??= $compiler->session()->entry->entry->ast;
    if ($root !== $compiler->session()->entry->entry->ast
        || $products("$project/retained") !== $products("$project/fresh")) throw new \RuntimeException('Incremental/fresh divergence');
}
