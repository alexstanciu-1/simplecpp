<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Coordinates whole-program admission, declaration settlement and body preparation before producing an emission handle.
 * Stage 3. Preserve the declaration barrier before scheduling any ordinary or generic body.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class Program_Preparation
{
	/**
	 * Settle every signature before preparing any body; publish the program only after all bodies succeed.
	 *
	 * Stage 3. Schedule ordinary and generic bodies only after all signatures settle.
	 * @param array<string,ast_file_node> $files
	 */
	#[Migrated('M01')]
	#[Action('prepare_program')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function prepare(string $entry_path, array $files /** array<string,ast_file_node> */,
		entry_target $target, ?scope $symbols = null, ?compilation_session $session = null): prepared_program
	{
		if ($session?->scope !== null) {
			throw new \LogicException('Live incremental symbols require Incremental_Preparation');
		}
		$composed = Trait_Composition::replacements($files);
		if ($composed !== []) {
			$files = array_replace($files, $composed);
			if ($session !== null) {
				$units = $session->units();
				foreach ($composed as $key => $file) $units[$key]->ast = $file;
			}
			$symbols = null;
		}
		foreach ($files as $file) {
			$file->begin_preparation();
			$file->reset_implementations();
			foreach ($file->declaration_nodes as $node) {
				if ($node instanceof ast_function_declaration) {
					Function_Preparation::reset($node);
				}
				elseif ($node instanceof ast_literal_declaration) {
					$node->reset_preparation();
				}
			}
		}
		if (!isset($files[$entry_path])) {
			throw new \RuntimeException('Selected entry is not in the source inventory: ' . $entry_path);
		}
		$symbols ??= Symbol_Publication::completed($files);
		$errors = Declaration_Diagnostics::program($files, $symbols);
		if ($errors !== []) {
			throw new diagnostic_group($errors);
		}
		foreach ($files as $path => $file) {
			$path = (string) $path;
			self::admit($file, $path === $entry_path && $file->type_availability->library === null);
			if ($file->type_availability->interface_digest !== null) {
				foreach ($file->declaration_nodes as $decl) {
					if ($decl instanceof ast_global_declaration && $session?->runtime_worker_lifetime?->ast === $file
						&& $decl->parent instanceof ast_record_declaration && $decl->parent->name() === 'runtime_workers\\ProcessPool'
						&& $decl->short_name === 'instance' && $decl->initializer instanceof ast_keyword_expression && $decl->initializer->word === 'null') continue;
					if ($file->type_availability->library !== null && ($decl instanceof ast_global_declaration || $decl instanceof ast_file_body)) {
						throw new diagnostic($file->source(), $decl->byte_start(), 'Unsupported library initialization');
					}
					if ($decl instanceof ast_function_declaration && $file->type_availability->imported($decl->symbol_key()) !== null) {
						throw new diagnostic($file->source(), $decl->byte_start(), 'Conflicting imported function');
					}
				}
			}
		}
		$dependencies = new Dependency_Watches();
		foreach ($files as $key => $file) {
			foreach ($file->declaration_nodes as $node) {
				if ($node instanceof ast_function_declaration) {
					$node->bind_source_key((string) $key);
				}
			}
		}
		Source_Frontend::prepare_core_interfaces($symbols, $files);
		Literal_Declaration_Preparation::declarations($symbols, $dependencies);
		$method_families = self::declaration_contracts($files, $symbols, $dependencies, reflection: $session?->reflection ?? false);
		$exports = $session?->type_availability->library !== null ? Library_Exports::validate($files, $session->runtime_2, $session->runtime_collections_generation) : [];
		Import_Preparation::files($files, $symbols);
		foreach ($files as $file) {
			$main = $file->main();
			if ($main !== null) {
				$main->settle_return_type(type_registry::integer());
			}
		}
		if ($session !== null) {
			$session->dependency_watches = $dependencies;
		}
		$weak_provider = $session?->runtime_weak_identity;
		foreach ($files as $file) {
			if ($file === $weak_provider?->ast) continue;
			try {
				Function_Preparation::bodies($file, $symbols, $dependencies);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		try {
			(new Preparation())->entry($files[$entry_path], $target, $symbols, $dependencies);
		} catch (diagnostic|diagnostic_group $error) {
			diagnostic_group::collect($errors, $error);
		}
		if ($errors !== []) diagnostic_group::raise($errors);
		self::prepare_weak_identity($session, $symbols, $dependencies);
		self::requested_implementations($method_families, $symbols, $dependencies, exports: $exports);
		// Completing a concrete generic or static body can discover the first provider call.
		if ($weak_provider !== null && $dependencies->needs_weak_identity() !== $session->weak_identity_active) {
			self::prepare_weak_identity($session, $symbols, $dependencies);
			self::requested_implementations($method_families, $symbols, $dependencies, exports: $exports);
		}
		if ($weak_provider !== null && !$session->weak_identity_active) unset($files[$weak_provider->key]);
		$dependencies->validate_reference_calls();
		$dependencies->validate_projection_calls();
		$dependencies->validate_workers();
		Receiver_Ownership::settle($files, $dependencies);
		foreach ($files as $file) {
			$file->settle_preparation();
		}
		$entry = new prepared_entry($files[$entry_path], $target);
		return new prepared_program($entry_path, $files, $entry, $session, $dependencies);
	}

	/**
	 * Bind owners and collect field and signature errors before preparing dependent bodies.
	 *
	 * Stage 3. Publish signatures before dependent concrete and symbolic bodies read them.
	 * @param array<string,ast_file_node> $files
	 * @return ast_generic_record_declaration[]
	 */
	#[Migrated('M01')]
	#[Action('declaration_contracts')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_SIGNATURE)]
	public static function declaration_contracts(array $files /** array<string,ast_file_node> */, scope $symbols, Dependency_Watches $dependencies,
		?preparation_work $work = null, bool $reflection = false): array /** list<ast_generic_record_declaration> */
	{
		$layouts = [];
		$method_families = [];
		$enum_globals = [];
		foreach ($files as $key => $file) {
			foreach ($file->declaration_nodes as $record) {
				if ($record instanceof ast_enum_declaration) Enum_Preparation::declaration($record, $symbols, $dependencies);
				if ($record instanceof ast_enum_global_declaration && !$record->type_ready()) $enum_globals[$key][] = $record;
				if ($record instanceof ast_record_declaration) {
					$record->definition->bind_layout((string) $key, $symbols->entry($record->symbol_key()), $dependencies);
					if (!$record instanceof ast_generic_record_declaration) $layouts[] = $record->definition;
					else {
						if ($record->adoptions) Collection_Roles::bind($record, $record->adoptions, $record->source(), $record->byte_start());
						if ($file->type_availability->source_collection !== null) Collection_Roles::bind_source($record);
						$method_families[] = $record;
					}
				}
			}
		}
		foreach ($enum_globals as $key => $globals) {
			foreach ($globals as $global) Literal_Declaration_Preparation::enum_global($global, $symbols, $dependencies);
			$work?->change_source((string) $key);
		}
		$active = [];
		$pending = $failed = $errors = [];
		foreach ($layouts as $layout) {
			try {
				if ($layout->prepare_layout($symbols, $active, $work, $failed) === record_layout_state::awaiting_union_fields) $pending[] = $layout;
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		// Union fields require complete ancestry. Signatures can still be checked after a layout failure.
		foreach ($errors === [] ? $pending : [] as $layout) {
			try {
				$layout->finish_union_fields($symbols);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($errors === []) foreach ($layouts as $layout) Library_Projection::verify_declaration($layout->declaration);
		if ($errors === [] && $reflection) {
			require_once __DIR__ . '/reflection.php';
			Reflection_Preparation::bind($files);
		}
		Function_Preparation::declarations($symbols, $dependencies, $errors);
		return $method_families;
	}

	/** Resolve generic and late-bound static bodies to a common fixed point. @param list<ast_generic_record_declaration> $method_families
	 * @param list<ast_function_declaration> $exports */
	public static function requested_implementations(array $method_families /** list<ast_generic_record_declaration> */, scope $symbols,
		Dependency_Watches $dependencies, ?preparation_work $work = null, array $exports = []): int /** uint32 */
	{
		Generic_Record_Methods::check_families($method_families, $symbols, $dependencies);
		$total = $dependencies->generic_record_methods()?->prepare_templates($symbols, $dependencies, $work) ?? 0;
		require_once __DIR__ . '/shared_generics.php';
		Shared_Generics::settle($dependencies);
		$dependencies->generic_record_methods()?->verify_templates();
		do {
			$methods = $dependencies->generic_record_methods();
			$functions = $dependencies->generic_functions($methods !== null || $exports !== []);
			$graph = null;
			if ($functions) {
				$graph = new Shared_Generics($methods?->templates() ?? []);
			}
			$roots = $exports;
			foreach ($methods?->templates() ?? [] as $template) {
				if ($template->parent->generic_origin->exported) {
					$template->mark_exported();
					$roots[] = $template;
				}
			}
			foreach ($roots as $export) {
				if (!$graph->demand($export, $symbols, $export->dependency_source_key(), null)) {
					throw new diagnostic($export->source(), $export->byte_start(), 'Unsupported generic export: ' . $export->name());
				}
			}
			// Publish method roots into this graph before resolving their closed free calls.
			// A newly prepared free body can in turn request another method on the next pass.
			$previous_count = [$functions?->count(), $methods?->count()];
			$prepared = $methods?->prepare($symbols, $dependencies, $work, $graph) ?? 0;
			$prepared += $functions?->prepare($symbols, $dependencies, $work, $graph) ?? 0;
			// Static bodies can request collection methods, and generic bodies can select static targets.
			$called = $dependencies->called_methods()?->prepare($symbols, $dependencies, $work) ?? 0;
			$total += $prepared + $called;
			$current_count = [$dependencies->generic_functions()?->count(), $dependencies->generic_record_methods()?->count()];
		} while (($called && ($dependencies->generic_record_methods() || $dependencies->generic_functions()))
			|| ($dependencies->generic_record_methods() !== null && ($prepared !== 0 || $previous_count !== $current_count)));
		if ($graph) {
			$methods?->expose($graph);
			$functions->publish_graph($graph, $work);
		}
		return $total;
	}

	/** Activate only the installed body owner. Retire its generic call edges when the last consumer disappears. */
	public static function prepare_weak_identity(?compilation_session $session, scope $symbols, Dependency_Watches $dependencies,
		?preparation_work $work = null): int
	{
		$provider = $session?->runtime_weak_identity;
		if ($provider === null) return 0;
		$active = $dependencies->needs_weak_identity();
		$prepared = 0;
		foreach ($provider->ast->functions() as $function) {
			$body = $function->optional_body();
			if ($body === null) continue;
			if ($active && !$body->is_prepared()) {
				(new Preparation())->function_body($body, $symbols, null, $dependencies);
				$prepared++;
			} elseif (!$active) {
				$dependencies->forget($body);
				if ($body->is_prepared()) Function_Preparation::reset_body($body);
				$work?->complete($provider->key, $body);
			}
		}
		$session->select_weak_identity($active);
		return $prepared;
	}

	/** Only the explicitly selected entry may contain executable statements. */
	public static function admit(ast_file_node $file, bool $is_entry): void
	{
		if (Stringable_Contract::NAME !== null && isset($file->declarations[$key = 'class:' . Stringable_Contract::NAME])) {
			$conflict = $file->declarations[$key];
			throw new diagnostic($file->source(), $conflict->byte_start(), 'Cannot redeclare core interface ' . Stringable_Contract::NAME);
		}
		if ($is_entry && ($body = $file->declarations['file:' . $file->source()->path] ?? null) !== null) {
			throw new diagnostic($file->source(), $body->byte_start(), 'A file with include as cannot be the application entry');
		}
		$main = $file->main();
		if ($is_entry && $main === null && $file->source()->flavor !== flavor::php) {
			throw new diagnostic($file->source(), strlen($file->source()->content), 'Entry slice requires an explicit value return');
		}
		if ((!$is_entry) && ($main !== null)) {
			$span = $main->body()->statements[0];
			throw new diagnostic($span->source(), $span->byte_start(),
				'Top-level executable statements are only allowed in the selected entry');
		}
	}
}

/**
 * Propagate owning receiver requirements across borrowed calls and both sides of dispatch slots.
 * Stage 3. Share receiver borrow propagation across concrete and symbolic calls.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::OWNERSHIP)]
#[MigrationPending('M08')]
final class Receiver_Ownership
{
	/** @param array<string,ast_file_node> $files */
	public static function settle(array $files, Dependency_Watches $dependencies, ?preparation_work $work = null): void
	{
		$dependencies->validate_inline_classes();
		if (!$dependencies->has_owning_receivers() && !($work?->has_receiver_contracts() ?? false)) return;
		$methods = [];
		$required = [];
		$records = [];
		$pending = [];
		foreach ($files as $file) {
			foreach ($file->declaration_nodes as $node) {
				if ($node instanceof ast_record_declaration) $records[] = $node;
				if (!$node instanceof ast_function_declaration) continue;
				if (!$node->has_receiver() && !$node->optional_body()?->unavailable_receiver_calls) continue;
				$methods[] = $node;
				if ($node->optional_body()?->owns_receiver) $pending[] = $node;
			}
		}
		if ($pending !== []) {
			$edges = [];
			foreach ($methods as $method) {
				foreach ($method->optional_body()?->receiver_calls ?? [] as $call) {
					$edges[spl_object_id($call->implementation())][] = $method;
				}
			}
			foreach ($records as $record) {
				$type = $record->definition;
				foreach ($type->interface_requirements() as $contract) {
					for ($ancestor = $type; $ancestor !== null; $ancestor = $ancestor->base()) {
						$implementation = $ancestor->declaration->methods[$contract->short_name] ?? null;
						if ($implementation !== null) {
							self::slot($edges, $implementation, $contract);
							break;
						}
					}
				}
				foreach ($record->methods as $method) {
					if (!$method->is_override) continue;
					for ($base = $type->base(); $base !== null; $base = $base->base()) {
						if (isset($base->declaration->methods[$method->short_name])) {
							self::slot($edges, $method, $base->declaration->methods[$method->short_name]);
							break;
						}
					}
				}
			}
			while ($pending !== []) {
				$id = spl_object_id(array_pop($pending));
				if (isset($required[$id])) continue;
				$required[$id] = true;
				foreach ($edges[$id] ?? [] as $next) $pending[] = $next;
			}
			foreach ($methods as $method) {
				foreach ($method->optional_body()?->unavailable_receiver_calls ?? [] as $call) {
					if (isset($required[spl_object_id($call->implementation())])) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Method requires an established receiver owner');
					}
				}
			}
		}
		$signature = [];
		foreach ($methods as $method) {
			$method->needs_receiver_control = isset($required[spl_object_id($method)]);
			if ($method->needs_receiver_control) $signature[$method->symbol_key()] = true;
		}
		$work?->publish_receiver_contracts($signature, $files);
	}

	/** @param array<int,list<ast_function_declaration>> $edges */
	private static function slot(array &$edges, ast_function_declaration $implementation, ast_function_declaration $contract): void
	{
		if ($implementation === $contract || $implementation->is_static) return;
		$edges[spl_object_id($implementation)][] = $contract;
		$edges[spl_object_id($contract)][] = $implementation;
	}
}

/**
 * Check the public ABI only after canonical declaration signatures have settled.
 * Stage 3. Check export eligibility after canonical ordinary and substituted signatures settle.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::TYPES, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M05')]
final class Library_Exports
{
	/** @param array<string,ast_file_node> $files @return list<ast_function_declaration> */
	public static function validate(array $files, bool $runtime_2, ?string $collections): array
	{
		$roots = $projections = $reachable = [];
		foreach ($files as $file) foreach ($file->declaration_nodes as $fn) {
			if ($fn instanceof ast_record_declaration && !$fn instanceof ast_generic_record_declaration && $fn->exported) {
				$projections[$fn->name()] = $fn;
			}
			if (!$fn instanceof ast_function_declaration || !$fn->exported) continue;
			$name = $fn->name();
			if ($fn->generic_parameters) {
				if ($fn->is_async || $fn->returns_reference || $fn->variadic_slot() !== null
					|| !$fn->return_type_def() instanceof generic_parameter_type) {
					throw new diagnostic($file->source(), $fn->byte_start(), "Unsupported generic export: $name");
				}
				foreach ($fn->parameters as $p) {
					if (!$p->type_def() instanceof generic_parameter_type || $p->effective_default() !== null
						|| !in_array($p->mode, [passing_mode::value, passing_mode::readonly_reference], true)) {
						throw new diagnostic($file->source(), $p->byte_start(), "Unsupported export parameter: $name");
					}
				}
				$roots[] = $fn;
				continue;
			}
			$trusted_owner = $file->type_availability->publishes_preg_matches() || $file->type_availability->publishes_unix_endpoints()
				|| $file->type_availability->publishes_mysqli_cursor()
				? $file->type_availability->library : null;
			$projection = Library_Projection::prepare($fn, $runtime_2, $collections);
			if ($projection !== null) {
				$fn->settle_projection_export($projection);
				$reachable += $projection->records;
			}
			$result = library_value::prepared($fn->return_type_def(), $runtime_2);
			if ($fn->is_async || $fn->returns_reference || $fn->variadic_slot() !== null
				|| $fn->return_type_def() instanceof text_builder_type
				|| ($fn->return_type_def()->return_behavior() === return_behavior::no_value && !self::allows_void($fn, $runtime_2))
				|| (!library_function::admits_result($result, $trusted_owner, $name, $runtime_2)
					&& $projection === null
					&& Library_Inline_Record::result($fn->return_type_def(), $file->type_availability->library, $runtime_2) === null
					&& Library_Inline_Record::direct_result($fn, $file->type_availability->library, $runtime_2) === null
					&& Library_Regex_Offset::result($fn, $runtime_2) === null
					&& Library_Opaque_Record::result($fn->return_type_def(), $file->type_availability->library, $runtime_2) === null)) throw new diagnostic($file->source(), $fn->byte_start(), "Unsupported export: $name");
			foreach ($fn->parameters as $index => $p) {
				$writable = $file->type_availability->publishes_preg_matches()
					? library_function::regex_preg_matches_slot($file->type_availability->library, $name, $index, $runtime_2) : null;
				$callback = Library_Regex_Callback::slot($trusted_owner, $name, $index, $runtime_2);
				$table = Library_Regex_Callback::table_slot($trusted_owner, $name, $index, $runtime_2);
				$lock = library_function::filesystem_lock_output_slot($file->type_availability->library, $name, $index, $runtime_2);
				if ($p->type_def() instanceof text_builder_type || library_function::prepared_input($p, $file->type_availability->library,
						$runtime_2, $writable, lock_output: $lock, regex_callback: $callback, regex_table: $table,
						batch_float: library_function::readonly_float_vector_slot($file->type_availability->library, $name, $index, $runtime_2)) === null
					|| $p->effective_default() !== null) {
					throw new diagnostic($file->source(), $p->byte_start(), "Unsupported export parameter: $name");
				}
			}
		}
		foreach (array_diff_key($projections, $reachable) as $record) {
			throw new diagnostic($record->source(), $record->byte_start(), 'Readonly record export requires a checked projection endpoint');
		}
		return $roots;
	}

	/** Check whether an installed endpoint or its parameter provider permits an exported void return. */
	private static function allows_void(ast_function_declaration $fn, bool $runtime_2): bool
	{
		if (array_any($fn->parameters, static fn($p) => library_value::provider($p->type_def()) !== null)) return true;
		$types = array_map(static fn($p) => $p->type_def(), $fn->parameters);
		$names = array_map(static fn($p) => $p->name(), $fn->parameters);
		$modes = array_column($fn->parameters, 'mode');
		$module = $fn->root()->type_availability->library;
		if (library_function::form_void_endpoint($module, $fn->name(), $runtime_2, $types, $names, $modes)
			|| library_function::process_void_endpoint($module, $fn->name(), $runtime_2, $types, $names, $modes)
			|| library_function::fcgi_void_endpoint($module, $fn->name(), $runtime_2, $types, $names, $modes)
			|| library_function::mysqli_close_endpoint($module, $fn->name(), $runtime_2, $types, $names, $modes)
			|| library_function::desktop_void_endpoint($module, $fn->name(), $runtime_2, $types, $names, $modes)) return true;
		if ($runtime_2 && $fn->root()->type_availability->publishes_unix_endpoints()) {
			return library_function::unix_void_endpoint($fn->name(), $types, $modes);
		}
		$parameter = $fn->parameters[0] ?? null;
		return library_function::datetime_sleep_endpoint($module, $fn->name(), $runtime_2)
			&& count($fn->parameters) === 1 && $parameter->name() === 'millis'
			&& $parameter->mode === passing_mode::value && $parameter->type_def() === type_int64::instance();
	}
}
