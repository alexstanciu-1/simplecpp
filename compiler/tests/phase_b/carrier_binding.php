<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once $argv[1] . '/compiler/boot.php';
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
function maybe<A,B>(A $a, B $x):?B where A:Integer,B:Integer {
    $local ?B=$x;
    return $local;
}
function checked<A,B>(A $a, B $x):result<B> where A:Integer,B:Integer {
    $local result<B>=$x;
    return $local;
}
function opt<U,V>(U $x,V $a):?U where U:Integer,V:Integer {return maybe<V,U>($a,$x);}
function forward<U,V>(U $x,V $a):result<U> where U:Integer,V:Integer {return checked<V,U>($a,$x);}
function identity<T>(?T $x):?T where T:Integer {return $x;}
return 0;
PHS;
$publication = new Symbol_Publication();
$files = ['entry'=>(new Source_Frontend())->collect(new source_file('carrier.phs', $source, flavor::php),
	$publication, new type_availability(['runtime-numeric'], true))];
$symbols = $publication->publish($files);
Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols);

foreach (['nullable'=>['maybe', 'opt'], 'result'=>['checked', 'forward']] as $family => [$name, $relay]) {
	$entry = $symbols->entry("func:$name");
	$fn = $entry->declaration();
	$caller = $symbols->resolve("func:$relay");
	$wrapper = $fn->return_type_def();
	$mapping = [$caller->parameter_type(1), $caller->parameter_type(0)];
	$bound = generic_call_binding::bind($entry, $fn, $mapping);
	if ($wrapper->family !== $family || $wrapper->payload_type !== $fn->parameter_type(1)
		|| $wrapper !== $fn->body()->statements[0]->type_def() || $wrapper === $caller->return_type_def()
		|| $bound?->return_type_def() !== $caller->return_type_def()) {
		throw new \RuntimeException("Lost $family binder or declaration identity");
	}
	$word = type_int32::instance();
	$bound = generic_call_binding::bind($entry, $fn, [type_uint8::instance(), $word]);
	if (!$bound || $bound->return_type_def() !== type_registry::specialize($family, $word)
		|| generic_call_binding::bind($entry, $fn, [$word, type_string::instance()])) {
		throw new \RuntimeException("Incorrect concrete $family substitution");
	}
}
$identity = $symbols->entry('func:identity');
$bound = generic_call_binding::bind($identity, $identity->declaration(), [type_uint8::instance()]);
if (!$bound || $bound->parameter_type(0) !== $bound->return_type_def()
	|| $bound->parameter_type(0) !== type_registry::specialize('nullable', type_uint8::instance())) {
	throw new \RuntimeException('Nullable input and return lost their common payload');
}
echo "Carrier locals, inputs, returns and reordered substitutions passed\n";
