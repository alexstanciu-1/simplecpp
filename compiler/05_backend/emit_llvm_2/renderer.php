<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/verification.php';
require_once __DIR__ . '/signatures.php';
require_once __DIR__ . '/globals.php';
require_once __DIR__ . '/types.php';
require_once __DIR__ . '/instructions.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/cleanup.php';
require_once __DIR__ . '/calls.php';
require_once __DIR__ . '/callables.php';
require_once __DIR__ . '/control.php';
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

/**
 * Assemble one LLVM module from a lowered source unit and its selected target.
 * Stage 3 M01 keep imports and definitions local to the unit and move residual operation dispatch to subject traits.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::TARGET, Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M01')]
final class Llvm2_Renderer
{
	use Llvm2_Verification;
	use Llvm2_Signatures;
	use Llvm2_Globals;
	use Llvm2_Types;
	use Llvm2_Instructions;
	use Llvm2_Storage;
	use Llvm2_Cleanup;
	use Llvm2_Calls;
	use Llvm2_Callables;
	use Llvm2_Control;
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
	/** @var array<string,generic_collection_layout|lowered_slot_layout|lowered_equality|table_provider|true> */
	private array $descriptors;
	private Runtime_Requirements $requirements;
	private ?generic_visibility $visibility;

	/** CONSTRUCTOR */
	public function __construct(private bool $provider = false, private ?llvm2_sparse_scope $trusted_sparse = null,
		private bool $archive = false, private bool $publish_stdout = false)
	{
	}

	/** METHODS */
	/** Stage 3 M01 emit ordinary and generic definitions with one foreign reference set. */
	#[Action('render_unit')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	public function render(structured_unit $unit, string $source): string
	{
		$facts = Llvm2_Target::facts();
		$this->requirements = $unit->requirements;
		$this->descriptors = $unit->descriptors;
		$this->records = $unit->provider_layouts;
		$this->cursor_plans = $unit->cursor_plans;
		if ($unit->record_providers) {
			throw new \RuntimeException('runtime_2 unsupported record descriptor provider');
		}
		if ($unit->operations || $unit->shared_imports || $unit->descriptors) {
			$this->descriptor_types();
		}
		$this->verify_services($unit, $source);
		$text = '';
		$defined = [];
		$owned_globals = [];
		$this->visibility = $unit->visibility;
		foreach ($unit->operations as $name => $body) {
			$defined[$this->identity($body->signature)] = true;
			$text .= $this->body($body, !isset($unit->algorithms[$name]));
			$text .= $this->closure_bodies($body, $defined);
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

	/** @param array<string,array{string,string,list<string>}>|null $bindings Verified optional boundary facts. */
	private function external(string $role, ?array $bindings = null): string
	{
		[$name, $result, $types] = ($bindings ?? Llvm2_Target::facts()['external'])[$role];
		$args = '(' . implode(', ', $types) . ')';
		$this->globals[$name] = "declare $result @$name$args\n";
		return $result . (in_array('...', $types, true) ? " $args" : '') . " @$name";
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
			$offset = $step->offset;
			$prefix = '';
			if (is_string($offset)) {
				$prefix = "  $id.offset = load i64, ptr %$offset\n";
				$offset = "$id.offset";
			}
			return $prefix . "  %{$step->address->name} = getelementptr i8, ptr %{$step->owner->name}, i64 $offset\n";
		}
		if ($step instanceof lowered_owner_construct && ($step->width !== null || $this->function->signature->shared?->record?->initializes_owner())) {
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
		if ($step instanceof lowered_field_commit) return $this->commit_element($step->target, $step->source, $step->binding, $id);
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
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'datetime-clock') return $this->datetime_clock($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.mktime') return $this->datetime_mktime($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['datetime.utc_calendar', 'datetime.local_calendar'], true)) {
			return $this->datetime_calendar($step, $id);
		}
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['filesystem.realpath', 'filesystem.stage', 'filesystem.read', 'filesystem.snapshot'], true)) {
			return $this->filesystem_owned_text($step, $id);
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
		if ($step instanceof element_observation || $step instanceof element_comparison) {
			$args = $step instanceof element_observation ? "ptr %{$step->input->name}" : "ptr %{$step->left->name}, ptr %{$step->right->name}";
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
		if ($step instanceof lowered_capture_descriptor) {
			return $step->load ? "  %$step->descriptor = load ptr, ptr %{$step->slot->name}\n"
				: "  store ptr %$step->descriptor, ptr %{$step->slot->name}\n";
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

	/** An owned capture field points into the control's tail. All other fields are inline. */
	private function record_projection(lowered_projection $step): string
	{
		$type = $this->record_type($step->layout);
		$place = '%' . $step->result->name;
		$address = "getelementptr $type, ptr %{$step->base->name}, i32 0, i32 $step->index";
		if (isset($step->layout->element_captures[$step->field])) {
			return "  $place.slot = $address\n  $place = load ptr, ptr $place.slot\n";
		}
		return "  $place = $address\n";
	}

	/** STATIC METHODS */
	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return '%' . $value->name;
		return is_int($value) ? (string)$value : '%' . $value;
	}
}
