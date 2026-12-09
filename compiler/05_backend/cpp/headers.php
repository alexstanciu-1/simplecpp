<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Declaration and complete definition of one grouped native async task. */
final class cpp_grouped_task
{
	public private(set) string $declaration;
	public private(set) string $definition;

	public function __construct(string $declaration, string $definition)
	{
		$this->declaration = $declaration;
		$this->definition = $definition;
	}
}

/**
 * Plans per-unit headers from completed watch relations, without inspecting executable syntax.
 * Example: a function watched only in its own unit stays declared in that unit's .cpp.
 */
final class Cpp_Headers
{
	/** PROPERTIES */
	/** @var string[] Canonical symbol key to owning header basename; no AST copies. */
	private array $declarations /** array<string,string> */ = [];
	/** @var string[] Relative artifact path to generated header text. */
	private array $files /** array<string,string> */ = [];
	public private(set) ?string $source_root;
	/** @var array<string,bool> Native payload and enum spellings used for foreign type qualification. */
	private array $nominal_names /** array<string,bool> */ = [];

	/** @var int[] Ephemeral lowering requirements from completed watch relations. */
	private ?array $helper_uses /** array<string,uint16>|null */ = null;

	/** @var array<string,cpp_grouped_task> Task fragments by private header path for this emission. */
	private array $grouped_tasks /** array<string,cpp_grouped_task> */ = [];

	/** CONSTRUCTOR */
	/** Plan completed declarations; null creates an empty standalone planner. @param cpp_generator_layout[] $layouts */
	public function __construct(?prepared_program $program = null, array $layouts /** array<string,cpp_generator_layout> */ = [])
	{
		$this->source_root = $program?->session?->entry->root;
		if ($program === null) return;
		$this->helper_uses = [];
		$results = [];
		$once = [];
		$root = $program->session?->cpp_namespace ?? 'App';
		foreach ($program->files as $file) {
			foreach ($file->file_calls as $call) {
				if ($call->once) $once[substr($call->function_def()->short_name, 1)] = true;
			}
			foreach ($file->declaration_nodes as $node) {
				if ($node instanceof ast_type_declaration && $node->namespace !== null) $this->nominal_names[$node->definition->cpp_type()] = true;
				if ($node instanceof ast_enum_declaration) $uses = dependency_use::enum_helper_uses;
				elseif ($node instanceof ast_function_declaration && $node->is_constructor()) {
					if ($node->parent->is_final || count($node->parameters) < 2) continue;
					$uses = [dependency_use::reordered_base];
				}
				elseif ($node instanceof ast_function_declaration && $node->is_async) {
					$uses = [dependency_use::async_wait, dependency_use::async_task];
					if ($program->session?->group_async_methods) {
						$type = $node->return_type_def();
						$results[$type->async_task()->cpp_name($root)] = $type;
					}
				}
				else continue;
				$symbol = $file->scope->parent->entry($node->symbol_key());
				foreach ($uses as $use) {
					if ($program->dependencies->has_use($symbol, $use)) {
						$key = $node->symbol_key();
						$this->helper_uses[$key] = ($this->helper_uses[$key] ?? 0) | $use->value;
					}
				}
			}
		}
		if ($once !== []) {
			ksort($once, SORT_STRING);
			$fields = implode("\n", array_map(static fn(string $name): string => "    unsigned char $name{};", array_keys($once)));
			$guard = <<<CPP
struct file_invocation {
    static inline thread_local file_invocation* current{};
    file_invocation* prior = current;
$fields
    file_invocation() { current = this; }
    ~file_invocation() { current = prior; }
};
struct file_attempt {
    unsigned char& state;
    explicit file_attempt(unsigned char& slot) : state(slot) {
        if (state == 1) throw std::runtime_error("Recursive require_once");
        state = 1;
    }
    void complete() { state = 2; }
    ~file_attempt() { if (state == 1) state = 0; }
};
CPP;
			$this->files['units/file_once.hpp'] = "#pragma once\n#include <stdexcept>\n" . Cpp_Emitter::namespace_body($root, $guard . "\n");
		}
		$emitter = new Cpp_Emitter($this, $program->session?->cpp_namespace ?? 'App', $layouts, reflection: $program->session?->reflection ?? false);
		foreach ($program->files as $file) $this->publish_layout_dependencies($file, $emitter, $program->session?->cpp_namespace ?? 'App');
		foreach ($program->files as $key => $file) {
			$source_key = (string) $key;
			$header = hash('sha256', (string) $key) . '.hpp';
			$lines = [];
			$owners = [];
			$record_headers = [];
			$includes = [];
			foreach ($file->published_declarations() as $node) {
				if (!($node instanceof ast_function_declaration) && !($node instanceof ast_global_declaration) && !($node instanceof ast_type_declaration)) {
					continue;
				}
				$symbol = $file->scope->parent->entry($node->symbol_key());
				if (!$program->dependencies->has_external_observers($symbol, $source_key)) {
					continue;
				}
				if ($node instanceof ast_global_declaration && $node->parent instanceof ast_record_declaration) {
					$this->publish_record($node->parent, $emitter, $program->session?->cpp_namespace ?? 'App');
					continue;
				}
				if ($node instanceof ast_enum_declaration) {
					$this->publish_enum($node, $emitter, $program->session?->cpp_namespace ?? 'App');
					continue;
				}
				if ($node instanceof ast_record_declaration) {
					$this->publish_record($node, $emitter, $program->session?->cpp_namespace ?? 'App');
					continue;
				}
				if ($node instanceof ast_function_declaration) {
					if ($node->is_constructor() || $node->is_destructor()) continue;
					if ($node->has_virtual_dispatch()) {
						$this->declarations[$node->symbol_key()] = $this->publish_record($node->parent, $emitter, $program->session?->cpp_namespace ?? 'App');
						continue;
					}
					if ($node->has_receiver() && $node->parent instanceof ast_record_declaration) {
						$type = $node->parent->definition;
						$owners[$type->cpp_type()] = Cpp_Emitter::namespace_body($type->cpp_namespace(),
							'struct ' . Cpp_Identifier::source($node->parent->short_name) . ";\n");
					}
					$emitter->visit_application_types($node, function (type_definition $type) use ($node, $program, $emitter,
						&$owners, &$record_headers, &$includes): void {
						if ($type instanceof intersection_type_definition) {
							$owners[$type->cpp_type()] = rtrim(Cpp_Identifier::forward('struct', $type->cpp_type()));
						} elseif ($type instanceof application_collection_type) {
							if ($node->return_type_def() instanceof generator_type_definition) {
								$record_headers[$this->collection_header($type, $program->session?->cpp_namespace ?? 'App')] = true;
							} else $owners[$type->cpp_type()] = rtrim(Cpp_Identifier::forward('class', $type->cpp_type()));
						} elseif ($type instanceof enum_type_definition) {
							$record_headers[$this->publish_enum($type->declaration, $emitter, $program->session?->cpp_namespace ?? 'App')] = true;
						} elseif ($type instanceof record_type_definition) {
							$header_name = $this->publish_record($type->declaration, $emitter, $program->session?->cpp_namespace ?? 'App');
							$record_headers[$header_name] = true;
						} else {
							$owners[$type->cpp_type()] = rtrim(Cpp_Identifier::forward('struct', $type->cpp_type()));
							if ($type->payload->uses_helper(dependency_use::record_result)) {
								$result = $type->payload->record_result()->cpp_type();
								$owners[$result] = 'struct ' . $result . ';';
							}
							$record_header = $this->publish_record($type->payload->declaration, $emitter, $program->session?->cpp_namespace ?? 'App');
							if ($node->return_type_def() instanceof generator_type_definition) {
								$record_headers[$record_header] = true;
								$includes['scpp/owner_access.hpp'] = true;
								$record_headers[$emitter->owner_header($type->payload->shared, $this->files)] = true;
								$owners[$type->cpp_type()] = $emitter->owner_methods($type->payload->shared, $includes);
							}
						}
					});
					if ($node->is_static) {
						foreach ($file->static_implementations($node) as $implementation) {
							if (!$implementation->instance->external) continue;
							$lines[Cpp_Emitter::function_name($implementation)] = new cpp_scoped_declaration(Cpp_Emitter::function_scope($implementation),
								$emitter->function_declaration($implementation, $includes));
						}
					} else {
						$lines[$node->symbol_key()] = new cpp_scoped_declaration(Cpp_Emitter::function_scope($node),
							$emitter->function_declaration($node, $includes));
					}
				} elseif ($node instanceof ast_global_declaration) {
					$lines[$node->symbol_key()] = new cpp_scoped_declaration('', $emitter->global_declaration($node, $includes));
				}
				$this->declarations[$node->symbol_key()] = $header;
			}
			if ($lines === []) {
				continue;
			}
			ksort($includes, \SORT_STRING);
			ksort($owners, \SORT_STRING);
			ksort($lines, \SORT_STRING);
			$text = "// Generated cross-unit declarations.\n#pragma once\n";
			foreach ($includes as $include => $_) {
				$text .= '#include <' . $include . ">\n";
			}
			if ($owners !== []) $text .= $this->owner_include();
			ksort($record_headers, \SORT_STRING);
			foreach ($record_headers as $record_header => $_) $text .= "#include \"$record_header\"\n";
			$fragments = [];
			foreach ($owners as $key => $declaration) $fragments[] = new cpp_scoped_declaration($lines[$key]->scope ?? '', $declaration);
			foreach ($lines as $key => $line) {
				if (!isset($owners[$key])) $fragments[] = $line;
			}
			$this->files['units/' . $header] = $text . Cpp_Emitter::namespace_body(
				$program->session?->cpp_namespace ?? 'App', Cpp_Emitter::join_scoped($fragments)->declaration);
		}
		foreach ($results as $task => $type) $this->plan_grouped_task($task, $type, $emitter, $root);
		ksort($this->files, \SORT_STRING);
	}

	/** METHODS */
	public function names_nominal(string $name): bool
	{
		return isset($this->nominal_names[$name]);
	}

	private function owner_include(): string
	{
		$this->files['units/application_handles.hpp'] ??= Cpp_Emitter::application_handles();
		return "#include \"application_handles.hpp\"\n";
	}

	/** Resolve the complete payload before its task declaration in the application methods unit. */
	private function plan_grouped_task(string $task, type_definition $type, Cpp_Emitter $emitter, string $root): void
	{
		$prefix = $this->value_dependencies($type, $emitter, $root);
		$path = async_task_binding::header_path($task);
		$name = basename($path);
		$parts = \Scpp\Api\asyncTaskParts(new cpp_concrete_type($type, $root), $task, $type !== type_void::instance(), $root, false);
		$this->grouped_tasks[$path] = new cpp_grouped_task($parts['declaration'],
			$prefix . "#include \"$name\"\n" . $parts['implementation']);
	}

	public function grouped_declaration(string $path): ?string
	{
		return $this->grouped_tasks[$path]->declaration ?? null;
	}

	/** Assemble live source-owned demand, including reused sources. @param string[] $adapters @return string[] */
	public function grouped_methods_unit(array $adapters /** array<string,string> */): array /** array<string,string> */
	{
		$live = array_intersect_key($this->grouped_tasks, $adapters);
		if ($live === []) return [];
		ksort($live, \SORT_STRING);
		return ['units/' . 'async_methods' . '.cpp' =>
			"#include <coroutine>\n#include <scpp/async/frame.hpp>\n" . implode("\n", array_map(static fn(cpp_grouped_task $task): string => $task->definition, $live))];
	}

	public function uses_helper(ast_function_declaration|ast_enum_declaration $node, dependency_use $use): bool
	{
		if ($this->helper_uses === null) return $node instanceof ast_function_declaration;
		return (($this->helper_uses[$node->symbol_key()] ?? 0) & $use->value) !== 0;
	}

	/** Publish one nominal enum header for signatures and foreign case references. */
	private function publish_enum(ast_enum_declaration $enum, Cpp_Emitter $emitter, string $root): string
	{
		$key = $enum->symbol_key();
		if (isset($this->declarations[$key])) return $this->declarations[$key];
		$header = $this->declarations[$key] = 'enum_' . Cpp_Emitter::qualified_name($enum) . '.hpp';
		$includes = [];
		$definition = $emitter->enum_declaration($enum, $includes);
		$text = "// Generated enum declaration.\n#pragma once\n";
		foreach ($includes as $include => $_) $text .= "#include <$include>\n";
		$this->files['units/' . $header] = $text . Cpp_Emitter::namespace_body($root, $definition);
		return $header;
	}

	/** Publish the complete public type. A shared edge can lead back to a header already in progress. */
	public function publish_record(ast_record_declaration $record, Cpp_Emitter $emitter, string $root): string
	{
		$key = $record->symbol_key();
		if (isset($this->declarations[$key])) return $this->declarations[$key];
		$header = $this->declarations[$key] = self::record_header($record);
		$layout = $this->publish_layout($record, $emitter, $root);
		$includes = [$layout => true];
		if ($record->definition->base() !== null) {
			$base_header = $this->publish_record($record->definition->base()->declaration, $emitter, $root);
			$includes[$base_header] = true;
		}
		foreach ($record->definition->interfaces() as $interface) {
			$includes[$this->publish_record($interface->declaration, $emitter, $root)] = true;
		}
		$methods = [];
		$headers = [];
		foreach ($record->fields as $field) {
			$type = $field->storage_type();
			if ($type instanceof application_optional_type) $type = $type->payload_type;
			if ($type instanceof application_collection_type) {
				self::visit_collection_owners($type, function (record_type_definition $payload) use ($emitter, $root, $header, &$methods, &$headers, &$includes): bool {
					if ($emitter->source_owner($payload)) return false;
					$methods[$payload->name] ??= $emitter->owner_methods($payload->shared, $headers);
					$child = $this->publish_record($payload->declaration, $emitter, $root);
					if ($child !== $header) $includes[$child] = true;
					return false;
				});
			}
			if ($type instanceof record_handle_definition) {
				if ($emitter->source_owner($type->payload)) continue;
				$methods[$type->payload->name] ??= $emitter->owner_methods($type->payload->shared, $headers);
				$type = $type->payload;
			}
			if ($type instanceof record_type_definition) {
				$child = $this->publish_record($type->declaration, $emitter, $root);
				if ($child !== $header) $includes[$child] = true;
			}
		}
		if ($layout !== $header) {
			$text = "#pragma once\n";
			foreach ($headers as $include => $_) $text .= "#include <$include>\n";
			if ($methods !== []) $text .= "#include <scpp/owner_access.hpp>\n";
			foreach ($includes as $include => $_) $text .= "#include \"$include\"\n";
			$this->files['units/' . $header] = $text . Cpp_Emitter::namespace_body($root, implode('', $methods));
		}
		return $header;
	}

	/** Inline edges require complete field layouts; shared fields require only the pointer-sized owner declaration. */
	private function publish_layout(ast_record_declaration $record, Cpp_Emitter $emitter, string $root): string
	{
		$header = self::record_header($record);
		$layout = self::layout_header($record);
		if (isset($this->files['units/' . $layout])) return $layout;
		if (isset($this->files['units/' . $header])) return $header;
		$children = [];
		$needs_methods = false;
		$includes = [];
		if ($record->definition->base() !== null) {
			$base = $record->definition->base()->declaration;
			$base_layout = $this->publish_layout($base, $emitter, $root);
			$children[$base_layout] = true;
			$needs_methods = $base_layout !== self::record_header($base);
		}
		foreach ($record->definition->interfaces() as $interface) {
			$children[$this->publish_layout($interface->declaration, $emitter, $root)] = true;
		}
		foreach ($record->fields as $field) {
			$type = $field->storage_type();
			if ($type instanceof application_optional_type) $type = $type->payload_type;
			if ($type instanceof application_collection_type) {
				$children[$this->publish_collection($type, $emitter, $root)] = true;
				$needs_methods = $needs_methods || self::visit_collection_owners($type,
					static fn(record_type_definition $payload): bool => !$emitter->source_owner($payload));
			} elseif ($type instanceof record_handle_definition) {
				$children[$emitter->owner_header($type->payload->shared, $this->files)] = true;
				$this->owner_include();
				$needs_methods = $needs_methods || !$emitter->source_owner($type->payload);
			} elseif ($type instanceof enum_type_definition) {
				$children[$this->publish_enum($type->declaration, $emitter, $root)] = true;
			} elseif ($type instanceof record_type_definition) {
				$child = $this->publish_layout($type->declaration, $emitter, $root);
				$children[$child] = true;
				$needs_methods = $needs_methods || $child !== self::record_header($type->declaration);
			}
		}
		$definition = $emitter->record_declaration($record, $includes)->declaration;
		$text = "// Generated inline record layout.\n#pragma once\n";
		foreach ($includes as $include => $_) $text .= "#include <$include>\n";
		foreach ($children as $child => $_) $text .= "#include \"$child\"\n";
		$path = $needs_methods ? $layout : $header;
		$this->files['units/' . $path] = $text . Cpp_Emitter::namespace_body($root, $definition . "\n");
		return $path;
	}

	/** Publish a self-contained application collection header for a separate implementation unit. */
	public function publish_collection_header(application_collection_type $type, Cpp_Emitter $emitter, string $root): string
	{
		$layout = $this->publish_collection($type, $emitter, $root);
		$header = $this->collection_header_name($type, $root);
		if (isset($this->files['units/' . $header])) return $header;
		$includes = [$layout => true];
		$methods = $headers = [];
		self::visit_collection_owners($type, function (record_type_definition $payload) use ($emitter, $root, &$methods, &$headers, &$includes): bool {
			$includes[$this->publish_record($payload->declaration, $emitter, $root)] = true;
			$methods[$payload->name] ??= $emitter->owner_methods($payload->shared, $headers);
			return false;
		});
		$text = "#pragma once\n";
		foreach ($includes as $path => $_) $text .= "#include \"$path\"\n";
		foreach ($headers as $path => $_) $text .= "#include <$path>\n";
		$this->files['units/' . $header] = $text . Cpp_Emitter::namespace_body($root, implode('', $methods));
		return $header;
	}

	/** Complete application payloads before a concrete recipe. Runtime dependencies come from the recipe. */
	private function value_dependencies(type_definition $type, Cpp_Emitter $emitter, string $root): string
	{
		if ($type instanceof application_collection_type) return '#include "' . $this->publish_collection($type, $emitter, $root) . "\"\n";
		if ($type instanceof record_type_definition) {
			return '#include "' . $this->publish_record($type->declaration, $emitter, $root) . "\"\n";
		}
		if ($type instanceof enum_type_definition) {
			return '#include "' . $this->publish_enum($type->declaration, $emitter, $root) . "\"\n";
		}
		if (!($type instanceof record_handle_definition)) return '';
		$this->owner_include();
		return '#include "' . $emitter->owner_header($type->payload->shared, $this->files) . "\"\n";
	}

	/** Publish a concrete field dependency after complete element declarations; reuse the source recipe artifacts. */
	private function publish_collection(application_collection_type $type, Cpp_Emitter $emitter, string $root): string
	{
		$standalone = $this->standalone_collection($type);
		$header = ($standalone ? '' : 'field_') . Cpp_Identifier::artifact_key($type->cpp_type()) . '.hpp';
		if (isset($this->files['units/' . $header])) return $header;
		$text = "#pragma once\n";
		foreach ($type->concrete_types() as $argument) {
			$text .= $this->value_dependencies($argument, $emitter, $root);
		}
		$concrete = new Cpp_Concrete_Collections($root, $this->source_root !== null);
		$concrete->request($type);
		foreach ($concrete->files() as $path => $body) {
			$this->files[$path] = $body;
			$text .= '#include "' . basename($path) . "\"\n";
		}
		if (!$standalone) $this->files['units/' . $header] = $text;
		return $header;
	}

	/** Publish complete concrete types before record or cursor layouts, including source-private declarations. */
	public function publish_layout_dependencies(ast_file_node $file, Cpp_Emitter $emitter, string $root): void
	{
		foreach ($file->declaration_nodes as $node) {
			if ($node instanceof ast_function_declaration && $node->return_type_def() instanceof generator_type_definition) {
				$emitter->visit_application_types($node, function (type_definition $type) use ($emitter, $root): void {
					if ($type instanceof application_collection_type) $this->publish_collection_header($type, $emitter, $root);
				});
			}
			if (!($node instanceof ast_record_declaration)) continue;
			foreach ($node->fields as $field) {
				$type = $field->type_def();
				if ($type instanceof application_optional_type) $type = $type->payload_type;
				if (!($type instanceof application_collection_type)) continue;
				$this->publish_record($node, $emitter, $root);
				break;
			}
		}
	}

	/** Class slots carry complete handles independently of the payload schema. */
	private function standalone_collection(application_collection_type $type): bool
	{
		if ($this->source_root === null) return false;
		$handles = false;
		foreach ($type->concrete_types() as $argument) {
			if ($argument instanceof record_handle_definition && $argument->payload->declaration->kind === record_kind::class_type) $handles = true;
			elseif (!str_starts_with($argument->cpp_type(), 'scpp::')) return false;
		}
		return $handles;
	}

	private function collection_header_name(application_collection_type $type, string $root): string
	{
		if ($this->standalone_collection($type)) return Cpp_Identifier::artifact_key($type->cpp_type()) . '.hpp';
		if (self::visit_collection_owners($type, static fn(record_type_definition $payload): bool => true)) {
			return 'complete_' . Cpp_Identifier::artifact_key($type->cpp_type()) . '.hpp';
		}
		return 'field_' . Cpp_Identifier::artifact_key($type->cpp_type()) . '.hpp';
	}

	/** Read settled publication only; private source lowering must not mutate the shared header plan. */
	public function collection_header(application_collection_type $type, string $root): string
	{
		$header = $this->collection_header_name($type, $root);
		if (!isset($this->files['units/' . $header])) throw new \LogicException('Concrete layout dependency was not published');
		return $header;
	}

	/** Did type visibility or the published enum helper contract change for this source? */
	public function type_visibility_changed(ast_file_node $file, cpp_program_output $previous): bool
	{
		foreach ($file->declaration_nodes as $record) {
			if (!($record instanceof ast_type_declaration)) continue;
			$header = $record instanceof ast_enum_declaration ? 'enum_' . Cpp_Emitter::qualified_name($record) . '.hpp' : self::record_header($record);
			if ($record instanceof ast_record_declaration && $record->kind === record_kind::class_type && $record->definition->constructor()?->parameters) {
				$handle = 'units/' . Cpp_Emitter::handle_header_name($record->definition);
				if (($this->files[$handle] ?? null) !== ($previous->files[$handle] ?? null)) return true;
			}
			if ($record instanceof ast_record_declaration && ($record->is_data || (!$record->is_final && count($record->methods['__construct']->parameters ?? []) > 1))) {
				// A foreign caller can add or retire a concrete decoder, result or constructor entry point.
				$layout = self::layout_header($record);
				foreach ([$header, $layout] as $path) {
					if (($this->files['units/' . $path] ?? null) !== ($previous->files['units/' . $path] ?? null)) return true;
				}
			}
			if ($record instanceof ast_enum_declaration && ($this->files['units/' . $header] ?? null) !== ($previous->files['units/' . $header] ?? null)) return true;
			if (isset($this->declarations[$record->symbol_key()]) !== isset($previous->files['units/' . $header])) {
				return true;
			}
		}
		return false;
	}

	public function declaration_header(ast_declaration_interface $node): ?string
	{
		if ($node instanceof ast_function_declaration && $node->instance !== null && !$node->instance->external) return null;
		return $this->declarations[$node->symbol_key()] ?? null;
	}

	/** @return string[] */
	public function files(): array /** array<string,string> */
	{
		return $this->files;
	}

	/** STATIC METHODS */
	/** Walk nested collection owners in order, stopping when the visitor returns true.
	 * @param \Closure(record_type_definition):bool $visit
	 */
	private static function visit_collection_owners(application_collection_type $type, \Closure $visit): bool
	{
		foreach ($type->concrete_types() as $argument) {
			if ($argument instanceof record_handle_definition && $visit($argument->payload)) return true;
			if ($argument instanceof application_collection_type && self::visit_collection_owners($argument, $visit)) return true;
		}
		return false;
	}

	public static function layout_header(ast_record_declaration $record): string
	{
		return 'layout_' . Cpp_Emitter::qualified_name($record) . '.hpp';
	}

	public static function record_header(ast_record_declaration $record): string
	{
		return 'record_' . Cpp_Emitter::qualified_name($record) . '.hpp';
	}
}
