
/** Canonical published @class@ identity; shared transport uses metadata-selected state admission and runtime bindings. */
final class @class@ extends carrier_type_definition
{
@storage_traits@	private static ?self $instance = null;

	private function __construct()
	{
		parent::__construct(@family@, @payload@::instance());
	}

@encoding@
	public function dispatch_label_type(): type_definition
	{
		return @dispatch_label_type@;
	}

	public function supports_instance_field(): bool
	{
		return @instance_field@;
	}

	public function accepts_empty(): bool
	{
		return @empty@;
	}

	public function supports_coalescing(): bool
	{
		return @coalesce@;
	}
@homogeneous_coalesce@

	public function implicit_extraction(): bool
	{
		return @implicit@;
	}

	public function lower_cpp_extract(string $value): string
	{
		return '(' . $value . ').@access@()';
	}

	public function sentinel_factory(string $state): ?string
	{
		return match ($state) {
@sentinel_cases@
			default => null,
		};
	}

	public function lower_cpp_presence(string $value): string
	{
		return @presence_expression@;
	}
@peer_equality@
	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return '([&]() { const auto &carrier = ' . $value . '; return carrier.@presence@() ? '
			. $this->payload_type->lower_cpp_condition('carrier.@access@()') . ' : @true_presence@; }())';
	}

	public function cpp_type(): string
	{
		return @cpp@;
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return [@header@];
	}

	public static function instance(): self
	{
		return self::$instance ??= new self();
	}
}
