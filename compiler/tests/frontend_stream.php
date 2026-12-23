<?php
declare(strict_types=1);

use scpp\compiler\frontend_unix_stream;

require __DIR__ . '/../host/frontend_service.php';

/** Deterministic short writes and stalls without relying on socket buffer sizes. */
final class short_write_stream
{
	/** STATIC PROPERTIES */
	public static string $bytes = '';
	public static int $limit = 3;
	public static int $closed = 0;

	/** PROPERTIES */
	public $context;

	/** METHODS */
	public function stream_open($path, $mode, $options, &$opened_path): bool
	{
		return true;
	}

	public function stream_write(string $bytes): int
	{
		$count = min(strlen($bytes), self::$limit);
		self::$bytes .= substr($bytes, 0, $count);
		return $count;
	}

	public function stream_close(): void
	{
		self::$closed++;
	}
}

stream_wrapper_register('shortwrite', short_write_stream::class);
$type = new ReflectionClass(frontend_unix_stream::class);
$owner = $type->newInstanceWithoutConstructor();
$type->getConstructor()->invoke($owner, fopen('shortwrite://fixture', 'w'));
$alias = $owner;
$wire = "abcd\0efghi\n";
$alias->write_all($wire);
if (short_write_stream::$bytes !== $wire) throw new LogicException('Incomplete write');
short_write_stream::$limit = 0;
try {
	$alias->write_all('x');
	throw new LogicException('Stalled write succeeded');
}
catch (RuntimeException $error) {
	if ($error->getMessage() !== 'Cannot write service message') throw $error;
}
finally {
	$owner->close();
	$alias->close();
}
if (short_write_stream::$closed !== 1) throw new LogicException('Expected exactly one close');
