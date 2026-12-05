<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Private runtime operation with a concrete result and ordered native operands. */
final readonly class Plan_Native extends Plan_Step
{
	/** @param list<Plan_Value> $arguments */
	public function __construct(public string $name, public array $arguments, public ?Plan_Value $result = null)
	{
	}
}

/** Live cleanup actions describe slots so replacement changes what is destroyed. */
final class Llvm_Lifetime
{
	/** @var list<Plan_Native> Actions in construction order. */
	public array $live = [];
	/** @var array<int,list<Plan_Native>> Exceptional successors by instruction index. */
	public array $unwind = [];

	public function close(Function_Plan $plan, int $depth, bool $emit = true, bool $pop = true): void
	{
		for ($i = count($this->live) - 1; $i >= $depth; --$i) {
			if ($emit) $plan->steps[] = $this->live[$i];
			if ($pop) array_pop($this->live);
		}
	}

	public function invoke(Function_Plan $plan, Plan_Call|Plan_Native $step): void
	{
		if ($this->live) $this->unwind[count($plan->steps)] = $this->live;
		$plan->steps[] = $step;
	}

	/** Register member slots individually, after the aggregate has been initialized. */
	public function own(Plan_Value $slot, Function_Plan $plan): void
	{
		if ($slot->layout instanceof Native_Layout) $this->live[] = new Plan_Native($slot->layout->drop, [$slot]);
		elseif ($slot->layout instanceof Plain_Layout) {
			foreach ($slot->layout->members as $i => $member) {
				$field = $plan->temporary(Plan_Kind::address, $member);
				$plan->steps[] = new Plan_Field($field, $slot, $i);
				$this->own($field, $plan);
			}
		} elseif ($slot->layout instanceof Owner_Layout) $this->live[] = new Plan_Native($slot->layout->drop, [$slot]);
	}
}
