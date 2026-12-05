<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish newline-delimited build reports from one retained coordinator. Watch mode polls the selected project. */
final class Llvm_Host
{
	/** Observe edits and report each accepted publication or diagnostic until the input stream closes. */
	public static function run(string $mode, string $app, string $facts, string $out): int
	{
		$project = new Llvm_Project($app, Native_Target::load($facts), $out, $facts);
		$watch = $mode === 'watch';
		$last_error = null;
		$previous_modules = null;
		$revision = 0;
		$runnable_ir = 0;
		$initial = $watch;
		while (true) {
			$explicit = false;
			$request = $initial ? 'initial' : 'poll';
			if (!$initial) {
				$read = [STDIN];
				$write = $except = null;
				$ready = stream_select($read, $write, $except, $watch ? 0 : null, $watch ? 250000 : null);
				if ($ready === false) throw new \RuntimeException('Cannot wait for LLVM build requests');
				if ($ready) {
					$request = fgets(STDIN);
					if ($request === false) return 0;
					$request = trim($request);
					if ($request === 'stop') return 0;
					if (!in_array($request, ['build', 'rescan'], true)) throw new \RuntimeException('Expected build, rescan or stop');
					$explicit = true;
				}
			}
			$initial = false;
			$bodies = [];
			try {
				$report = $project->run(static function(string $source, ast_function_declaration $fn) use (&$bodies): void {
					$bodies[] = $source . '#' . ($fn->is_implicit_entry ? 'main' : $fn->name());
				}, $explicit && $request === 'rescan');
				$changed = $report['rendered'] !== [] || $previous_modules !== $report['modules'] || $last_error !== null;
				if ($changed) $runnable_ir = ++$revision;
				$previous_modules = $report['modules'];
				$last_error = null;
			} catch (\RuntimeException $error) {
				$message = $error->getMessage();
				$changed = $message !== $last_error;
				if ($changed) ++$revision;
				$last_error = $message;
				$report = ['error' => $message];
			}
			if ($changed || $explicit) {
				echo json_encode($report + ['bodies' => $bodies, 'pid' => getmypid(), 'revision' => $revision,
					'published_ir_revision' => $runnable_ir, 'trigger' => $request], JSON_THROW_ON_ERROR), "\n";
				fflush(STDOUT);
			}
		}
	}
}
