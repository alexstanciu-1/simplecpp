<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Existing void return identity; no value literals or variable storage are admitted by preparation. */
final class type_void extends type_definition
{
	/** STATIC PROPERTIES */
	private static ?self $instance = null;

	/** CONSTRUCTOR */
	private function __construct()
	{
		parent::__construct('void');
	}

	/** METHODS */
	/** A return-only contract has no argument slot, even when the corresponding task is available. */
	public function supports_async_parameter(): bool
	{
		return false;
	}

	public function return_behavior(): return_behavior
	{
		return return_behavior::no_value;
	}

	public function cpp_type(): string
	{
		return 'void';
	}

	/** STATIC METHODS */
	public static function instance(): self
	{
		return self::$instance ??= new self();
	}
}

/** Return contract for a synchronous call with no normal continuation. */
final class type_never extends type_definition
{
	private static ?self $instance = null;

	private function __construct()
	{
		parent::__construct('never');
	}

	public function return_behavior(): return_behavior
	{
		return return_behavior::no_continuation;
	}

	public function cpp_type(): string
	{
		return 'void';
	}

	public static function instance(): self
	{
		return self::$instance ??= new self();
	}
}
