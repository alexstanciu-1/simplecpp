<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualified batch executable for emitted LLVM text. No frontend or build graph state crosses this boundary. */
final class llvm_threaded
{
	/** PROPERTIES */
	public private(set) string $identity;
	public private(set) ?llvm_imports $imports = null;
	public private(set) int $imported /** uint32 */ = 0;
	private string $executable;
	/** @var array<string,int|bool> */
	private array $options;

	/** CONSTRUCTOR */
	/** @param array<string,mixed> $context
	 * @param string[] $flags
	 */
	public function __construct(string $sdk, array $context /** array<string,mixed> */, array $flags /** list<string> */,
		?string $profile, ?string $installed)
	{
		$this->executable = $installed ?? $sdk . '/scpp_llvm_executor';
		if (!is_file($this->executable) || !is_executable($this->executable)) {
			throw new \RuntimeException('Unavailable scpp_llvm_executor: ' . $this->executable);
		}
		if ($context['target'] !== 'x86_64-pc-linux-gnu' || !str_contains($context['version'], 'clang version 18.')) {
			throw new \RuntimeException('Threaded LLVM requires Linux x86-64 Clang 18');
		}
		$installation = @file($this->executable . '.sdk', \FILE_IGNORE_NEW_LINES);
		$library = null;
		if ($installation && (count($installation) === 2)
			&& preg_match('/clang version (18\.\d+\.\d+)\b/', $context['version'], $version)
			&& ($installation[0] === $version[1]) && str_starts_with($installation[1], '/')) {
			$path = realpath($installation[1]);
			foreach ($context['components'] as $component => $digest) {
				if ($path && realpath($component) === $path) $library = $digest;
			}
		}
		if ($library === null) throw new \RuntimeException('Threaded executor and Clang must share the same LLVM SDK');
		if ($installed !== null)
		{
			// The loader can select a different library from the one recorded at build time.
			$loaded = Llvm_Qualification::libraries($installed);
			$name = array_key_first($loaded);
			if ((count($loaded) !== 1) || !str_starts_with($name, 'libLLVM')
				|| !isset($context['libraries'][$name]) || (realpath($context['libraries'][$name]) !== $path)
				|| (realpath($loaded[$name]) !== $path)) {
				throw new \RuntimeException('Installed executor must load the qualified Clang LLVM library');
			}
		}
		$level = 0;
		$pie = true;
		$include = false;
		foreach ($flags as $flag) {
			if ($include) {
				$include = false;
				continue;
			}
			if ($flag === '-I') $include = true;
			elseif (preg_match('/^-O[0-3]$/D', $flag)) $level = (int)$flag[2];
			elseif ($flag === '-fPIE' || $flag === '-fPIC') $pie = $flag === '-fPIE';
			elseif ($flag === '-g' || str_starts_with($flag, '-O') || str_starts_with($flag, '-m')) {
				throw new \RuntimeException('Unsupported threaded LLVM option: ' . $flag);
			}
		}
		if ($profile !== null) {
			if ($level < 2) throw new \RuntimeException('LLVM helper imports require O2 or O3');
			require_once __DIR__ . '/llvm_imports.php';
			$this->imports = new llvm_imports($sdk, $profile, $context);
		}
		$this->options = ['version' => 1, 'level' => $level, 'pie' => $pie,
			'functions' => in_array('-ffunction-sections', $flags, true), 'data' => in_array('-fdata-sections', $flags, true)];
		$identity = ['threaded', $library, llvm_toolchain::digest($this->executable), $this->options];
		if ($installed !== null) {
			$identity[] = $installation;
		}
		$this->identity = llvm_toolchain::key($identity);
	}

	/** METHODS */
	/** Only a complete, validated response can authorize publishing any finished siblings.
	 * @param \Closure(string,string):void $accept Publish a validated temporary object to its planned destination.
	 * @param array<string,string> $dirty
	 * @return array<string,float>
	 */
	public function batch(\Closure $accept, array $dirty /** array<string,string> */, int $jobs /** uint32 */): array /** array<string,float> */
	{
		$units = [];
		try {
			foreach ($dirty as $input => $output) $units[] = [$input, Cpp_Publication::reserve($output)];
			$request = $this->options + ['lanes' => min(count($units), $jobs, 256), 'units' => $units];
			$this->imports?->attach($request);
			$process = Native_Build::execute([$this->executable], getcwd(), json_encode($request, \JSON_THROW_ON_ERROR));
			$rows = json_decode($process->stdout, true);
			if (!in_array($process->exit_code, [0, 3], true) || !is_array($rows) || !array_is_list($rows) || count($rows) !== count($units)) {
				throw new \RuntimeException('LLVM batch failed (' . $process->exit_code . '): ' . $process->stderr);
			}
			$errors = [];
			$totals = ['import' => 0.0, 'parse' => 0.0, 'optimize' => 0.0, 'codegen' => 0.0];
			foreach ($rows as $i => $row) {
				if (!in_array($row['status'] ?? null, ['ok', 'error', 'cancelled'], true)
					|| !is_string($row['diagnostic'] ?? null) || (!$process->exit_code && $row['status'] !== 'ok')) {
					throw new \RuntimeException('Invalid LLVM job response');
				}
				if (!is_int($row['imported'] ?? null) || ($row['imported'] < 0)
					|| (($this->imports === null) && ($row['imported'] !== 0))) {
					throw new \RuntimeException('Invalid import count');
				}
				$this->imported += $row['imported'];
				if ($row['status'] === 'error') $errors[] = $units[$i][0] . ': ' . $row['diagnostic'];
				foreach ($totals as $name => $time) {
					if (!is_numeric($row[$name] ?? null)) throw new \RuntimeException('Invalid LLVM timing');
					$totals[$name] += $row[$name];
				}
			}
			if ($process->exit_code && !$errors) throw new \RuntimeException('Incomplete LLVM batch');
			foreach ($units as $i => [$input, $temporary]) {
				if ($rows[$i]['status'] === 'ok') $accept($temporary, $dirty[$input]);
			}
			if ($errors) throw new \RuntimeException('LLVM compilation failed: ' . implode("\n", $errors));
			return $totals;
		}
		finally {
			foreach ($units as [, $temporary]) if (is_file($temporary)) unlink($temporary);
		}
	}
}
