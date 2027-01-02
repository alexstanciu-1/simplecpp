<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checked changes to the live prefix of a dense owner.
 * Stage 3 M12 share live prefix updates and failure ordering across dense layouts.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M12')]
trait Llvm2_Mutation
{
	/** Relocate to the original inline area or reuse the growth allocation transaction. */
	private function compact_owner(string $ops, int $slots /** uint32 */, bool $projected, int $stride /** uint32 */): string
	{
		$name = "$ops.compact";
		if (isset($this->globals[$name])) return $name;
		$ctx = $projected ? 'ptr %desc, ' : '';
		$free = $this->external('release');
		$restore = '';
		if ($slots) {
			$width = $projected ? '%stride' : $stride;
			$restore = ($projected ? "  %stride = load i64, ptr %desc\n" : '')
				. "  %bytes = mul nuw i64 %size, $width\n  call void @llvm.memcpy.p0.p0.i64(ptr %p, ptr %data, i64 %bytes, i1 false)\n"
				. "  call void $ops.publish({$ctx}ptr %p, i64 %size)\n";
		}
		$this->globals[$name] = <<<IR
define internal i1 $name({$ctx}ptr %p, i64 %floor) {
  %v = call {ptr,i64,i64} $ops.view({$ctx}ptr %p)
  %data = extractvalue {ptr,i64,i64} %v, 0
  %size = extractvalue {ptr,i64,i64} %v, 1
  %cap = extractvalue {ptr,i64,i64} %v, 2
  %larger = icmp ugt i64 %floor, %size
  %want = select i1 %larger, i64 %floor, i64 %size
  %same = icmp eq i64 %want, %cap
  br i1 %same, label %done, label %choose
choose:
  %fits = icmp ule i64 %want, $slots
  br i1 %fits, label %local, label %heap
local:
  %inline = icmp eq ptr %data, %p
  br i1 %inline, label %done, label %restore
restore:
  call void $ops.init({$ctx}ptr %p)
{$restore}  call $free(ptr %data)
  br label %done
heap:
  %ok = call i1 $ops.resize({$ctx}ptr %p, {ptr,i64,i64} %v, i64 %want)
  ret i1 %ok
done:
  ret i1 true
}

IR;
		return $name;
	}

	/** The count stays private until all copies succeed. Active inputs remain stable throughout. */
	private function repeat_suffix(string $ops, ?physical_element_binding $element, ?string $life, int $stride /** uint32 */): string
	{
		$name = "$ops.repeat";
		if (isset($this->globals[$name])) return $name;
		$ctx = $load = '';
		$width = $element ? $stride : '%stride';
		if (!$element?->trivial) {
			$provider = $element ? ($life ?? throw new \LogicException('Missing repeated element lifetime')) : '@projected';
			[$ctx, $load, $copy, , $drop] = $this->range_binding($element, $provider);
			$body = "  %ok = call i1 {$copy}ptr %dst, ptr %src, i64 1)\n  br i1 %ok, label %advance, label %fail\n"
				. "fail:\n  call void {$drop}ptr %start, i64 %i)\n  ret i1 false\n";
		} else {
			$body = "  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $width, i1 false)\n  br label %advance\n";
		}
		$this->globals[$name] = <<<IR
define internal i1 $name({$ctx}ptr %start, i64 %count, ptr %src) {
entry:
{$load}  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %advance]
  %complete = icmp eq i64 %i, %count
  br i1 %complete, label %done, label %copy
copy:
  %offset = mul nuw i64 %i, $width
  %dst = getelementptr i8, ptr %start, i64 %offset
{$body}advance:
  %next = add nuw i64 %i, 1
  br label %test
done:
  ret i1 true
}

IR;
		return $name;
	}
}
