<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Coordinate stages; IO and lexical rules remain in their stage owners. */
final class Source_Frontend
{
	public function scan_file(string $path, flavor $flavor): token_list
	{
		return $this->scan(File_Loader::load($path, $flavor));
	}

	public function scan(source_file $source): token_list
	{
		return (new Tokenizer($source))->tokenize();
	}

	/** Scan and parse one JS fn(...) { ... } at its original byte offset in an embedded source. */
	public function js_function_fragment(source_file $source, int $byte_offset /** uint32 */): ast_lambda_expression
	{
		$tokens = (new Tokenizer($source))->js_function_tokens($byte_offset);
		return Parser::js_function_fragment($tokens, 0);
	}

	public function parse_file(string $path, flavor $flavor): ast_file_node
	{
		return $this->parse(File_Loader::load($path, $flavor));
	}

	public function parse(source_file $source): ast_file_node
	{
		return $this->collect($source);
	}

	public function collect(source_file $source, ?declaration_sink $sink = null, type_availability $availability = new type_availability()): ast_file_node
	{
		return (new Parser($this->scan($source), $sink, $availability))->parse();
	}

	/** Reparse only a target entering or leaving implicit void file-body mode, reusing its tokens.
	 * @param array<string,ast_file_node> $files @return array<string,ast_file_node>
	 */
	public static function file_body_replacements(array $files, compilation_session $session): array
	{
		$targets = [];
		foreach ($files as $file) $targets += $file->file_calls;
		$entry = $session->entry_key();
		if ($targets !== [] && count($session->modules) > 1) {
			$units = $session->units();
			$owners = [];
			foreach ($files as $key => $file) {
				if (isset($units[$key])) $owners[$file->source()->path] = $units[$key]->module;
			}
			foreach ($files as $key => $file) {
				if ($file->file_calls === []) continue;
				$module = $units[$key]->module ?? null;
				if ($module === null) continue;
				foreach ($file->file_calls as $path => $call) {
					$target = $owners[$path] ?? null;
					if ($target === null || $target === $module) continue;
					$reachable = [$module->name => $module];
					$pending = [$module];
					while ($pending !== [] && !isset($reachable[$target->name])) {
						$next = array_pop($pending);
						$new = array_diff_key($next->dependencies, $reachable);
						$reachable += $new;
						array_push($pending, ...array_values($new));
					}
					if (!isset($reachable[$target->name])) throw new diagnostic($file->source(), $call->byte_start(), 'Required source belongs to an undeclared dependency: ' . $target->name);
				}
			}
		}
		$changed = [];
		foreach ($files as $key => $file) {
			$source = $file->source();
			if ($key === $entry || $source->flavor !== flavor::php) continue;
			$body = $file->declarations['file:' . $source->path] ?? null;
			if ($body !== null && $body->header_end !== $body->start) continue;
			$included = isset($targets[$source->path]);
			if ($included === ($body !== null)) continue;
			$changed[$key] = (new Parser($file->tokens, availability: $file->type_availability))->parse($included);
		}
		return $changed;
	}

	public function collect_file(string $path, flavor $flavor, ?declaration_sink $sink = null): ast_file_node
	{
		return $this->collect(File_Loader::load($path, $flavor), $sink);
	}

	public function prepare(source_file $source, entry_target $target): prepared_entry
	{
		$publication = new Symbol_Publication();
		$file = $this->collect($source, $publication);
		return Program_Preparation::prepare('entry', ['entry' => $file], $target, $publication->publish(['entry' => $file]))->entry;
	}

	/** Publish the core prototype once per compilation before source-owned preparation jobs start. @param array<string,ast_file_node> $changed */
	public static function prepare_core_interfaces(scope $symbols, array $changed /** array<string,ast_file_node> */): void
	{
		if (Stringable_Contract::SOURCE === null) return;
		$key = 'class:' . Stringable_Contract::NAME;
		if ($symbols->stringable !== null) return;
		foreach ($changed as $file) {
			// Includes import aliases and every source flavor. A mention in trivia only prepares an unused prototype.
			if (str_contains($file->tokens->source->content, Stringable_Contract::NAME)) {
				$symbols->stringable = self::core_interface($key);
				return;
			}
		}
	}

	/** Build a nominal signature through the same declaration and signature checks as authored interfaces. */
	private static function core_interface(string $key): ast_record_declaration
	{
		$source = new source_file('<Stringable>', Stringable_Contract::SOURCE, flavor::cpp);
		$file = (new Source_Frontend())->parse($source);
		$files = ['<Stringable>' => $file];
		$core = Symbol_Publication::completed($files);
		$dependencies = new Dependency_Watches();
		Program_Preparation::layouts($files, $core, $dependencies);
		Function_Preparation::declarations($core, $dependencies);
		return $core->resolve($key);
	}
}
