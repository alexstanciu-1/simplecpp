<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Observe implementation decisions during one synchronous preparation.
 * The observer receives borrowed sites and must not retain syntax across edits. */
final class Generic_Routes
{
	private static ?\Closure $observer = null;

	/** Restore the outer observer even when the observed preparation fails. */
	public static function observe(\Closure $observer, \Closure $prepare): void
	{
		$previous = self::$observer;
		self::$observer = $observer;
		try {
			$prepare();
		} finally {
			self::$observer = $previous;
		}
	}

	public static function record(ast_node $site, string $route, string $reason, string $scope, int $line /** uint32 */): void
	{
		if (self::$observer !== null) (self::$observer)($site, $route, $reason, $scope, $line);
	}

	/** Eligibility collectors return false, while the plan and signature builders return null. */
	public static function decline(ast_node $site, string $reason, string $scope, int $line /** uint32 */): false
	{
		self::record($site, 'declined', $reason, $scope, $line);
		return false;
	}

	public static function unavailable(ast_node $site, string $reason, string $scope, int $line /** uint32 */): null
	{
		self::record($site, 'declined', $reason, $scope, $line);
		return null;
	}
}
