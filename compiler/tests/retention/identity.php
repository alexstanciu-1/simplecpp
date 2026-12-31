<?php

declare(strict_types=1);

use scpp\compiler\{Lowered_Cpp_Program, Incremental_Preparation, Project_Compiler, Source_Frontend, Symbol_Publication, diagnostic, diagnostic_group,
	ast_extent_reference, compilation_session, entry_target, fixed_array_type, flavor, source_file, type_registry};

/** The old session remains a reader even when its registrations have been retired. */
function verify_identity_retirement(string $app): void
{
	mkdir($app);
	file_put_contents($app . '/module.json', '{}');
	file_put_contents($app . '/main.phs', 'return 8;');
	$path = $app . '/helper.phs';
	$prefix = 'function helper(int &$n):int {$f=function &(int &$x):int {helper($x);return $x;};';
	$cycle = $prefix . 'return $f($n);}';
	$valid = $prefix . 'return $n;}';
	$stamp = time();
	$write = static function (string $code) use ($path, &$stamp): void {
		file_put_contents($path, $code);
		touch($path, ++$stamp);
	};
	$check = static function (compilation_session $session): string {
		try {
			Incremental_Preparation::prepare($session, new entry_target(31));
			return '';
		} catch (diagnostic_group $error) {
			return $error->getMessage();
		}
	};
	$compiler = new Project_Compiler();
	$write($cycle);
	$old = $compiler->frontend($app);
	$message = $check($old);
	verify(str_contains($message, 'Recursive reference return is unsupported'), 'Cycle fixture did not exercise the reference root');
	$body = $old->scope->resolve('func:helper')->body();
	$id = spl_object_id($body);
	$watches = $old->dependency_watches;
	$sites = new ReflectionProperty($watches, 'callable_sites');
	$roots = new ReflectionProperty($watches, 'reference_callers');
	$lambda = $sites->getValue($watches)[$id][0];
	$edges = (new ReflectionProperty($watches, 'closure_edges'))->getValue($watches)->callers;
	verify(isset($edges[$lambda]), 'Missing outgoing closure edge');
	try {
		(new Symbol_Publication())->publish($old->files(), $old->scope, $watches);
		throw new RuntimeException('Incomplete publication accepted');
	} catch (LogicException $error) {
		verify($error->getMessage() === 'Completed source has unreported declarations', 'Unexpected publication failure');
	}
	verify(isset($edges[$lambda], $roots->getValue($watches)[$id]) && $old->scope->resolve('func:helper')->body() === $body,
		'Failed publication changed the live registration');
	$write('function helper():int {return ; + ;}');
	try {
		$compiler->frontend($app, $old);
		throw new RuntimeException('Invalid replacement published');
	} catch (diagnostic|diagnostic_group) {
	}
	verify($old->is_current && isset($edges[$lambda], $roots->getValue($watches)[$id]), 'Failed edit retired live registrations');
	$write($valid);
	$current = $compiler->frontend($app, $old);
	verify(!$old->is_current && $current->dependency_watches === $watches, 'Expected incremental retirement');
	verify(!isset($edges[$lambda]) && !isset($roots->getValue($watches)[$id]) && !isset($sites->getValue($watches)[$id]),
		'Retired body or closure is still registered');
	verify($check($current) === '' && $check($compiler->frontend($app)) === '', 'Cycle repair differs from fresh preparation');
	$write($cycle);
	$current = $compiler->frontend($app, $current);
	verify($check($current) === $message && $check($compiler->frontend($app)) === $message, 'Restored cycle diagnostics differ');

	// The collection and callback swap positions between map and filter.
	$transform = <<<'PHS'
function step(int $n):int {return $n;}
function keep(int $n):bool {return $n > 0;}
function &selectSlot(int &$n):int {
    $items vector<int> = [2,3];
    $mapped = array_map(step(...), $items);
    $kept = array_filter($mapped, keep(...));
    return $n;
}
PHS;
	foreach ([$transform, str_replace('int {return $n;}', 'int {return selectSlot($n);}', $transform),
		$transform, str_replace('return $n >', 'return selectSlot($n) >', $transform), $transform] as $i => $source) {
		$write($source);
		$current = $compiler->frontend($app, $current);
		$message = $check($current);
		verify($message === $check($compiler->frontend($app)), 'Transform cycle differs from fresh preparation');
		verify($i % 2 ? str_contains($message, 'Recursive reference return is unsupported: selectSlot') : $message === '',
			"Unexpected transform cycle result at edit $i $message");
	}
}

/** Emitting a later unit must neither reuse its predecessor's bindings nor retain its syntax. */
function verify_identity_emission(): void
{
	$frontend = new Source_Frontend();
	$prepare = static fn(string $name, int $value) => $frontend->prepare(new source_file('main',
		'$' . $name . '=' . $value . ';return $' . $name . ';', flavor::php), new entry_target(31));
	$first = $prepare('first', 7);
	$old = WeakReference::create($first->file);
	$original = Lowered_Cpp_Program::standalone($first);
	$second = Lowered_Cpp_Program::standalone($prepare('second', 11));
	verify($second !== $original && $second === Lowered_Cpp_Program::standalone($prepare('second', 11)),
		'Second unit differs from fresh emission');
	verify(Lowered_Cpp_Program::standalone($first) === $original, 'Later emission changed the retained unit');
	unset($first);
	gc_collect_cycles();
	verify($old->get() === null, 'Lowering retained retired syntax');
}

/** Components stay alive throughout. A canonical specialization survives exactly as long as a caller holds it. */
function verify_canonical_types(): void
{
	$source = 'interface Readable {} class Base {} class Left extends Base {} class Right extends Base {} '
		. 'function see(Left $l, Right $r, Readable $v):void {} return 8;';
	$entry = (new Source_Frontend())->prepare(new source_file('types', $source, flavor::php), new entry_target(31));
	[$left, $right, $iface] = array_map(static fn($p) => $p->type_def(), $entry->file->functions()[0]->parameters);
	$bound = new ast_extent_reference(0, 1, '19');
	foreach ([
		'intersection' => static fn() => $left->payload->intersection($iface),
		'class union' => static fn() => $right->payload->class_union($left->payload),
		'fixed array' => static fn() => fixed_array_type::resolve(type_registry::resolve('byte'), $bound, 19),
	] as $family => $resolve) {
		$type = $resolve();
		verify($type !== null && $resolve() === $type, "$family did not reuse its canonical type");
		$observed = WeakReference::create($type);
		unset($type);
		gc_collect_cycles();
		verify($observed->get() === null, "$family retained its specialization");
		$replacement = $resolve();
		verify($replacement !== null && $replacement === $resolve(), "$family did not republish after expiry");
	}
}

/** Independently prepared sessions share built-ins and live callable types, even with separate syntax trees. */
function verify_registry_identity(string $app): void
{
	mkdir($app);
	file_put_contents($app . '/module.json', '{}');
	file_put_contents($app . '/main.phs', 'function failure():Exception {return new Exception("stop");}
		function span():segment_range {return balanced_range(8,2,1);}
		function reader(vector<function<bool(string,int,float)>> $readers, function<bool(string,int,float)> $direct):void {}
		return 8;');
	$prepare = static function () use ($app): compilation_session {
		$session = (new Project_Compiler())->frontend($app);
		Incremental_Preparation::prepare($session, new entry_target(31));
		return $session;
	};
	$reader_type = static fn(compilation_session $session): scpp\compiler\type_definition =>
		$session->scope->resolve('func:reader')->parameters[0]->type_def()->iteration_value_type();
	$old = $prepare();
	// Hold only the callable weakly here so releasing the sessions tests the interner itself.
	$observed = WeakReference::create($reader_type($old));
	$current = $prepare();
	$exception = $old->scope->resolve('func:failure')->return_type_def();
	$factory = $exception->factory;
	$range = $old->scope->resolve('func:span')->return_type_def();
	$check = static function (compilation_session $session) use ($exception, $factory, $range): void {
		$failure = $session->scope->resolve('func:failure');
		$constructed = $failure->body()->statements[0]->value->type_def();
		verify($failure->return_type_def() === $exception && $constructed === $exception
			&& $constructed->factory === $factory && $factory->return_type_def() === $exception,
			'Exception declaration, construction and factory lost canonical identity');
		$span = $session->scope->resolve('func:span');
		$call = $span->body()->statements[0]->value;
		verify($span->return_type_def() === $range && $call->type_def() === $range
			&& $call->runtime_binding()->return_type_def() === $range, 'balanced_range result differs from the declared range');
	};
	verify($old->scope->resolve('func:reader') !== $current->scope->resolve('func:reader'), 'Expected independent syntax trees');
	verify($reader_type($old)->matches($current->scope->resolve('func:reader')->parameters[1]->type_def()),
		'Standalone callable did not match the equivalent collection element signature');
	$check($old);
	$check($current);
	verify($observed->get() === $reader_type($current), 'Equivalent live signatures did not share a callable type');
	unset($current);
	gc_collect_cycles();
	verify($observed->get() === $reader_type($old), 'Releasing the second session invalidated the first');
	unset($old);
	gc_collect_cycles();
	verify($observed->get() === null, 'Registry retained the callable after both sessions were released');
	$recreated = $prepare();
	$peer = $prepare();
	$check($recreated);
	verify($reader_type($recreated) === $reader_type($peer), 'Recreated callable failed to intern');
}
