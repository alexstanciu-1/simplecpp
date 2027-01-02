<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../05_backend/lowering/generic_requirements.php';

$requirement = new typed_adapter_requirement('twice', [1], 1, adapter_transport::integer_word);
$other = $requirement->forward([1, 0]);
if (!$other || $other->positions !== [0] || $other->key() === $requirement->key()
	|| $other->forward([1])?->key() !== $requirement->key() || $other->forward([]) !== null)
	throw new \RuntimeException('Inconsistent adapter substitution');
$fixed = Physical_Resolver::call_entry($requirement, 'twice_i8');
$open = Physical_Resolver::call_entry($other, 2);
if ($fixed->route !== physical_route::direct || $fixed->operand()->type !== 'function'
	|| $open->route !== physical_route::supplied || $open->operand()->type !== 'callback'
	|| $open->operand()->name !== 'adapter2') throw new \RuntimeException('Wrong physical call operand');
echo "Direct and supplied call binding passed\n";
