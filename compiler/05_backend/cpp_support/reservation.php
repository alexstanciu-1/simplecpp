<?php
declare(strict_types=1);

namespace scpp\compiler;

/** Holds the bundle's shared or exclusive lock until the last reservation leaves scope. */
final class cpp_bundle_reservation
{
	public private(set) bool $present;
	private mixed $handle /** file_lock_handle */;

	private function __construct(bool $present, mixed $handle /** file_lock_handle */)
	{
		$this->present = $present;
		$this->handle = $handle;
	}

	/** Reserve the bundle directory for reading or writing without creating absent inputs on a read. */
	public static function acquire(string $directory, bool $writing): self
	{
		clearstatcache(true);
		if (!$writing && !is_dir($directory) && !is_link($directory) && !file_exists($directory)) {
			return new self(false, null);
		}
		if (is_link($directory) || !is_dir($directory)) {
			throw new \RuntimeException('Expected a dedicated nonsymlink program output directory');
		}
		$path = $directory . '/.scpp-bundle.lock';
		if (is_link($path) || (file_exists($path) && !is_file($path))) {
			throw new \RuntimeException('Invalid program bundle lock');
		}
		$lock = @fopen($path, !$writing && is_file($path) ? 're' : 'ce');
		if ($lock === false) throw new \RuntimeException('Cannot open program bundle lock');
		try {
			if (!flock($lock, $writing ? \LOCK_EX : \LOCK_SH)) throw new \RuntimeException('Cannot lock program bundle');
			clearstatcache(true);
			return new self(true, $lock);
		} catch (\Throwable $error) {
			fclose($lock);
			throw $error;
		}
	}
}
