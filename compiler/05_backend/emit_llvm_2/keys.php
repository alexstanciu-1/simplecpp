<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical operations only. The installed map owns probing and ordering.
 * Stage 3 M12 share bound key operations across ordinary and generic lookups.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL, Responsibility::LLVM_INTRINSICS)]
#[MigrationPending('M12')]
trait Llvm2_Keys
{
	/** Use defined zero scans and mask shifts before applying LLVM word operations. */
	private function word_operation(runtime_word_operation $step, string $id): string
	{
		$args = array_map(self::operand(...), $step->args);
		[$x, $y, $z] = $args + [1=>0, 2=>0];
		if ($step->op === '__runtime_first64') {
			$this->globals['runtime_cttz64'] = "declare i64 @llvm.cttz.i64(i64, i1 immarg)\n";
			$text = "  %$id = call i64 @llvm.cttz.i64(i64 $x, i1 false)\n";
		} elseif ($step->op === '__runtime_rest64') {
			$text = "  %$id.prev = sub i64 $x, 1\n  %$id = and i64 $x, %$id.prev\n";
		} elseif ($step->op === '__runtime_first32') {
			$this->globals['runtime_cttz'] = "declare i32 @llvm.cttz.i32(i32, i1 immarg)\n";
			$text = "  %$id.low = trunc i64 $x to i32\n  %$id.bit = call i32 @llvm.cttz.i32(i32 %$id.low, i1 false)\n  %$id = zext i32 %$id.bit to i64\n";
		} elseif ($step->op === '__runtime_rest32') {
			$text = "  %$id.low = and i64 $x, 4294967295\n  %$id.prev = sub i64 %$id.low, 1\n  %$id = and i64 %$id.low, %$id.prev\n";
		} elseif ($step->op === '__runtime_bits') {
			$text = "  %$id.shift = and i64 $y, 63\n  %$id.part = lshr i64 $x, %$id.shift\n  %$id = and i64 %$id.part, $z\n";
		} elseif ($step->op === '__runtime_set_byte') {
			$text = "  %$id.lane = and i64 $y, 7\n  %$id.shift = shl i64 %$id.lane, 3\n  %$id.mask = shl i64 255, %$id.shift\n  %$id.keep = xor i64 %$id.mask, -1\n  %$id.old = and i64 $x, %$id.keep\n  %$id.c = and i64 $z, 255\n  %$id.byte = shl i64 %$id.c, %$id.shift\n  %$id = or i64 %$id.old, %$id.byte\n";
		} else {
			throw new \LogicException('Unrecognized runtime bit operation');
		}
		return $text . "  store i64 %$id, ptr %{$step->out->name}\n";
	}

	/** Validate the entire initialized group before a single unaligned read. */
	private function group_masks(collection_leaf $s, string $id, string $index): string
	{
		$width = (int)$s->stride;
		$slots = intdiv(32, $width);
		return "  %$id.enough = icmp uge i64 %$id.size, $slots\n  %$id.limit = sub i64 %$id.size, $slots\n"
			. "  %$id.inside = icmp ule i64 $index, %$id.limit\n  %$id.ok = and i1 %$id.inside, %$id.enough\n"
			. $this->checked("%$id.ok", 'buffer_index_out_of_range')
			. "  %$id.p = getelementptr [$width x i8], ptr %$id.data, i64 $index\n"
			. "  %$id.block = load <32 x i8>, ptr %$id.p, align 1\n"
			. "  %$id.tag = load i64, ptr %{$s->input->name}\n  %$id.byte = trunc i64 %$id.tag to i8\n"
			. "  %$id.one = insertelement <32 x i8> poison, i8 %$id.byte, i32 0\n"
			. "  %$id.tags = shufflevector <32 x i8> %$id.one, <32 x i8> poison, <32 x i32> zeroinitializer\n"
			. "  %$id.hit = icmp eq <32 x i8> %$id.block, %$id.tags\n"
			. "  %$id.free = icmp eq <32 x i8> %$id.block, zeroinitializer\n"
			. "  %$id.lo = bitcast <32 x i1> %$id.hit to i32\n  %$id.hi = bitcast <32 x i1> %$id.free to i32\n"
			. "  %$id.l = zext i32 %$id.lo to i64\n  %$id.h = zext i32 %$id.hi to i64\n"
			. "  %$id.upper = shl i64 %$id.h, 32\n  %$id.pair = or i64 %$id.upper, %$id.l\n  store i64 %$id.pair, ptr %{$s->output->name}\n";
	}

	/** The borrowed byte range excludes the optional live terminator. */
	private function key_view(string $arg): string
	{
		$ops = $this->text_ops();
		return <<<IR
  %$arg.v = call {ptr,i64,i64} $ops.view(ptr %$arg)
  %$arg.data = extractvalue {ptr,i64,i64} %$arg.v, 0
  %$arg.size = extractvalue {ptr,i64,i64} %$arg.v, 1
  %$arg.empty = icmp ule i64 %$arg.size, 1
  %$arg.last = sub i64 %$arg.size, 1
  %$arg.n = select i1 %$arg.empty, i64 0, i64 %$arg.last

IR;
	}

	/** Read the full-width FNV-1a word over logical text bytes. */
	private function text_fingerprint_loop(string $exit): string
	{
		return $this->key_view('a') . <<<IR
  br label %loop
loop:
  %i = phi i64 [0, %entry], [%next, %read]
  %seed = phi i64 [14695981039346656037, %entry], [%updated, %read]
  %done = icmp eq i64 %i, %a.n
  br i1 %done, label %$exit, label %read
read:
  %p = getelementptr i8, ptr %a.data, i64 %i
  %byte = load i8, ptr %p
  %word = zext i8 %byte to i64
  %joined = xor i64 %seed, %word
  %updated = mul i64 %joined, 1099511628211
  %next = add nuw i64 %i, 1
  br label %loop
$exit:

IR;
	}

	/** Bind word fingerprinting to the published provider and deliver the exact integer result. */
	private function published_word_fingerprint(lowered_runtime_call $step, string $id): string
	{
		$this->requirements->need('numeric-word-fingerprint');
		$result = $step->result;
		$input = $step->arguments[0]->value ?? null;
		if ($step->header !== '' || count($step->arguments) !== 1 || !$input instanceof scalar_place
			|| $input->type !== 'string' || $result?->type !== 'u64') {
			throw new \LogicException('Invalid numeric word fingerprint transport');
		}
		$name = '@physical.text.word_fingerprint';
		$this->globals[$name] ??= "define internal i64 $name(ptr %a) nounwind {\nentry:\n"
			. $this->text_fingerprint_loop('finish') . "  ret i64 %seed\n}\n";
		return "  $id = call i64 $name(ptr %$input->name)\n  store i64 $id, ptr %$result->name\n";
	}

	/** Equatable uses value identity for floats and reads nullable payloads only when both are present. */
	private function value_equality(lowered_descriptor $binding): string
	{
		$id = $binding->name;
		$recipe = $this->descriptors[$id] ?? null;
		if ($recipe === true) return $this->key_operation($binding);
		if (!$recipe instanceof lowered_equality) throw new \LogicException("Missing equality descriptor $id");
		$name = "@physical.$id";
		if (isset($this->globals[$name])) return $name;
		$body = "define internal i64 $name(ptr %a, ptr %b) nounwind {\nentry:\n";
		$left = '%a';
		$right = '%b';
		if ($recipe->carrier !== null) {
			$layout = lowered_layout::scalar_carrier($recipe->carrier);
			$record = $this->record_type($layout);
			$state = "i$recipe->presence_bits";
			$present = $layout->indices['present'];
			$field = $layout->indices['payload'];
			$body .= <<<IR
  %a.state = getelementptr $record, ptr %a, i32 0, i32 $present
  %b.state = getelementptr $record, ptr %b, i32 0, i32 $present
  %a.raw = load $state, ptr %a.state, align 1
  %b.raw = load $state, ptr %b.state, align 1
  %a.present = icmp ne $state %a.raw, 0
  %b.present = icmp ne $state %b.raw, 0
  %same = icmp eq i1 %a.present, %b.present
  br i1 %same, label %same.state, label %different
different:
  ret i64 0
same.state:
  br i1 %a.present, label %compare, label %absent
absent:
  ret i64 1
compare:
  %a.payload = getelementptr $record, ptr %a, i32 0, i32 $field
  %b.payload = getelementptr $record, ptr %b, i32 0, i32 $field

IR;
			$left = '%a.payload';
			$right = '%b.payload';
		}
		$payload = $recipe->floating ? 'double' : "i$recipe->bits";
		$compare = $recipe->floating ? 'fcmp oeq' : 'icmp eq';
		$this->globals[$name] = $body . <<<IR
  %x = load $payload, ptr $left, align 1
  %y = load $payload, ptr $right, align 1
  %equal = $compare $payload %x, %y
  %result = zext i1 %equal to i64
  ret i64 %result
}

IR;
		return $name;
	}

	/** One function per demanded physical operation, independent of the mapped value. */
	private function key_operation(lowered_descriptor $binding): string
	{
		$id = $binding->name;
		$name = "@physical.$id";
		if (isset($this->globals[$name])) return $name;
		$hash = $binding->role === descriptor_role::key_hash;
		$kind = $binding->slot;
		$params = $hash ? 'ptr %a' : 'ptr %a, ptr %b';
		$body = "define internal i64 $name($params) nounwind {\nentry:\n";
		if ($kind === 'text') {
			if ($hash) {
				$body .= $this->text_fingerprint_loop('mix');
			} else {
				$cmp = $this->external('compare');
				$body .= $this->key_view('a') . $this->key_view('b') . <<<IR
  %same = icmp eq i64 %a.n, %b.n
  br i1 %same, label %matched, label %no
no:
  ret i64 0
matched:
  br i1 %a.empty, label %yes, label %compare
yes:
  ret i64 1
compare:
  %diff = call $cmp(ptr %a.data, ptr %b.data, i64 %a.n)
  %equal = icmp eq i32 %diff, 0

IR;
			}
		} else {
			$bits = $kind === 'word' ? 64 : (int)$kind;
			if (!in_array($bits, [8, 16, 32, 64], true)) throw new \RuntimeException("Unsupported key operation $id");
			$body .= "  %x = load i$bits, ptr %a, align 1\n";
			if (!$hash) $body .= "  %y = load i$bits, ptr %b, align 1\n  %equal = icmp eq i$bits %x, %y\n";
			else $body .= $bits === 64 ? "  %seed = add i64 %x, 0\n" : "  %seed = zext i$bits %x to i64\n";
		}
		$body .= $hash ? <<<IR
  %hi = lshr i64 %seed, 30
  %v = xor i64 %seed, %hi
  %w = mul i64 %v, 13787848793156543929
  %mid = lshr i64 %w, 27
  %x1 = xor i64 %w, %mid
  %y1 = mul i64 %x1, 10723151780598845931
  %last = lshr i64 %y1, 31
  %mixed = xor i64 %y1, %last
  %result = and i64 %mixed, 9223372036854775807

IR : "  %result = zext i1 %equal to i64\n";
		$this->globals[$name] = $body . "  ret i64 %result\n}\n";
		return $name;
	}
}
