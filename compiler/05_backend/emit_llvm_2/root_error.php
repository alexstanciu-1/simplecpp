<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Language errors share an immutable root prefix and the ordinary strong owner lifetime.
 * Stage 3 M11 route borrowed and owned errors through common failure edges.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::LLVM_CONTROL, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M11')]
trait Llvm2_Root_Error
{
	private function root_error_type(): string
	{
		$text = $this->buffer_type($this->text_key());
		$this->globals['r2.root.error'] = "%r2.root.error = type { { ptr, i64 }, $text, $text, i64 }\n";
		return '%r2.root.error';
	}

	/** Publish the exact-root diagnostic lifetime operations and checked release support. */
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
		$group = $this->identity_comdat('@root.error.finish');
		$this->globals['root.error.finish'] = <<<IR
@root.error.descriptor = private constant %owner_descriptor {ptr @root.error.finish,ptr null,ptr null}
define linkonce_odr hidden void @root.error.finish(ptr %self, i1 %armed)$group {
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
  %initialized = call i1 @root.error.initialize(ptr %payload, ptr %message, ptr %file, i64 %line)
  br i1 %initialized, label %publish, label %rollback
publish:
  %complete = getelementptr %control, ptr %owner, i32 0, i32 2
  store i32 1, ptr %complete
  ret ptr %owner
rollback:
  call void @release(ptr %owner)
  br label %fail
fail:
  ret ptr null
}

define internal i1 @root.error.initialize(ptr %payload, ptr %message, ptr %file, i64 %line) {
  %message.out = getelementptr $type, ptr %payload, i32 0, i32 1
  %file.out = getelementptr $type, ptr %payload, i32 0, i32 2
  call void $ops.init(ptr %message.out)
  call void $ops.init(ptr %file.out)
  %message.ok = call i1 $copy(ptr %message.out, ptr %message)
  br i1 %message.ok, label %site, label %failed
site:
  %file.ok = call i1 $copy(ptr %file.out, ptr %file)
  br i1 %file.ok, label %publish, label %failed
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
  ret i1 true
failed:
  ret i1 false
}

IR;
	}

	private function root_error_declaration(): void
	{
		if (Sdk_Target::descriptor()['object']['define_error_identities'] ?? false) $this->root_error_ops();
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

	/** Wrap the owned diagnostic so it unwinds outside language catches. */
	private function foreign_error_owner(): void
	{
		if (isset($this->globals['foreign.error.wrap'])) return;
		$this->ownership();
		unset($this->globals['foreign.error.declaration']);
		$allocate = $this->external('allocate');
		$group = $this->identity_comdat('@foreign.error.finish');
		$this->globals['foreign.error.wrap'] = <<<IR
@foreign.error.descriptor = private constant %owner_descriptor {ptr @foreign.error.finish,ptr null,ptr null}
define linkonce_odr hidden void @foreign.error.finish(ptr %self, i1 %armed)$group {
  %root = load ptr, ptr %self
  call void @release(ptr %root)
  ret void
}
define internal ptr @foreign.error.wrap(ptr %root) {
  %size = ptrtoint ptr getelementptr ({ %control, ptr }, ptr null, i32 1) to i64
  %owner = call $allocate(i64 %size)
  %allocated = icmp ne ptr %owner, null
  br i1 %allocated, label %publish, label %failure
publish:
  store %control {i32 1, i32 1, i32 1, ptr @foreign.error.descriptor}, ptr %owner
  %payload = getelementptr %control, ptr %owner, i32 1
  store ptr %root, ptr %payload
  ret ptr %owner
failure:
  ret ptr null
}

IR;
	}

	/** The reporter can inspect the immutable view without an installed canonical text provider. */
	private function report_root_error(string $write): string
	{
		$this->language_error_membership();
		if (Sdk_Target::descriptor()['object']['define_error_identities'] ?? false) $this->foreign_error_owner();
		if (!isset($this->globals['foreign.error.wrap'])) {
			$this->globals['foreign.error.declaration'] = "declare extern_weak void @foreign.error.finish(ptr, i1)\n";
		}
		$this->globals['root.error.newline'] = "@root.error.newline = private constant i8 10\n";
		return <<<IR
inspect.root:
  %root = call i1 @root.error.is_language(ptr %owner)
  br i1 %root, label %report.root, label %inspect.foreign
inspect.foreign:
  %foreign.present = icmp ne ptr %finish, null
  %foreign.finish = icmp eq ptr %finish, @foreign.error.finish
  %foreign = and i1 %foreign.present, %foreign.finish
  br i1 %foreign, label %unwrap.foreign, label %unknown
unwrap.foreign:
  %foreign.address = getelementptr %control, ptr %owner, i32 1
  %foreign.root = load ptr, ptr %foreign.address
  br label %report.root
report.root:
  %report.owner = phi ptr [%owner, %inspect.root], [%foreign.root, %unwrap.foreign]
  %root.address = getelementptr %control, ptr %report.owner, i32 1
  %root.view = load { ptr, i64 }, ptr %root.address
  %root.data = extractvalue { ptr, i64 } %root.view, 0
  %root.length = extractvalue { ptr, i64 } %root.view, 1
  call $write(i32 2, ptr %root.data, i64 %root.length)
  call $write(i32 2, ptr @root.error.newline, i64 1)
  br label %reported

IR;
	}

	/** The first field of every published language-error payload has the existing root geometry. */
	private function derived_error_type(lowered_layout $layout): string
	{
		return '{ ' . $this->root_error_type() . ', ' . $this->record_type($layout) . ' }';
	}

	/** Resolve the inherited diagnostic fields on the prepared derived owner. */
	private function derived_error_fields(lowered_exception_fields $step, string $id): string
	{
		$this->ownership();
		$layout = $this->function->layouts[$step->result->type] ?? throw new \LogicException('Missing exception field layout');
		$type = $this->derived_error_type($layout);
		$slot = self::operand($step->exception);
		return "  $id.owner = load ptr, ptr $slot\n  $id.present = icmp ne ptr $id.owner, null\n"
			. $this->guard("$id.present", 'ownership_empty_access')
			. "  $id.payload = getelementptr %control, ptr $id.owner, i32 1\n"
			. "  %{$step->result->name} = getelementptr $type, ptr $id.payload, i32 0, i32 1\n";
	}

	/** Drop completed authored lifetime, initialized leaf fields and then the root text. */
	private function derived_error_descriptor(lowered_derived_exception $step): string
	{
		$layout = $step->layout;
		$descriptor = "@derived.error.descriptor.$layout->name";
		if (isset($this->globals[$descriptor])) return $descriptor;
		$finish = "@derived.error.finish.$layout->name";
		$members = "@derived.error.members.$layout->name";
		$keys = ['ptr ' . $this->owner_key('exception', 'prefix')];
		foreach ($step->ancestry as $type) $keys[] = 'ptr ' . $this->owner_key('type', $type);
		if ($this->requirements->provides(Runtime_Requirements::RESULT_DIAGNOSTICS)) {
			$keys[] = 'ptr ' . $this->owner_key('exception', 'source-label');
			$keys[] = 'ptr null';
			$table = '[' . count($keys) . ' x ptr]';
			$label = $this->literal($step->source_label);
			$length = strlen($step->source_label);
			$this->globals[$members] = "$members = private constant { $table, {ptr, i64} } { $table ["
				. implode(', ', $keys) . "], {ptr, i64} { ptr $label, i64 $length } }\n";
		} else {
			$keys[] = 'ptr null';
			$this->globals[$members] = "$members = private constant [" . count($keys) . ' x ptr] [' . implode(', ', $keys) . "]\n";
		}
		$this->globals[$descriptor] = "$descriptor = private constant %owner_descriptor {ptr $finish, ptr $members, ptr null}\n";
		$type = $this->derived_error_type($layout);
		$drop = '';
		if ($step->drop !== null) {
			$destroy = $this->authored_drop($step->drop);
			$receiver = '%fields';
			$drop = "  br i1 %armed, label %authored, label %retire\nauthored:\n";
			if ($step->drop->callable !== null) {
				$drop .= "  %owner = getelementptr %control, ptr %self, i32 -1\n"
					. "  %receiver = alloca ptr, align 8\n  store ptr %owner, ptr %receiver\n";
				$receiver = '%receiver';
			}
			$drop .= "  call void $destroy(ptr $receiver)\n  br label %retire\nretire:\n";
		}
		$release = $this->final_release($layout, null);
		$this->globals[$finish] = <<<IR
define internal void $finish(ptr %self, i1 %armed) {
  %fields = getelementptr $type, ptr %self, i32 0, i32 1
{$drop}  call void $release(ptr %fields, i1 false)
  call void @root.error.finish(ptr %self, i1 false)
  ret void
}

IR;
		return $descriptor;
	}

	/** Allocate the derived owner and initialize the exact-root diagnostic fields before construction. */
	private function allocate_derived_error(lowered_derived_exception $step, string $id): string
	{
		$this->root_error_ops();
		$descriptor = $this->derived_error_descriptor($step);
		$layout = $this->record_type($step->layout);
		$type = $this->derived_error_type($step->layout);
		$allocate = $this->external('allocate');
		$label = substr($id, 1);
		$message = self::operand($step->message);
		$file = self::operand($step->file);
		$initialize = $this->empty_members($step->layout, "$id.fields");
		$store = $this->replace_root_error(self::operand($step->out), "$id.owner", "$id.old", false);
		return "  $id.end = getelementptr { %control, $type }, ptr null, i32 1\n"
			. "  $id.size = ptrtoint ptr $id.end to i64\n"
			. "  $id.owner = call $allocate(i64 $id.size)\n  $id.present = icmp ne ptr $id.owner, null\n"
			. $this->guard("$id.present", 'allocation_failed')
			. "  store %control { i32 1, i32 1, i32 0, ptr $descriptor }, ptr $id.owner\n"
			. "  $id.payload = getelementptr %control, ptr $id.owner, i32 1\n"
			. "  $id.fields = getelementptr $type, ptr $id.payload, i32 0, i32 1\n"
			. "  store $layout zeroinitializer, ptr $id.fields\n" . $initialize
			. "  $id.ready = call i1 @root.error.initialize(ptr $id.payload, ptr $message, ptr $file, i64 {$step->line})\n"
			. "  br i1 $id.ready, label %$label.publish, label %$label.rollback\n$label.rollback:\n"
			. "  call void @release(ptr $id.owner)\n" . $this->propagate(self::diagnostic('allocation_failed'))
			. "$label.publish:\n" . $store;
	}

	private function replace_root_error(string $dst, string $owner, string $old, bool $retain): string
	{
		$this->ownership();
		return ($retain ? "  call void @retain(ptr $owner)\n" : '')
			. "  $old = load ptr, ptr $dst\n  store ptr $owner, ptr $dst\n  call void @release(ptr $old)\n";
	}

	/** Retain and route the exact-root error through the checked throw path. */
	private function throw_root_error(lowered_root_throw $step): string
	{
		$slot = self::operand($step->owner);
		$id = '%root.throw.' . $this->next++;
		$owner = "$id.owner";
		$prepare = "  $owner = load ptr, ptr $slot\n  $id.present = icmp ne ptr $owner, null\n"
			. $this->guard("$id.present", 'absent_exception');
		if (!$step->catchable) {
			$this->foreign_error_owner();
			$prepare .= "  $id.wrapped = call ptr @foreign.error.wrap(ptr $owner)\n"
				. "  $id.allocated = icmp ne ptr $id.wrapped, null\n"
				. $this->guard("$id.allocated", 'allocation_failed');
			$owner = "$id.wrapped";
		}
		return $prepare . "  store ptr null, ptr $slot\n"
			. self::pack_owner("$id.state", $owner, true) . $this->propagate("$id.state");
	}

	/** Guard access to a present result error and retain it when a destination is requested. */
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

	/** Materialize an existing checked buffer diagnostic only at a base language catch. */
	private function catch_buffer_diagnostic(): void
	{
		if (isset($this->globals['root.error.buffer_diagnostic'])) return;
		$this->builtin_identity();
		$this->root_error_ops();
		$diagnostics = Llvm2_Target::facts()['diagnostics'];
		$switch = $blocks = '';
		$messages = [];
		foreach (['buffer_index_out_of_range', 'buffer_full', 'buffer_capacity_out_of_range', 'buffer_truncate_out_of_range'] as $message) {
			$code = $diagnostics[$message];
			$text = $this->text_input($message);
			$switch .= "    i64 $code, label %diagnostic.$code\n";
			$blocks .= "diagnostic.$code:\n  br label %convert\n";
			$messages[] = "[ $text, %diagnostic.$code ]";
		}
		$arguments = implode(', ', $messages);
		$file = $this->text_input('');
		$state = self::pack_owner('%state', '%language', true);
		$this->globals['root.error.buffer_diagnostic'] = <<<IR
define internal ptr @root.error.buffer_diagnostic(ptr %pending, ptr %owner) {
entry:
  %finish = call ptr @owner.finish(ptr %owner)
  %builtin = icmp eq ptr %finish, @builtin.finish
  br i1 %builtin, label %inspect, label %unchanged
inspect:
  %payload = getelementptr %control, ptr %owner, i32 1
  %code = load i64, ptr %payload
  switch i64 %code, label %unchanged [
{$switch}  ]
{$blocks}convert:
  %message = phi ptr $arguments
  %language = call ptr @root.error.make(ptr %message, ptr $file, i64 0)
  %ready = icmp ne ptr %language, null
  br i1 %ready, label %publish, label %unchanged
publish:
{$state}  store i64 %state, ptr %pending
  call void @release(ptr %owner)
  ret ptr %language
unchanged:
  ret ptr %owner
}

IR;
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
		$owner = "$id.owner";
		$original = $owner;
		$prepare = '';
		if ($type === null && !$this->provider && $this->requirements->provides('canonical-string')) {
			$this->catch_buffer_diagnostic();
			$original = "$id.original";
			$prepare = "  $owner = call ptr @root.error.buffer_diagnostic(ptr $state, ptr $original)\n";
		}
		$assign = $this->replace_root_error($destination, $owner, "$id.old", true);
		return <<<IR
  $id.state = load i64, ptr $state
  $id.tag = and i64 $id.state, 3
  $id.owned = icmp eq i64 $id.tag, 1
  br i1 $id.owned, label %$label.inspect, label %$label.miss
$label.inspect:
  $id.raw = and i64 $id.state, -4
  $original = inttoptr i64 $id.raw to ptr
{$prepare}  $id.language = call i1 @root.error.is_language(ptr $owner)
{$test}$label.bind:
{$assign}  br label %$label.join
$label.miss:
  br label %$label.join
$label.join:
  $id = phi i64 [1, %$label.bind], [0, %$label.miss]

IR;
	}

	/** Dispatch prepared root error lifetime and access instructions. */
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

	/** Read the selected diagnostic member after validating access to the exact-root owner. */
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
