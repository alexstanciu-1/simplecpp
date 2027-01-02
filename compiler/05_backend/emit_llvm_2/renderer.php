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
	/** Encoding may add target dependencies. Keep them out of the lowered unit. */
	public private(set) Runtime_Requirements $requirements;
	/** @var array[] Bound call sites for this unit only. */
	private array $inline_hints /** array<string,true> */;
	/** @var array[] Bound call sites for this unit only. */
	private array $inline_calls /** array<int,array<int,true>> */;

	/** CONSTRUCTOR */
	public function __construct(private bool $provider = false, private ?llvm2_sparse_scope $trusted_sparse = null,
		private bool $archive = false, private bool $publish_stdout = false)
	{
	}

	/** METHODS */
	/** Stage 3 M01 emit ordinary and generic definitions with one foreign reference set. */
	#[Migrated('M01')]
	#[Action('render_unit')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	public function render(structured_unit $unit, string $source): string
	{
		$facts = Llvm2_Target::facts();
		if (isset($this->requirements)) throw new \LogicException('Expected a fresh LLVM unit renderer');
		$this->requirements = $unit->requirements->for_body();
		$this->requirements->merge($unit->requirements);
		$this->descriptors = $unit->descriptors;
		$this->records = $unit->provider_layouts;
		$this->elements = $unit->elements->slots;
		$this->resets = $unit->elements->resets;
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
		$this->inline_calls = $unit->inline_calls;
		$this->inline_hints = $unit->inline_hints;
		foreach ($unit->operations as $name => $body) {
			$defined[$body->signature->link_identity()] = true;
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
			$defined[$fn->signature->link_identity()] = true;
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

	/** STATIC METHODS */
	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return '%' . $value->name;
		return is_int($value) ? (string)$value : '%' . $value;
	}
}
