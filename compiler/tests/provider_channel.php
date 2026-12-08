<?php
declare(strict_types=1);

use scpp\compiler\{Pipe_Provider, diagnostic, flavor, provider_exchange_request, provider_source_request, source_file};
require_once __DIR__ . '/../boot.php';

$work = sys_get_temp_dir() . '/provider-channel-' . bin2hex(random_bytes(6));
mkdir($work);
$worker = "$work/worker";
try {
	file_put_contents($worker, '#!' . PHP_BINARY . "\n" . <<<'WORKER'
<?php
file_put_contents('pid', (string)getmypid());
while ($line = fgets(STDIN)) {
	$r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
	$reply = json_encode(['id'=>$r['id'], 'version'=>1]) . "\n";
	if ($r['source'] === 'trickle') {
		foreach (str_split($reply) as $byte) { echo $byte; flush(); usleep(65000); }
	} else {
		usleep(280000);
		echo $reply;
		flush();
	}
}
WORKER);
	chmod($worker, 0700);
	$provider = new Pipe_Provider($worker, 'fixture', $work, 'fixture', reply_timeout_ms:450);
	$exchange = new ReflectionMethod($provider, 'exchange');
	$make = static fn(string $path) => new provider_exchange_request(
		new source_file($path, str_repeat('x', 262144), flavor::php), 0, new provider_source_request());
	// The batch takes longer than one deadline. Each valid acknowledgement buys a new interval.
	$exchange->invoke($provider, [$make('first'), $make('second')]);
	try {
		$exchange->invoke($provider, [$make('trickle')]);
		throw new RuntimeException('Partial bytes renewed the deadline');
	} catch (diagnostic $e) {
		if (!str_contains($e->getMessage(), 'timed out')) throw $e;
	}
	$pid = (int)file_get_contents("$work/pid");
	if ($pid < 1 || file_exists("/proc/$pid")) throw new RuntimeException('Provider survived timeout');
} finally {
	unset($provider);
	if (is_file("$work/pid")) unlink("$work/pid");
	unlink($worker);
	rmdir($work);
}
