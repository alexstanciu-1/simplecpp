<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Marshal opaque WebKit tokens and canonical byte operands at the qualified host boundary.
 * Stage 3 M15 use resolved byte operands and opaque WebKit handles.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Webview
{
	/** Lower a qualified WebView companion role through its prepared native signature. */
	private function webview_host(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('webview.'));
		[$shape, $kind] = match ($role) {
			'stage_website', 'stage_html' => [[], 'token'],
			'stage_folder' => [['cstr'], 'token'],
			'attach' => [['token', 'token'], 'i64'],
			'drop', 'load_folder', 'event_drop' => [['token'], null],
			'load_uri', 'load_html' => [['token', 'cstr'], null],
			'evaluate' => [['token', 'bytes'], null],
			'normalize_json' => [['bytes'], 'owned_text'],
			'error_json' => [['cstr', 'cstr'], 'owned_text'],
			'reply' => [['token', 'int', 'int', 'cstr'], null],
			'event_take' => [['token'], 'token'],
			'event_kind', 'event_request', 'event_order' => [['token'], 'i64'],
			'event_uri', 'event_message', 'event_command', 'event_payload' => [['token'], 'text'],
			default => throw new \LogicException('Unknown Runtime 2 Webview host operation'),
		};
		$type = match ($kind) {
			'token'=>'i64',
			'text', 'owned_text'=>'string',
			default=>$kind
		};
		$out = $step->result;
		if (count($shape) !== count($step->arguments) || $out?->type !== $type) {
			throw new \LogicException('Unqualified Runtime 2 Webview boundary: ' . $role);
		}
		$text = '';
		$inputs = $types = [];
		foreach ($shape as $slot => $mode) {
			$argument = $step->arguments[$slot];
			$value = $argument->value;
			if ($mode === 'token' || $mode === 'int') {
				if ($argument->kind !== 'int') throw new \LogicException('Invalid Webview scalar operand');
				if ($mode === 'token') {
					$text .= "  $id.token$slot = inttoptr i64 " . self::operand($value) . " to ptr\n";
					$inputs[] = "ptr $id.token$slot";
					$types[] = 'ptr';
				} else {
					$inputs[] = 'i64 ' . self::operand($value);
					$types[] = 'i64';
				}
				continue;
			}
			if ($argument->kind !== 'string' || !$value instanceof scalar_place || $value->type !== 'string') {
				throw new \LogicException('Expected Webview text operand');
			}
			$view = "$id.part$slot";
			$empty = $this->literal('');
			$text .= $this->view($value, $view)
				. "  $view.empty = icmp eq i64 $view.size, 0\n"
				. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
			$inputs[] = "ptr $view.ptr";
			$types[] = 'ptr';
			if ($mode === 'bytes') {
				$text .= "  $view.used = sub i64 $view.size, 1\n"
					. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
				$inputs[] = "i64 $view.count";
				$types[] = 'i64';
			}
		}
		$name = $role === 'attach' ? 'scpp_webview_host_attach_ui' : "scpp_webview_host_$role";
		$native = match ($kind) {
			'token', 'text', 'owned_text'=>'ptr',
			null=>'void',
			default=>$kind
		};
		$this->globals[$name] = "declare $native @$name(" . implode(', ', $types) . ")\n";
		$call = "call $native @$name(" . implode(', ', $inputs) . ")\n";
		if ($out === null) return $text . "  $call";
		$text .= "  $id.native = $call";
		if ($type === 'string') {
			$empty = $this->literal('');
			$measure = $this->external('c_string_length');
			$text .= "  $id.missing = icmp eq ptr $id.native, null\n"
				. "  $id.bytes = select i1 $id.missing, ptr $empty, ptr $id.native\n"
				. "  $id.length = call $measure(ptr $id.bytes)\n";
			$release = null;
			if ($kind === 'owned_text') {
				$this->globals['scpp_webview_host_text_drop'] = "declare void @scpp_webview_host_text_drop(ptr)\n";
				$release = "call void @scpp_webview_host_text_drop(ptr $id.native)\n  ";
			}
			return $text . $this->fresh_counted_c_text($out, $id, $release);
		}
		if ($kind === 'token') $text .= "  $id.word = ptrtoint ptr $id.native to i64\n";
		return $text . '  store i64 ' . ($kind === 'token' ? "$id.word" : "$id.native")
			. ', ptr ' . self::operand($out) . "\n";
	}
}
