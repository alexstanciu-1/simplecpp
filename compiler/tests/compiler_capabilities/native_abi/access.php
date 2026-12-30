<?php
declare(strict_types=1);

use scpp\compiler\{Source_Frontend, source_file, entry_target, flavor};

$root = dirname(__DIR__, 4);
require $root.'/compiler/boot.php';
require $root.'/runtime_next/qualify.php';

$denied = [
	['return malloc(64);', 'Unknown function'],
	['return scpp\native\libc\first_bit(1);', 'Unknown function'],
	['return \scpp\native\mysql\available();', 'Unknown function'],
	['use function scpp\native\libc\first_bit as f; return f(1);', 'Unknown function import'],
	['use function scpp\native\libc\first_bit; return 0;', 'Unknown function import'],
	['namespace scpp\native; return 0;', 'Reserved native namespace'],
	['namespace scpp\native\libc; function first_bit(int $x):int{return $x;} return 0;', 'Reserved native namespace'],
];
foreach ($denied as [$body,$diagnostic]) {
	try {
		(new Source_Frontend())->prepare(new source_file('calls.phs',$body,flavor::php),new entry_target(31));
		throw new LogicException("Private binding unexpectedly accepted: $body");
	} catch (Throwable $e) {
		if (!str_contains($e->getMessage(), $diagnostic)) throw $e;
	}
}
$meta = json_decode(file_get_contents($root.'/runtime_next/metadata/core.json'),true,flags:JSON_THROW_ON_ERROR);
foreach (['input','role','unbounded','field','aggregate','namespace','writable','extent','report','second','result','projection'] as $fault) {
	$bad = $meta;
	switch ($fault) {
		case 'input': $bad['functions']['first_bit']['inputs'] = ['string']; break;
		case 'role': $bad['roles']['memory.release']['parameters'] = ['int']; break;
		case 'unbounded': array_pop($bad['functions']['write_stdout']['arguments']); break;
		case 'field': $bad['functions']['monotonic_part']['read_on_success'] = 'absent'; break;
		case 'aggregate': $bad['functions']['first_bit']['result'] = 'timespec'; break;
		case 'writable': unset($bad['functions']['read']['output']); break;
		case 'extent': $bad['functions']['read']['output']['limit'] = 1; break;
		case 'report': $bad['functions']['read']['output']['written'] = 'capacity'; break;
		case 'second': $bad['functions']['read']['inputs'][] = 'WritableBytes'; break;
		case 'result': $bad['functions']['read']['result'] = 'size_t'; break;
		case 'projection': array_pop($bad['functions']['read']['arguments']); break;
		case 'namespace': $bad['namespace'] = 'user'; break;
	}
	try {
		qualify($bad, __DIR__, 'false', []);
		throw new LogicException("Invalid contract accepted: $fault");
	} catch (RuntimeException $e) {
		if (!str_starts_with($e->getMessage(), 'Invalid native ABI contract:') || str_contains($e->getMessage(),'mismatch')) throw $e;
	}
}
echo count($denied)." access checks and 12 invalid metadata cases passed\n";
