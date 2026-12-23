<?php
declare(strict_types=1);
namespace scpp\compiler;

// Run from the checkout with an installed standard collections SDK and disposable output.
require 'compiler/boot.php';
foreach (['host/sdk','host/library','05_backend/lowering/scalars'] as $file) require_once "compiler/$file.php";
[, $root, $out] = $argv;
mkdir($out);
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
	'sdk'=>['root'=>realpath($root),'sha256'=>trim(file_get_contents("$root/current"))]]);
$builder = new Library_Build($config,"$config->sdk/native-layout/facts.json",$out,false);
file_put_contents("$out/module.json",'{"name":"app","general_api":true,"sources":["main.phs"]}');
$source = <<<'PHS'
function unknown(const string &$s):int { return strlen($s); }
function check(const vector<string> &$v, vector<string> &$a, const hash<string,int> &$m):int {
    $sum = 0;
    $out = "";
    foreach ($v as $read) {
        $size = strlen($read);
        $sum += $size;
        if ($size > 0) { $sum += (int)$read[0]; }
    }
    foreach ($v as $join) { $out .= ","; $out .= $join; }
    foreach ($m as $k => $entry) { $sum += $k; $sum += strlen($entry); }
    foreach ($v as $compare) { if ($compare === "end") {break;} }
    foreach ($v as $exit) { if (strlen($exit) > 0) { return (int)$exit[0]; } continue; }
    foreach ($v as $out) { $sum += strlen($out); }
    foreach ($v as $alias) { $a->clear(); $sum += strlen($alias); }
    foreach ($v as $replace) { $a[0] = ""; $sum += strlen($replace); }
    foreach ($v as $call) { $sum += unknown($call); }
    foreach ($v as $edit) { $edit .= "!"; }
    foreach ($v as $consume) { $tmp = $consume; }
    foreach ($a as &$write) { $write = "x"; }
    return $sum;
}
return 0;
PHS;
file_put_contents("$out/main.phs",$source);
Generic_Policy::select_compact(true);
$program = (new Program_Frontend())->prepare($builder->session($out,"$out/tmp"),new entry_target(63));
$seen = [];
foreach ($program->files as $file) foreach ($file->functions() as $fn) {
	if ($fn->name() !== 'check') continue;
	foreach ($fn->body()->statements as $s) if ($s instanceof ast_foreach_statement) $seen[$s->value->short_name] = $s->mode->name;
}
$expected = array_fill_keys(['read','join','entry','compare','exit'], 'borrowed_read')
	+ array_fill_keys(['out','alias','replace','call','edit','consume'], 'owned') + ['write'=>'borrowed_write'];
if ($seen !== $expected) throw new \RuntimeException(json_encode($seen));
echo json_encode(array_count_values($seen)), "\n";
