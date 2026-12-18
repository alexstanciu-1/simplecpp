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
	public bool $uses_stack = false;
	private int $next = 0;
	/** @var list<string|null> Saved stack positions in active lexical order. */
	private array $stack = [];
	/** @var array<int,string> Native stack marks by lowered region identity. */
	private array $marks = [];
	/** @var array<string,string> Direct field projections by unique local base and field index. */
	private array $fields = [];
	/** @var array<string,bool> Reserved local fields with straight-line completion evidence. */
	private array $completed = [];

	/** CONSTRUCTOR */
	public function __construct(private Scalar_Llvm $unit)
	{
	}

	/** METHODS */
	/** A join or an operation that can expose the aggregate ends the proof. */
	public function observe_field_step(object $step): void
	{
		if ($step instanceof lowered_projection) {
			if ($step->base->aggregate === null && field_lifetime::guarded($step->result->type)) {
				$this->fields[$step->result->name] = $step->base->name . '.' . $step->index;
			}
			return;
		}
		if (!$this->completed || $step instanceof lowered_field_lifetime || $step instanceof lowered_cleanup_local
			|| $step instanceof lowered_region || $step instanceof lowered_scope || $step instanceof lowered_exit
			|| $step instanceof lowered_record_begin || $step instanceof lowered_member_init || $step instanceof scalar_load
			|| ($step instanceof scalar_store && in_array($step->place->type, ['i64', 'bool'], true))) return;
		$this->completed = [];
	}

	/** Unknown includes nested projections, aliased receivers and merged control flow. */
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
}
