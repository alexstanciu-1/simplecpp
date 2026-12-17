<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One qualified SDK bundle. Only selected definitions participate in each unit's key. */
final class llvm_imports
{
	/** PROPERTIES */
	private string $bitcode;
	private string $digest;
	/** @var array<string,bool> Symbol to permission to replace an available definition. */
	private array $symbols = [];
	/** @var array<string,array<string,bool>> */
	private array $selected = [];

	/** CONSTRUCTOR */
	/** @param array<string,mixed> $context */
	public function __construct(string $sdk, string $profile, array $context)
	{
		$base = $sdk . '/scpp_llvm_helpers';
		$this->bitcode = $base . '.bc';
		$record = json_decode((string)@file_get_contents($base . '.json'), true);
		if (($record['version'] ?? null) !== 1 || !is_file($this->bitcode)) {
			throw new \RuntimeException('Build the scpp_llvm_helpers SDK target first');
		}
		if (($record['driver'] ?? null) !== ($context['components'][$context['compiler']] ?? false)
			|| ($record['support'] ?? null) !== llvm_toolchain::digest($sdk . '/libscpp_llvm_support.a')
			|| ($record['facts'] ?? null) !== llvm_toolchain::digest($sdk . '/native-layout/facts.json')
			|| ($record['bitcode'] ?? null) !== llvm_toolchain::digest($this->bitcode)) {
			throw new \RuntimeException('LLVM helper SDK mismatch, rebuild scpp_llvm_helpers');
		}
		$this->digest = $record['bitcode'];
		$groups = $record['profiles'][$profile] ?? null;
		if (!is_array($groups) || !$groups) throw new \RuntimeException('Unknown LLVM import profile: ' . $profile);
		foreach ($groups as $group) {
			$names = $record['groups'][$group] ?? null;
			if (!is_array($names) || !$names) throw new \RuntimeException('Invalid LLVM import group');
			foreach ($names as $name) {
				if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $name) || isset($this->symbols[$name])) {
					throw new \RuntimeException('Invalid or duplicate LLVM import symbol');
				}
				$this->symbols[$name] = $group === 'replace';
			}
		}
	}

	/** METHODS */
	/** Follow references in compiler-emitted text. Unused shared declarations have no dependency.
	 * The worker checks the actual LLVM types and uses again after parsing.
	 */
	public function plan(string $path, string $key): string
	{
		$ir = file_get_contents($path);
		// Scalar units and the great majority of unrelated files never need a call scan.
		preg_match_all('/^(?:declare |define available_externally )[^@\n]*@(\w+)\(/m', $ir, $declared);
		$candidates = array_intersect_key($this->symbols, array_flip($declared[1]));
		if (!$candidates) return $key;
		// Index only direct calls and function boundaries in the emitter's syntax.
		// In particular, literal text and unused declarations never introduce calls.
		$pattern = '/^(?:define (available_externally )?[^@\n]*@(\w+)\('
			. '|\h+(?:%[\w.]+ = )?(?:tail )?(?:call|invoke) [^@\n"]*@(\w+)\()/m';
		if (preg_match_all($pattern, $ir, $matches, \PREG_SET_ORDER) === false) {
			throw new \RuntimeException('Cannot index LLVM helper references');
		}
		$edges = [];
		$root = '';
		foreach ($matches as $match) {
			if (isset($match[3])) $edges[$root][$match[3]] = true;
			else $root = $match[1] === '' ? '' : $match[2];
		}
		$seen = [];
		$pending = [''];
		while ($pending) {
			$name = array_pop($pending);
			if (isset($seen[$name])) continue;
			$seen[$name] = true;
			if ($this->symbols[$name] ?? false) continue;
			foreach ($edges[$name] ?? [] as $callee => $_) $pending[] = $callee;
		}
		$selection = array_intersect_key($candidates, $seen);
		if (!$selection) return $key;
		$this->selected[$path] = $selection;
		return llvm_toolchain::key([$key, $this->digest, $selection]);
	}

	/** Send one immutable snapshot identity only when a dirty consumer participates.
	 * @param array<string,mixed> $request
	 */
	public function attach(array &$request): void
	{
		$needed = false;
		foreach ($request['units'] as [$input]) {
			if (isset($this->selected[$input])) $needed = true;
		}
		if (!$needed) return;
		$request['version'] = 2;
		$request['bundle'] = ['path' => $this->bitcode, 'digest' => $this->digest];
		foreach ($request['units'] as $i => [$input]) $request['units'][$i][] = (object)($this->selected[$input] ?? []);
	}
}
