<?php

declare(strict_types=1);
namespace scpp\compiler;

/** PHP host implementation of the process module's interactive channel. */
final class process_channel
{
	/** PROPERTIES */
	private mixed $child;
	private mixed $input;
	private mixed $output;
	private int $deadline = 0;

	/** CONSTRUCTOR */
	/** @param list<string> $args */
	public function __construct(string $executable, array $args, string $cwd)
	{
		// Windows anonymous pipes reject nonblocking mode. Use selectable socket descriptors there.
		$descriptors = DIRECTORY_SEPARATOR === '/' ? [['pipe','r'], ['pipe','w']] : [['socket'], ['socket']];
		$this->child = proc_open([$executable, ...$args], [...$descriptors, STDERR], $pipes, $cwd === '' ? null : $cwd);
		if (!is_resource($this->child)) throw new \RuntimeException('Cannot start process channel');
		[$this->input, $this->output] = $pipes;
		if (!stream_set_blocking($this->input, false) || !stream_set_blocking($this->output, false)) {
			$this->close();
			throw new \RuntimeException('Cannot configure process channel');
		}
	}

	/** DESTRUCTOR */
	public function __destruct()
	{
		$this->close();
	}

	/** METHODS */
	private function __clone()
	{
	}

	/** Close both pipes and reap the child once, including on destruction. */
	public function close(): void
	{
		if (!is_resource($this->child)) return;
		fclose($this->input);
		fclose($this->output);
		proc_terminate($this->child, 9);
		proc_close($this->child);
		$this->child = null;
	}

	public function renew(int $timeout_ms): void
	{
		if (!is_resource($this->child)) throw new \RuntimeException('closed channel');
		if ($timeout_ms <= 0 || $timeout_ms > 0x7fffffff) throw new \RuntimeException('invalid timeout');
		$this->deadline = hrtime(true) + $timeout_ms * 1000000;
	}

	/** Advance the send offset and collect available output within the current deadline. */
	public function step(string $wire, int &$sent): string
	{
		if (!is_resource($this->child)) throw new \RuntimeException('closed channel');
		if ($sent < 0 || $sent > strlen($wire)) throw new \RuntimeException('invalid send offset');
		try {
			$left = $this->deadline - hrtime(true);
			if ($left <= 0) throw new \RuntimeException('timed out');
			$read = [$this->output];
			$write = $sent < strlen($wire) ? [$this->input] : [];
			$except = [];
			$ready = stream_select($read, $write, $except, intdiv($left, 1000000000), intdiv($left % 1000000000, 1000));
			if ($ready === false) throw new \RuntimeException('channel wait failed');
			if ($ready === 0) return '';
			$chunk = '';
			if ($read !== []) {
				$chunk = fread($this->output, 65536);
				if ($chunk === false || ($chunk === '' && feof($this->output))) throw new \RuntimeException('worker closed its output');
			}
			if ($write !== []) {
				$count = @fwrite($this->input, substr($wire, $sent, 65536));
				if ($count === false) throw new \RuntimeException('worker closed its input');
				$sent += $count;
			}
			return $chunk;
		} catch (\Throwable $error) {
			$this->close();
			throw $error;
		}
	}
}
