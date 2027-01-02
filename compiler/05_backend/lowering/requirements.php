<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One emitted source owns its uses. Origins are diagnostic only and never enter an archive identity.
 * Stage 3: publish services from selected direct and projected bodies only.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::RESOURCES)]
#[MigrationPending('M15')]
final class Runtime_Requirements
{
	/** CONSTANTS */
	public const string COOPERATIVE_WORDS = 'cooperative-word-frames';
	public const string WORKER_BATCH = 'worker-batch-dispatch';
	public const string BINARY64_POWER = 'binary64-power';
	public const string COMPACT_INLINE_TEXT = 'compact-inline-nullable-text-v1';
	public const string IO_STREAM = 'io-stream-owner-v1';
	public const string FILE_PIN = 'filesystem-pin-v1';
	public const string FILE_LOCK = 'filesystem-lock-v1';
	public const string IO_STDIO = 'io-standard-streams-v1';
	public const string IO_UNIX = 'io-unix-endpoints-v1';
	public const string FCGI_HOST = 'fcgi-host-v1';
	public const array FCGI_FAILURES = [
		'listen_input'=>['invalid FastCGI socket path or body limit', 320],
		'listen_host'=>['FastCGI listen failed', 321],
		'accept_input'=>['invalid FastCGI accept state or timeout', 322],
		'listener_unavailable'=>['FastCGI listener unavailable', 323],
		'accept_host'=>['FastCGI accept failed', 324],
		'listener_busy'=>['FastCGI listener has an active exchange', 325],
		'request_read'=>['FastCGI request read failed', 326],
		'response_write'=>['FastCGI response write failed', 327],
		'exchange_retired'=>['FastCGI exchange has finished', 328],
		'header_name'=>['invalid FastCGI response header name', 329],
		'header_reserved'=>['reserved or empty FastCGI response header', 330],
		'header_value'=>['invalid FastCGI response header value', 331],
		'header_content_type'=>['duplicate FastCGI content type', 332],
		'response_status'=>['invalid FastCGI response status', 333],
		'listen_init'=>['FastCGI initialization failed', 334],
	];
	public const string UI_GTK = 'ui-gtk3-v1';
	public const string WEBVIEW_HOST = 'webview-host-v1';
	public const string PROCESS_SHELL = 'process-shell-pipe-v1';
	public const string ARCHIVE_STDOUT = 'archive-stdout-v1';
	public const string NULLABLE_HASH_RANGE_DISCARD = 'nullable-hash-range-discard-v1';
	public const string AUTHORED_HASH_RANGE = 'authored-hash-forward-range-v1';
	public const string WEAK_IDENTITY = 'authored-weak-object-keys';
	public const string RESULT_DIAGNOSTICS = 'authored-result-diagnostics';
	public const string JSON_PUBLICATION_FLOAT = 'r2.format_json_publication_binary64';
	public const string FORM_WARNING = 'form-stderr-warning-v1';
	public const string RECORD_DIAGNOSTICS = 'authored-record-diagnostics';
	public const string SCALAR_DIAGNOSTICS = 'authored-scalar-diagnostics';
	public const string COLLECTION_DIAGNOSTICS = 'authored-collection-diagnostics';
	public const string MISSING_RESULT_ERROR_LABEL = 'result_error_source_label_missing';
	public const int MISSING_RESULT_ERROR_LABEL_CODE = 335;
	public const string BOXED_FAMILY_CONVERSION = 'boxed-scalar-family-conversion-v1';
	public const string PROCESS_CHILD = 'process-child-posix-v1';
	public const string PROCESS_CHANNEL = 'process-channel-posix-v1';
	public const string PROCESS_FRAGMENT = 'process-fragment-posix-v1';
	public const string REGEX_PREG_NUMBERED = 'regex-preg-numbered-v1';
	public const string MYSQLI_CURSOR = 'mysqli-prepared-cursor-v1';
	public const array MYSQLI_CURSOR_CHECKS = [
		'nonempty'=>['empty typed cursor layout', 304],
		'code'=>['invalid typed cursor layout code', 305],
		'layout'=>['missing typed cursor layout', 306],
		'typed'=>['expected typed cursor', 307],
		'position'=>['typed cursor has no current row', 308],
		'index'=>['typed cursor slot outside projection', 309],
		'kind'=>['typed cursor slot has wrong type or is null', 310],
		'locale'=>['cannot create numeric locale', 311],
		'advance'=>['wrong cursor advance operation', 312],
	];

	/** PROPERTIES */
	/** @var array<string,string> */
	private array $uses = [];
	public private(set) bool $uses_json_structural = false;
	public private(set) bool $uses_runtime_form = false;
	public private(set) bool $uses_runtime_query = false;

	/** CONSTRUCTOR */
	/** @param array<string,string>|null $available Verified service map shared by the generation. */
	public function __construct(private ?array $available = null)
	{
	}

	/** METHODS */
	public function use_runtime_form(): void
	{
		$this->uses_runtime_form = true;
	}

	public function use_json_structural(): void
	{
		$this->uses_json_structural = true;
	}

	public function use_runtime_query(): void
	{
		$this->uses_runtime_query = true;
	}

	/** Only select a direct instruction when the target explicitly publishes it. */
	public function provides(string $role): bool
	{
		return isset($this->available[$role]);
	}

	/** An optional lowering may use the ordinary operation when a service is absent. */
	public function optional(string $role, string $origin): bool
	{
		if ($this->available !== null && !isset($this->available[$role])) return false;
		$this->need($role, $origin);
		return true;
	}

	public function need(string $role, string $origin = ''): void
	{
		$this->uses[$role] ??= $origin;
	}

	/** Start an independent body with the same service choices and no uses from its first consumer. */
	public function for_body(): self
	{
		return new self($this->available);
	}

	/** Replay a shared body in this unit. Keep the first origin just as need() does.
	 * Available services belong to the receiving unit, even when a required role is missing. */
	public function merge(self $source): void
	{
		$this->uses += $source->uses;
		$this->uses_json_structural = $this->uses_json_structural || $source->uses_json_structural;
		$this->uses_runtime_form = $this->uses_runtime_form || $source->uses_runtime_form;
		$this->uses_runtime_query = $this->uses_runtime_query || $source->uses_runtime_query;
	}

	/** Refuse an unavailable service before requesting dependent storage from a reduced catalog. */
	public function require_at(string $role, ast_node $site): void
	{
		if ($this->available !== null && !$this->provides($role)) {
			throw new diagnostic($site->source(), $site->byte_start(), "Unavailable runtime service: $role");
		}
		$this->need($role);
	}

	/** Program-lifetime storage uses the capability for the prepared value family. */
	public function global_storage(string $slot, ?string $owner_service = null, bool $collection = false): void
	{
		if ($owner_service !== null && $this->provides($owner_service)) {
			$this->need($owner_service);
			$this->need('storage:shared');
			return;
		}
		if (lowered_layout::owned_text_global_name($slot) && $this->provides('owned-text-globals')) {
			$this->need('owned-text-globals');
			$this->need('canonical-string');
			return;
		}
		if (lowered_layout::owned_dynamic_global_name($slot)) {
			$this->need('inline-boxed-scalars');
			$this->need('storage:dynamic');
			$this->need('canonical-string');
			return;
		}
		if ($collection && $this->provides('compact-buffers')) {
			$this->need('compact-buffers', 'type-owned collection storage');
			return;
		}
		$constant = in_array($slot, ['i64', 'f64'], true) || lowered_layout::nullable_word_name($slot);
		$this->need($this->provides('scalar-globals') && $constant ? 'scalar-globals' : 'globals');
	}

	/** Check the entire projection sequence before publishing any provider or import.
	 * @param array<string,physical_projection> $parameters Providers declared by the enclosing body. */
	public function shared_call(scalar_signature $call, array $parameters): void
	{
		$demands = array_values($call->projections);
		if (count($demands) !== count($call->bindings)) throw new \LogicException("Incomplete shared signature $call->name");
		foreach ($demands as $position => $reference) {
			$binding = $call->bindings[$position];
			if ($binding === null) {
				if (in_array($reference->kind, [generic_projection::inline_codec, generic_projection::transfer], true)) continue;
				throw new \LogicException("Missing $call->name projection $position");
			}
			if ($binding->role === descriptor_role::parameter) {
				$source = $parameters[$binding->name] ?? throw new \LogicException("Unbound $call->name provider $binding->name at $position");
				$valid = $this->forwarded_projection($reference, $source);
			} else $valid = $this->concrete_projection($reference->kind, $binding);
			if (!$valid) throw new \LogicException("Invalid $call->name provider $binding->name at $position");
			if ($reference->kind === generic_projection::delivery) {
				$element = $call->projected_binding($reference->slot);
				if ($binding->role === descriptor_role::parameter) {
					$valid = $element->role === descriptor_role::parameter
						&& ($parameters[$element->name] ?? null)?->matches($source->slot, generic_projection::element)
						&& ($source->kind === generic_projection::delivery || $binding->name === $element->name);
				} else $valid = $element->role === descriptor_role::element && $element->slot === $binding->slot;
				if (!$valid) throw new \LogicException("Inconsistent $call->name delivery at $position");
			}
		}
		if ($demands) $this->need('generic-storage');
	}

	/** Selection translates binder positions. A writable argument can instead name a live iteration slot. */
	private function forwarded_projection(physical_projection $target, physical_projection $source): bool
	{
		if ($source->destination !== null && $target->destination === null) return false;
		if ($target->kind === $source->kind) return $target->member === $source->member;
		if ($target->destination !== null) return in_array($source->kind, [generic_projection::stride, generic_projection::entry], true);
		return match ($target->kind) {
			generic_projection::storage, generic_projection::delivery, generic_projection::initialize,
			generic_projection::stride => $source->kind === generic_projection::element,
			generic_projection::element => $source->kind === generic_projection::storage,
			default => false,
		};
	}

	/** Concrete roles describe the physical ABI selected by projection_binding::resolve(). */
	private function concrete_projection(generic_projection $kind, lowered_descriptor $binding): bool
	{
		$role = $binding->role;
		return match ($kind) {
			generic_projection::element, generic_projection::entry, generic_projection::stride => $role === descriptor_role::element,
			generic_projection::storage => $role === descriptor_role::storage || $role === descriptor_role::element,
			generic_projection::delivery => $role === descriptor_role::required || $role === descriptor_role::element,
			generic_projection::member => $role === descriptor_role::member && $binding->member !== null,
			generic_projection::hashing => $role === descriptor_role::key_hash,
			generic_projection::equality => $role === descriptor_role::key_equal || $role === descriptor_role::equality,
			generic_projection::presence => $role === descriptor_role::presence,
			generic_projection::table => $role === descriptor_role::policy,
			generic_projection::buffer => $role === descriptor_role::buffer || $role === descriptor_role::forward_buffer,
			generic_projection::inline_buffer, generic_projection::transfer => $role === descriptor_role::buffer,
			generic_projection::inline_codec => $role === descriptor_role::inline_codec,
			generic_projection::initialize => $role === descriptor_role::initialize,
		};
	}

	/**
	 * Gather requirements even for storage without an explicit read.
	 * Stage 3: merge services once per selected concrete or projected body.
	 */
	#[Migrated('M15')]
	#[Action('body_requirements')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function body(scalar_function $body): void
	{
		$this->layouts($body->layouts);
		$this->signature($body->signature, $body->layouts);
		foreach ($body->signatures as $callee) {
			if ($callee->weak_identity_helper) $this->need(self::WEAK_IDENTITY);
			$this->signature($callee, $body->layouts);
		}
		foreach ($body->closures as $closure) {
			if ($closure->signature->lexical_owner_closure) {
				$this->need('lexical-owner-closures');
			} elseif ($closure->signature->synchronous_named_callable) {
				$this->need(Lowered_Callables::SYNCHRONOUS_NAMED);
			} elseif (!$closure->signature->caller_vector_segment && !$closure->signature->internal_helper) {
				$this->need('closures');
			}
		}
		foreach ($body->globals as $global) {
			$this->global_storage($global->type, $global->owner_global_service, $global->collection_global);
		}
		if (array_diff_key($body->owned_layouts, $body->layouts)) $this->need('managed-storage');
		foreach ($body->places as $place) {
			if ($place->sparse) $this->need('sparse-storage');
			// A temporary reference address does not own or describe the addressed slot.
			if (str_starts_with($place->type, 'ref_')) continue;
			if ($place->type === 'unique' && $place->exact_owner?->direct && $this->provides('private-exact-unique')) {
				$this->need('private-exact-unique', 'proven private storage');
				continue;
			}
			if ($place->type === 'sequence' && isset($body->forwarded_storage[$place->name])) {
				$this->need('compact-buffers');
				$this->need('generic-storage');
				continue;
			}
			if ($this->provides('authored-result-string') && in_array($place->type, ['exception', 'result_string'], true)) {
				$this->authored_text_result();
				continue;
			}
			if ($this->authored_boxed_result($place->type)) continue;
			if (($word = lowered_word_result::tryFrom($place->type)) !== null && $this->provides($word->service())) {
				$this->need($word->service());
				continue;
			}
			$this->storage($place->type, $body->layouts, $place->buffer);
		}
	}

	/** The lowered layout table already contains the transitive inline closure.
	 * Indirect owner references terminate traversal, including recursive records.
	 * @param array<string,lowered_layout> $layouts
	 */
	public function layouts(array $layouts): void
	{
		foreach ($layouts as $layout) {
			if ($layout->aggregate_transport_service !== null) $this->need($layout->aggregate_transport_service, $layout->name);
			if ($layout->optional_payload !== null && (array_keys($layout->fields) === ['present', 'payload'] || $layout->reserved_owner !== null)
				&& $this->provides('optional-records')) {
				$this->need('optional-records', 'composed layout');
			} elseif ($layout->union_words && $this->provides('restricted-union')) {
				$this->need('restricted-union', 'composed layout');
			} elseif ($layout->sentinel_result_service !== null) {
				$this->need($layout->sentinel_result_service, $layout->name);
			} elseif ($layout->provider || $layout->union_words
				|| ($layout->optional_payload !== null && $layout->checked_result_service === null)) {
				$this->need('storage:' . $layout->name, 'composed layout');
			}
			foreach ($layout->fields as $field => $kind) {
				if ($layout->checked_result_service !== null && $field === 'error') {
					$this->need($layout->checked_result_service, $layout->name);
					continue;
				}
				if (isset($layout->root_exception_fields[$field])) {
					$this->need('authored-root-fields', "$layout->name.$field");
					continue;
				}
				if ($kind === 'descriptor' && in_array($field, $layout->element_captures, true)) {
					$this->need('generic-storage', "$layout->name.$field");
					continue;
				}
				if ($layout->sparse_field($field)) $this->need('sparse-storage', $layout->name);
				$this->storage($kind, $layouts, $layout->buffer_slot($field), "$layout->name.$field");
			}
		}
	}

	/** Check the physical slot, including member-only operations with no explicit load. @param array<string,lowered_layout> $layouts */
	private function storage(string $kind, array $layouts, ?string $buffer, string $field = ''): void
	{
		$origin = $field === '' ? 'physical storage' : "managed record fields ($field requires $kind)";
		if ($buffer !== null) {
			$this->need('compact-buffers', $origin);
			$element = compact_buffer::child($buffer);
			if ($this->provides('dense-element-contracts')) {
				while (($child = compact_buffer::dense_child($element)) !== null) {
					$this->need('composed-elements', $origin);
					$element = $child;
				}
				if (!isset($layouts[$element])) $this->need("buffer-element:$element", $origin);
				else $this->need('composed-elements', $origin);
				if (!compact_buffer::trivial($element)) $this->storage($element, $layouts, null, $field);
				return;
			}
			if (!compact_buffer::trivial($element) && !isset($layouts[$element])) $this->need("element:$element", $origin);
		} elseif (($nullable = carrier_storage::reserved_layout($kind)) !== null) {
			$this->storage($nullable['payload'], $layouts, null, $field);
		} elseif (str_starts_with($kind, 'bytes_') && $this->provides('storage:fixed-bytes')) {
			$this->need('storage:fixed-bytes', $origin);
		} elseif (!isset($layouts[$kind])) {
			$this->need($kind === 'string' ? 'canonical-string' : "storage:$kind", $origin);
		}
	}

	/** An unused parameter can still require an unavailable header or physical ABI. @param array<string,lowered_layout> $layouts */
	private function signature(scalar_signature $signature, array $layouts): void
	{
		if ($signature->root_exception_result) {
			$this->need('authored-root-result', $signature->name);
		} elseif ($signature->output === 'result_string' && (!$signature->async || (async_task_binding::cooperative_words() && $signature->direct_task_staging()))
			&& $signature->return_origin === null
			&& !$signature->uses_element_result() && $this->provides('authored-result-string')) {
			$this->authored_text_result();
		} elseif (($word = lowered_word_result::tryFrom($signature->output)) !== null
			&& (!$signature->async || (async_task_binding::cooperative_words() && $signature->direct_task_staging()))
			&& $signature->return_origin === null
			&& !$signature->uses_element_result() && $this->provides($word->service())) {
			$this->need($word->service());
		} elseif ($signature->async || $signature->return_origin !== null || $signature->uses_element_result()
			|| !$this->authored_boxed_result($signature->output)) {
			$this->storage($signature->output, $layouts, $signature->buffers['result'] ?? null);
		}
		foreach ($signature->parameter_types as $index => $storage) {
			if ($storage === 'segment' && $signature->caller_vector_segment) $this->need('caller-vector-segment');
			elseif (isset($signature->root_exception_inputs[$index])) $this->authored_text_result();
			elseif (isset($signature->derived_exception_inputs[$index])) $this->need('authored-derived-exception', $signature->name);
			elseif ($signature->internal_helper && $storage === 'result_string' && $signature->inputs[$index] === 'place') $this->authored_text_result();
			else $this->storage($storage, $layouts, $signature->buffers[$index] ?? null);
		}
		foreach ($signature->callbacks as $callback) {
			if ($callback->synchronous_named_callback && $this->provides(Lowered_Callables::SYNCHRONOUS_CALLBACK)) {
				$this->need(Lowered_Callables::SYNCHRONOUS_CALLBACK, $signature->name);
				$this->signature($callback, $layouts);
			} else $this->need('extended-signature', $signature->name);
		}
		if ($signature->async && async_task_binding::cooperative_words()) $this->need(self::COOPERATIVE_WORDS, $signature->name);
		if (($signature->async && !async_task_binding::cooperative_words()) || $signature->native_headers
			|| ($signature->variadic !== null && !$signature->authored_int_pack)
			|| ($signature->shared && !$this->provides('generic-storage'))) $this->need('extended-signature', $signature->name);
	}

	/** Record the boxed payload services needed by a supported checked result slot. */
	private function authored_boxed_result(string $slot): bool
	{
		$service = match ($slot) {
			'result_mixed' => library_value::MIXED_RESULT_SERVICE,
			'result_dynamic' => library_value::DYNAMIC_RESULT_SERVICE,
			default => null,
		};
		if ($service === null || !$this->provides($service)) return false;
		$this->need($service);
		$this->need(library_value::BOXED_SERVICE);
		$this->need('storage:' . substr($slot, strlen('result_')));
		return true;
	}

	private function authored_text_result(): void
	{
		$this->need('authored-result-string');
		$this->need('canonical-string');
	}

	/** @return array<string,string> */
	public function all(): array
	{
		return $this->uses;
	}

	/** @param array<string,string>|null $services Verified role to resource mapping. */
	public function validate(?array $services, string $unit, string $target = 'the scalar bootstrap SDK'): void
	{
		if ($services === null) return;
		foreach ($this->uses as $role => $origin) {
			if (isset($services[$role])) continue;
			$detail = $origin === '' ? '' : " ($origin)";
			throw new \RuntimeException("Unavailable in $target: $role$detail in $unit");
		}
	}
}
