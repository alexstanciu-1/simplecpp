<?php
declare(strict_types=1);

use scpp\compiler\{diagnostic, flavor, source_file, Source_Frontend};

require_once __DIR__ . '/../boot.php';

/** Read an exact byte payload so newlines and host syntax survive registration unchanged. */
function fragment_bytes(int $length): string
{
	$bytes = '';
	while (strlen($bytes) < $length) {
		$part = fread(STDIN, min(65536, $length - strlen($bytes)));
		if ($part === false || $part === '') throw new RuntimeException('Incomplete fragment request');
		$bytes .= $part;
	}
	return $bytes;
}

try {
	$frontend = new Source_Frontend();
	$sources = [];
	echo "SCPP-FN/1\n";
	fflush(STDOUT);
	while (($line = fgets(STDIN, 128)) !== false) {
		if (preg_match('/^R ([0-9]+) ([0-9]+)\n$/D', $line, $fields)) {
			$path = fragment_bytes((int)$fields[1]);
			$id = count($sources);
			$sources[] = new source_file($path, fragment_bytes((int)$fields[2]), flavor::js);
			echo "R $id\n";
		} elseif (preg_match('/^P ([0-9]+) (-?[0-9]+)\n$/D', $line, $fields)) {
			$source = $sources[(int)$fields[1]] ?? throw new RuntimeException('Unknown fragment source');
			$offset = (int)$fields[2];
			try {
				$fn = $frontend->js_function_fragment($source, $offset);
				echo 'F ', $fn->body->byte_start(), ' ', $fn->body->byte_end(), ' ', $fn->byte_end(), ' ', count($fn->parameters), "\n";
				foreach ($fn->parameters as $parameter) {
					echo strlen($parameter->short_name), "\n", $parameter->short_name;
				}
			} catch (diagnostic|OutOfRangeException $error) {
				$at = $error instanceof diagnostic ? $error->offset : $offset;
				$message = $error->getMessage();
				echo "D $at ", strlen($source->path), ' ', strlen($message), "\n", $source->path, $message;
			}
		} else {
			throw new RuntimeException('Malformed fragment request');
		}
		fflush(STDOUT);
	}
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
