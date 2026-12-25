<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/cleanup.php';

/** Emit valid basic-block terminators and reclaim dynamic pack arrays on edges leaving their scope. */
final class Llvm_Control
{
	use Llvm_Cleanup;

	/** PROPERTIES */
	public bool $open = true;
	public private(set) bool $track_fields = false;
	public bool $uses_stack = false;
	private int $next = 0;
	/** @var array<int,true> Function-owned headers eligible for synchronous materialization. */
	private array $private_headers = [];
	public private(set) ?sequence_header $header_scratch = null;
	/** @var list<string|null> Saved stack positions in active lexical order. */
	private array $stack = [];
	/** @var array<int,string> Native stack marks by lowered region identity. */
	private array $marks = [];
	/** @var array<string,string> Stable local paths for repeated projections, rooted at record storage. */
	private array $fields = [];
	/** @var array<string,bool> Completion facts for local fields whose addresses have not escaped. */
	private array $completed = [];
	/** @var array<string,array<string,bool>> Intersection of incoming forward edges by label. */
	private array $incoming = [];
	/** @var array<string,true> Handlers and loop headers have implicit or later predecessors. */
	private array $barriers = [];

	/** CONSTRUCTOR */
	public function __construct(private Scalar_Llvm $unit)
	{
	}

	/** METHODS */
	public function own_header(scalar_place $place): void
	{
		$this->private_headers[spl_object_id($place)] = true;
	}

	/** Growth and drop finish using the temporary before normal or exceptional continuation.
	 * Each activation owns its scratch. Aliased calls still take the actual owner address. */
	public function buffer_call(scalar_place $place, string $op, string $args): string
	{
		$suffix = $place->wide_header ? '64' : '';
		$this->unit->binding("scpp_buffer{$suffix}_$op", 'compact-buffers');
		if (!isset($this->private_headers[spl_object_id($place)])) return "void @scpp_buffer{$suffix}_$op($args)";
		$header = $place->wide_header ? sequence_header::wide : sequence_header::compact;
		if (!$this->header_scratch || $header->size() > $this->header_scratch->size()) $this->header_scratch = $header;
		$binding = $this->unit->private_buffer_binding($op, $header);
		return "void @$binding(ptr %buffer.scratch, $args)";
	}

	/** Preserve the word and unwind only on an out-of-range conversion. @param lowered_cleanup_local[] $actions */
	public function checked_integer(string $value, string $low, string $high, array $actions): string
	{
		$id = $this->name('range');
		$this->unit->binding('scpp_generic_integer_error', 'checked-word');
		$error = $this->call('void @scpp_generic_integer_error(i32 0)', '', $actions);
		return self::integer_range($id, $value, $low, $high, $error);
	}

	/** Only bodies containing guarded layouts need a look ahead for back edges.
	 * @return iterable<object>
	 */
	public function steps(scalar_function $fn): iterable
	{
		$steps = $fn->structured_control ? Llvm_Structured::instructions($fn->instructions) : $fn->instructions;
		foreach ($fn->layouts as $layout) {
			foreach ($layout->fields as $type) {
				if (!field_lifetime::guarded($type)) continue;
				$this->track_fields = true;
				if (!is_array($steps)) $steps = iterator_to_array($steps, false);
				$seen = [];
				foreach ($steps as $edge) {
					$step = $edge instanceof lowered_cleanup_edge ? $edge->step : $edge;
					if ($step instanceof lowered_label) $seen[$step->name] = true;
					elseif ($step instanceof lowered_protection) $this->barriers[$step->handler->name] = true;
					else foreach (self::targets($step) as $target) {
						if (isset($seen[$target->name])) $this->barriers[$target->name] = true;
					}
				}
				return $steps;
			}
		}
		return $steps;
	}

	/** Passing any part of an aggregate to an authored call invalidates that root. */
	private function expose(string $name): void
	{
		if (!isset($this->fields[$name])) return;
		$prefix = explode('/', $this->fields[$name], 2)[0] . '/';
		foreach ($this->completed as $key => $_) {
			if (str_starts_with($key, $prefix)) unset($this->completed[$key]);
		}
	}

	/** Only retain a completion fact when every reachable predecessor agrees. */
	public function observe_field_step(object $step): void
	{
		if ($step instanceof lowered_label) {
			$name = $step->name;
			if (isset($this->barriers[$name])) $this->completed = [];
			elseif (!$this->open) $this->completed = $this->incoming[$name] ?? [];
			elseif (isset($this->incoming[$name])) $this->completed = array_intersect_assoc($this->completed, $this->incoming[$name]);
			unset($this->incoming[$name]);
			return;
		}
		if (!$this->open) return;
		if ($step instanceof lowered_record_begin) {
			$this->fields[$step->slot->name] = $step->slot->name;
			return;
		}
		if ($step instanceof lowered_projection) {
			if (isset($this->fields[$step->base->name])) {
				$this->fields[$step->result->name] = $this->fields[$step->base->name] . '/' . $step->index;
			}
			return;
		}
		if ($step instanceof lowered_branch || $step instanceof lowered_jump || $step instanceof structured_continue) {
			foreach (self::targets($step) as $target) {
				$name = $target->name;
				if (isset($this->barriers[$name])) continue;
				$this->incoming[$name] = isset($this->incoming[$name])
					? array_intersect_assoc($this->incoming[$name], $this->completed) : $this->completed;
			}
			return;
		}
		// An ordered release may clear this slot before the backing guard runs.
		if ($step instanceof lowered_cleanup_local && $step->destructor === inline_member_reset::slot) {
			unset($this->completed[$this->fields[$step->name] ?? '']);
			return;
		}
		if (!$this->completed || $step instanceof lowered_field_lifetime || $step instanceof lowered_cleanup_local
			|| $step instanceof lowered_region || $step instanceof lowered_scope || $step instanceof lowered_exit
			|| $step instanceof lowered_member_init || $step instanceof scalar_load
			|| ($step instanceof scalar_store && in_array($step->place->type, ['i64', 'bool'], true))) return;
		if ($step instanceof scalar_instruction && $step->op === scalar_opcode::call && $step->indirect === null) {
			$this->expose($step->result);
			foreach ($step->arguments as $arg) {
				if ($arg instanceof scalar_place) $this->expose($arg->name);
			}
			return;
		}
		$this->completed = [];
	}

	/** An exposed or conflicting field needs a physical check. */
	public function field_live(string $name): ?bool
	{
		return $this->completed[$this->fields[$name] ?? ''] ?? null;
	}

	/** Record success after emitting the exceptional edge with the old state. */
	public function complete_field(lowered_field_lifetime $step): void
	{
		$key = $this->fields[$step->slot->name] ?? null;
		if ($key === null) return;
		if ($step->operation === field_lifetime::reserve) $this->completed[$key] = false;
		elseif (isset($this->completed[$key])) $this->completed[$key] = $step->operation !== field_lifetime::finish;
	}

	public function name(string $prefix): string
	{
		return $prefix . '.' . $this->next++;
	}

	/** A jump may leave several scopes; restoring the outermost exited mark releases them together. @param lowered_cleanup_local[] $actions */
	private function unwind(lowered_label $target, array $actions): string
	{
		$drops = $this->drops($actions);
		if (!$this->uses_stack) return $drops;
		// Restore the outermost exited dynamic allocation after running destructors.
		for ($i = $target->depth, $end = count($this->stack); $i < $end; ++$i) {
			if (($mark = $this->stack[$i]) !== null) return $drops . "  call void @llvm.stackrestore(ptr %$mark)\n";
		}
		return $drops;
	}

	/** Emit a label even after an unconditional transfer; suppress instructions in the terminated block. @param lowered_cleanup_local[] $actions @param lowered_cleanup_local[] $otherwise */
	public function instruction(structured_continue|lowered_region|lowered_scope|lowered_label|lowered_jump|lowered_branch $step, array $actions, array $otherwise): string
	{
		if ($step instanceof lowered_region) {
			$mark = $this->open && $step->allocates_pack ? $this->name('stack') : null;
			$this->stack[] = $mark;
			if ($mark === null) return '';
			$this->uses_stack = true;
			$this->marks[spl_object_id($step)] = $mark;
			return "  %$mark = call ptr @llvm.stacksave()\n";
		}
		if ($step === lowered_scope::leave) {
			$drops = $this->open ? $this->drops($actions) : '';
			$mark = array_pop($this->stack);
			return $drops . (!$this->open || $mark === null ? '' : "  call void @llvm.stackrestore(ptr %$mark)\n");
		}
		if ($step instanceof lowered_label) {
			$text = $this->open ? "  br label %$step->name\n" : '';
			$this->open = true;
			return $text . "$step->name:\n";
		}
		if (!$this->open) return '';
		$this->open = false;
		if ($step instanceof structured_continue) {
			$restore = '';
			foreach ($step->leaves as $region) {
				if (isset($this->marks[spl_object_id($region)])) $restore = '  call void @llvm.stackrestore(ptr %' . $this->marks[spl_object_id($region)] . ")\n";
			}
			return $this->drops($actions) . $restore . "  br label %{$step->update->name}\n";
		}
		if ($step instanceof lowered_jump) return $this->unwind($step->target, $actions) . "  br label %{$step->target->name}\n";
		$flag = $this->name('cond');
		$lhs = is_string($step->left) ? '%' . $step->left : $step->left;
		$rhs = is_string($step->right) ? '%' . $step->right : $step->right;
		if ($step->floating()) {
			$text = "  %$flag.l = bitcast i64 $lhs to double\n  %$flag.r = bitcast i64 $rhs to double\n"
				. "  %$flag = fcmp $step->predicate double %$flag.l, %$flag.r\n";
		} else $text = "  %$flag = icmp $step->predicate i64 $lhs, $rhs\n";
		$yes = $step->yes->name;
		$no = $step->no->name;
		$cleanup = '';
		if ($step->yes->depth === $step->no->depth) $text .= $this->unwind($step->yes, $actions);
		else {
			foreach ([$step->yes, $step->no] as $i => $target) {
				if (($restore = $this->unwind($target, $i === 0 ? $actions : $otherwise)) === '') continue;
				$edge = $this->name('leave');
				$cleanup .= "$edge:\n" . $restore . "  br label %$target->name\n";
				if ($i === 0) $yes = $edge;
				else $no = $edge;
			}
		}
		return $text . "  br i1 %$flag, label %$yes, label %$no\n" . $cleanup;
	}

	/** STATIC METHODS */
	/** The caller supplies the failure edge for its cleanup scope. */
	public static function integer_range(string $id, string $value, string $low, string $high, string $error): string
	{
		return "  %$id.a = icmp slt i64 $value, $low\n  %$id.b = icmp sgt i64 $value, $high\n"
			. "  %$id.bad = or i1 %$id.a, %$id.b\n  br i1 %$id.bad, label %$id.fail, label %$id.ok\n"
			. "$id.fail:\n{$error}  unreachable\n$id.ok:\n";
	}

	/** @return list<lowered_label> */
	private static function targets(object $step): array
	{
		return match (true) {
			$step instanceof lowered_branch => [$step->yes, $step->no],
			$step instanceof lowered_jump => [$step->target],
			$step instanceof structured_continue => [$step->update],
			default => [],
		};
	}
}
