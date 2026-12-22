"""Compile grouped capability fixtures on the C++ and LLVM backends."""

import argparse
from concurrent.futures import ThreadPoolExecutor
from itertools import groupby
import json
import os
import platform
from pathlib import Path
import re
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]
FIXTURES = Path(__file__).resolve().parent
NATIVE = ROOT / 'compiler/05_backend/emit_llvm/native'
ENV = {**os.environ, 'XDEBUG_MODE': 'off'}
SUCCESS_OUTPUT = {
    'generator_finally': (b'8C9J1F1A2BF|1A2DIS5RO5!E1ADIS5O5!E1ADIS5O5!ECnew1ADIS5O5!E1ADIS5O5!ECkept'
                          b'|1DF12XDF23DF39O1DF1O5NDL2Fconsumer7TUouter'),
    'global_writes': b'local!abababp\0qFok!falsetrue14933.5truenull62014p\0qC5p\0qCJ1655',
    'record_references': b'8xy7x7x1010xz147x7x23232121476ab5aD5D62O28abxP48abxabxxP8B9H7H',
    'async_delivery': b'1D21D3A4D51D4BD1D4D6C7426x139truetruefalseoktruetrue3RPRRF123R2.5true7D7',
    'value_move': b'aG2G1bcG2G1deG2G1G2G1BA1BA2BA3BA45BA6BA78BA9FAD2D2',
    'value_copy': b'77D7F8D81233null25abfalsetrue44aabxxy',
    'value_construction': b'340D7D8D69D9CD2D1XD1D2XD5Y4D4',
    'value_storage': b'LLLRNNRRRRIIISSSFrollbackDE',
    'numeric_payloads': b'LRLRnan|inf|-inf|-0|-0|0|-0|0',
    'generalized_results': b'1.25PPPtruefalse17PPFDFDFDDU9XD',
    'nullable_results': b'LLRLRFFFED!unknown||0|25',
    'carrier_value_arguments': b'NNKNBODKNDHOODMMRMP1IMP2TP0EP0RRCDNEEHWWUTMVBBBM',
    'managed_field_writes': b'SRnew:replacementOPRB1HB2RVB32ERVB4ERB5EHB2AGO4FO1O5O6AGO7O1DDDCDFGDDDFGDDX',
    'owner_capture_lifetime': (b'SDDWDUDODVDDDADBDGDYDIADBDC95DFDHFKDL1L2CBL3AYL4EDDDWVVQ2VQ1BQ3TQ4XSDJF3R3Q2JQ1AF0Q3Q4'
                               b'XPZJPZJZBRTHSJJYYKYRVJKVJJKEF0KHKJJRVDJAP3DJVKDJRC2C3C1FC4HC5C6TRC8C7C9FC10HNVC11DG'),
    'owner_construction': (b'D1D2:D6D5empty rollbackEI12I13KI14JI11JI10:AFMALFMMM:AFMAFM:UU:KMMMMM:AFMALFMS:AFSS'
                           b'9898:H98H98:8B7:C8B7FD1FD2D3QD4RDAQB7AQVAAQVAQDLMLMT2LMT1LMB5FC4B4V1V2XN2YV4N1N4'),
    'owner_formation': b'C3S2S1C6C20C10C9DR9DC9DDC22ZC21',
    'record_field_reads': b'UDUDW!DN|T!D',
    'inline_structs': b'DCBAAE',
    'required_owner_initialization': b'FF',
    'null_presence': b'null',
    'owned_strings': b'N:null:true:false:nan:inf:-inf:-0:null|' * 2
                     + b'true:false:nan:inf:-inf:-0:null|-32768:4294967295|N:null|owned namespace global: \0\xc3\xa9',
}
RUNTIME_FAILURES = {
    'generator_finally': [(1, b'G', b'integer_cast_out_of_range\n')],
    'global_writes': [(1, b'changed', b'text failed\n'), (2, b'7', b'integer_cast_out_of_range\n'),
                      (3, b'', b'carrier_no_value\n')],
    'generalized_results': [(1, b'E', b'carrier_no_value\n'), (2, b'SE', b'carrier_no_value\n')],
    'required_owner_initialization': [(1, b'', b'ownership_empty_access\n'), (2, b'1:7', b'ownership_empty_access\n')],
    'owner_formation': [(1, b'E:4C4', b'invalid_object_cast\n'), (2, b'E:4C8C4', b'invalid_object_cast\n'),
                        (3, b'ADD', b'std::exception\n')],
    # Isolated dev002 runs took 3.14s and 3.23s. The grouped cases share both
    # native builds and a single run of the declaration checks.
    'owner_capture_lifetime': [(1, b'P', b'ownership_empty_access\n'), (2, b'WL1', b'ownership_empty_access\n'),
                               (3, b'ZW', b'ownership_empty_access\n'), (4, b'', b'ownership_empty_access\n'),
                               (5, b'', b'ownership_empty_access\n'), (6, b'', b'ownership_empty_access\n'),
                               (7, b'12C12', b'integer_cast_out_of_range\n')],
    'owner_collection_storage': [(1, b'9', b'ownership_empty_access\n'), (2, b'9', b'ownership_empty_access\n')],
    'carrier_value_arguments': [
        (1, b'', b'ownership_empty_access\n'), (2, b'FDS', b'later argument failed\n'),
        (3, b'UTS', b'return finalizer failed\n'), (4, b'A', b'ownership_empty_access\n'),
        (5, b'41', b'ownership_empty_access\n'), (6, b'', b'ownership_empty_access\n'),
        (7, b'42', b'ownership_empty_access\n'),
        (8, b'FDS', b'later argument failed\n'),
    ],
    'managed_field_writes': [(1, b'SRoriginal:replacement', b'managed RHS failed\n'),
                             (2, b'SRnew:replacementO21:22', b'ownership_empty_access\n')],
    'scalar_field_writes': [(1, b'S', b'ownership_empty_access\n'), (2, b'R', b'ownership_empty_access\n'),
                            (3, b'R', b'ownership_empty_access\n'), (4, b'', b'ownership_empty_access\n'),
                            (5, b'Z8', b'division_by_zero\n'), (6, b'changed', b'text RHS failed\n'),
                            (7, b'', b'carrier_no_value\n'), (8, b'7', b'integer_cast_out_of_range\n'),
                            (9, b'safe', b'carrier_no_value\n'), (10, b'', b'ownership_empty_access\n'),
                            (11, b'', b'carrier_no_value\n')],
    'record_field_reads': [(1, b'E', b'ownership_empty_access\n'), (2, b'X', b'ownership_empty_access\n'),
                           (3, b'N', b'carrier_no_value\n')],
    'nullable_results': [(n, trace, b'carrier_no_value\n')
                         for n, trace in enumerate([b'L'] * 9 + [b'LL', b'D', b'LL'], 1)],
    'numeric_payloads': [(1, b'L', b'carrier_no_value\n'), (2, b'L', b'carrier_no_value\n'),
                         (3, b'L', b'carrier_no_value\n'), (4, b'L', b'carrier_no_value\n'),
                         (5, b'L', b'carrier_no_value\n'), (6, b'L', b'carrier_no_value\n'),
                         (7, b'b', b'carrier_no_value\n'),
                         *((argc, b'LRL', b'carrier_no_value\n') for argc in range(8, 12)),
                         (12, b'LRF', b'carrier_no_value\n'), (13, b'LRB', b'carrier_no_value\n'),
                         (14, b'LRLF', b'carrier_no_value\n'), (15, b'LRL', b'carrier_no_value\n'),
                         (16, b'LR', b'carrier_no_value\n'), (17, b'LR', b'division_by_zero\n'),
                         (18, b'LR', b'carrier_no_value\n'), (19, b'LR255', b'integer_cast_out_of_range\n'),
                         (20, b'LR8', b'carrier_no_value\n'), (21, b'LR4', b'carrier_no_value\n'),
                         (22, b'LRsafe', b'carrier_no_value\n'), (23, b'LR', b'carrier_no_value\n'),
                         (24, b'LR5', b'carrier_no_value\n'), (25, b'LRM7', b'integer_cast_out_of_range\n'),
                         (26, b'LR4', b'integer_cast_out_of_range\n'), (27, b'LR2', b'power_overflow\n'),
                         (28, b'LR', b'power_negative_exponent\n'), (29, b'LR', b'division_by_zero\n'),
                         (30, b'LR', b'division_by_zero\n'), (31, b'LR', b'division_by_zero\n'),
                         (32, b'LR', b'carrier_no_value\n'), (33, b'LR9', b'division_by_zero\n'),
                         (34, b'LR', b'division_by_zero\n'), (35, b'LR', b'division_by_zero\n')],
    'floating_boolean': [(1, b'', b'integer_cast_out_of_range\n'), (2, b'', b'division_by_zero\n')],
    'integer_enums': [
        (1, b'3:High', b'Invalid value for enum helper\n'),
        (2, b'Last', b'Invalid value for enum helper\n'),
    ],
    'scalar_payload_enums': [(1, b'12:12', b'integer_cast_out_of_range\n')],
    'inline_structs': [
        (1, b'7:99', b'integer_cast_out_of_range\n'),
        (2, b'12:213:256', b'integer_cast_out_of_range\n'),
        (3, b'11:214', b'integer_cast_out_of_range\n'),
        (4, b'empty', b'ownership_empty_access\n'),
    ],
    'scalar_local_writes': [(1, b'9', b'integer_cast_out_of_range\n'), (2, b'unchanged', b'division_by_zero\n'),
                            (3, b'-8', b'integer_cast_out_of_range\n')],
    'owned_strings': [(1, b'17:1', b'invalid_decimal_text\n'), (2, b'17:1', b'text_number_out_of_range\n'),
                      (3, b'[]:12', b'sequence_index_out_of_range\n'), (4, b'[]:12', b'integer_cast_out_of_range\n')],
}
REJECTED_SOURCE = {
    'global_writes': [
        (r'\$wide++;', r'replace_ref(\$root);', 'named local or parameter'),
        (r'\$number += 1.0;', '$number += 1.0;', 'global writes require qualification'),
        (r'\$enabled = true;', r'\$enabled++;', 'Unsupported update type'),
        (r'\$nothing = null;', r'\$nothing = 1;', 'Unsupported implicit conversion'),
    ],
    'required_owner_initialization': [
        ('function blocks(bool', 'function fail_if(bool $condition):int { $branch Item; if ($condition) { $branch = new Item(); } return $branch->n; }\nfunction blocks(bool',
         'Required owner local may be uninitialized: branch'),
        ('function repeated(bool', 'function fail_continue(bool $condition):int { $repeat Item; do { if ($condition) { continue; } $repeat = new Item(); } while ($repeat->n === 0); return 0; }\nfunction repeated(bool',
         'Required owner local may be uninitialized: repeat'),
        ('function through_switch(int', 'function fail_switch(int $key):int { $selected Item; switch ($key) { case 1: $selected = new Item(); break; } return $selected->n; }\nfunction through_switch(int',
         'Required owner local may be uninitialized: selected'),
        ('function handlers(bool', 'function fail_catch(?Item $input):int { $caught Item; try { $caught = $input; } catch (Exception $failure) { return $caught->n; } return 0; }\nfunction handlers(bool',
         'Required owner local may be uninitialized: caught'),
        ('function initialize_on_finally()', 'function fail_finally():int { $final Item; try { $final = new Item(); } finally { echo $final->n; } return 0; }\nfunction initialize_on_finally()',
         'Required owner local may be uninitialized: final'),
        ('function maybe_condition(bool', 'function fail_lazy(bool $condition):int { $lazy Item; if ($condition || (($lazy = new Item()) !== null)) { return $lazy->n; } return 0; }\nfunction maybe_condition(bool',
         'Required owner local may be uninitialized: lazy'),
        ('function before_break()', 'function fail_alias():void { $original Item; $other =& $original; }\nfunction before_break()',
         'Required owner local may be uninitialized: original'),
        ('function get(const Item &$x)', 'function fail_loop(bool $condition):int { $skipped Item; while ($condition) { $skipped = new Item(); break; } return $skipped->n; }\nfunction get(const Item &$x)',
         'Required owner local may be uninitialized: skipped'),
        ('function capture_after_assignment()', 'function fail_capture():void { $captured Item; $callback = function() use ($captured):int { return $captured->n; }; }\nfunction capture_after_assignment()',
         'Required owner local may be uninitialized: captured'),
        ('function recover_first_assignment()', 'function fail_borrow():int { $borrowed Item; return get($borrowed); }\nfunction recover_first_assignment()',
         'Required owner local may be uninitialized: borrowed'),
    ],
    'async_delivery': [
        ('$x = await issue(1, false);', '$x = await issue(1, false); $bad = $x;',
         'Cannot copy a local of type unique<Ticket>'),
        ('await issue(3, false);', '$task = issue(3, false);', 'Async call requires await'),
        ('if (take($o) = $v) { echo $o->n; }', 'take($one) = $v; take($two) = $v;',
         'Move-only result may already be consumed: v'),
    ],
    'managed_field_writes': [
        ('$owner->clear_observer();', 'unset($owner->observer);',
         'Cannot modify private(set) property observer'),
        ('$watch = $empty;', 'unset($watch);',
         'Cannot unset a native alias or reference parameter'),
        ('public ?FieldPayload $value = null;', 'public readonly ?FieldPayload $value = null;',
         'Cannot modify readonly property'),
        ('public ?FieldPayload $value = null;', 'public FieldPayload $value = null;',
         'Required object cannot be null: FieldPayload'),
        ('function field_is_present(const ?FieldPayload &$value)', 'function field_is_present(const FieldPayload &$value)',
         'Reference argument requires exact storage type FieldPayload'),
    ],
    'owner_collection_storage': [
        ('$key = 7;', '$key = 7; $values[] = $next;',
         'Cannot structurally mutate or borrow the collection during writable foreach'),
        ('$index = 8;', '$index = 8; $observers[4] = $view;',
         'Cannot structurally mutate or borrow the collection during writable foreach'),
    ],
    'owner_construction': [
        ('function check_static_storage()', 'function redundant(shared<RetainedStaticOwner> $owner): void {}\nfunction check_static_storage()',
         'Classes already use shared storage'),
        ('function check_static_storage()', 'function unique_class(unique<RetainedStaticOwner> $owner): void {}\nfunction check_static_storage()',
         'Unique owner requires a concrete struct payload'),
        ('function check_static_storage()', 'function optional_target(weak<?RetainedStaticOwner> $owner): void {}\nfunction check_static_storage()',
         'Weak target requires a bare record type'),
        ('function check_static_storage()', 'function nullable_owner(?unique<ConstructedOwner> $owner): void {}\nfunction check_static_storage()',
         'An explicit record handle cannot be nullable'),
        ('function check_static_storage()', 'function nested_owner(weak<shared<ConstructedOwner>> $owner): void {}\nfunction check_static_storage()',
         'Weak type requires one struct payload: weak<shared<ConstructedOwner>>'),
        ('function check_static_storage()', 'function wrong_arity(shared<ConstructedOwner,ConstructedOwner> $owner): void {}\nfunction check_static_storage()',
         'Shared type requires one struct payload: shared<ConstructedOwner,ConstructedOwner>'),
        ('function check_static_storage()', 'function unknown_target(unique<UnknownOwnerTarget> $owner): void {}\nfunction check_static_storage()',
         'Unique type requires one struct payload: unique<UnknownOwnerTarget>'),
        ('function check_dispatch_presence()',
         'class OptionalInput { public virtual function inspect(?DispatchOwner $owner): DispatchOwner { return new DispatchOwner(); } }\n'
         'class RequiredInput extends OptionalInput { public override function inspect(DispatchOwner $owner): DispatchOwner { return $owner; } }\n'
         'function check_dispatch_presence()',
         'Override signature must match exactly except for compatible shared values: RequiredInput::inspect'),
        ('function check_dispatch_presence()',
         'class RequiredResult { public virtual function inspect(): DispatchOwner { return new DispatchOwner(); } }\n'
         'class WeakerResult extends RequiredResult { public override function inspect(): ?DispatchOwner { return null; } }\n'
         'function check_dispatch_presence()',
         'Override signature must match exactly except for compatible shared values: WeakerResult::inspect'),
        ('$shared = TraitOwnedRecord::shared_new(1);', '$shared shared<TraitOwnedRecord> = new TraitOwnedRecord(1);',
         'Cannot call private constructor TraitOwnedRecord::__construct'),
        ('if (check_owner_cleanup_visibility() !== 0)',
         '$inaccessible = new ProtectedCleanupBase(4);\nif (check_owner_cleanup_visibility() !== 0)',
         'Inaccessible destructor: ProtectedCleanupBase'),
        ('function check_trait_owner_lifecycle(): int {',
         'struct PrivateCleanupRecord { private function __destruct() {} }\n'
         'function check_trait_owner_lifecycle(): int {\n    $empty unique<PrivateCleanupRecord>;',
         'Inaccessible destructor: PrivateCleanupRecord'),
        ('function cleanup_base_view(',
         'trait HiddenCleanup { protected function __destruct() {} }\nstruct HiddenCleanupRecord { use HiddenCleanup; }\n'
         'function reject_unique_signature(unique<HiddenCleanupRecord> $owner): void {}\nfunction cleanup_base_view(',
         'Inaccessible destructor: HiddenCleanupRecord'),
        ('function check_named_owner(): int {',
         'function unknown_named_owner(): void { $owner NamedOwner = {other: named_input(1)}; }\n'
         'function check_named_owner(): int {',
         'Unknown named argument: other'),
        ('function check_named_owner(): int {',
         'function duplicate_named_owner(): void { $owner NamedOwner = {input: named_input(1), input: named_input(2)}; }\n'
         'function check_named_owner(): int {',
         'Parameter supplied twice: input'),
        ('function check_named_owner(): int {',
         'function missing_named_owner(): void { $owner NamedOwner = {version: 1}; }\n'
         'function check_named_owner(): int {',
         'Missing required argument: input'),
        ('const unique<ConstructorBorrowPayload> &$unique) {\n        $this->sum',
         'unique<ConstructorBorrowPayload> &$unique) {\n        $this->sum',
         'Constructors cannot take writable reference parameters'),
        ('view: $shared, observer: $observer, unique: $unique,',
         'view: $shared, observer: $observer, unique: new ConstructorBorrowPayload(1),',
         'Reference argument requires stable variable storage'),
    ],
    'owner_formation': [
        ('function borrow_declared_owner(',
         'function mismatched_payload(shared<OwnerModel\\OtherPayload> $other): int { return borrow_declared_owner($other); }\n'
         'function borrow_declared_owner(',
         'Reference argument requires exact storage type'),
        ('function read_imported_unique(',
         'function invalid_root_alias(): void { $other shared<\\ImportedPayload>; }\n'
         'function read_imported_unique(',
         'Shared type requires one struct payload: shared<\\ImportedPayload>'),
        ('function check_implicit_cleanup_visibility(): int {',
         'function reject_private_keyed_call(): void { $record PrivateDataConstructor = {n: 8}; }\n'
         'function check_implicit_cleanup_visibility(): int {',
         'Cannot call private constructor OwnerModel\\PrivateDataConstructor::__construct'),
        ('function check_guarded_owner_reference(): int {',
         'function read_invalidated_guard(?ProtectedClass $slot): int {\n'
         '    if ($slot instanceof ImplicitClassChild) { clear_guarded_base($slot); return $slot->specific; }\n'
         '    return 0;\n}\nfunction check_guarded_owner_reference(): int {',
         'Unknown field OwnerModel\\ProtectedClass.specific'),
        ('function check_guarded_owner_reference(): int {',
         'function read_aliased_guard(?ProtectedClass $input): int {\n'
         '    $slot ?ProtectedClass = $input;\n'
         '    $alias =& $slot;\n'
         '    if ($slot instanceof ImplicitClassChild) { return read_and_clear_guarded_owner($slot, $slot); }\n'
         '    return 0;\n}\nfunction check_guarded_owner_reference(): int {',
         'Unsupported explicit conversion from ?OwnerModel\\ProtectedClass to OwnerModel\\ImplicitClassChild'),
        ('function check_weak_match(): int {',
         'function mismatched_weak_arms(weak<ProtectedClass> $wide, weak<ImplicitClassChild> $narrow): void {\n'
         '    $selected = match (1) { 1 => $wide, default => $narrow };\n'
         '}\nfunction check_weak_match(): int {',
         'Match result types must be identical'),
    ],
    'owner_capture_lifetime': [
        ('$record->n += 2;', '$record->n = 10;', 'Yield slice supports locals, writes, conditionals, loops, yields, echo, calls, try/finally, throw and bare return only'),
        ('$slot->n *= 2;', '$slot->n *= frame_unique_consume(move($slot));',
         'Compound RHS may invalidate'),
        ('$other = move($owner);', '$other = $owner;', 'Cannot copy a local of type unique<LocalCursorOwner>'),
        ('function frame_owner_views():',
         'function fail_empty_frame_owner(): Iterator<FrameOwner> { $early FrameOwner; yield $early; }\n'
         'function frame_owner_views():', 'Required owner local may be uninitialized: early'),
        ('function() use (&$source): void { $moved = move($source); }',
         'function() use ($source): void { $moved = move($source); }', 'Cannot copy a local of type unique<CapturedOwner>'),
        ('return fn() => lock($watch) !== null;',
         'return function() use (&$watch): bool { return lock($watch) !== null; };',
         'Owned callable cannot erase a borrowed environment'),
        ('$moved = $take(move($unique));', '$moved = copy_handle(move($unique));',
         'Generic argument must satisfy Copyable: unique<CapturedOwner>'),
    ],
    'carrier_value_arguments': [
        ('$result =& $source;', '$result = $source;', 'Reference return must originate in its writable parameter'),
        ('consume_owner(owner: move($owned), later: 2)', 'consume_owner(owner: $owned, later: 2)',
         'Transferring a named unique owner requires move'),
        ('try { return move($selected); }', 'try { return $selected; }',
         'Transferring a named unique owner requires move'),
        ('$target = move($source);', '$target = $source;',
         'Transferring a named unique owner requires move'),
        ('function counted_unique(int &$calls):', 'function counted_unique(int &$calls, unique<PresenceProbe> $value = null):',
         'Unsupported explicit conversion from null_t to unique<PresenceProbe>'),
        ('function empty_shared_default(?ArgumentRecord $owner = null)', 'function empty_shared_default(ArgumentRecord $owner = null)',
         'Required object cannot be null'),
        ('$absent = choose_owner(true, $calls) ? $empty : $derived;',
         '$absent = choose_owner(true, $calls) ? weak(new WeakWriteRecord()) : $derived;',
         'Weak selection requires matching handles or a supplied base or interface type'),
    ],
    'scalar_field_writes': [
        ('$one->count += delta();', '$one->count += reset_owner($one);', 'Compound RHS may invalidate'),
        ('$one->count ??= delta();', '$one->count ??= reset_owner($one);', 'Compound RHS may invalidate'),
        ('$unique->n += delta();', '$unique->n += replace_unique($unique);', 'Compound RHS may invalidate'),
        ('$value->n /= zero_rhs();', '$value->n /= consume_unique(move($value));', 'Compound RHS may invalidate'),
        ('$unique_text->label .= text_suffix();', '$unique_text->label .= replace_unique_text($unique_text);',
         'Compound RHS may invalidate'),
    ],
    'record_field_reads': [('lock($watch)->reading', '$watch->reading', 'Member reads are not supported')],
    'integer_control': [
        ('case UNSIGNED_ZERO:', 'case 0:', 'Switch label type must equal subject type'),
        ('SIGNED_ZERO =>', '0 =>', 'Match label type must equal subject type'),
    ],
    'numeric_payloads': [
        ('$small **= $count;', '$small **= 2.0;', 'Unsupported compound operands'),
        ('$small **= $count;', '$small %= 2.0;', 'Unsupported compound operands'),
    ],
    'floating_boolean': [
        ('$value += $delta;', '$value &= $delta;', 'Unsupported compound operands'),
        ('++$calls;\n    return $value;', '++$calls;\n    return $value + true;', 'Unsupported binary operands'),
    ],
    'integer_enums': [
        ('Compact::High => Compact::Zero', 'Peer::High => Compact::Zero',
         'Match label type must equal subject type'),
        ('function require_compact(Compact $value): Compact {\n    return $value;',
         'function require_compact(Compact $value): Compact {\n    return enum_value($value);', 'conversion'),
        ('return $value === Compact::Zero;', 'return $value === Peer::Zero;', 'Unsupported binary operands'),
    ],
    'scalar_payload_enums': [
        ('Reading::Idle, Reading::Discarded => 0', 'PeerReading::Idle, Reading::Discarded => 0',
         'Match case must belong to Reading'),
        ('$sample = Reading::Idle;', '$sample = Reading::Sample(1);', 'Incorrect payload arguments for Reading::Sample'),
    ],
    'null_presence': [
        ('return (null)$value;', 'return (null)1;', 'conversion'),
        ('return $value == null;', 'return $value == false;', 'Unsupported binary operands'),
        ('    if ($present) { return false; }', '    $inferred = null;\n    if ($present) { return false; }', 'infer'),
    ],
    'void_never': [
        ('return step_void($value);', '$bad = step_void($value); return;', 'Void call cannot be used as a value'),
        ('$value += 3;\n    return;', '$value += 3;\n    return null;', 'Void function cannot return a value'),
        ('function require_stop(): int {\n    stop_now();', 'function require_stop(): int {\n    return stop_now();',
         'Use a never call as a standalone statement'),
    ],
    'owned_strings': [
        ('$target .= $target;', '$target .= 1;', 'Unsupported compound operands'),
    ],
}
REJECTED_OWNER_CAPABILITIES = [
    ('function check_strong_presence_operations(): int {',
     'function reject_weak_probe(weak<PresenceLifetime> $watch): bool { return isset($watch); }\n'
     'function check_strong_presence_operations(): int {',
     'This isset slice requires a carrier or owned callable'),
    ('function check_strong_presence_operations(): int {',
     'function reject_owner_empty(shared<PresenceLifetime> $owner): bool { return empty($owner); }\n'
     'function check_strong_presence_operations(): int {',
     'empty requires a string or collection'),
    ('function check_strong_presence_operations(): int {',
     'function reject_weak_condition(weak<PresenceLifetime> $watch): bool { return !$watch; }\n'
     'function check_strong_presence_operations(): int {',
     'Unsupported condition type: weak<PresenceLifetime>'),
    ('relay_closed_view(new ConcreteViewRelay(), $right)',
     'relay_closed_view(new ConcreteViewRelay(), new ViewRoot())',
     'Argument must belong to ViewLeft|ViewRight'),
    ('function read_closed_view(ViewLeft|ViewRight $value): int {',
     'function replace_closed_field(ClosedViewSlot $slot, ViewLeft $value): void { $slot->value = $value; }\n'
     'function read_closed_view(ViewLeft|ViewRight $value): int {',
     'Cannot modify readonly property'),
    ('$value->n = 6;', '$value = new ViewRight();',
     'statically satisfy'),
]
REJECTED_CONSTANTS = [
    ('1 / 0', 'Division by zero in integer constant'),
    ('9223372036854775807 + 1', 'Integer constant out of range'),
    ('(-9223372036854775807 - 1) % -1', 'Integer constant out of range'),
    ('1 << 2', 'Unsupported integer constant expression'),
]
LLVM_SUPPORT = {
    'generator_finally': ('errors.cpp', 'owners.cpp'),
    'global_writes': ('errors.cpp', 'boxed.cpp'),
    'required_owner_initialization': ('owners.cpp', 'errors.cpp'),
    'carrier_value_arguments': ('owners.cpp', 'errors.cpp', 'boxed.cpp'),
    'record_references': ('owners.cpp', 'errors.cpp'),
    'async_delivery': ('owners.cpp', 'errors.cpp', 'tasks.cpp', 'boxed.cpp', 'packs.cpp', 'hashes.cpp'),
    'managed_field_writes': ('owners.cpp', 'errors.cpp', 'tasks.cpp'),
    'owner_capture_lifetime': ('owners.cpp', 'errors.cpp'),
    'owner_construction': ('owners.cpp', 'errors.cpp'),
    'owner_formation': ('owners.cpp', 'errors.cpp'),
    'owner_collection_storage': ('owners.cpp', 'errors.cpp', 'hashes.cpp', 'packs.cpp'),
    'scalar_field_writes': ('owners.cpp', 'errors.cpp', 'packs.cpp', 'boxed.cpp'),
    'record_field_reads': ('owners.cpp', 'boxed.cpp'),
    'numeric_payloads': ('errors.cpp', 'boxed.cpp'),
    'generalized_results': ('errors.cpp', 'owners.cpp', 'boxed.cpp', 'packs.cpp'),
    'nullable_results': ('errors.cpp', 'owners.cpp', 'boxed.cpp'),
    'value_storage': ('errors.cpp', 'owners.cpp', 'boxed.cpp', 'packs.cpp'),
    'value_construction': ('errors.cpp', 'owners.cpp', 'hashes.cpp', 'packs.cpp'),
    'value_copy': ('errors.cpp', 'owners.cpp', 'boxed.cpp', 'packs.cpp'),
    'value_move': ('errors.cpp', 'owners.cpp', 'boxed.cpp', 'packs.cpp', 'hashes.cpp'),
    'floating_boolean': ('owners.cpp',),
    'integer_enums': ('errors.cpp',),
    'scalar_payload_enums': ('errors.cpp',),
    'inline_structs': ('errors.cpp', 'owners.cpp', 'boxed.cpp'),
    'scalar_local_writes': ('errors.cpp',),
    'void_never': ('errors.cpp', 'owners.cpp'),
    'owned_strings': ('errors.cpp', 'boxed.cpp'),
}


def run(command, **options):
    return subprocess.run(command, cwd=ROOT, env=ENV, timeout=30, **options)


def lower(php, mode, manifest, output, **options):
    return run([php, 'compiler/tools/lowered_ir.php', mode, manifest, output], **options)


def verify_return_contract(mode, units):
    authored = '\n'.join(unit.read_text() for unit in units if unit.name in (
        'main.cpp', 'provider.cpp', 'main.ll', 'provider.ll'))
    if mode == 'cpp':
        assert '[[noreturn]] void fn_stop_now();' in authored
        assert '[[noreturn]] void fn_stop_now() {' in authored
        assert '[[noreturn]] void fn_step_void' not in authored
    else:
        assert 'declare void @fn_stop_now() noreturn' in authored
        assert 'define void @fn_stop_now() noreturn' in authored
        assert 'call void @fn_stop_now()\n  unreachable' in authored
        assert 'define void @fn_step_void(ptr %p0) {' in authored


def execute_backend(args, mode, output, clang):
    if mode == 'cpp':
        units = sorted(output.rglob('*.cpp'))
    else:
        units = sorted(output.rglob('*.ll'))
        for unit in units:
            run([args.opt, '-passes=verify', '-disable-output', unit], check=True)
        units += sorted(output.rglob('*.cpp'))
        helpers = ('entry.cpp', 'cleanup.cpp', *LLVM_SUPPORT.get(args.fixture, ()))
        if args.fixture in ('generator_finally', 'global_writes', 'nullable_results', 'generalized_results', 'record_references', 'async_delivery', 'value_storage', 'value_construction', 'value_copy', 'value_move', 'scalar_field_writes', 'owner_collection_storage', 'carrier_value_arguments', 'owner_capture_lifetime', 'owner_construction'):
            # Compile shared runtime headers once. Separate helper units exceeded 3 s in isolation on dev002.
            support = output / 'owner_support.cpp'
            support.write_text(''.join(f'#include "{NATIVE / helper}"\n' for helper in helpers))
            units.append(support)
        else:
            units += [NATIVE / helper for helper in helpers]
    if args.fixture == 'nullable_results':
        # The internal function passes a split value. Only the native call wraps it.
        main = next(unit for unit in units if unit.name == ('main.cpp' if mode == 'cpp' else 'main.ll')).read_text()
        if mode == 'cpp':
            assert 'ir_nullable_int64 fn_span_limit(ir_nullable_int64 ' in main
            boundary = main
        else:
            assert 'declare %ir_nullable_int64 @fn_span_limit(%ir_nullable_int64 ' in main
            boundary = next(unit for unit in units if unit.name == 'runtime_bindings.cpp').read_text()
        assert any('::strspn(' in line and 'scpp::nullable_int64(' in line for line in boundary.splitlines())
    if args.fixture == 'record_references':
        # The two borrows alias, while the value argument has its own caller snapshot.
        main = next(unit for unit in units if unit.name == ('main.cpp' if mode == 'cpp' else 'main.ll')).read_text()
        if mode == 'cpp':
            assert 'void fn_operations(r_Plain& p0);' in main
            call = re.search(r'fn_aliases\((s\d+), (s\d+), (s\d+)\)', main)
        else:
            assert 'declare void @fn_operations(ptr %p0)' in main
            call = re.search(r'@fn_aliases\(ptr %(s\d+), ptr %(s\d+), ptr %(s\d+)\)', main)
        assert call and call[1] == call[2] != call[3], mode
    if args.fixture == 'scalar_field_writes' and mode == 'llvm':
        # Only the defining unit owns nullable text construction and shutdown.
        provider = next(unit for unit in units if unit.name == 'provider.ll').read_text()
        main = next(unit for unit in units if unit.name == 'main.ll').read_text()
        starts = re.findall(r'call void @scpp_nullable_string_init\(ptr @(\w+)\)', provider)
        drops = re.findall(r'call void @scpp_nullable_string_drop\(ptr @(\w+)\)', provider)
        assert len(set(starts)) == len(starts) == 4 and starts[::-1] == drops
        assert '@llvm.global_ctors' in provider and '@llvm.global_dtors' in provider
        assert 'call void @scpp_nullable_string_drop(ptr @' not in main
    if args.fixture == 'void_never':
        verify_return_contract(mode, units)
    if args.fixture == 'numeric_payloads':
        # Each checked result becomes a scalar before its sibling may run.
        cpp = mode == 'cpp'
        authored = next(unit for unit in units if unit.name == ('main.cpp' if cpp else 'main.ll')).read_text()
        start = 'fn_checked_pair() {' if cpp else 'define i64 @fn_checked_pair('
        pair = authored.split(start, 1)[1].split('\n}', 1)[0]
        read = '.value()' if cpp else '@scpp_result_payload('
        left, right = pair.split('fn_result_right(', 1)
        assert left.count(read) == right.count(read) == 1, pair
        assert (' != ' if cpp else 'icmp ne i64') in right, pair
        assert not any(token in pair for token in ('checked_ref(', 'has_value(', '@scpp_runtime_function_call_')), pair
        # Split alternatives already carry both words. Compare them directly.
        start = 'int64_t fn_split_equal([[maybe_unused]]' if cpp else 'define i64 @fn_split_equal('
        split = authored.split(start, 1)[1].split('\n}', 1)[0]
        assert (' == ' if cpp else 'icmp eq i64') in split, split
        assert not any(token in split for token in ('has_value(', 'left_present', '@scpp_runtime_function_call_')), split
        if not cpp:
            for name, predicate in (('plain_less', 'olt'), ('mixed_equal', 'oeq'), ('reversed_equal', 'oeq'),
                                    ('checked_order', 'oge')):
                body = authored.split(f'define i64 @fn_{name}(', 1)[1].split('\n}', 1)[0]
                assert body.count('sitofp i64') == 1 and f'fcmp {predicate} double' in body, body
                assert '@scpp_runtime_function_call_' not in body, body
                assert body.count('@scpp_carrier_checked(') == int(name == 'checked_order'), body
            assert all(f'fcmp {op} double' in authored for op in ('oeq', 'une', 'olt', 'ole', 'ogt', 'oge'))
            # The only adapters in these probes are the underlying arithmetic operations.
            for name in ('add_pair', 'div_pair', 'compound', 'cast_int', 'cast_bool', 'cast_optional', 'cast_result',
                         'declare_value', 'argument', 'as_return', 'proven_float', 'promote_short', 'sentinel_float',
                         'projected_float', 'store_float'):
                result = 'void' if name == 'compound' else 'i64'
                body = authored.split(f'define {result} @fn_{name}(', 1)[1].split('\n}', 1)[0]
                arithmetic = name in ('add_pair', 'div_pair', 'compound')
                assert body.count('@scpp_runtime_function_call_') == int(arithmetic), body
                assert 'sitofp i64' in body, body
                assert body.count('@scpp_carrier_checked(') == int(name in ('cast_optional', 'projected_float')), body
                assert body.count('@scpp_result_payload(') == int(name == 'cast_result'), body
    if args.fixture == 'owned_strings' and mode == 'llvm':
        slot = 'g_owned_banner'
        owner = next(unit for unit in units if unit.name == 'provider.ll').read_text()
        reader = next(unit for unit in units if unit.name == 'main.ll').read_text()
        assert f'@{slot} = global [3 x i64]' in owner and f'@{slot} = external global [3 x i64]' in reader
        assert f'call void @scpp_string_bytes(ptr @{slot},' in owner and '@llvm.global_ctors' in owner
        assert f'call void @scpp_string_drop(ptr @{slot})' in owner and '@llvm.global_dtors' in owner
        result = owner.split('define void @fn_combine_call_text(', 1)[1].split('\n}', 1)[0]
        borrowed = owner.split('define void @fn_copy_borrowed_text(', 1)[1].split('\n}', 1)[0]
        assert 'call void @scpp_string_move_construct(ptr %result,' in result
        assert '@scpp_string_copy(ptr %result,' not in result
        assert '@scpp_string_copy(ptr %result, ptr %p0)' in borrowed
    if args.fixture == 'owner_capture_lifetime' and mode == 'llvm':
        # The named adapter must release its temporary weak reference on return.
        authored = next(unit for unit in units if unit.name == 'main.ll').read_text()
        adapters = re.findall(r'define ptr @fn_Q_named_[^\n]+\n(.*?)\n}', authored, re.DOTALL)
        matching = [body for body in adapters if 'call ptr @fn_echo_observer(' in body]
        assert len(matching) == 1, matching
        assert 'call void @scpp_owner_drop_weak(' in matching[0], matching[0]
    if args.fixture == 'integer_enums':
        # Membership and name lookup each use one body per C++ unit, or one LLVM adapter across the bundle.
        switches = {unit.name: sum('switch (value)' in line and 'case 4294967295LL:' in line
                                   for line in unit.read_text().splitlines())
                    for unit in units if unit.suffix == '.cpp'}
        if mode == 'cpp':
            assert switches['main.cpp'] == switches['provider.cpp'] == 2, switches
        else:
            assert sum(switches.values()) == 2, switches
    executable = output / 'app'
    if args.fixture == 'value_storage' and platform.system() == 'Linux' and platform.machine() == 'x86_64':
        # The Linux x86-64 ABI exports operator new(size_t) as _Znwm.
        units.append(FIXTURES / 'nullable_string_borrow.cpp')
        clang = [*clang, '-Wl,--wrap=main,--wrap=_Znwm']
        if mode == 'cpp':
            clang.append('-DSCPP_TEST_CPP')
    if args.fixture == 'generator_finally':
        # Observe std::terminate directly. Waiting for two OS core dumps took up to
        # 1.56 s per process and pushed the isolated test above three seconds.
        monitor = output / 'terminate.cpp'
        monitor.write_text('#include <cstdlib>\n#include <exception>\n'
                           'static auto previous = std::set_terminate([] { std::_Exit(86); });\n')
        units.append(monitor)
    run([*clang, *units, args.archive, '-o', executable], check=True)
    result = run([executable], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, SUCCESS_OUTPUT.get(args.fixture, b''), b''), (mode, result)
    if args.fixture == 'generator_finally':
        # The same exception is catchable during advance and fatal during abandonment.
        fatal = subprocess.run([executable, 'abandon', 'throw'], cwd=output, capture_output=True, timeout=10)
        assert fatal.returncode == 86, (mode, fatal)
    for argc, stdout, message in RUNTIME_FAILURES.get(args.fixture, ()):
        failure = run([executable, *(['arg'] * argc)], capture_output=True)
        assert (failure.returncode, failure.stdout, failure.stderr) == (1, stdout, message), (mode, failure)


def verify_owner_fast_paths(args, work, clang):
    # Share both native objects across the optimized and archive-only probes.
    for source in (FIXTURES / 'owner_fast_paths.cpp', NATIVE / 'owners.cpp'):
        run([*clang, '-c', source, '-o', work / (source.stem + '.o')], check=True)
    emitted = run([args.php, FIXTURES / 'owner_visibility.php'], check=True, capture_output=True)
    for abi, source in enumerate(json.loads(emitted.stdout)):
        verify_owner_bridge(args, work, clang, source, bool(abi))


def verify_owner_bridge(args, work, clang, source, abi):
    operations = ('lock', 'retain_weak', 'take', 'drop_weak', 'replace_weak', 'replace_shared')
    for name in operations:
        arguments = 'ptr %slot' + (', ptr %next' if name.startswith('replace_') else '')
        returns = name in ('lock', 'retain_weak', 'take')
        result = 'ptr' if returns else 'void'
        source += f'\ndefine {result} @probe_{name}({arguments}) {{\n'
        source += ('  %value = ' if returns else '  ') + f'call {result} @scpp_owner_{name}({arguments})\n'
        source += ('  ret ptr %value' if returns else '  ret void') + '\n}\n'
    bridge = work / 'probe.ll'
    bridge.write_text(source)
    optimized = work / 'probe.opt.ll'
    run([args.opt, '-O2', '-S', bridge, '-o', optimized], check=True)
    bodies = optimized.read_text()
    for name in operations:
        assert (f'@scpp_owner_{name}(' in bodies) == abi, name
    exe = work / 'owner_probe'
    run([*clang, optimized, work / 'owner_fast_paths.o', work / 'owners.o',
         args.archive, '-o', exe], check=True)
    run([exe], check=True)
    if platform.system() == 'Linux' and platform.machine() == 'x86_64':
        for count in (1, 2):
            assert run([exe, *(['overflow'] * count)]).returncode == 86


def verify(args, work):
    source = work / 'main.phs'
    shutil.copyfile(FIXTURES / f'{args.fixture}.phs', source)
    sources = [source.name]
    provider = FIXTURES / f'{args.fixture}_provider.phs'
    if provider.exists():
        shutil.copyfile(provider, work / 'provider.phs')
        sources.append('provider.phs')
    if args.fixture in ('global_writes', 'generator_finally'):
        for bridge in (f'{args.fixture}_cpp.cpp', f'{args.fixture}_js.js'):
            shutil.copyfile(FIXTURES / bridge, work / bridge)
            sources.append(bridge)
    if args.fixture == 'record_references':
        for bridge in ('record_references_cpp.cpp', 'record_references_js.js', 'record_references_cleanup.phs'):
            shutil.copyfile(FIXTURES / bridge, work / bridge)
            sources.append(bridge)
    if args.fixture == 'async_delivery':
        for bridge in ('async_delivery_cpp.cpp', 'async_delivery_js.js', 'async_delivery_python.py'):
            shutil.copyfile(FIXTURES / bridge, work / bridge)
            sources.append(bridge)
    if args.fixture == 'numeric_payloads':
        shutil.copyfile(FIXTURES / 'numeric_payloads_python.py', work / 'remainder.py')
        sources.append('remainder.py')
    if args.fixture == 'owner_formation':
        for bridge in ('owner_formation_cpp.cpp', 'owner_formation_js.js', 'owner_formation_python.py'):
            shutil.copyfile(FIXTURES / bridge, work / bridge)
            sources.append(bridge)
    if args.fixture == 'inline_structs':
        for defaults in ('inline_structs_cpp_defaults.cpp', 'inline_structs_js_defaults.js'):
            shutil.copyfile(FIXTURES / defaults, work / defaults)
            sources.append(defaults)
    if args.fixture == 'owned_strings':
        for append in ('owned_strings_append.cpp', 'owned_strings_js_append.js'):
            shutil.copyfile(FIXTURES / append, work / append)
            sources.append(append)
    manifest = work / 'module.json'
    module = {
        'entry': source.name,
        'sources': sources,
    }
    if args.fixture != 'owner_formation':
        module['dependencies'] = {'runtime': {'modules': ['numeric']}}
    if args.fixture in ('owned_strings', 'value_copy', 'value_move'):
        module['general_api'] = True
    manifest.write_text(json.dumps(module))
    clang = [args.clang, '-O0', '-std=c++23', '-stdlib=libc++',
             '-I', ROOT / 'runtime/generated/public']
    modes = ('cpp', 'llvm')
    for mode in modes:
        lower(args.php, mode, manifest, work / mode, check=True, stdout=subprocess.PIPE)
    # Lowering shares the manifest cache. Native builds have independent outputs.
    admission = args.fixture == 'carrier_value_arguments'
    owner_probe = args.fixture == 'owner_capture_lifetime'
    with ThreadPoolExecutor(max_workers=len(modes) + int(admission or owner_probe)) as pool:
        checks = [pool.submit(execute_backend, args, mode, work / mode, clang) for mode in modes]
        if owner_probe:
            checks.append(pool.submit(verify_owner_fast_paths, args, work, clang))
        if admission:
            checks.append(pool.submit(run, [args.php, FIXTURES / 'carrier_admission.php'], check=True))
        for check in checks:
            check.result()
    if args.fixture in ('generator_finally', 'integer_enums', 'scalar_payload_enums', 'inline_structs', 'owned_strings', 'value_storage', 'record_references'):
        run([args.php, FIXTURES / f'{args.fixture}_incremental.php', work], check=True)
    if cases := REJECTED_SOURCE.get(args.fixture):
        authored = source.read_text()
        groups = [(case,) for case in cases] if args.fixture in (
            'global_writes', 'numeric_payloads', 'scalar_field_writes', 'carrier_value_arguments', 'owner_capture_lifetime', 'managed_field_writes', 'async_delivery') else [cases]
        if args.fixture == 'owner_construction':
            # Type resolution must finish before override compatibility is checked.
            groups = [list(group) for _, group in groupby(cases, key=lambda case: case[0])]
        if args.fixture == 'carrier_value_arguments':
            groups.append(REJECTED_OWNER_CAPABILITIES)
        if args.fixture == 'owner_formation':
            # Demand the factory body before checking its allocation.
            groups.append([('$shared = new ImportedPayload();',
                            'class PrivateFactoryCleanup {\n'
                            '    private function __construct() {}\n'
                            '    private function __destruct() {}\n'
                            '    public static function make(): PrivateFactoryCleanup { return new PrivateFactoryCleanup(); }\n'
                            '}\n$invalid = PrivateFactoryCleanup::make();\n$shared = new ImportedPayload();',
                            'Inaccessible destructor: PrivateFactoryCleanup')])
        for group in groups:
            edited = authored
            for old, new, _ in group:
                assert old in edited, old
                edited = edited.replace(old, new)
            source.write_text(edited)
            rejected = lower(args.php, 'cpp', manifest, work / 'invalid', capture_output=True, text=True)
            assert rejected.returncode == 1, rejected
            for _, _, message in group:
                assert message in rejected.stderr, rejected.stderr
    if args.fixture == 'integer_control':
        for expression, message in REJECTED_CONSTANTS:
            source.write_text(f'const int INVALID = {expression};\nreturn 0;\n')
            rejected = lower(args.php, 'cpp', manifest, work / 'invalid', capture_output=True, text=True)
            assert rejected.returncode == 1 and message in rejected.stderr, (expression, rejected)

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('fixture', choices=['generator_finally', 'global_writes', 'integer_control', 'integer_enums', 'floating_boolean', 'null_presence', 'void_never',
                                            'scalar_local_writes', 'scalar_payload_enums', 'inline_structs', 'owned_strings',
                                            'numeric_payloads', 'nullable_results', 'generalized_results', 'record_references', 'async_delivery', 'value_storage', 'value_construction', 'value_copy', 'value_move', 'record_field_reads', 'scalar_field_writes', 'managed_field_writes',
                                            'carrier_value_arguments', 'owner_construction', 'owner_formation', 'owner_collection_storage',
                                            'owner_capture_lifetime', 'required_owner_initialization'])
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--opt', default='opt-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    with tempfile.TemporaryDirectory(prefix='scpp-capabilities-') as tmp:
        verify(parser.parse_args(), Path(tmp))
