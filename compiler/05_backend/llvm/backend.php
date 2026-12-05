<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the LLVM lowering before fingerprinting the compiler inputs. */
final class Llvm_Backend
{
	/** Keep backend selection stable across resident builds and reject misspellings. */
	public static function selected(): bool
	{
		static $fresh = null;
		if ($fresh !== null) return $fresh;
		$selected = match (getenv('SCPP_LLVM_BACKEND')) {
			false, '', 'llvm_try1' => false,
			'fresh' => true,
			default => throw new \RuntimeException('Unknown SCPP_LLVM_BACKEND. Choose llvm_try1 or fresh.'),
		};
		if ($selected) {
			require_once __DIR__ . '/scalar.php';
			require_once __DIR__ . '/module.php';
		}
		return $fresh = $selected;
	}
}
