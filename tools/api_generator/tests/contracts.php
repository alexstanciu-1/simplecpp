<?php
 declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__.'/input.php';
require_once __DIR__.'/../php/scalars.php';
require_once __DIR__.'/../php/families.php';
require_once __DIR__.'/../php/render.php';
require_once __DIR__.'/../php/render_sequences.php';
require_once __DIR__.'/../php/render_modules.php';

$root = dirname(__DIR__, 3);
$storage = decode(readFile($root . '/runtime_next/metadata/storage.json'), 'physical storage');
physicalStorageHeader($storage);
foreach (['ordinary', 'aligned', 'bytes'] as $family) {
    $invalid = clone $storage;
    $invalid->{$family}[1] = 'free';
    rejects(fn() => physicalStorageHeader($invalid), 'Unsupported physical allocation pair');
}
foreach (['provider', 'release', 'failure'] as $field) {
    $invalid = clone $storage;
    unset($invalid->{$field});
    rejects(fn() => physicalStorageHeader($invalid), 'Unsupported physical allocation pair');
}
// Resource inputs share the compiler's 32-bit reference masks with ordinary module functions.
$resourceMasks = static function (int $arity): array {
    $operation = (object)['native' => 'probe', 'general' => ['probe'], 'result' => 'void',
        'parameters' => array_fill(0, $arity, 'file_stream'), 'mutable_parameters' => [0]];
    $io = (object)['types' => (object)['file_stream' => (object)['carriers' => []]], 'operations' => [$operation]];
    $plan = [];
    prepareResourceModules((object)['resource_modules' => (object)['io' => $io]], $plan);
    $binding = $plan['resource_modules']['io']['ops']['probe'];
    return [$binding['mutable'], $binding['mask']];
};
requireThat($resourceMasks(32) === [1, 0xFFFFFFFE], 'Lost the final const reference or overlapped mutable storage');
rejects(fn() => $resourceMasks(33), 'Too many module function parameters');

$metadata = readFile($root.'/runtime/metadata/runtime.json');
$hashes = readFile($root.'/tests/hash/publication.json');
$datetime = readFile($root.'/tests/datetime/publication.json');
$owners = readFile($root.'/tests/ownership/publication.json');
$prepare = fn(string $m, string $p): array => prepareRuntime(decode($m,'metadata'), decode($p,'publication'), $facts);
$core = readFile($root.'/runtime/metadata/publication.json');
$m = decode($metadata, 'metadata');
$m->text_builders->text_builder->to_string = ['write', 'string'];
rejects(fn() => $prepare(encode($m), $core), 'Invalid to_string builder');
$m = decode($metadata, 'metadata');
unset($m->capabilities->to_string);
requireThat(!isset($prepare(encode($m), $core)['to_string']), 'Unpublished text capability');
$hashPlan = $prepare($metadata, $hashes);
requireThat(count($hashPlan['hashes']['specializations']) === 4, 'Hash specializations lost');
foreach (['missing', 'throwing', 'incomplete'] as $invalid) {
    $m = decode($metadata, 'metadata');
    if ($invalid === 'missing') unset($m->hash->key_contracts->string);
    elseif ($invalid === 'throwing') $m->hash->key_contracts->int64->nonthrowing = false;
    else $m->hash->key_contracts->int64->equal = '@left@ == unknown';
    rejects(fn() => $prepare(encode($m), $hashes));
}
foreach (['key'=>'int8','value'=>'hash_int64_int64'] as $key=>$value) {
    $p = decode($hashes,'publication'); $p->hashes->specializations[0]->{$key} = $value;
    rejects(fn() => $prepare($metadata,encode($p)));
}
foreach (['carriers','string'] as $key) {
    $p = decode($hashes,'publication'); unset($p->{$key});
    rejects(fn() => $prepare($metadata,encode($p)));
}
$p = decode($hashes,'publication');
$p->hashes->specializations[] = $p->hashes->specializations[0];
rejects(fn() => $prepare($metadata,encode($p)), 'Duplicate hash');
$m = decode($metadata,'metadata'); $m->hash->key_policy = 'coerce';
rejects(fn() => $prepare(encode($m),$hashes));
$p = decode($hashes,'publication'); unset($p->string);
$p->hashes->specializations = [(object)['key'=>'int64','value'=>'int64']];
$p->carriers->specializations = [(object)['family'=>'nullable','payload'=>'int64']];
$integerOnly = $prepare($metadata,encode($p));
$integerOutput = render($integerOnly);
requireThat(!str_contains($integerOutput['public/scpp/output.hpp'], 'echo_string')
    && !str_contains($integerOutput['private/output_provider.hpp'], 'SCPP_OUTPUT_HAS_STRING'), 'Unavailable string output published');
requireThat(count($integerOnly['hashes']['specializations']) === 1, 'Integer-only hash publication failed');

$m = decode($metadata,'metadata'); $m->vector->initialization = 'unchecked';
rejects(fn() => $prepare(encode($m),readFile($root.'/runtime/metadata/publication.json')));
$m = decode($metadata,'metadata'); $m->vector->initialization->mode = 'unchecked';
rejects(fn() => $prepare(encode($m),readFile($root.'/runtime/metadata/publication.json')));

$dt = $prepare($metadata,$datetime);
requireThat(count($dt['datetime']['operations']) === 11, 'Datetime operations lost');
requireThat($dt['datetime']['build']['requires'] === 'scpp_runtime', 'Datetime dependency lost');
foreach (['carriers','string'] as $key) {
    $p = decode($datetime,'publication'); unset($p->{$key});
    rejects(fn() => $prepare($metadata,encode($p)));
}
foreach ([[],['unknown'],['sleep_millis','sleep_millis']] as $operations) {
    $p = decode($datetime,'publication'); $p->datetime->operations = $operations;
    rejects(fn() => $prepare($metadata,encode($p)));
}
$m = decode($metadata,'metadata'); $m->datetime->local_dst = 'reject_gaps';
rejects(fn() => $prepare(encode($m),$datetime));
$p = decode($datetime,'publication');
$p->datetime->operations = ['monotonic_nanos']; $p->types = ['uint64']; unset($p->string,$p->carriers);
requireThat(count($prepare($metadata,encode($p))['datetime']['operations']) === 1, 'Clock-only publication failed');

// Preparation and emission must both use the supplied native layouts.
$ownerPlan = prepareRuntime(decode($metadata,'metadata'),decode($owners,'publication'),$prepared);
$artifacts = render($ownerPlan);
requireThat(str_contains($artifacts['src/ownership.cpp'],'== 32 && alignof(std::shared_ptr<'), 'Emitter ignored supplied ownership layout');
requireThat(str_contains($artifacts['public/'.$ownerPlan['ownership']['header']],'alignas(16) unsigned char storage_[32]'), 'Public ownership layout drifted');
$conflict = $ownerPlan;
$conflict['ownership']['header'] = 'scpp/output.hpp';
rejects(fn() => render($conflict));
$conflict['ownership']['header'] = 'scpp/entry.hpp';
rejects(fn() => render($conflict));
requireThat(str_contains($artifacts['public/scpp/output.hpp'], 'void echo_int'), 'Missing core output API');
echo "Hash, datetime and target-layout publication contracts passed\n";
