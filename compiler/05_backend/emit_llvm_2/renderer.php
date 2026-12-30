<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/cooperative_words.php';
require_once __DIR__ . '/numeric.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/boxed_tables.php';
require_once __DIR__ . '/keys.php';
require_once __DIR__ . '/composition.php';
require_once __DIR__ . '/descriptors.php';
require_once __DIR__ . '/returns.php';
require_once __DIR__ . '/ownership.php';
require_once __DIR__ . '/managed.php';
require_once __DIR__ . '/buffers.php';
require_once __DIR__ . '/sparse.php';
require_once __DIR__ . '/mutation.php';
require_once __DIR__ . '/text.php';
require_once __DIR__ . '/nullable.php';
require_once __DIR__ . '/text_result.php';
require_once __DIR__ . '/word_result.php';
require_once __DIR__ . '/root_error.php';
require_once __DIR__ . '/dump.php';
require_once __DIR__ . '/dump_box.php';
require_once __DIR__ . '/generators.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/parallel_each.php';
require_once __DIR__ . '/entry.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/filesystem.php';
require_once __DIR__ . '/filesystem_scan_bridge.php';
require_once __DIR__ . '/filesystem_snapshot.php';
require_once __DIR__ . '/filesystem_pin.php';
require_once __DIR__ . '/filesystem_copy.php';
require_once __DIR__ . '/filesystem_stage.php';
require_once __DIR__ . '/process_peak_rss.php';
require_once __DIR__ . '/process_current_rss.php';
require_once __DIR__ . '/process_shell.php';
require_once __DIR__ . '/process_child.php';
require_once __DIR__ . '/io_stdout.php';
require_once __DIR__ . '/io_unix.php';
require_once __DIR__ . '/fcgi.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/webview.php';
require_once __DIR__ . '/regex.php';
require_once __DIR__ . '/io_stream_owner.php';
require_once __DIR__ . '/regex_repeat.php';
require_once __DIR__ . '/curl.php';
require_once __DIR__ . '/mysqli.php';

require_once __DIR__ . '/../emit_llvm/structured.php';

/** One renderer per lowered source. No native adapter or fallback renderer. */
final class Llvm2_Renderer
{
	use Llvm2_Failures, Llvm2_Cooperative_Words;
	use Llvm2_Ownership;
	use Llvm2_Managed;
	use Llvm2_Buffers;
	use Llvm2_Sparse;
	use Llvm2_Mutation;
	use Llvm2_Text;
	use Llvm2_Nullable;
	use Llvm2_Text_Result;
	use Llvm2_Word_Result;
	use Llvm2_Root_Error, Llvm2_Dump, Llvm2_Dump_Box;
	use Llvm2_Numeric;
	use Llvm2_Inline_Boxes, Llvm2_Private_Boxed_Tables;
	use Llvm2_Keys;
	use Llvm2_Descriptors;
	use Llvm2_Composition;
	use Llvm2_Generators;
	use Llvm2_Parallel;
	use Llvm2_Parallel_Each;
	use Llvm2_Entry;
	use Llvm2_Datetime, Llvm2_Curl, Llvm2_MySqli;
	use Llvm2_Filesystem, Llvm2_Filesystem_Snapshot, Llvm2_Filesystem_Stage;
	use Llvm2_Filesystem_Scan_Bridge, Llvm2_Filesystem_Copy;
	use Llvm2_Filesystem_Pin;
	use Llvm2_Process_Peak_Rss;
	use Llvm2_Process_Current_Rss, Llvm2_Process_Shell, Llvm2_Process_Child;
	use Llvm2_Io_Stdout;
	use Llvm2_Io_Unix, Llvm2_Fcgi, Llvm2_Ui, Llvm2_Webview;
	use Llvm2_Regex;
	use Llvm2_Io_Stream_Owner;
	use Llvm2_Regex_Repeat;

	/** PROPERTIES */
	private int $next /** uint32 */ = 0;
	/** @var array<string,string> */
	private array $globals = [];
	/** @var array<string,scalar_signature> */
	private array $imports = [];
	private Runtime_Requirements $requirements;
	private ?generic_visibility $visibility;

	/** CONSTRUCTOR */
	public function __construct(private bool $provider = false, private ?llvm2_sparse_scope $trusted_sparse = null,
		private bool $archive = false, private bool $publish_stdout = false)
	{
	}

	/** METHODS */
	/** Emit one verified unit and declare only foreign references. */
	public function render(structured_unit $unit, string $source): string
	{
		$facts = Llvm2_Target::facts();
		$this->requirements = $unit->requirements;
		$this->records = $unit->provider_layouts;
		$this->cursor_plans = $unit->cursor_plans;
		if ($unit->record_providers) {
			throw new \RuntimeException('runtime_2 unsupported record descriptor provider');
		}
		if ($unit->operations || $unit->shared_imports || $unit->descriptors) {
			$this->descriptor_types();
		}
		$services = Llvm2_Target::services();
		foreach ([Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO, Runtime_Requirements::IO_UNIX] as $io) {
			if ($unit->requirements->provides($io)) $services[$io] = true;
		}
		foreach ([Runtime_Requirements::COOPERATIVE_WORDS, Runtime_Requirements::WEAK_IDENTITY] as $private) {
			if ($unit->requirements->provides($private)) $services[$private] = true;
		}
		if ($this->provider) {
			unset($services['canonical-string']);
			$services['exceptions'] = true;
		}
		if ($this->trusted_sparse !== null) {
			if (!$this->trusted_sparse->includes($unit)) throw new \LogicException('Unverified sparse unit');
			$services['sparse-storage'] = true;
		}
		$unit->requirements->validate($services, $source, 'runtime_2');
		if (isset($unit->requirements->all()['canonical-string'])) Llvm2_Target::text();
		$text = '';
		$defined = [];
		$owned_globals = [];
		$this->visibility = $unit->visibility;
		foreach ($unit->operations as $name => $body) {
			$defined[$this->identity($body->signature)] = true;
			$text .= $this->body($body, !isset($unit->algorithms[$name]));
		}
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof lowered_generator) {
				$defined['Q_cursor_next_' . $symbol->contract->name] = true;
				$text .= $this->generator($symbol);
				continue;
			}
			if ($symbol instanceof lowered_global) {
				$entry_owned = isset($unit->entry_globals[$symbol->name]);
				$this->globals[$symbol->name] = $this->global_definition($symbol, $entry_owned);
				if ($entry_owned) {
					if ($init = $symbol->text_startup()) {
						$defined[$init->name] = true;
						$text .= $this->text_global_startup($symbol, $init);
					}
					continue;
				}
				if ($symbol->owner_global_service !== null || lowered_layout::owned_text_global_name($symbol->type)
					|| lowered_layout::owned_dynamic_global_name($symbol->type)) {
					$owned_globals[] = $symbol;
				}
				continue;
			}
			if ($symbol instanceof lowered_constant_table || $symbol instanceof lowered_destructor || $symbol instanceof structured_record_symbol || $symbol instanceof lowered_constant) continue;
			if ($symbol instanceof structured_function_symbol && $symbol->abstract) continue;
			if (!$symbol instanceof structured_function_symbol) {
				throw new \RuntimeException('runtime_2 unsupported symbol ' . $symbol::class);
			}
			$fn = $symbol->body;
			$defined[$fn->signature->name] = true;
			$text .= $this->body($fn);
			$text .= $this->closure_bodies($fn, $defined);
		}
		if ($owned_globals) $text .= $this->global_cleanup($owned_globals);
		if ($this->publish_stdout) $this->publish_stdout_dispatch();
		foreach (array_diff_key($this->imports, $defined) as $signature) {
			$text .= ($signature->async ? 'declare hidden ' : 'declare ') . $this->signature($signature) . "\n";
		}
		return "target datalayout = \"{$facts['layout']}\"\ntarget triple = \"{$facts['triple']}\"\n"
			. implode('', $this->globals) . $this->cursor_imports() . $text;
	}

	/** Lexical captures travel as private call operands in the unit that holds them. @param array<string,true> $defined */
	private function closure_bodies(scalar_function $fn, array &$defined): string
	{
		$text = '';
		foreach ($fn->closures as $closure) {
			if (!$closure->signature->caller_vector_segment && !$closure->signature->lexical_owner_closure
				&& !$closure->signature->synchronous_named_callable && !$closure->signature->internal_helper
				&& !isset($this->shared_callback_targets[$closure->signature->name])) continue;
			$defined[$closure->signature->name] = true;
			$text .= $this->body($closure, internal: true) . $this->closure_bodies($closure, $defined);
		}
		return $text;
	}

	/** Emit prepared startup values without a runtime constructor. */
	private function global_definition(lowered_global $global, bool $entry_owned): string
	{
		if ($layout = $global->collection_layout()) {
			if (!$entry_owned || $this->archive) throw new \RuntimeException('Static collections require application entry storage');
			$type = $this->record_type($layout);
			return "@r2.$global->name = hidden global $type zeroinitializer\n";
		}
		if ($global->owner_global_service !== null) return "@r2.$global->name = hidden global ptr null, align 8\n";
		if (lowered_layout::owned_text_global_name($global->type)) return $this->global_text_definition($global, $entry_owned);
		if (lowered_layout::owned_dynamic_global_name($global->type)) {
			$type = $this->inline_box_type($global->type);
			$this->private_boxed_tables();
			return "@r2.$global->name = hidden global $type zeroinitializer\n";
		}
		if ($global->initializer === null && !is_string($global->initial)) {
			if (lowered_layout::nullable_word_name($global->type)) {
				$layout = lowered_layout::scalar_carrier($global->type);
				$type = $this->record_type($layout);
				$state = $this->member_type($layout, 'present');
				$payload = $this->member_type($layout, 'payload');
				$initial = $global->initial === null ? 'zeroinitializer' : "{ $state 1, $payload $global->initial }";
				return "@r2.$global->name = hidden global $type $initial\n";
			}
			if ($global->initial !== null && in_array($global->type, ['i64', 'f64'], true)) {
				return "@r2.$global->name = hidden global i64 $global->initial, align 8\n";
			}
		}
		throw new \RuntimeException("runtime_2 unsupported global $global->name");
	}

	/** Retire values from the defining unit after source entry and unwinding have finished.
	 * @param list<lowered_global> $globals
	 */
	private function global_cleanup(array $globals): string
	{
		$this->globals['global_dtors'] = "@llvm.global_dtors = appending global [1 x {i32, ptr, ptr}] [{i32, ptr, ptr} {i32 65535, ptr @r2.globals.finish, ptr null}]\n";
		$text = "define internal void @r2.globals.finish() {\n";
		foreach (array_reverse($globals) as $global) {
			$address = "@r2.$global->name";
			$text .= match ($global->type) {
				'shared' => $this->reset_owner($address, '%' . $global->name),
				'string' => "  call void " . $this->text_ops() . ".drop(ptr $address)\n",
				'nullable_string' => "  call void " . $this->nullable_ops($global->type) . ".drop(ptr $address)\n",
				'dynamic' => "  call void @boxed.reset(ptr $address)\n",
			};
		}
		return $text . "  ret void\n}\n";
	}

	/** @param array<string,array{string,string,list<string>}>|null $bindings Verified optional boundary facts. */
	private function external(string $role, ?array $bindings = null): string
	{
		[$name, $result, $types] = ($bindings ?? Llvm2_Target::facts()['external'])[$role];
		$args = '(' . implode(', ', $types) . ')';
		$this->globals[$name] = "declare $result @$name$args\n";
		return $result . (in_array('...', $types, true) ? " $args" : '') . " @$name";
	}

	/** Apply the prepared integer width before narrowing. */
	private function bounds(string $word, int $bits /** uint8 */ = 32, bool $signed = true, bool $entry = true): string
	{
		[$lo, $hi] = Lowered_Declarations::integer_bounds(($signed ? 'i' : 'u') . $bits);
		$id = '%bounds.' . $this->next++;
		$this->requirements->need($entry ? 'entry' : 'checked-word');
		return "  $id.lo = icmp sge i64 $word, $lo\n  $id.hi = icmp sle i64 $word, $hi\n"
			. "  $id = and i1 $id.lo, $id.hi\n"
			. $this->guard($id, $entry ? 'Entry return is outside native int range' : 'integer_cast_out_of_range');
	}

	/** Convert binary64 bits only after proving the requested integer range. */
	private function float_to_integer(string $id, string $a, int $bits /** uint8 */, bool $signed, ?\Closure $guard = null): string
	{
		// Exclude NaN and out-of-word values before fptosi. Narrow only after truncation toward zero.
		$this->requirements->need('checked-word');
		$text = "  $id.fp = bitcast i64 $a to double\n"
			. "  $id.lo = fcmp oge double $id.fp, 0xC3E0000000000000\n"
			. "  $id.hi = fcmp olt double $id.fp, 0x43E0000000000000\n"
			. "  $id.ok = and i1 $id.lo, $id.hi\n"
			. ($guard === null ? $this->guard("$id.ok", 'integer_cast_out_of_range') : $guard("$id.ok", 'integer_cast_out_of_range'))
			. "  $id = fptosi double $id.fp to i64\n";
		return $text . ($bits === 64 ? '' : $this->bounds($id, $bits, $signed, false));
	}

	/** Direct inline records carry their actual LLVM type beside the ordinary failure word. */
	private function result_layout(scalar_signature $s): Llvm2_Return
	{
		$layout = $this->records[$s->output] ?? null;
		$direct = $layout && !$s->record_result && !$s->shared && $s->return_origin === null;
		return Llvm2_Return::layout($s, $direct ? $this->record_type($layout) : null);
	}

	/** Observe the selected result before cleanup and commit only after successful checks. */
	private function leave(scalar_return $kind, int|string|scalar_place $value): string
	{
		$v = self::operand($value);
		$id = '%exit.' . $this->next++;
		if ($kind === scalar_return::result && $value instanceof scalar_place && $this->function->signature->boxed_result()) {
			$type = $this->inline_box_type($value->type);
			if (inline_box_type_definition::has_private_tables()) {
				$this->private_boxed_tables();
				return "  call void @boxed.copy(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
			}
			return "  $id = load $type, ptr $v\n" . $this->drops()
				. "  store $type $id, ptr %out\n" . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && isset(type_registry::NULLABLE_STORAGE[$value->type])) {
			$ops = $this->nullable_ops($value->type);
			return "  call void $ops.deliver(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $this->function->signature->root_exception_result) {
			return "  $id = load ptr, ptr $v\n  store ptr null, ptr $v\n  store ptr $id, ptr %out\n"
				. $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && in_array($value->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_init($value->type, '%out') . $this->transfer($value, '%out', true, $id)
				. $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && in_array($value->type, ['result_string', 'result_mixed', 'result_dynamic'], true)) {
			$ops = $this->indirect_result_ops($value->type);
			if ($this->function->signature->direct_task_staging()) {
				return "  call void $ops.move(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
			}
			return "  $id = call i64 $ops.deliver(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send($id);
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && lowered_word_result::tryFrom($value->type) !== null) {
			if ($this->function->signature->direct_task_staging()) {
				return "  $id = load {i64, i64}, ptr $v\n" . $this->word_result_reset($v)
					. $this->drops() . "  store {i64, i64} $id, ptr %out\n" . $this->delivery->send('0');
			}
			$transfer = "  $id = load {i64, i64}, ptr $v\n"
				. "  $id.payload = extractvalue {i64, i64} $id, 0\n  $id.state = extractvalue {i64, i64} $id, 1\n"
				. $this->word_result_reset($v);
			return $transfer . $this->drops() . $this->delivery->send("$id.state", "$id.payload");
		}
		if ($kind === scalar_return::string_transfer || $kind === scalar_return::string) {
			$ops = $this->text_ops();
			return "  call void $ops.init(ptr %out)\n"
				. $this->transfer($value, '%out', $kind === scalar_return::string_transfer, $id)
				. $this->drops() . $this->delivery->send('0');
		}
		if ($value instanceof scalar_place && $value->buffer && ($kind === scalar_return::sequence_transfer || $kind === scalar_return::result)) {
			return $this->transfer($value, '%out', $kind === scalar_return::sequence_transfer, $id) . $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::record_transfer) {
			$type = $this->delivery->payload ?? throw new \LogicException('Expected direct record return');
			return "  $id = load $type, ptr $v\n" . $this->drops() . $this->delivery->send('0', $id);
		}
		if ($kind === scalar_return::integer && $this->function->signature->staged_task_scalar) {
			// The saved split value reaches caller staging only on the completed return edge.
			$type = $this->record_type($this->records[$this->function->signature->output]);
			return $this->drops() . "  store $type $v, ptr %out\n" . $this->delivery->send('0');
		}
		if ($kind === scalar_return::owner) return $this->deliver_owner($v);
		$prefix = $kind === scalar_return::checked ? $this->bounds($v) : '';
		return $prefix . $this->drops() . match ($kind) {
			scalar_return::absent, scalar_return::record_transfer_out => $this->delivery->send('0'),
			scalar_return::integer => $this->delivery->send('0', $v),
			scalar_return::reference => $this->delivery->send('0', $v),
			scalar_return::unreachable => "  unreachable\n",
			scalar_return::proven, scalar_return::checked => "  $id = trunc i64 $v to i32\n  ret i32 $id\n",
			default => throw new \RuntimeException("runtime_2 missing return transport $kind->name"),
		};
	}

	/** Reserve each qualified backing at the widest member's physical size.
	 * @return array{string,array<string,true>,int} */
	private function reusable_scratch(scalar_function $fn): array
	{
		$groups = [];
		$record = $fn->signature->shared?->record;
		foreach ($fn->scratch_backing as $name => $backing) {
			$descriptor = $fn->forwarded_storage[$name] ?? null;
			$slot = $record?->providers[$descriptor][0] ?? null;
			if (!$record || $descriptor === null || isset($fn->staged_storage[$name])) continue;
			$limit = $slot === null ? Generic_Capabilities::SLOT_BYTES : $record->local_limit($slot);
			$groups[$backing][$name] = [$limit > Generic_Capabilities::SLOT_BYTES ? $descriptor : null,
				max(Generic_Capabilities::SLOT_BYTES, $limit)];
		}
		$text = '';
		$reused = [];
		$reserved = 0;
		foreach ($groups as $backing => $members) {
			if (count($members) < 2) continue;
			$base = "%scratch.$backing";
			$widths = array_unique(array_column($members, 0));
			$width = in_array(null, $widths, true) ? (string)Generic_Capabilities::SLOT_BYTES : '0';
			foreach ($widths as $i => $descriptor) {
				if ($descriptor === null) continue;
				$id = "$base.$i";
				$text .= "  $id.width = load i64, ptr %$descriptor, align 8\n";
				if ($width === '0') $width = "$id.width";
				else {
					$text .= "  $id.wider = icmp ugt i64 $id.width, $width\n"
						. "  $id.max = select i1 $id.wider, i64 $id.width, i64 $width\n";
					$width = "$id.max";
				}
			}
			$text .= "  $base = alloca i8, i64 $width, align 8\n";
			foreach ($members as $name => $_) {
				$text .= "  %$name = getelementptr i8, ptr $base, i64 0\n";
				$reused[$name] = true;
			}
			$reserved += max(array_column($members, 1));
		}
		return [$text, $reused, $reserved];
	}

	/** Consume the structured control flow and its precomputed cleanup edges. */
	private function body(scalar_function $fn, bool $visible = false, bool $internal = false, bool $hidden = false): string
	{
		$this->function = $fn;
		$this->callback_places = '';
		$this->records += $fn->layouts;
		$this->pending = [];
		$this->entry = $fn->signature->name === '@entry';
		$this->delivery = $fn->task_frame !== null ? Llvm2_Return::direct(false) : $this->result_layout($fn->signature);
		$linkage = match (true) {
			$internal => 'internal ',
			$visible => 'available_externally ',
			$hidden || $fn->signature->async => 'hidden ',
			default => '',
		};
		$plan = $fn->signature->shared;
		// Expose checked compact append to LLVM's existing inline cost model.
		$hint = $linkage === 'available_externally ' && $plan?->record && !$plan->edges
			&& array_keys($plan->uses) === ['insert']
			&& $plan->visibility_cost(true) <= generic_visibility::FIELD_COST
			&& array_any($fn->instructions, static fn($step): bool => $step instanceof collection_leaf
				&& $step->op === 'append' && $step->buffer !== null
				&& !$step->receiver->wide_header && $step->receiver->inline_slots === 0)
			? ' inlinehint' : '';
		$direct_task = $fn->task_frame !== null;
		$text = $direct_task ? $this->word_frame_begin() : "define $linkage" . $this->signature($fn->signature) . "$hint {\nentry:\n";
		if ($this->entry) {
			$this->globals['argc'] = "@r2.argc = hidden global i32 0, align 4\n";
			$this->globals['argv'] = "@r2.argv = hidden global ptr null, align 8\n";
			$text .= "  store i32 %argc, ptr @r2.argc, align 4\n  store ptr %argv, ptr @r2.argv, align 8\n";
		}
		foreach ($fn->globals as $name => $place) {
			$type = match (true) {
				lowered_layout::nullable_word_name($place->type) => $this->record_type(lowered_layout::scalar_carrier($place->type)),
				lowered_layout::owned_text_global_name($place->type) => $this->global_text_type($place->type),
				lowered_layout::owned_dynamic_global_name($place->type) => $this->inline_box_type($place->type),
				$place->owner_global_service !== null => 'ptr',
				$place->collection_global => $this->record_type($fn->layouts[$place->type]),
				default => 'i64',
			};
			$this->globals[$name] ??= "@r2.$name = external hidden global $type\n";
			// Bind the global once so ordinary reads and writes share the same place.
			$text .= "  %$name = getelementptr $type, ptr @r2.$name, i64 0\n";
		}
		$record = $plan?->record;
		[$scratch, $reused, $reserved] = $this->reusable_scratch($fn);
		if ($reserved > Generic_Capabilities::FRAME_BYTES) throw new \RuntimeException("runtime_2 shared scratch exceeds frame budget: {$fn->signature->name}");
		$text .= $scratch;
		$iteration_limit = null;
		if ($record?->staged_iteration) {
			$count = count($fn->staged_storage);
			if ($count !== 4 || $count > $record->scratch_places) throw new \LogicException('Unqualified shared iteration scratch');
			$fixed = ($record->scratch_places - $count) * Generic_Capabilities::SLOT_BYTES;
			$iteration_limit = intdiv(Generic_Capabilities::FRAME_BYTES - $fixed, $count) & -8;
		}
		foreach ($direct_task ? [] : $fn->places as $place) {
			if (isset($reused[$place->name])) continue;
			if ($layout = $fn->projected_storage[$place->name] ?? null) {
				$type = $this->record_type($fn->layouts[$layout]);
				$text .= "  %$place->name = alloca $type, align 8\n";
				continue;
			}
			if ($place->type === 'element') {
				$id = $fn->forwarded_storage[$place->name] ?? null;
				$slot = $record?->providers[$id][0] ?? null;
				$limit = $slot === null ? Generic_Capabilities::SLOT_BYTES : $record->local_limit($slot);
				if (!$record && $id !== null && $plan?->scratch_limit !== null) $limit = $plan->scratch_limit;
				$staged = isset($fn->staged_storage[$place->name]);
				if ($staged && $iteration_limit !== null) $limit = $iteration_limit;
				$limit = max(Generic_Capabilities::SLOT_BYTES, $limit);
				$reserved += $limit;
				if ($plan && $reserved > Generic_Capabilities::FRAME_BYTES) throw new \RuntimeException("runtime_2 shared scratch exceeds frame budget: {$fn->signature->name}");
				if ($staged) {
					$slot = "%$place->name";
					$text .= "  $slot.width = load i64, ptr %$id, align 8\n"
						. "  $slot.stack = icmp ule i64 $slot.width, $limit\n"
						. "  $slot.stackwidth = select i1 $slot.stack, i64 $slot.width, i64 0\n"
						. "  $slot.backing = alloca i8, i64 $slot.stackwidth, align 8\n";
					continue;
				}
				if ($limit > Generic_Capabilities::SLOT_BYTES) {
					// Caller qualification bounds the physical stride. Reserve once outside any source loop.
					$text .= "  %$place->name.width = load i64, ptr %$id, align 8\n";
					$text .= "  %$place->name = alloca i8, i64 %$place->name.width, align 8\n";
					continue;
				}
			}
			if ($place->global || $place->aggregate) {
				throw new \RuntimeException("runtime_2 unsupported storage $place->type");
			}
			if ($place->type === 'cursor_frame') {
				$type = $this->cursor_frame($place->cursor_producer);
				$alignment = $this->cursor_plan($place->cursor_producer)->alignment;
				$text .= "  %$place->name = alloca $type, align $alignment\n";
				continue;
			}
			if ($box = type_registry::BOXED_STORAGE[$place->type] ?? null) {
				$type = $this->inline_box_type($place->type);
				$text .= "  %$place->name = alloca $type, align {$box['alignment']}\n";
				continue;
			}
			if ($nullable = type_registry::NULLABLE_STORAGE[$place->type] ?? null) {
				$type = $this->nullable_type($place->type);
				$text .= "  %$place->name = alloca $type, align {$nullable['alignment']}\n";
				continue;
			}
			if (str_starts_with($place->type, 'ref_')) {
				$text .= "  %$place->name = alloca ptr, align 8\n";
				continue;
			}
			$type = self::fixed_bytes($place->type) ?? self::narrow($place->type)
				?? (lowered_word_result::tryFrom($place->type) === null ? null : '{i64, i64}') ?? match ($place->type) {
				'i64', 'u64', 'f64', 'pending' => 'i64',
				'shared', 'weak', 'unique', 'file_link', 'exception' => 'ptr',
				'result_string', 'result_mixed', 'result_dynamic' => $this->indirect_result_type($place->type),
				'element' => "[" . Generic_Capabilities::SLOT_BYTES . " x i8]",
				'text_builder' => $this->buffer_type($this->builder_key()),
				'string_parts_builder' => $this->parts_builder_type(),
				'sequence' => $place->sparse ? self::SPARSE
					: (isset($fn->forwarded_storage[$place->name]) ? self::local_storage($place) : $this->buffer_type($place->buffer)),
				'string' => $this->buffer_type($this->text_key()),
				default => $this->record_type($fn->layouts[$place->type] ?? throw new \RuntimeException("runtime_2 missing storage $place->type")),
			};
			$text .= "  %$place->name = alloca $type, align 8\n";
		}
		$prologue = $text . $this->each_batch_places($fn->instructions);
		$text = '';
		if ($direct_task) $text .= $this->word_frame_dispatch();
		$open = true;
		foreach (Llvm_Structured::instructions($fn->instructions) as $step) {
			$this->edge = $step instanceof lowered_cleanup_edge ? $step : null;
			$step = $this->edge?->step ?? $step;
			if ($step instanceof lowered_protection) {
				if ($step->enter) $this->pending[$step->handler->name] = $step->pending;
				continue;
			}
			if ($step instanceof lowered_throw && ($this->provider || $step->catalog_failure)) {
				if (($this->provider && !in_array($step->message, Llvm2_Target::facts()['text']['failures'], true)) || !isset(Llvm2_Target::facts()['diagnostics'][$step->message])) {
					throw new \RuntimeException('Unknown provider failure');
				}
				$text .= $this->checked('false', $step->message) . "  unreachable\n";
				$open = false;
				continue;
			}
			if ($step instanceof lowered_label) {
				if ($open) $text .= "  br label %$step->name\n";
				$text .= "$step->name:\n";
				$open = true;
				continue;
			}
			if (!$open || $step instanceof lowered_cleanup_local || $step instanceof lowered_region) continue;
			if ($step === lowered_scope::leave) {
				$text .= $this->drops();
				continue;
			}
			if ($step instanceof lowered_root_throw) {
				$text .= $this->throw_root_error($step);
				$open = false;
			} elseif ($step instanceof lowered_exit) {
				$text .= $this->leave($step->kind, $step->value);
				$open = false;
			} elseif ($step instanceof lowered_jump || $step instanceof structured_continue) {
				$target = $step instanceof lowered_jump ? $step->target : $step->update;
				$text .= $this->drops() . "  br label %$target->name\n";
				$open = false;
			} elseif ($step instanceof lowered_branch) {
				$id = '%test.' . $this->next++;
				$a = self::operand($step->left);
				$b = self::operand($step->right);
				if ($step->floating()) {
					$text .= "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
						. "  $id = fcmp $step->predicate double $id.a, $id.b\n";
				} else {
					$text .= "  $id = icmp $step->predicate i64 $a, $b\n";
				}
				$yes = $step->yes->name;
				$no = $step->no->name;
				$after = '';
				foreach ([false, true] as $other) {
					if (($cleanup = $this->drops($other)) === '') continue;
					$label = 'cleanup.' . $this->next++;
					$target = $other ? $no : $yes;
					$after .= "$label:\n" . $cleanup . "  br label %$target\n";
					if ($other) $no = $label;
					else $yes = $label;
				}
				$text .= "  br i1 $id, label %$yes, label %$no\n" . $after;
				$open = false;
			} elseif ($step instanceof scalar_store) {
				$value = self::operand($step->value);
				if (str_starts_with($step->place->type, 'ref_')) {
					$text .= "  store ptr $value, ptr %{$step->place->name}\n";
				} elseif (isset($this->records[$step->place->type])) {
					$type = $this->record_type($this->records[$step->place->type]);
					$text .= "  store $type $value, ptr %{$step->place->name}\n";
				} elseif (($width = self::narrow($step->place->type)) !== null) {
					$tmp = '%byte.' . $this->next++;
					$text .= "  $tmp = trunc i64 $value to $width\n  store $width $tmp, ptr %{$step->place->name}\n";
				} else $text .= '  store i64 ' . $value . ", ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_load) {
				if (str_starts_with($step->place->type, 'ref_')) {
					$text .= "  %$step->result = load ptr, ptr %{$step->place->name}\n";
				} elseif (isset($this->records[$step->place->type])) {
					$type = $this->record_type($this->records[$step->place->type]);
					$text .= "  %$step->result = load $type, ptr %{$step->place->name}\n";
				} elseif (($width = self::narrow($step->place->type)) !== null) {
					$extend = $step->place->type[0] === 'i' ? 'sext' : 'zext';
					$text .= "  %$step->result.raw = load $width, ptr %{$step->place->name}\n  %$step->result = $extend $width %$step->result.raw to i64\n";
				} else $text .= "  %$step->result = load i64, ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_instruction) {
				$text .= $this->instruction($step);
				if ($step->op === scalar_opcode::pending_rethrow) $open = false;
			} else {
				$text .= $this->operation($step);
			}
		}
		$this->edge = null;
		if ($open) $text .= $this->leave($fn->return_kind, $fn->return_value ?? 0);
		$terminal = $fn->signature->async ? $this->word_frame_terminal() : null;
		return $prologue . $this->callback_places . $text
			. ($this->entry ? $this->reporter() : $this->delivery->finish($terminal)) . "}\n"
			. ($direct_task ? $this->word_frame_destroy() : '');
	}

	/** Split fallible calls before exposing their ordinary result. */
	private function instruction(scalar_instruction $step): string
	{
		$id = '%' . $step->result;
		$args = $step->arguments;
		if (in_array($step->op, [scalar_opcode::wait_child, scalar_opcode::await_child, scalar_opcode::timer], true)) return $this->word_frame_operation($step);
		if ($step->op->is_boxed()) return $this->inline_box_instruction($step);
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_read, scalar_opcode::segment_size, scalar_opcode::segment_write], true)) {
			return $this->caller_segment_access($step, $id);
		}
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_next, scalar_opcode::segment_key, scalar_opcode::segment_value], true)) {
			return $this->caller_hash_segment_access($step, $id);
		}
		if (in_array($step->op, [scalar_opcode::worker_limit, scalar_opcode::each_bound], true)) {
			$cap = self::operand($args[0]);
			[$comparison, $diagnostic] = $step->op === scalar_opcode::worker_limit
				? ['sgt', 'Group workers must be positive'] : ['sge', 'each bound must be nonnegative'];
			return "  $id = add i64 $cap, 0\n  $id.valid = icmp $comparison i64 $id, 0\n"
				. $this->checked("$id.valid", $diagnostic);
		}
		if (in_array($step->op, [scalar_opcode::error_assign, scalar_opcode::collection_assign, scalar_opcode::collection_move_replace], true)
			&& in_array($args[0]->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->transfer($args[1], self::operand($args[0]), $step->op === scalar_opcode::collection_move_replace, '%builder.' . $this->next++);
		}
		if ($step->op === scalar_opcode::call) {
			$s = $step->callee;
			if (!$step->indirect) $this->imports[$this->identity($s)] = $s;
			$layout = $this->result_layout($s);
			$label = 'call.' . $this->next++;
			$call = "%$label";
			$load = $this->bind_shared_callbacks($s, $args, $label);
			$target = null;
			if ($step->indirect) {
				if ($s->shared) throw new \RuntimeException('runtime_2 shared indirect call');
				if ($step->indirect->type === 'method') {
					$target = "$call.target";
					$load = "  $target = load ptr, ptr %{$step->indirect->name}\n";
				} elseif ($step->indirect->type === 'callback' && $s->synchronous_named_callback) {
					$target = self::operand($step->indirect);
				} else throw new \RuntimeException('runtime_2 unsupported indirect call');
			}
			// The consumer's bounded chain carries constants through forwarded operations.
			$inline = $s->shared && $this->visibility?->inline_call($s->forwarded ? $this->function->signature->shared : null, $s->shared)
				? ' alwaysinline' : '';
			$out = $step->result;
			$publish = '';
			$word_result = lowered_word_result::tryFrom($s->output) !== null;
			if (in_array($s->output, ['result_string', 'result_mixed', 'result_dynamic'], true)) {
				$out = "$label.payload";
				$type = $this->indirect_result_type($s->output);
				$load .= "  %$out = getelementptr $type, ptr $id, i32 0, i32 1\n";
				$publish = "  store i64 $call, ptr $id\n";
			} elseif ($word_result) {
				$publish = "  store {i64, i64} $call, ptr $id\n";
			}
			$rollback = '';
			if (isset($this->function->staged_storage[$out])) {
				if (!$s->shared || $s->output !== 'element' || $s->void || $target !== null) {
					throw new \LogicException('Unqualified shared scratch call result');
				}
				$stage = $this->scratch_storage();
				$load .= $this->acquire_scratch($id, $stage);
				$rollback = "  call void $stage.release(ptr $id, i1 $id.stack)\n";
			}
			return $load . "  $call = call " . $this->signature($s, $args, $out, $target) . "$inline\n" . $layout->check($call)
				. "  br i1 $call.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
				. $rollback . $this->propagate($layout->state($call)) . "$label.ok:\n" . $publish . ($word_result ? '' : $layout->read($call, $step->result));
		}
		if (($nullable = $this->nullable_instruction($step, $id)) !== null) return $nullable;
		if (($result = $this->indirect_result_instruction($step, $id)) !== null) return $result;
		if (($result = $this->word_result_instruction($step, $id)) !== null) return $result;
		if (($error = $this->root_error_instruction($step, $id)) !== null) return $error;
		$a = self::operand($args[0] ?? 0);
		$b = self::operand($args[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::file_enter:
				$this->globals['file_states'] = "@r2.files = hidden thread_local(localexec) global ptr null\n";
				$prior = '%invocation.' . $this->next++;
				return "  $prior = load ptr, ptr @r2.files\n  store ptr $prior, ptr $a\n  store ptr $b, ptr @r2.files\n";
			case scalar_opcode::file_try:
				$this->globals['file_states'] ??= "@r2.files = external hidden thread_local(localexec) global ptr\n";
				// Claim before argument evaluation. State 2 skips both arguments and body.
				return "  $id.table = load ptr, ptr @r2.files\n  $id.slot = getelementptr i8, ptr $id.table, i64 $b\n"
					. "  $id.state = load i8, ptr $id.slot\n  $id.valid = icmp ne i8 $id.state, 1\n"
					. $this->checked("$id.valid", 'Recursive require_once')
					. "  $id.run = icmp eq i8 $id.state, 0\n  $id.claim = select i1 $id.run, i8 1, i8 2\n"
					. "  store i8 $id.claim, ptr $id.slot\n  store ptr $id.slot, ptr $a\n  $id = zext i1 $id.run to i64\n";
			case scalar_opcode::file_finish:
				$slot = '%attempt.' . $this->next++;
				return "  $slot = load ptr, ptr $a\n  store i8 2, ptr $slot\n";
			case scalar_opcode::union_require:
				$active = '%active.' . $this->next++;
				return "  $active = icmp eq i64 $a, $b\n" . $this->checked($active, 'inactive_union_member');
			case scalar_opcode::bytes_index:
				// Logical extent is independent of row stride, including the backing byte for an empty row.
				return "  $id.valid = icmp ult i64 $b, $args[2]\n" . $this->checked("$id.valid", 'sequence_index_out_of_range')
					. "  $id.offset = mul nuw i64 $b, $args[3]\n  $id = getelementptr i8, ptr $a, i64 $id.offset\n";
			case scalar_opcode::byte_load:
				return "  $id.byte = load i8, ptr $a\n  $id = zext i8 $id.byte to i64\n";
			case scalar_opcode::byte_store:
				$byte = '%byte.' . $this->next++;
				return "  $byte = trunc i64 $b to i8\n  store i8 $byte, ptr $a\n";
			case scalar_opcode::bytes_zero:
				$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
				return "  call void @llvm.memset.p0.i64(ptr $a, i8 0, i64 $b, i1 false)\n";
			case scalar_opcode::bytes_copy:
				$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				return "  call void @llvm.memmove.p0.p0.i64(ptr $a, ptr $b, i64 $args[2], i1 false)\n";
			case scalar_opcode::carrier_checked:
			case scalar_opcode::coalesce_checked:
				return "  $id.live = icmp ne i64 $a, 0\n" . $this->guard("$id.live", $step->op === scalar_opcode::coalesce_checked
						? 'coalesce_selected_branch_has_no_usable_value_domain' : 'carrier_no_value')
					. "  $id = add i64 $b, 0\n";
			case scalar_opcode::owner_present:
				return "  $id.handle = load ptr, ptr $a\n  $id.live = icmp ne ptr $id.handle, null\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::owner_same:
			case scalar_opcode::error_owner_same:
				return "  $id.left = load ptr, ptr $a\n  $id.right = load ptr, ptr $b\n"
					. "  $id.equal = icmp eq ptr $id.left, $id.right\n  $id = zext i1 $id.equal to i64\n";
			case scalar_opcode::string_set:
				return $this->text_call('write_at', [$a, $b, self::operand($args[2])]);
			case scalar_opcode::string_at:
				return $this->text_call('read_at', [$a, $b], $step->result);
			case scalar_opcode::string_compare:
				return $this->text_call('compare_bytes', [$a, $b], $step->result);
			case scalar_opcode::string_truth:
				return $this->text_call('truth', [$a], $step->result);
			case scalar_opcode::string_size:
				return $this->text_call('size_of', [$a], $step->result);
			case scalar_opcode::checked_integer:
				if ($args[1] === 8 && !$args[2]) $this->requirements->need('checked-byte');
				return $this->bounds($a, $args[1], (bool)$args[2], false) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::float_to_integer:
				return $this->float_to_integer($id, $a, $args[1], (bool)$args[2]);
			case scalar_opcode::truncate_integer:
			case scalar_opcode::shift_left:
			case scalar_opcode::shift_right:
				$bits = $args[1];
				$extend = $args[2] ? 'sext' : 'zext';
				$text = '';
				if ($step->op !== scalar_opcode::truncate_integer) {
					$this->requirements->need('checked-shifts');
					$count = self::operand($args[3]);
					$op = $step->op === scalar_opcode::shift_left ? 'shl' : ($args[2] ? 'ashr' : 'lshr');
					$text = "  $id.ok = icmp ult i64 $count, $bits\n" . $this->guard("$id.ok", 'shift_count_out_of_range');
					if ($bits === 64) return $text . "  $id = $op i64 $a, $count\n";
					$text .= "  $id.input = trunc i64 $a to i$bits\n  $id.count = trunc i64 $count to i$bits\n"
						. "  $id.raw = $op i$bits $id.input, $id.count\n";
				} else {
					$text = "  $id.raw = trunc i64 $a to i$bits\n";
				}
				return $text . "  $id = $extend i$bits $id.raw to i64\n";
			case scalar_opcode::exit_check:
				return $this->bounds($a) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::echo_php_bool:
				$id = '%bool.' . $this->next++;
				$yes = $this->literal('true');
				$no = $this->literal('false');
				return "  $id.truth = icmp ne i64 $a, 0\n  $id.data = select i1 $id.truth, ptr $yes, ptr $no\n"
					. "  $id.length = select i1 $id.truth, i64 4, i64 5\n" . $this->output_bytes("$id.data", "$id.length", $id);
			case scalar_opcode::echo_int:
				return $this->print_word($a);
			case scalar_opcode::echo_uint:
				return $this->print_word($a, unsigned: true);
			case scalar_opcode::error_init:
				return "  store i64 0, ptr $a\n";
			case scalar_opcode::pending_matches:
				return $this->match_language_error($args[0], $args[1], $args[2] ?? null, $id);
			case scalar_opcode::pending_rethrow:
				$state = '%resume.' . $this->next++;
				return "  $state = load i64, ptr $a\n  store i64 0, ptr $a\n" . $this->propagate($state);
			case scalar_opcode::is_zero:
				return "  $id.test = icmp eq i64 $a, 0\n  $id = zext i1 $id.test to i64\n";
			case scalar_opcode::argument_count:
				$this->requirements->need('entry');
				$this->globals['argc'] ??= "@r2.argc = external hidden global i32\n";
				return "  $id.argc = load i32, ptr @r2.argc, align 4\n  $id = sext i32 $id.argc to i64\n";
			case scalar_opcode::sign:
				return "  $id.pos = icmp sgt i64 $a, $b\n  $id.neg = icmp slt i64 $a, $b\n"
					. "  $id.base = select i1 $id.pos, i64 1, i64 0\n  $id = select i1 $id.neg, i64 -1, i64 $id.base\n";
			case scalar_opcode::integer_true_divide:
				return $this->real_quotient($id, $a, $b);
			case scalar_opcode::integer_floor_divide:
			case scalar_opcode::integer_floor_remainder:
				return $this->quotient($id, $a, $b, $step->op === scalar_opcode::integer_floor_remainder, true);
			case scalar_opcode::integer_power:
				return $this->integer_power($id, $a, $b);
			case scalar_opcode::float_power:
				return $this->float_power($id, $a, $b, $args[2] === 1);
			case scalar_opcode::float_remainder:
			case scalar_opcode::float_floor_remainder:
				return $this->float_remainder($id, $a, $b, $step->op === scalar_opcode::float_floor_remainder);
			case scalar_opcode::float_compare:
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
					. "  $id.ordered = fcmp ord double $id.a, $id.b\n" . $this->guard("$id.ordered", 'unordered_comparison')
					. "  $id.gt = fcmp ogt double $id.a, $id.b\n  $id.lt = fcmp olt double $id.a, $id.b\n"
					. "  $id.pos = zext i1 $id.gt to i64\n  $id.neg = zext i1 $id.lt to i64\n  $id = sub i64 $id.pos, $id.neg\n";
			case scalar_opcode::float_divide:
			case scalar_opcode::float_add:
			case scalar_opcode::float_subtract:
			case scalar_opcode::float_multiply:
				$op = match ($step->op) {
					scalar_opcode::float_add => 'fadd',
					scalar_opcode::float_subtract => 'fsub',
					scalar_opcode::float_multiply => 'fmul',
					scalar_opcode::float_divide => 'fdiv',
				};
				// Both signed zeros fail. An unordered comparison permits a NaN divisor.
				$check = $step->op === scalar_opcode::float_divide
					? "  $id.valid = fcmp une double $id.b, 0.0\n" . $this->guard("$id.valid", 'division_by_zero') : '';
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n" . $check
					. "  $id.fp = $op double $id.a, $id.b\n  $id = bitcast double $id.fp to i64\n";
			case scalar_opcode::integer_to_float:
				return "  $id.fp = sitofp i64 $a to double\n  $id = bitcast double $id.fp to i64\n";
		}
		$op = match ($step->op) {
			scalar_opcode::add => 'add nsw',
			scalar_opcode::subtract => 'sub nsw',
			scalar_opcode::multiply => 'mul nsw',
			scalar_opcode::wrapping_add => 'add',
			scalar_opcode::wrapping_subtract => 'sub',
			scalar_opcode::wrapping_multiply => 'mul',
			scalar_opcode::bit_xor => 'xor',
			scalar_opcode::bit_and => 'and',
			scalar_opcode::bit_or => 'or',
			default => null,
		};
		if ($op !== null) return "  $id = $op i64 $a, $b\n";
		throw new \RuntimeException("runtime_2 unsupported instruction {$step->op->name}");
	}

	/** Select signed or unsigned formatting and route the result through the active stdout backend. */
	private function print_word(string $a, bool $unsigned = false, bool $cleanup = false): string
	{
		$this->requirements->need($unsigned ? 'unsigned-integer-output' : 'integer-output');
		$name = $unsigned ? 'unsigned.decimal' : 'decimal';
		$format = $unsigned ? '%lu' : '%ld';
		$this->globals[$name] = "@$name = private constant [4 x i8] c\"$format\\00\"\n";
		if ($this->archive) {
			return $this->archive_stdout_call('word', "ptr @$name, i64 $a", '%echo.word.' . $this->next++, $cleanup);
		}
		if ($this->buffered_output()) return $this->stdout_word($name, $a, $cleanup);
		return '  call ' . $this->external('decimal') . "(i32 1, ptr @$name, i64 $a)\n";
	}

	/** Emit owner operations and checked arithmetic with the current cleanup edge. */
	private function operation(object $step): string
	{
		if ($step instanceof lowered_dump) return $this->structural_dump($step);
		if ($step instanceof lowered_root_result_error) return $this->root_result_error($step);
		if ($step instanceof lowered_runtime_call && $step->operation === 'worker.balanced_range') {
			return $this->balanced_segment_range($step);
		}
		if ($step instanceof lowered_segment_slot) return $this->caller_segment_slot($step);
		if ($step instanceof lowered_segment_value_slot && $this->function->signature->caller_vector_segment) {
			$id = self::operand($step->slot);
			return $this->caller_hash_item_address(self::operand($step->segment), self::operand($step->position), $id, $id, $step->key, $step->slot->type);
		}
		if ($step instanceof lowered_batch_create) return $this->each_batch_create($step);
		if ($step instanceof lowered_batch_entry) return $this->each_batch_entry($step);
		if ($step instanceof lowered_batch_finish) return $this->each_batch_finish($step);
		if ($step instanceof lowered_parallel_join) {
			return $step->batch ? $this->each_batch_snapshot($step) : $this->caller_vector_join($step);
		}
		if ($step instanceof lowered_cursor_open) {
			if ($step->contract->owned_word_capture || $step->contract->packed_typed_capture) return $this->cursor_open_owned_captures($step);
			if ($step->contract->owned_text_capture && $step->arguments) return $this->cursor_open_mixed_capture($step);
			$owner_capture = $step->contract->direct_owner_capture();
			if ($step->arguments || !in_array($step->contract->capture_types, $owner_capture ? [['shared'], ['weak']] : [[], ['i64'], ['string']], true)) {
				throw new \LogicException('Unsupported cursor capture');
			}
			if ($step->frame->cursor_producer !== $step->contract->name) throw new \LogicException('Mismatched cursor open plan');
			$type = $this->cursor_frame($step->frame->cursor_producer);
			$frame = self::operand($step->frame);
			$open = "  store $type zeroinitializer, ptr $frame\n";
			if ($step->capture === null) return $open;
			$id = '%capture.' . $this->next++;
			$value = self::operand($step->capture);
			$open .= "  $id = getelementptr $type, ptr $frame, i32 0, i32 2\n";
			if ($step->contract->owned_text_capture) {
				if (!$step->capture instanceof scalar_place || $step->capture->type !== 'string') throw new \LogicException('Invalid text capture');
				$ops = $this->text_ops();
				return $open . "  call void $ops.init(ptr $id)\n"
					. $this->transfer($step->capture, $id, true, "$id.move");
			}
			if (!$owner_capture) return $open . "  store i64 $value, ptr $id\n";
			if (!$step->capture instanceof scalar_place || $step->capture->type !== $step->contract->capture_type) {
				throw new \LogicException('Invalid owned cursor capture');
			}
			return $open . "  $id.owner = load ptr, ptr $value\n  store ptr $id.owner, ptr $id\n  store ptr null, ptr $value\n";
		}
		if ($step instanceof lowered_cursor_move) {
			if ($step->source->cursor_producer !== $step->destination->cursor_producer) throw new \LogicException('Mismatched cursor move plan');
			$type = $this->cursor_frame($step->source->cursor_producer);
			$closed = array_column($this->cursor_plan($step->source->cursor_producer)->slots, 'kind');
			foreach ($closed as $index => &$kind) {
				$kind = $this->cursor_slot_type($kind) . ($index === 0 ? ' -1' : ' zeroinitializer');
			}
			unset($kind);
			$closed = implode(', ', $closed);
			$id = '%cursor.move.' . $this->next++;
			return "  $id = load $type, ptr %{$step->source->name}\n  store $type $id, ptr %{$step->destination->name}\n"
				. "  store $type { $closed }, ptr %{$step->source->name}\n";
		}
		$id = '%op.' . $this->next++;
		if ($step instanceof lowered_derived_exception) return $this->allocate_derived_error($step, $id);
		if ($step instanceof lowered_exception_fields) return $this->derived_error_fields($step, $id);
		if ($step instanceof lowered_owner_construct && !$step->source && $step->to->type === 'sequence') {
			return $this->local_buffer($step->to, 'init');
		}
		if ($step instanceof lowered_owner_member) {
			return "  %{$step->address->name} = getelementptr i8, ptr %{$step->owner->name}, i64 $step->offset\n";
		}
		if ($step instanceof lowered_owner_construct && ($step->width !== null || isset($this->function->signature->shared?->record->providers['init']))) {
			// Only compact dense owners have a zero empty state and bytewise consuming transfer.
			$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
			$width = $step->width ?? "$id.width";
			$text = $step->width === null ? "  $width = load i64, ptr %init\n" : '';
			$empty = $step->to->name;
			if ($step->source) {
				$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				$empty = $step->source->name;
				$text .= "  call void @llvm.memcpy.p0.p0.i64(ptr %{$step->to->name}, ptr %$empty, i64 $width, i1 false)\n";
				if ($step->terminal && $step->width !== null) return $text;
			}
			return $text . "  call void @llvm.memset.p0.i64(ptr %$empty, i8 0, i64 $width, i1 false)\n";
		}
		if ($step instanceof lowered_nullable_string_write) return $this->nullable_write($step, $id);
		if ($step instanceof lowered_field_lifetime && in_array($step->slot->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_lifetime($step, $id);
		}
		if ($step instanceof lowered_member_init && in_array($step->slot->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_init($step->slot->type, "%{$step->slot->name}");
		}
		if ($step instanceof lowered_member_init && isset(type_registry::NULLABLE_STORAGE[$step->slot->type])) {
			return '  call void ' . $this->nullable_ops($step->slot->type) . ".init(ptr %{$step->slot->name})\n";
		}
		if ($step instanceof lowered_field_commit) return $this->commit_element($step->target, $step->source, $step->provider, $id);
		if ($step instanceof lowered_layout_query) return $this->layout_query($step);
		if ($step instanceof lowered_string_format) return $this->format_word($step, $id);
		if ($step instanceof lowered_runtime_call && $step->abi !== null) {
			$plan = $step->abi;
			if ($plan['inputs'] === ['WritableRecord']) return $this->native_record_output($step, $id);
			if ($plan['output'] !== null) return $this->native_byte_output($step, $id);
			if ($step->arguments || ($step->result && $step->result->type !== 'i64') || $plan['args'] !== [] || $plan['result'] !== 'i64'
				|| $step->operation !== $plan['symbol'] || $plan['release'] || $plan['read'] || $plan['output'] || $plan['record']) {
				throw new \LogicException('Unsupported native observation projection');
			}
			$host = $this->external('call', ['call'=>[$step->operation, 'i64', []]]);
			return "  $id = call $host()\n" . ($step->result ? "  store i64 $id, ptr " . self::operand($step->result) . "\n" : '');
		}
		if ($step instanceof lowered_runtime_call && $step->constant_table) return $this->constant_read($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'entry.arguments') return $this->entry_arguments($step->result, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'entry.environment') return $this->entry_environment($step->result, $step->arguments[0]->value, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'process.current_rss_pages') return $this->process_current_rss_pages($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->declaration[0] ?? null,
			[Runtime_Requirements::PROCESS_CHILD, Runtime_Requirements::PROCESS_CHANNEL, Runtime_Requirements::PROCESS_FRAGMENT], true)) {
			return $this->process_child($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::PROCESS_SHELL) {
			return $this->process_shell($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'process.peak_rss_kib') return $this->process_peak_rss_kib($step, $id);
		if ($step instanceof lowered_runtime_call
			&& in_array($step->operation, [
				'regex.require_plain_match_flags', 'regex.require_named_rows_order', 'regex.require_named_columns_order',
				'regex.require_capture_output_flags',
				'regex.require_capture_rows_order', 'regex.require_capture_columns_order', 'regex.require_boxed_callback_flags',
				'regex.require_limit', 'regex.require_split_flags',
				'regex.require_filter_pattern', 'regex.require_filter_match', 'regex.require_callback_flags',
			], true)) {
			return $this->regex_validate_option($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'regex.pcre2_jit_available') {
			return $this->regex_jit_available($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'regex.pcre2_search') return $this->regex_search($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['regex.pcre2_numbered', 'regex.pcre2_named'], true)) {
			return $this->regex_captures($step, $id);
		}
		if ($step instanceof lowered_runtime_call && str_starts_with($step->operation, 'regex.pcre2_repeat_')) {
			return $this->regex_repeat($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'cooperative.resume_frame') return $this->cooperative_resume_frame($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === mysqli_id_slice_binding::SERVICE) {
			return $this->mysqli_id_slice($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === mysqli_retained_binding::SERVICE) {
			return $this->mysqli_retained_slots($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::MYSQLI_CURSOR) {
			return $this->mysqli_cursor_check($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'mysqli-connector-companion') {
			return $this->mysqli_connector($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'curl-lifecycle-companion') {
			return $this->curl_lifecycle($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.sleep_chunk') return $this->datetime_sleep_chunk($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.strtotime') return $this->datetime_strtotime($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.date_calendar') return $this->datetime_date_calendar($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.realtime_parts') return $this->datetime_realtime_parts($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'datetime-clock') return $this->datetime_clock($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.mktime') return $this->datetime_mktime($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['datetime.utc_calendar', 'datetime.local_calendar'], true)) {
			return $this->datetime_calendar($step, $id);
		}
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['filesystem.read', 'filesystem.realpath', 'filesystem.snapshot', 'filesystem.stage'], true)) {
			return $this->filesystem_text_call($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::IO_UNIX) {
			return $this->io_unix($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FCGI_HOST) {
			return $this->fcgi($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::UI_GTK) {
			return $this->ui_gtk($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::WEBVIEW_HOST) {
			return $this->webview_host($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'form.stderr_warning') return $this->form_stderr_warning($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'query.nan_warning') {
			$warning = "Warning: unexpected NAN value was coerced to string\n";
			$literal = $this->literal($warning);
			$write = $this->external('write');
			return "  call $write(i32 2, ptr $literal, i64 " . strlen($warning) . ")\n";
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'io.stdout_write') return $this->io_stdout_write($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->declaration[0] ?? null, ['io-stream-owner-proof', Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO], true)) {
			return $this->io_stream_owner($step, $id);
		}
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['io.stdout_flush', 'io.stdout_error'], true)) {
			return $this->io_stdout_flag($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-scan-bridge') {
			return $this->filesystem_scan_call($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'filesystem.write') return $this->filesystem_write($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-status') return $this->filesystem_status($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FILE_LOCK) {
			return $this->filesystem_lock($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FILE_PIN) {
			return $this->filesystem_pin($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'filesystem.stat_words') return $this->filesystem_stat_words($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-measure') return $this->filesystem_measure($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-mutation') return $this->filesystem_mutation($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'numeric.word_fingerprint') return $this->published_word_fingerprint($step, $id);
		if ($step instanceof lowered_inline_keyed_box) return $this->private_boxed_initializer($step, $id);
		if ($step instanceof lowered_inline_box_path_read) return $this->private_boxed_path_read($step, $id);
		if ($step instanceof lowered_inline_box_calculation) return $this->private_boxed_calculation($step, $id);
		if ($step instanceof lowered_inline_box_path_store) return $this->private_boxed_path_store($step, $id);
		if ($step instanceof lowered_runtime_call && str_starts_with($step->operation, 'boxed.json.')) {
			return $this->private_boxed_json_call($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'boxed.compare') {
			return $this->private_boxed_comparison($step, $id);
		}
		if ($step instanceof lowered_runtime_call && inline_box_type_definition::has_private_tables()
			&& ($text = $this->private_boxed_call($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && ($text = $this->published_builder($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && ($text = $this->published_text($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && $step->enum_cases !== null) return $this->enum_projection($step, $id);
		if ($step instanceof lowered_element) return $this->element($step, $id);
		if ($step instanceof collection_word_result) return "  store i64 " . self::operand($step->word) . ", ptr %out\n";
		if ($step instanceof lowered_slot_input) return $this->slot_input($step, $id);
		if ($step instanceof lowered_output || $step instanceof lowered_string_init || $step instanceof lowered_string_echo
			|| $step instanceof lowered_string_result || $step instanceof lowered_string_transfer || $step instanceof lowered_string_bytes
			|| $step instanceof lowered_literal_comparison || ($step instanceof lowered_member_init && $step->slot->type === 'string'))
			return $this->text_operation($step, $id);
		if ($step instanceof lowered_record_begin) return '';
		if ($step instanceof lowered_record_reset) return $this->cleanup_actions([$step->cleanup]);
		if ($step instanceof lowered_member_init && isset(type_registry::BOXED_STORAGE[$step->slot->type])) {
			$type = $this->inline_box_type($step->slot->type);
			return "  store $type zeroinitializer, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_member_init && $step->element !== null) {
			if ($step->slot->sparse) return "  store " . self::SPARSE . " zeroinitializer, ptr %{$step->slot->name}\n";
			$ops = $this->buffer_ops($step->element);
			return "  call void $ops.init(ptr %{$step->slot->name})\n";
		}
		if ($step instanceof lowered_sequence_assignment) return $this->transfer($step->source, self::operand($step->destination), $step->mode === sequence_assignment::move, $id);
		if ($step instanceof lowered_buffer_range) return $this->dense_range($step, $id);
		if ($step instanceof append_window) return $this->append_window($step);
		if ($step instanceof runtime_word_operation) return $this->word_operation($step, substr($id, 1));
		if ($step instanceof element_key_hash || $step instanceof element_comparison) {
			$args = $step instanceof element_key_hash ? "ptr %{$step->input->name}" : "ptr %{$step->left->name}, ptr %{$step->right->name}";
			return "  $id = call i64 %{$step->provider}($args) nounwind\n  store i64 $id, ptr %{$step->out->name}\n";
		}
		if ($step instanceof sparse_mutation) return $this->sparse_mutation($step, $id);
		if ($step instanceof collection_leaf) {
			return str_starts_with($step->op, 'sparse_') ? $this->sparse_leaf($step, $id) : $this->leaf($step, $id);
		}
		if ($step instanceof lowered_sequence_op) return $this->sequence($step, $id);
		if ($step instanceof lowered_union_init) {
			$type = $this->record_type($this->records[$step->slot->type]);
			return "  store $type zeroinitializer, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_projection) {
			$task = $this->function->task_frame;
			if (isset($task?->projections[$step->result->name]) || isset($task?->output_projections[$step->result->name])) return '';
			return $this->record_projection($step);
		}
		if ($step instanceof lowered_method_binding) {
			$this->imports[$this->identity($step->target)] = $step->target;
			$target = $this->function_address($step->target);
			return "  store ptr $target, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_empty_field) return "  store ptr null, ptr %{$step->field->name}\n";
		if ($step instanceof lowered_callback_invoke) return $this->invoke_shared_callback($step, $id);
		if ($step instanceof lowered_owner_write) return $this->write_owner($step, $id);
		if ($step instanceof lowered_weak_control_word) return $this->weak_identity_word($step, $id);
		if ($step instanceof lowered_interface_lookup) return $this->interface_lookup($step, $id);
		if ($step instanceof lowered_object_access && $step->target !== null) return $this->typed_owner_access($step, $id);
		if ($step instanceof lowered_owner_require && $step->owner->exact_owner?->direct) {
			return "  $id = load ptr, ptr %{$step->owner->name}\n  $id.ok = icmp ne ptr $id, null\n"
				. $this->guard("$id.ok", 'ownership_empty_access')
				. ($step->result ? "  %{$step->result->name} = getelementptr i8, ptr $id, i64 0\n" : '');
		}
		if ($step instanceof lowered_owner_require || ($step instanceof lowered_object_access && $step->target === null)) {
			$this->ownership();
			$access = $step instanceof lowered_object_access;
			$diagnostic = match (true) {
				$access => 'invalid_object_cast',
				$step->callable => 'empty_owner',
				default => 'ownership_empty_access',
			};
			return "  $id = load ptr, ptr %{$step->owner->name}\n  $id.ok = icmp ne ptr $id, null\n"
				. $this->guard("$id.ok", $diagnostic)
				. (!$access && $step->result ? "  %{$step->result->name} = getelementptr %control, ptr $id, i32 1\n" : '');
		}
		if ($step instanceof lowered_owner_constructed) {
			if ($step->owner->exact_owner?->direct) return '';
			$this->ownership();
			return "  $id = load ptr, ptr %{$step->owner->name}\n"
				. "  $id.flag = getelementptr %control, ptr $id, i32 0, i32 2\n  store i32 1, ptr $id.flag\n";
		}
		if ($step instanceof integer_quotient) {
			return $this->quotient($id, self::operand($step->left), self::operand($step->right), $step->remainder, false)
				. "  store i64 $id, ptr %{$step->out->name}\n";
		}
		throw new \RuntimeException('runtime_2 unsupported operation ' . $step::class);
	}

	private function record_projection(lowered_projection $step): string
	{
		$type = $this->record_type($step->layout);
		return "  %{$step->result->name} = getelementptr $type, ptr %{$step->base->name}, i32 0, i32 $step->index\n";
	}

	/** Share one ABI between declarations, definitions and calls.
	 * @param list<int|string|scalar_place>|null $arguments
	 */
	private function signature(scalar_signature $s, ?array $arguments = null, string $out = 'out', ?string $target = null): string
	{
		if ($s->shared) return $this->shared_signature($s, $arguments, $out);
		foreach ($s->buffers as $key) $this->buffer_type($key);
		if ($s->name === '@entry') return 'i32 @main(i32 %argc, ptr %argv)';
		if ($s->output === 'cursor_frame') $this->cursor_frame($s->cursor_output);
		$layout = $this->result_layout($s);
		$type = $s->async ? 'ptr' : $layout->type();
		if ($s->record_result && $arguments === null) $out = 'result';
		$indirect = $layout->indirect || $s->direct_task_staging();
		if ($indirect && $out === '') throw new \RuntimeException('runtime_2 missing indirect storage');
		$args = $indirect ? ["ptr %$out"] : [];
		foreach ($s->inputs as $i => $kind) {
			$slot = $s->parameter_types[$i] ?? 'i64';
			$transport = match ($kind) {
				'value' => match (true) {
					isset($s->root_exception_inputs[$i]), isset($s->derived_exception_inputs[$i]) => 'ptr',
					isset($s->callbacks[$i]), isset($s->owner_payloads[$i]), $slot === 'string', $s->caller_vector_segment && $slot === 'segment' => 'ptr',
					isset($this->records[$slot]) => $this->record_type($this->records[$slot]),
					default => 'i64',
				},
				// Lowering owns acquisition and cleanup of a snapshot before transport.
				'place', 'view', 'snapshot' => 'ptr',
				default => throw new \RuntimeException("runtime_2 missing parameter transport $kind"),
			};
			$value = $arguments === null ? null : $arguments[$i];
			if ($slot === 'cursor_frame') {
				$producer = $s->cursor_inputs[$i] ?? null;
				$this->cursor_frame($producer);
				if ($arguments !== null && (!$value instanceof scalar_place || $value->cursor_producer !== $producer)) {
					throw new \LogicException('Mismatched cursor input plan');
				}
			}
			if (isset($s->callbacks[$i]) && $value instanceof scalar_place && $value->type === 'function') {
				$entry = $this->function->signatures[$value->name];
				$this->imports[$this->identity($entry)] = $entry;
				$operand = $this->function_address($entry);
			} else $operand = $value === null ? "%p$i" : self::operand($value);
			$args[] = $transport . ' ' . $operand;
		}
		$target ??= $this->function_address($s);
		return "$type $target(" . implode(', ', $args) . ')';
	}

	private function function_address(scalar_signature $s): string
	{
		return ($this->provider ? '@r2.' : '@fn_') . $s->name;
	}

	/** STATIC METHODS */
	/** Narrow integers occupy their declared width only in memory. */
	private static function narrow(string $slot): ?string
	{
		return in_array($slot, lowered_layout::NARROW_WORDS, true) ? 'i' . substr($slot, 1) : null;
	}

	private static function fixed_bytes(string $slot): ?string
	{
		return preg_match('/^bytes_([0-9]+)$/D', $slot, $size) ? "[$size[1] x i8]" : null;
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return '%' . $value->name;
		return is_int($value) ? (string)$value : '%' . $value;
	}
}
