<?php

declare(strict_types=1);

use scpp\compiler\{Cpp_Emitter, Incremental_Preparation, Project_Compiler, Source_Frontend, Symbol_Publication, diagnostic, diagnostic_group,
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
	$edges = (new ReflectionProperty($watches, 'closure_edges'))->getValue($watches);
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
}

/** One emitter can outlive every binding that it named. */
function verify_identity_emission(): void
{
	$frontend = new Source_Frontend();
	$emitter = new Cpp_Emitter();
	$names = new ReflectionProperty($emitter, 'binding_names');
	$previous = [];
	$entries = [];
	foreach (['first', 'second'] as $name) {
		$source = new source_file('main', '$' . $name . '=7;return $' . $name . ';', flavor::php);
		$entry = $frontend->prepare($source, new entry_target(31));
		verify($emitter->emit($entry) === (new Cpp_Emitter())->emit($entry), 'Reused emitter differs from fresh emission');
		$current = $names->getValue($emitter);
		verify($current !== [] && array_intersect_key($previous, $current) === [], 'Emitter retained a prior unit binding');
		$previous = $current;
		// Keep prior syntax alive across the next emission so its IDs cannot be recycled.
		$entries[] = $entry;
	}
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
