<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Shared failure retained by layout preparation and reported by the host. */
abstract class compiler_diagnostic extends \RuntimeException
{
	/** Human-readable diagnostic including source locations. */
	abstract public function diagnostic_text(): string;
}

/** A source-language failure carrying the original source snapshot and byte offset, formatted as path:line:column. */
final class diagnostic extends compiler_diagnostic
{
	/** PROPERTIES */
	/** Native shared-owning; diagnostic retains source bytes. */
	public private(set) source_file $source;
	public private(set) string $message_text;
	/** Byte position including EOF. */
	public private(set) int $offset /** uint32 */;

	/** CONSTRUCTOR */
	/** $offset: byte position including EOF. */
	public function __construct(source_file $source, int $offset /** uint32 */,
		string $message, public private(set) ?int $span_start = null, public private(set) ?int $span_end = null)
	{
		$this->source = $source;
		$this->message_text = $message;
		$this->offset = $offset;

		$location = $source->location($offset);
		parent::__construct($source->path . ':' . $location->line . ':' . $location->column . ': ' . $message);
	}

	/** METHODS */
	public function diagnostic_text(): string
	{
		return $this->getMessage();
	}

	/** Preserve point diagnostics when a producer has only an insertion or error anchor. @return array<string,mixed> */
	public function structured(): array
	{
		require_once __DIR__ . '/../host/inspection_writer.php';
		return (new inspection_writer(['path' => $this->source->logical_path ?? $this->source->path,
			'start' => $this->span_start ?? $this->offset, 'end' => $this->span_end ?? $this->offset,
			'severity' => 'error', 'message' => $this->message_text]))->fields;
	}

}

/**
 * Minimal batch failure: all duplicate diagnostics, formatted one per line for the CLI.
 * Example: three declarations of ping produce two diagnostics, both naming the original location.
 */
final class diagnostic_group extends compiler_diagnostic
{
	/** @var diagnostic[] Native owning diagnostic values. */
	public private(set) array $diagnostics /** non-empty-list<diagnostic> */;

	/**
	 * Retain all diagnostics and expose their messages through one exception boundary.
	 *
	 * @param diagnostic[] $diagnostics
	 */
	public function __construct(array $diagnostics /** non-empty-list<diagnostic> */)
	{
		if ($diagnostics === []) {
			throw new \InvalidArgumentException('Empty diagnostic group');
		}
		$this->diagnostics = $diagnostics;
		parent::__construct(implode("\n", array_map(static fn(diagnostic $error): string => $error->getMessage(),
					$diagnostics)));
	}

	public function diagnostic_text(): string
	{
		return $this->getMessage();
	}

	/** The same field failure can reach several declarations through inline layout dependencies.
	 * @param array<string,diagnostic> $errors */
	public static function collect(array &$errors /** array<string,diagnostic> */, diagnostic|self $failure): void
	{
		foreach ($failure instanceof self ? $failure->diagnostics : [$failure] as $error) {
			$errors[$error->getMessage()] = $error;
		}
	}

	/** Preserve the ordinary exception for one diagnostic and order larger batches by source.
	 * @param array<string,diagnostic> $errors */
	public static function raise(array $errors /** array<string,diagnostic> */): void
	{
		if (count($errors) === 1) throw reset($errors);
		throw new self(Declaration_Diagnostics::ordered(array_values($errors)));
	}
}
