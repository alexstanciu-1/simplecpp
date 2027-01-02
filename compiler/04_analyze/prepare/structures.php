<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One selection's duplicate labels. The subject's dispatch uses only one of these sets.
 * Stage 3. Reuse duplicate checks for concrete and symbolic switch subjects.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::DIAGNOSTICS)]
#[MigrationPending('M10')]
final class seen_case_labels
{
	/** @var array<int,bool> */
	private array $integers /** array<int64,bool> */ = [];
	/** @var array<string,bool> */
	private array $names /** array<string,bool> */ = [];

	public function add_integer(int $value /** int64 */): bool
	{
		if (isset($this->integers[$value])) return false;
		$this->integers[$value] = true;
		return true;
	}

	public function has_string(string $value): bool
	{
		return isset($this->names[':' . $value]);
	}

	public function add_string(string $value): bool
	{
		// PHP coerces decimal array keys to integers. A fixed prefix preserves arbitrary bytes.
		$key = ':' . $value;
		if (isset($this->names[$key])) return false;
		$this->names[$key] = true;
		return true;
	}
}

/**
 * Facts common to the normal successors of a selection. The first reachable edge can have no witnesses.
 * The join borrows take occurrences from the current body and expires at the selection boundary.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M10')]
final class flow_join
{
	/** PROPERTIES */
	/** @var array<int,unavailable_storage|ast_take_expression> */
	public private(set) array $unavailable /** array<int,unavailable_storage|ast_take_expression> */ = [];
	/** @var array<int,bool> */
	public private(set) array $ready /** array<int,bool> */ = [];
	/** @var array<int,ast_take_expression> */
	public private(set) array $status /** array<int,ast_take_expression> */ = [];
	/** @var array<string,int>|null */
	public private(set) ?array $initialization /** array<string,int> */ = null;
	private bool $reached = false;

	/** METHODS */
	/**
	 * Include one reachable edge, using the same predecessor set for every fact.
	 * @param array<int,unavailable_storage|ast_take_expression> $unavailable
	 * @param array<int,bool> $ready
	 * @param array<int,ast_take_expression> $status
	 * @param array<string,int>|null $initialization
	 */
	public function include_path(array $unavailable /** array<int,unavailable_storage|ast_take_expression> */,
		array $ready /** array<int,bool> */, array $status /** array<int,ast_take_expression> */,
		?array $initialization /** array<string,int> */ = null): void
	{
		$this->unavailable = self::join_storage($this->unavailable, $unavailable);
		$this->ready = $this->reached ? array_intersect_key($this->ready, $ready) : $ready;
		$this->status = $this->reached ? self::common_status($this->status, $status) : $status;
		if ($initialization !== null) {
			$this->initialization = self::join_initialization($this->initialization, $initialization);
		}
		$this->reached = true;
	}

	/** STATIC METHODS */
	/**
	 * A status can restore a payload only when every path names the same take occurrence.
	 * @param array<int,ast_take_expression> $a
	 * @param array<int,ast_take_expression> $b
	 * @return array<int,ast_take_expression>
	 */
	public static function common_status(array $a /** array<int,ast_take_expression> */,
		array $b /** array<int,ast_take_expression> */): array /** array<int,ast_take_expression> */
	{
		foreach ($a as $id => $take) {
			if (($b[$id] ?? null) !== $take) unset($a[$id]);
		}
		return $a;
	}

	/**
	 * Distinct takes can consume the same source. Neither status alone can then restore it.
	 * @param array<int,unavailable_storage|ast_take_expression> $a
	 * @param array<int,unavailable_storage|ast_take_expression> $b
	 * @return array<int,unavailable_storage|ast_take_expression>
	 */
	public static function join_storage(array $a /** array<int,unavailable_storage|ast_take_expression> */,
		array $b /** array<int,unavailable_storage|ast_take_expression> */): array /** array<int,unavailable_storage|ast_take_expression> */
	{
		foreach (array_intersect_key($a, $b) as $id => $cause) {
			if ($cause !== $b[$id]) $a[$id] = unavailable_storage::consumed;
		}
		return $a + $b;
	}

	/**
	 * Keep definite constructor states only where all paths agree.
	 * @param array<string,int>|null $joined
	 * @param array<string,int> $incoming
	 * @return array<string,int>
	 */
	public static function join_initialization(?array $joined /** array<string,int> */,
		array $incoming /** array<string,int> */): array /** array<string,int> */
	{
		if ($joined === null) return $incoming;
		foreach ($incoming as $name => $state) {
			if ($joined[$name] !== $state) $joined[$name] = 2;
		}
		return $joined;
	}
}

/**
 * Transient possible block exits; e.g. if (flag) break; yields fallthrough | breaks. Native uint8 flags.
 * Stage 3. Share reachability joins across concrete and symbolic statements.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::EVALUATION)]
#[MigrationPending('M10')]
final class statement_completion
{
	public const int fallthrough /** uint8 */ = 1;
	public const int returns /** uint8 */ = 2;
	public const int breaks /** uint8 */ = 4;
	public const int continues /** uint8 */ = 8;
	public const int loop_transfers /** uint8 */ = self::breaks | self::continues;
	public const int numbered /** uint8 */ = 32; // Protected-region exit with a nonlocal destination.
	public const int throws /** uint8 */ = 16;
}

/**
 * Records whether an entry return is proven to fit native int or needs a runtime range check.
 *
 * Entry return:
 * ```text
 * return 8;
 * ```
 * A constant inside the target range selects proven; an unknown value requires checked conversion.
 * Stage 3. Preserve the proof distinction when lowering entry returns.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONVERSIONS)]
#[MigrationPending('M11')]
enum exit_conversion: int /** uint8 */ {
	case proven = value_conversion::integer_proven;
	case checked = value_conversion::integer_checked;
}

/**
 * Signed target exit range, supplied by native target facts rather than the PHP host.
 *
 * Target facts:
 * ```text
 * new entry_target(31)
 * ```
 * This describes a signed native int with 31 value bits, regardless of the PHP host integer width.
 * Stage 3. Use the same target bounds for constant proofs and checked returns.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONVERSIONS)]
#[MigrationPending('M11')]
final class entry_target
{
	/** Signed value bits, 15..63. */
	public private(set) int $digits /** uint8 */;
	public private(set) int $minimum /** int64 */;
	public private(set) int $maximum /** int64 */;

	/**
	 * Bound the target to integer widths representable by this compiler's int64 model.
	 *
	 * $digits: 15..63.
	 */
	public function __construct(int $digits /** uint8 */)
	{
		if (($digits < 15) || ($digits > 63)) {
			throw new \InvalidArgumentException('Unsupported native int width');
		}
		$this->digits = $digits;
		$this->maximum = $digits === 63 ? \PHP_INT_MAX : (1 << $digits) - 1;
		$this->minimum = -$this->maximum - 1;
	}

	public function contains(int $value /** int64 */): bool
	{
		return ($value >= $this->minimum) && ($value <= $this->maximum);
	}
}

/**
 * Completed entry context, without a second body or function list.
 * Example: return 8; selects this file's private main and the supplied native exit target.
 * The revision check prevents an old handle from observing a later preparation run.
 * Stage 3. Check entry readiness on the owning file before exposing its main body.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class prepared_entry
{
	/** PROPERTIES */
	/** Native shared-owning; retain source syntax for emission. */
	public private(set) ast_file_node $file;
	/** Native shared-owning; immutable target facts. */
	public private(set) entry_target $target;
	private int $revision /** uint32 */;

	/** CONSTRUCTOR */
	public function __construct(ast_file_node $file, entry_target $target)
	{
		$this->revision = $file->prepared_revision();
		$this->file = $file;
		$this->target = $target;
	}

	/** METHODS */
	public function require_prepared(): void
	{
		if ($this->revision !== $this->file->prepared_revision()) {
			throw new \LogicException('Stale entry preparation');
		}
	}

	public function body(): ?ast_function_body
	{
		$this->require_prepared();
		return $this->file->main()?->prepared_body($this->target);
	}
}

/**
 * Completed compilation inventory and selected entry; facts remain exclusively on its AST nodes.
 * Example: main calls ping from support; files retains both roots, entry selects main.
 * Stage 3. Keep the selected entry and file inventory aligned with the completed preparation generation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class prepared_program
{
	/** PROPERTIES */
	/**
	 * Retains the graph lifetime for module compilations; null for standalone AST preparation.
	 * Native shared-owning; retain module/source generation when present.
	 */
	public private(set) ?compilation_session $session;
	public private(set) string $entry_path;
	/** @var array<string,ast_file_node> Native shared-owning source retention. */
	public private(set) array $files /** array<string,ast_file_node> */;
	/** Native owning; prepared entry handle. */
	public private(set) prepared_entry $entry;
	/** Native shared-owning; complete usage relations used to plan cross-unit declarations. */
	public private(set) Dependency_Watches $dependencies;
	/** @var int[] Completion identities, not semantic facts. */
	private array $revisions /** array<string,uint32> */;

	/** CONSTRUCTOR */
	/**
	 * Retain the prepared inputs and capture their completion revisions for later validation.
	 *
	 * @param array<string,ast_file_node> $files
	 */
	public function __construct(string $entry_path, array $files /** array<string,ast_file_node> */, prepared_entry $entry,
		?compilation_session $session = null, ?Dependency_Watches $dependencies = null)
	{
		$this->session = $session;
		$this->dependencies = $dependencies ?? $session?->dependency_watches ?? new Dependency_Watches();
		$this->entry_path = $entry_path;
		$this->files = $files;
		$this->entry = $entry;
		$revisions = [];
		foreach ($files as $path => $file) {
			$revisions[$path] = $file->prepared_revision();
		}
		$this->revisions = $revisions;
	}

	/** METHODS */
	/** Reject emission through a handle whose source facts were reset or replaced. */
	public function require_prepared(): void
	{
		if (($this->session !== null) && ((!$this->session->is_current)
			|| ($this->session->prepared_files() !== $this->files) || ($this->session->preparation_work->pending_count() !== 0))) {
			throw new \LogicException('Stale module compilation');
		}
		foreach ($this->files as $path => $file) {
			if ($file->prepared_revision() !== $this->revisions[$path]) {
				throw new \LogicException('Stale program preparation');
			}
		}
		$this->entry->require_prepared();
	}
}

/**
 * Session-lineage preparation work grouped by source key and deduplicated by body identity; no AST copies or facts.
 * Example: two changed symbols enqueue their shared consumer once; failed preparation leaves it pending.
 * Stage 3. Deduplicate pending bodies by identity and acknowledge only successful preparation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
final class preparation_work
{
	/** @var bool[] */
	private array $receiver_contracts /** array<string,bool> */ = [];

	/**
	 * Native non-owning pending bodies grouped by session source key.
	 * @var \SplObjectStorage<ast_function_body,null>[]
	 */
	private array $bodies /** array<string,SplObjectStorage<ast_function_body,null>> */ = [];
	/** Number of attached live bodies; supports reuse reporting without scanning unchanged ASTs. */
	private int $total /** uint32 */ = 0;
	/** @var bool[] Source keys awaiting successful downstream publication; survives body completion and retries. */
	private array $changed_sources /** array<string,bool> */ = [];

	public function has_receiver_contracts(): bool
	{
		return $this->receiver_contracts !== [];
	}

	/**
	 * A changed hidden parameter also changes already emitted callers in other units.
	 *
	 * @param bool[] $contracts
	 * @param ast_file_node[] $files
	 */
	public function publish_receiver_contracts(array $contracts /** array<string,bool> */, array $files /** array<string,ast_file_node> */): void
	{
		if ($this->receiver_contracts == $contracts) return;
		$this->receiver_contracts = $contracts;
		foreach ($files as $key => $_) $this->change_source($key);
	}

	/** Includes declaration-only changes that do not enqueue a body. */
	public function change_source(string $source_key): void
	{
		$this->changed_sources[$source_key] = true;
	}

	/** @return bool[] */
	public function emission_sources(): array /** array<string,bool> */
	{
		return $this->changed_sources;
	}

	/** Only the successful output publisher acknowledges downstream work. */
	public function complete_emission(): void
	{
		$this->changed_sources = [];
	}

	/** Called once when a new body attaches; attachment identity is guarded by the body. */
	public function register(string $source_key, ast_function_body $body): void
	{
		$this->total++;
		$this->enqueue($source_key, $body);
	}

	/** Called once when a replaced/removed body detaches, including bodies that never registered a watch. */
	public function retire(string $source_key, ast_function_body $body): void
	{
		$this->complete($source_key, $body);
		$this->total--;
	}

	public function enqueue(string $source_key, ast_function_body $body): void
	{
		$this->change_source($source_key);
		$this->bodies[$source_key] ??= new \SplObjectStorage();
		$this->bodies[$source_key][$body] = null;
	}

	/** Remove completed/retired work and empty buckets; failures retain their pending membership. */
	public function complete(string $source_key, ast_function_body $body): void
	{
		$bucket = $this->bodies[$source_key] ?? null;
		if ($bucket === null) {
			return;
		}
		$bucket->offsetUnset($body);
		if (count($bucket) === 0) {
			unset($this->bodies[$source_key]);
		}
	}

	/**
	 * Retain the selected bodies in source and enqueue order for the duration of this pass.
	 * @return array<string,list<ast_function_body>>
	 */
	public function pending(): array /** array<string,list<ast_function_body>> */
	{
		$snapshot = [];
		foreach ($this->bodies as $source_key => $bucket) {
			$bodies = [];
			foreach ($bucket as $body) $bodies[] = $body;
			$snapshot[$source_key] = $bodies;
		}
		return $snapshot;
	}

	public function pending_count(): int /** uint32 */
	{
		$count = 0;
		foreach ($this->bodies as $bucket) {
			$count += count($bucket);
		}
		return $count;
	}

	public function body_count(): int /** uint32 */
	{
		return $this->total;
	}
}
