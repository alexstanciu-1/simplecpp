<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Successful socket reply. Keep the decoded field order, numeric types and extension fields for PHP callers. */
final class frontend_service_reply
{
	/** @var mixed[] */
	public private(set) array $fields /** array<string,mixed> */;

	/** @param mixed[] $fields */
	public function __construct(array $fields /** array<string,mixed> */)
	{
		$this->fields = $fields;
	}

	public static function decode(string $line): self
	{
		$fields = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
		if (isset($fields['error'])) throw new \RuntimeException($fields['error']);
		if (!is_bool($fields['running'] ?? null)) throw new \RuntimeException('Invalid frontend status reply');
		return new self($fields);
	}
}

/** The service owns the listener across multiple independently owned accepted connections. */
final class frontend_unix_listener
{
	/** @param resource $handle */
	private function __construct(private mixed $handle)
	{
	}

	private function __clone(): void
	{
	}

	/** @return resource|false unix_connection */
	public function accept_handle(float $timeout): mixed
	{
		return $this->handle === null ? false : @stream_socket_accept($this->handle, $timeout);
	}

	public function close(): void
	{
		if ($this->handle === null) return;
		fclose($this->handle);
		$this->handle = null;
	}

	public static function bind(string $path): self
	{
		$server = stream_socket_server('unix://' . $path, $errno, $error);
		if ($server === false) throw new \RuntimeException('Cannot bind frontend socket: ' . $error);
		return new self($server);
	}
}

/** One connected Unix stream. Both client and accepted connections use the same framing. */
final class frontend_unix_stream
{
	/** CONSTRUCTOR */
	/** @param resource $handle Connected PHP stream, owned until close or final release. */
	private function __construct(private mixed $handle)
	{
	}

	/** METHODS */
	private function __clone(): void
	{
	}

	public function read_line(int $width): ?string
	{
		$line = fgets($this->handle, $width);
		return $line === false ? null : $line;
	}

	public function set_timeout(int $seconds): void
	{
		stream_set_timeout($this->handle, $seconds);
	}

	public function write_all(string $wire): void
	{
		while ($wire !== '') {
			$count = @fwrite($this->handle, $wire);
			if ($count === false || $count === 0) throw new \RuntimeException('Cannot write service message');
			$wire = substr($wire, $count);
		}
	}

	public function close(): void
	{
		if ($this->handle !== null) {
			fclose($this->handle);
			$this->handle = null;
		}
	}

	/** STATIC METHODS */
	public static function connect(string $path): ?self
	{
		$handle = @stream_socket_client('unix://' . $path, $errno, $error, 0.2);
		return $handle === false ? null : new self($handle);
	}

	/** The listener stays with the service loop. */
	public static function accept(frontend_unix_listener $listener, float $timeout): ?self
	{
		$handle = $listener->accept_handle($timeout);
		return $handle === false ? null : new self($handle);
	}
}

/** App-local, sequential host service; owns one frontend publication, never prepares or emits code. */
final class Frontend_Service
{
	private const SOCKET = '.scpp/compiler.sock';
	private const LOCK = '.scpp/compiler.lock';
	/** One hour after the last completed request. */
	public const IDLE_SECONDS /** uint32 */ = 3600;

	/**
	 * CLI client; only a frontend request starts a missing service.
	 *
	 * Return: JSON response.
	 *
	 * @return mixed[]
	 */
	public static function request(string $application, string $command = 'frontend'): array /** array<string,mixed> */
	{
		return self::request_reply($application, $command)->fields;
	}

	/** Send a command to the application frontend and decode its reply. */
	public static function request_reply(string $application, string $command): frontend_service_reply
	{
		require_once __DIR__ . '/inspection_writer.php';
		if (!in_array($command, ['frontend', 'status', 'stop'], true)) {
			throw new \RuntimeException('Expected frontend, status or stop');
		}
		$root = self::root($application);
		$cwd = getcwd();
		chdir($root); // Relative Unix-socket spelling avoids sockaddr_un's short absolute-path limit.
		try
		{
			if (file_exists('.scpp') || is_link('.scpp')) {
				self::directory();
			}
			$socket = self::connect();
			if (($socket === null) && ($command !== 'frontend')) {
				return new frontend_service_reply((new frontend_service_status(false))->fields());
			}
			if ($socket === null)
			{
				self::directory();
				$process = proc_open(['/usr/bin/setsid', '-f', \PHP_BINARY, __DIR__ . '/frontend_daemon.php',
						$root],
					[0 => ['file', '/dev/null', 'r'], 1 => ['file', '.scpp/compiler.log', 'a'],
						2 => ['file', '.scpp/compiler.log', 'a']], $pipes, $root,
					array_merge(getenv(), ['XDEBUG_MODE' => 'off']));
				if ((!is_resource($process)) || (proc_close($process) !== 0)) {
					throw new \RuntimeException('Cannot launch frontend service');
				}
				$deadline = microtime(true) + 5;
				do {
					usleep(50000);
					$socket = self::connect();
				}
				while (($socket === null) && (microtime(true) < $deadline));
				if ($socket === null) {
					throw new \RuntimeException('Frontend service did not start; see .scpp/compiler.log');
				}
			}
			try
			{
				$socket->set_timeout(3600);
				self::write($socket, new inspection_writer(['command' => $command]));
				$line = $socket->read_line(1048576);
				if (($line === null) || (!str_ends_with($line, "\n"))) {
					throw new \RuntimeException('Frontend service disconnected or timed out');
				}
				return frontend_service_reply::decode($line);
			}
			finally {
				$socket->close();
			}
		}
		finally {
			chdir($cwd);
		}
	}

	/**
	 * Run detached; the optional shorter idle interval supports deterministic lifecycle tests.
	 *
	 * $idle_seconds: positive seconds.
	 */
	public static function serve(string $application, int $idle_seconds /** uint32 */ = self::IDLE_SECONDS): void
	{
		require_once __DIR__ . '/inspection_writer.php';
		if ($idle_seconds < 1) {
			throw new \InvalidArgumentException('Idle interval must be positive');
		}
		$root = self::root($application);
		chdir($root);
		self::directory();
		$lock = fopen(self::LOCK, 'c');
		if ($lock === false) {
			throw new \RuntimeException('Cannot open frontend service lock');
		}
		// The service holds this lock for its entire lifetime. Concurrent starters simply exit.
		if (!flock($lock, \LOCK_EX | \LOCK_NB)) {
			fclose($lock);
			return;
		}
		$server = null;
		try
		{
			if (file_exists(self::SOCKET) || is_link(self::SOCKET)) {
				if (is_link(self::SOCKET) || (filetype(self::SOCKET) !== 'socket')) {
					throw new \RuntimeException('Frontend socket path is occupied by a non-socket');
				}
				unlink(self::SOCKET);
			}
			$server = frontend_unix_listener::bind(self::SOCKET);
			chmod(self::SOCKET, 0600);
			$compiler = new Project_Compiler();
			$current = null;
			$generation = 0;
			$last_activity = hrtime(true);
			$stop = false;
			while (!$stop)
			{
				$remaining = $idle_seconds - (hrtime(true) - $last_activity) / 1e9;
				if ($remaining <= 0) {
					break;
				}
				$client = frontend_unix_stream::accept($server, $remaining);
				if ($client === null) {
					continue;
				}
				try
				{
					$client->set_timeout(5);
					$line = $client->read_line(4096);
					if (($line === null) || (!str_ends_with($line, "\n"))) {
						throw new \RuntimeException('Incomplete service request');
					}
					$request = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
					$command = $request['command'] ?? '';
					if ($command === 'frontend')
					{
						$start = hrtime(true);
						require_once __DIR__ . '/library.php';
						$candidate = Library_Build::with_project($root, $root . '/.scpp', null, false,
							static fn(compilation_session $session) => $compiler->frontend($root, $current, candidate: $session));
						$elapsed = (hrtime(true) - $start) / 1e6;
						$counts = new frontend_change_counts(0, 0, count($candidate->removed_sources), 0);
						foreach ($candidate->entry->sources as $path => $unit)
						{
							if ($unit->status === change_status::none) {
								if (($unit->ast !== $current->entry->sources[$path]->ast)
									|| ($unit->ast->tokens !== $current->entry->sources[$path]->ast->tokens)) {
									throw new \LogicException('Frontend reuse lost AST/token identity');
								}
								$counts->reused++;
							}
							else {
								match ($unit->status) {
									change_status::added => ++$counts->added,
									change_status::changed => ++$counts->changed,
									change_status::removed => ++$counts->removed,
								};
							}
						}
						$report = new frontend_service_status(true, getmypid(), $root, $idle_seconds, ++$generation,
							$current === null ? 'full' : 'incremental', $elapsed, count($candidate->entry->sources),
							count($candidate->scope->declarations) - count($candidate->library_headers), $counts);
						// No external AST readers: after publication, this host can retire older generations.
						$candidate->previous = null;
						$candidate->removed_sources = [];
						$current = $candidate;
						unset($candidate);
						gc_collect_cycles();
					}
					elseif ($command === 'status' || $command === 'stop') {
						$stop = $command === 'stop';
						$report = new frontend_service_status(!$stop, getmypid(), $root, $idle_seconds, $generation);
					}
					else {
						throw new \RuntimeException('Unknown service command');
					}
					self::write($client, $report->ordered_fields());
				}
				catch (\Throwable $error) {
					try {
						self::write($client, new inspection_writer(['error' => $error->getMessage()]));
					}
					catch (\Throwable) {
					}
				}
				finally {
					$client->close();
					$last_activity = hrtime(true); // Processing time never counts toward idle expiry.
				}
			}
		}
		finally
		{
			if ($server !== null) {
				$server->close();
				unlink(self::SOCKET);
			}
			flock($lock, \LOCK_UN);
			fclose($lock); // Keep the lock inode: unlinking it would permit split ownership.
		}
	}

	private static function root(string $application): string
	{
		$root = realpath($application);
		if (($root === false) || (!is_dir($root))) {
			throw new \RuntimeException('Frontend service requires an application directory');
		}
		return $root;
	}

	/** Create and validate the app-local private service directory. */
	private static function directory(): void
	{
		if (is_link('.scpp')) {
			throw new \RuntimeException('Service directory must not be a symlink');
		}
		if ((!is_dir('.scpp')) && (!@mkdir('.scpp', 0700)) && (!is_dir('.scpp'))) {
			throw new \RuntimeException('Cannot create .scpp service directory');
		}
		foreach ([self::LOCK, self::SOCKET, '.scpp/compiler.log'] as $path) {
			if (is_link($path)) {
				throw new \RuntimeException('Service paths must not be symlinks');
			}
		}
	}

	private static function connect(): ?frontend_unix_stream
	{
		return frontend_unix_stream::connect(self::SOCKET);
	}

	/** Write a newline-framed reply. The caller retains the connection. */
	private static function write(frontend_unix_stream $stream, inspection_writer $message): void
	{
		$stream->write_all(json_encode($message->fields, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
	}
}
