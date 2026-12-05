<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Private x86-64 cell operations. The runtime checks the shared offsets at build time. */
final class Inline_Owner
{
	/** Publish only used operations. Nontrivial construction stays in the runtime. */
	public static function definition(string $op): ?string
	{
		static $native = null;
		$native ??= PHP_OS_FAMILY === 'Linux' && php_uname('m') === 'x86_64';
		if (!$native) return null;
		return match ($op) {
			'payload' => <<<'IR'
define internal ptr @inline_payload(ptr %p) alwaysinline nounwind {
  %v = getelementptr inbounds i8, ptr %p, i64 32
  ret ptr %v
}
IR,
			'require' => <<<'IR'
declare ptr @fresh_require(ptr)
define internal ptr @inline_require(ptr %p) alwaysinline {
  %empty = icmp eq ptr %p, null
  br i1 %empty, label %fail, label %ok
fail:
  call ptr @fresh_require(ptr null)
  unreachable
ok:
  %v = getelementptr inbounds i8, ptr %p, i64 32
  ret ptr %v
}
IR,
			'retain' => <<<'IR'
declare void @llvm.trap()
define internal void @inline_retain(ptr %p) alwaysinline nounwind {
  %empty = icmp eq ptr %p, null
  br i1 %empty, label %done, label %live
live:
  %n = load i32, ptr %p, align 4
  %full = icmp eq i32 %n, -1
  br i1 %full, label %fail, label %inc
fail:
  call void @llvm.trap()
  unreachable
inc:
  %next = add nuw i32 %n, 1
  store i32 %next, ptr %p, align 4
  br label %done
done:
  ret void
}
IR,
			'drop' => <<<'IR'
define internal void @inline_drop(ptr %slot) alwaysinline nounwind {
  %p = load ptr, ptr %slot, align 8
  %empty = icmp eq ptr %p, null
  br i1 %empty, label %done, label %live
live:
  %n = load i32, ptr %p, align 4
  %next = sub i32 %n, 1
  store i32 %next, ptr %p, align 4
  %last = icmp eq i32 %next, 0
  br i1 %last, label %destroy, label %done
destroy:
  %table = getelementptr inbounds i8, ptr %p, i64 8
  %ops = load ptr, ptr %table, align 8
  %destroy_fn = load ptr, ptr %ops, align 8
  call void %destroy_fn(ptr %p) nounwind
  %weak = getelementptr inbounds i8, ptr %p, i64 4
  %w = load i32, ptr %weak, align 4
  %left = sub i32 %w, 1
  store i32 %left, ptr %weak, align 4
  %free = icmp eq i32 %left, 0
  br i1 %free, label %dispose, label %done
dispose:
  %current = load ptr, ptr %table, align 8
  %entry = getelementptr inbounds ptr, ptr %current, i64 1
  %dispose_fn = load ptr, ptr %entry, align 8
  call void %dispose_fn(ptr %p) nounwind
  br label %done
done:
  ret void
}
IR,
			'trivial_alloc' => <<<'IR'
declare noalias nonnull ptr @_Znwm(i64) allocsize(0)
declare void @_ZdlPv(ptr) nounwind
@trivial_ops = private constant { ptr, ptr } { ptr @trivial_destroy, ptr @trivial_dispose }
define internal void @trivial_destroy(ptr %p) nounwind {
  ret void
}
define internal void @trivial_dispose(ptr %p) nounwind {
  call void @_ZdlPv(ptr %p) builtin
  ret void
}
define internal ptr @inline_trivial_alloc(i64 %bytes, ptr %unused, i64 %ready) alwaysinline {
  %size = add i64 %bytes, 32
  %p = call noalias nonnull ptr @_Znwm(i64 %size) builtin
  store i32 1, ptr %p, align 8
  %weak = getelementptr inbounds i8, ptr %p, i64 4
  store i32 1, ptr %weak, align 4
  %ops = getelementptr inbounds i8, ptr %p, i64 8
  store ptr @trivial_ops, ptr %ops, align 8
  %callback = getelementptr inbounds i8, ptr %p, i64 16
  store ptr null, ptr %callback, align 8
  %complete = getelementptr inbounds i8, ptr %p, i64 24
  store i8 1, ptr %complete, align 8
  ret ptr %p
}
IR,
			default => null,
		};
	}
}
