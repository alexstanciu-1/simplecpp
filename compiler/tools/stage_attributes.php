<?php

declare(strict_types=1);
namespace scpp\compiler;

// Development metadata only. The compiler does not load or inspect these attributes.

/** Stage owning this declaration. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Stage
{
	public const string PREPARATION = 'PREPARATION';
	public const string LOWERING = 'LOWERING';
	public const string LLVM_2 = 'LLVM_2';

	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Semantic subject shared across the three stage maps. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Subject
{
	public const string INFRASTRUCTURE = 'INFRASTRUCTURE';
	public const string TYPES = 'TYPES';
	public const string OPERATIONS = 'OPERATIONS';
	public const string GENERICS = 'GENERICS';
	public const string FUNCTIONS = 'FUNCTIONS';
	public const string EXPRESSIONS = 'EXPRESSIONS';
	public const string CONVERSIONS = 'CONVERSIONS';
	public const string DESTINATIONS = 'DESTINATIONS';
	public const string ASSIGNMENTS = 'ASSIGNMENTS';
	public const string STORAGE = 'STORAGE';
	public const string OWNERSHIP = 'OWNERSHIP';
	public const string CALLS = 'CALLS';
	public const string CONTROL = 'CONTROL';
	public const string RETURNS = 'RETURNS';
	public const string EXCEPTIONS = 'EXCEPTIONS';
	public const string COLLECTIONS = 'COLLECTIONS';
	public const string CLOSURES = 'CLOSURES';
	public const string EXECUTION = 'EXECUTION';
	public const string RUNTIME = 'RUNTIME';

	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Destination responsibilities during the migration. */
final class Responsibility
{
	public const string DECLARATIONS = 'DECLARATIONS';
	public const string TYPES = 'TYPES';
	public const string OPERATIONS = 'OPERATIONS';
	public const string CAPABILITIES = 'CAPABILITIES';
	public const string CONVERSIONS = 'CONVERSIONS';
	public const string OWNERSHIP = 'OWNERSHIP';
	public const string BORROWING = 'BORROWING';
	public const string EVALUATION = 'EVALUATION';
	public const string EFFECTS = 'EFFECTS';
	public const string DIAGNOSTICS = 'DIAGNOSTICS';
	public const string INVALIDATION = 'INVALIDATION';
	public const string PHYSICAL_RESOLUTION = 'PHYSICAL_RESOLUTION';
	public const string REPRESENTATIONS = 'REPRESENTATIONS';
	public const string PROVIDERS = 'PROVIDERS';
	public const string DESCRIPTORS = 'DESCRIPTORS';
	public const string SIGNATURES = 'SIGNATURES';
	public const string ARGUMENTS = 'ARGUMENTS';
	public const string STORAGE = 'STORAGE';
	public const string CONSTRUCTION = 'CONSTRUCTION';
	public const string CONTROL_FLOW = 'CONTROL_FLOW';
	public const string LIFETIME = 'LIFETIME';
	public const string CLEANUP = 'CLEANUP';
	public const string RESOURCES = 'RESOURCES';
	public const string LLVM_TYPES = 'LLVM_TYPES';
	public const string LLVM_INSTRUCTIONS = 'LLVM_INSTRUCTIONS';
	public const string LLVM_CONTROL = 'LLVM_CONTROL';
	public const string LLVM_INTRINSICS = 'LLVM_INTRINSICS';
	public const string ABI = 'ABI';
	public const string TARGET = 'TARGET';
	public const string VERIFICATION = 'VERIFICATION';
}

/** Names of the facts exchanged across action boundaries. */
final class Contract
{
	public const string SOURCE = 'SOURCE';
	public const string SEMANTIC_FACTS = 'SEMANTIC_FACTS';
	public const string PHYSICAL_PLAN = 'PHYSICAL_PLAN';
	public const string LOWERED_IR = 'LOWERED_IR';
	public const string LLVM_IR = 'LLVM_IR';
	public const string SEMANTIC_CONVERSION = 'SEMANTIC_CONVERSION';
	public const string SEMANTIC_DESTINATION = 'SEMANTIC_DESTINATION';
	public const string SEMANTIC_CALL = 'SEMANTIC_CALL';
	public const string SEMANTIC_RETURN = 'SEMANTIC_RETURN';
	public const string SEMANTIC_COLLECTION = 'SEMANTIC_COLLECTION';
	public const string SEMANTIC_OPERATION = 'SEMANTIC_OPERATION';
	public const string SEMANTIC_VALUE = 'SEMANTIC_VALUE';
	public const string SEMANTIC_SIGNATURE = 'SEMANTIC_SIGNATURE';
	public const string SEMANTIC_OWNERSHIP = 'SEMANTIC_OWNERSHIP';
	public const string SEMANTIC_CONTROL = 'SEMANTIC_CONTROL';
	public const string SEMANTIC_CLOSURE = 'SEMANTIC_CLOSURE';
	public const string SEMANTIC_TYPE = 'SEMANTIC_TYPE';
	public const string PHYSICAL_CONVERSION = 'PHYSICAL_CONVERSION';
	public const string PHYSICAL_DESTINATION = 'PHYSICAL_DESTINATION';
	public const string PHYSICAL_CALL = 'PHYSICAL_CALL';
	public const string PHYSICAL_RETURN = 'PHYSICAL_RETURN';
	public const string PHYSICAL_COLLECTION = 'PHYSICAL_COLLECTION';
	public const string PHYSICAL_OPERATION = 'PHYSICAL_OPERATION';
	public const string PHYSICAL_VALUE = 'PHYSICAL_VALUE';
	public const string PHYSICAL_SIGNATURE = 'PHYSICAL_SIGNATURE';
	public const string PHYSICAL_OWNERSHIP = 'PHYSICAL_OWNERSHIP';
	public const string PHYSICAL_CONTROL = 'PHYSICAL_CONTROL';
	public const string PHYSICAL_CLOSURE = 'PHYSICAL_CLOSURE';
	public const string PHYSICAL_TYPE = 'PHYSICAL_TYPE';
}

/** Responsibilities assigned to an owner. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Responsibilities
{
	/** @var list<string> */
	public private(set) array $values /** list<string> */;

	/** Keep responsibilities in declaration order. */
	public function __construct(string ...$values)
	{
		$this->values = $values;
	}
}

/** Next migration slice for this owner or an individual method. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class MigrationPending
{
	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Stable action name independent of the current method spelling. */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Action
{
	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Input contract of one action. */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Consumes
{
	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Output contract of one action. */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Produces
{
	/** Retain the source label for development tools. */
	public function __construct(public private(set) string $value)
	{
	}
}

/** Implementation retained until its replacement is wired. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Legacy
{
}
