<?php

declare(strict_types=1);
require_once __DIR__ . '/../../05_backend/emit_cpp/program.php';

use scpp\compiler\{Lowered_Cpp_Program, Incremental_Preparation, Program_Preparation, Project_Compiler, Project_Changes, compilation_session,
	diagnostic, diagnostic_group, entry_target, native_build_report, project_build_report, prepared_kind_predicate, type_int64, type_string, value_kind};

/** Updating a digest replaces the path to one stamp and preserves the other identities. */
function verify_record_snapshots(compilation_session $session, string $app): void
{
	$state = Project_Changes::capture($session, $app . '/module.json', $app . '/out');
	$name = $session->entry->name;
	$old = $state->modules[$name];
	$before = \scpp\compiler\bundle_field_writer::record($state);
	$hash = str_repeat('a', 64);
	$updated = $state->with_digests([$name => ['main.phs' => $hash]]);
	$expected = $before;
	$expected['modules'][$name]['sources']['main.phs']['sha256'] = $hash;
	verify(\scpp\compiler\bundle_field_writer::record($updated) === $expected && \scpp\compiler\bundle_field_writer::record($state) === $before && $state->with_digests([]) === $state, 'Digest edit changed an unrelated field or the old snapshot');
	$new = $updated->modules[$name];
	verify($new !== $old && $new->sources['main.phs'] !== $old->sources['main.phs']
		&& $new->sources['main.phs']->stat === $old->sources['main.phs']->stat
		&& $new->sources['helper.phs'] === $old->sources['helper.phs']
		&& $updated->modules['runtime'] === $state->modules['runtime'], 'Digest edit lost structural sharing');
	$report = new project_build_report('manifest', 2, 3, true, ['main.phs' => 'changed']);
	$fields = $report->fields();
	$native = native_build_report::graph('graph');
	$complete = $report->with_native($native);
	verify($complete->native === $native && $complete->fields() === $fields + ['native' => $native->fields()]
		&& $report->fields() === $fields, 'Native report update changed the original');
	$integer = type_int64::instance();
	$binding = new prepared_kind_predicate('is_int', $integer, value_kind::integer, true);
	$binding_copy = $binding->with_inputs([type_string::instance()], 'specialized.hpp');
	verify($binding_copy instanceof prepared_kind_predicate && $binding_copy->answer === true
		&& $binding_copy->parameters === [type_string::instance()] && $binding_copy->header === 'specialized.hpp'
		&& $binding->parameters === [$integer] && $binding->header !== $binding_copy->header, 'Runtime binding update lost its subtype or changed its source');
}

/** Keep the old source, signature and private method body alive across a rejected edit and a replacement. */
function verify_session_snapshots(string $app): void
{
	mkdir($app);
	file_put_contents($app . '/module.json', '{"name":"app"}');
	file_put_contents($app . '/main.phs', 'return Child::pick(4);');
	$path = $app . '/helper.phs';
	$source = 'class Base { public static function pick(int $n):int {return $n+1;} } class Child extends Base {}';
	file_put_contents($path, $source);
	$compiler = new Project_Compiler();
	$target = new entry_target(31);
	$old = $compiler->frontend($app);
	Incremental_Preparation::prepare($old, $target);
	verify_record_snapshots($old, $app);
	$slot = $old->scope->entry('method:Base::pick');
	$origin = $slot->declaration();
	[$private] = array_values($origin->root()->static_implementations($origin));
	verify($private !== $origin && $private->parameters[0] === $origin->parameters[0] && $private->parent === $origin->parent
		&& $private->body() !== $origin->body() && $private->body()->parent === $private
		&& $origin->body()->parent === $origin, 'Static instance requires shared signature and independent body');
	file_put_contents($path, str_replace('return $n+1;', 'return +;', $source));
	try {
		$compiler->frontend($app, $old);
		throw new RuntimeException('Invalid replacement unexpectedly published');
	} catch (diagnostic|diagnostic_group) {
	}
	verify($old->is_current && $slot->declaration() === $origin && $private->body()->is_prepared(), 'Rejected edit changed old publication');
	file_put_contents($path, str_replace('$n+1', '$n+20', $source));
	$current = $compiler->frontend($app, $old);
	Incremental_Preparation::prepare($current, $target);
	$new = $slot->declaration();
	[$replacement] = array_values($new->root()->static_implementations($new));
	verify($new !== $origin && $replacement !== $private && $replacement->parameters[0] === $new->parameters[0]
		&& $private->parameters[0] === $origin->parameters[0] && $private->body()->parent === $private
		&& $replacement->body()->parent === $replacement, 'Live and retired private bodies lost their owners');
	$emit = static function (compilation_session $session) use ($target): array {
		$program = Program_Preparation::prepare($session->entry_key(), $session->files(), $target, $session->scope);
		return Lowered_Cpp_Program::emit($program)->files;
	};
	verify($emit($current) === $emit($compiler->frontend($app)), 'Recovered program differs from fresh output');
}
