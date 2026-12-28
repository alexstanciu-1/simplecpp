<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The exact-root error is immutable and shares the ordinary strong owner lifetime. */
trait Llvm2_Root_Error
{
	private function root_error_type(): string
	{
		$text = $this->buffer_type($this->text_key());
		$this->globals['r2.root.error'] = "%r2.root.error = type { { ptr, i64 }, $text, $text, i64 }\n";
		return '%r2.root.error';
	}

	private function root_error_ops(): void
	{
		if (isset($this->globals['root.error.make'])) return;
		$this->ownership();
		$type = $this->root_error_type();
		$key = $this->text_key();
		$ops = $this->buffer_ops($key);
		$copy = $this->owner_copy($key, $ops);
		$allocate = $this->external('allocate');
		unset($this->globals['root.error.declaration']);
		$this->globals['root.error.finish'] = <<<IR
@root.error.descriptor = private constant %owner_descriptor {ptr @root.error.finish,ptr null,ptr null}
define linkonce_odr hidden void @root.error.finish(ptr %self, i1 %armed) {
  %message = getelementptr $type, ptr %self, i32 0, i32 1
  %file = getelementptr $type, ptr %self, i32 0, i32 2
  call void $ops.drop(ptr %file)
  call void $ops.drop(ptr %message)
  ret void
}

IR;
		$this->globals['root.error.make'] = <<<IR
define internal ptr @root.error.make(ptr %message, ptr %file, i64 %line) {
  %end = getelementptr { %control, $type }, ptr null, i32 1
  %size = ptrtoint ptr %end to i64
  %owner = call $allocate(i64 %size)
  %failed = icmp eq ptr %owner, null
  br i1 %failed, label %fail, label %prepare
prepare:
  store %control { i32 1, i32 1, i32 0, ptr @root.error.descriptor }, ptr %owner
  %payload = getelementptr %control, ptr %owner, i32 1
  %message.out = getelementptr $type, ptr %payload, i32 0, i32 1
  %file.out = getelementptr $type, ptr %payload, i32 0, i32 2
  call void $ops.init(ptr %message.out)
  call void $ops.init(ptr %file.out)
  %message.ok = call i1 $copy(ptr %message.out, ptr %message)
  br i1 %message.ok, label %site, label %rollback
site:
  %file.ok = call i1 $copy(ptr %file.out, ptr %file)
  br i1 %file.ok, label %publish, label %rollback
publish:
  %line.out = getelementptr $type, ptr %payload, i32 0, i32 3
  store i64 %line, ptr %line.out
  %view = call {ptr,i64,i64} $ops.view(ptr %message.out)
  %data = extractvalue {ptr,i64,i64} %view, 0
  %span = extractvalue {ptr,i64,i64} %view, 1
  %nonempty = icmp ne i64 %span, 0
  %count = sub i64 %span, 1
  %length = select i1 %nonempty, i64 %count, i64 0
  %head = insertvalue { ptr, i64 } poison, ptr %data, 0
  %report = insertvalue { ptr, i64 } %head, i64 %length, 1
  store { ptr, i64 } %report, ptr %payload
  %complete = getelementptr %control, ptr %owner, i32 0, i32 2
  store i32 1, ptr %complete
  ret ptr %owner
rollback:
  call void @release(ptr %owner)
  br label %fail
fail:
  ret ptr null
}

IR;
	}

	private function root_error_declaration(): void
	{
		if (!isset($this->globals['root.error.finish'])) {
			$this->globals['root.error.declaration'] = "declare extern_weak void @root.error.finish(ptr, i1)\n";
		}
	}

	/** Both fixed-prefix descendant owners and the existing exact-root owner carry language errors. */
	private function language_error_membership(): void
	{
		if (isset($this->globals['root.error.is_language'])) return;
		$this->root_error_declaration();
		$this->owner_membership();
		$key = $this->owner_key('exception', 'prefix');
		$this->globals['root.error.is_language'] = <<<IR
define internal i1 @root.error.is_language(ptr %owner) {
entry:
  %absent = icmp eq ptr %owner, null
  br i1 %absent, label %miss, label %inspect
inspect:
  %finish = call ptr @owner.finish(ptr %owner)
  %root = icmp eq ptr %finish, @root.error.finish
  br i1 %root, label %match, label %derived
derived:
  %prefix = call i1 @owner.includes(ptr %owner, ptr $key)
  ret i1 %prefix
match:
  ret i1 true
miss:
  ret i1 false
}

IR;
	}

	/** The reporter can inspect the immutable view without an installed canonical text provider. */
	private function report_root_error(string $write): string
	{
		$this->root_error_declaration();
		$this->globals['root.error.newline'] = "@root.error.newline = private constant i8 10\n";
		return <<<IR
inspect.root:
  %root = icmp eq ptr %finish, @root.error.finish
  br i1 %root, label %report.root, label %unknown
report.root:
  %root.address = getelementptr %control, ptr %owner, i32 1
  %root.view = load { ptr, i64 }, ptr %root.address
  %root.data = extractvalue { ptr, i64 } %root.view, 0
  %root.length = extractvalue { ptr, i64 } %root.view, 1
  call $write(i32 2, ptr %root.data, i64 %root.length)
  call $write(i32 2, ptr @root.error.newline, i64 1)
  br label %reported

IR;
	}

	private function replace_root_error(string $dst, string $owner, string $old, bool $retain): string
	{
		$this->ownership();
		return ($retain ? "  call void @retain(ptr $owner)\n" : '')
			. "  $old = load ptr, ptr $dst\n  store ptr $owner, ptr $dst\n  call void @release(ptr $old)\n";
	}

	private function throw_root_error(lowered_root_throw $step): string
	{
		$slot = self::operand($step->owner);
		$id = '%root.throw.' . $this->next++;
		return "  $id.owner = load ptr, ptr $slot\n  $id.present = icmp ne ptr $id.owner, null\n"
			. $this->guard("$id.present", 'absent_exception')
			. "  store ptr null, ptr $slot\n"
			. self::pack_owner("$id.state", "$id.owner", true) . $this->propagate("$id.state");
	}

	private function root_result_error(lowered_root_result_error $step): string
	{
		$error = self::operand($step->error);
		$id = '%root.result.' . $this->next++;
		$load = "  $id.owner = load ptr, ptr $error\n  $id.live = icmp ne ptr $id.owner, null\n";
		if ($step->operation === root_result_error_operation::validate) {
			return $load . $this->guard("$id.live", 'result_requires_real_error');
		}
		return $load . $this->guard("$id.live", 'result_no_error')
			. ($step->destination === null ? '' : $this->replace_root_error(self::operand($step->destination), "$id.owner", "$id.old", true));
	}

	/** The catch binding keeps a separate strong hold while the pending value can still be rethrown. */
	private function match_language_error(scalar_place $pending, scalar_place $binding, ?string $type, string $id): string
	{
		$this->language_error_membership();
		$state = self::operand($pending);
		$destination = self::operand($binding);
		$label = substr($id, 1);
		$test = "  br i1 $id.language, label %$label.bind, label %$label.miss\n";
		if ($type !== null) {
			$key = $this->owner_key('type', $type);
			$test = "  br i1 $id.language, label %$label.type, label %$label.miss\n$label.type:\n"
				. "  $id.matches = call i1 @owner.includes(ptr $id.owner, ptr $key)\n"
				. "  br i1 $id.matches, label %$label.bind, label %$label.miss\n";
		}
		$assign = $this->replace_root_error($destination, "$id.owner", "$id.old", true);
		return <<<IR
  $id.state = load i64, ptr $state
  $id.tag = and i64 $id.state, 3
  $id.owned = icmp eq i64 $id.tag, 1
  br i1 $id.owned, label %$label.inspect, label %$label.miss
$label.inspect:
  $id.raw = and i64 $id.state, -4
  $id.owner = inttoptr i64 $id.raw to ptr
  $id.language = call i1 @root.error.is_language(ptr $id.owner)
{$test}$label.bind:
{$assign}  br label %$label.join
$label.miss:
  br label %$label.join
$label.join:
  $id = phi i64 [1, %$label.bind], [0, %$label.miss]

IR;
	}

	private function root_error_instruction(scalar_instruction $step, string $id): ?string
	{
		$args = $step->arguments;
		$slot = $args[0] ?? null;
		if (!$slot instanceof scalar_place || $slot->type !== 'exception') return null;
		$this->ownership();
		$a = self::operand($slot);
		$b = self::operand($args[1] ?? 0);
		$tmp = '%root.error.' . $this->next++;
		switch ($step->op) {
			case scalar_opcode::error_init:
				return "  store ptr null, ptr $a\n";
			case scalar_opcode::error_make:
				$this->root_error_ops();
				$file = self::operand($args[2]);
				$line = self::operand($args[3]);
				return "  $tmp = call ptr @root.error.make(ptr $b, ptr $file, i64 $line)\n"
					. "  $tmp.ok = icmp ne ptr $tmp, null\n" . $this->guard("$tmp.ok", 'allocation_failed')
					. $this->replace_root_error($a, $tmp, "$tmp.old", false);
			case scalar_opcode::error_assign:
				return "  $tmp = load ptr, ptr $b\n" . $this->replace_root_error($a, $tmp, "$tmp.old", true);
			case scalar_opcode::error_present:
				return "  $tmp = load ptr, ptr $a\n  $tmp.live = icmp ne ptr $tmp, null\n  $id = zext i1 $tmp.live to i64\n";
			case scalar_opcode::error_require:
				return "  $tmp = load ptr, ptr $a\n  $tmp.live = icmp ne ptr $tmp, null\n"
					. $this->guard("$tmp.live", 'ownership_empty_access');
			case scalar_opcode::error_line:
			case scalar_opcode::error_file:
			case scalar_opcode::error_message:
				return $this->read_root_error($step->op, $a, $b, $id, $tmp);
			default:
				return null;
		}
	}

	private function read_root_error(scalar_opcode $op, string $a, string $b, string $id, string $tmp): string
	{
		$type = $this->root_error_type();
		$label = substr($tmp, 1);
		$field = match ($op) {
			scalar_opcode::error_message => 1,
			scalar_opcode::error_file => 2,
			scalar_opcode::error_line => 3,
			default => throw new \LogicException('Expected an exact-root error member'),
		};
		$text = "  $tmp = load ptr, ptr $a\n  $tmp.live = icmp ne ptr $tmp, null\n";
		$access = "  $tmp.payload = getelementptr %control, ptr $tmp, i32 1\n"
			. "  $tmp.field = getelementptr $type, ptr $tmp.payload, i32 0, i32 $field\n";
		if ($op === scalar_opcode::error_line) {
			return $text . "  br i1 $tmp.live, label %$label.read, label %$label.empty\n"
				. "$label.empty:\n  br label %$label.done\n$label.read:\n" . $access
				. "  $tmp.line = load i64, ptr $tmp.field\n  br label %$label.done\n$label.done:\n"
				. "  $id = phi i64 [0, %$label.empty], [$tmp.line, %$label.read]\n";
		}
		$key = $this->text_key();
		$ops = $this->buffer_ops($key);
		$copy = $this->owner_copy($key, $ops);
		if ($op === scalar_opcode::error_message) {
			$text .= $this->guard("$tmp.live", 'ownership_empty_access') . "  br label %$label.read\n";
		} else {
			$text .= "  call void $ops.init(ptr $b)\n  br i1 $tmp.live, label %$label.read, label %$label.done\n";
		}
		$text .= "$label.read:\n" . $access;
		if ($op === scalar_opcode::error_message) $text .= "  call void $ops.init(ptr $b)\n";
		return $text . "  $tmp.copied = call i1 $copy(ptr $b, ptr $tmp.field)\n"
			. $this->guard("$tmp.copied", 'allocation_failed') . "  br label %$label.done\n$label.done:\n";
	}
}
