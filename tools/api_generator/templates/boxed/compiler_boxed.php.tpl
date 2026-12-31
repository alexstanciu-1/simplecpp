
/** Published @name@ scalar box and its generated admission and lowering bindings. */
final class type_@name@ extends boxed_type_definition implements subset_source, same_family_map_source, keyed_result_builder@access@, iterable_type, counted_collection_type, appendable_collection_type@literal_interfaces@@transfer@
{
@literal_methods@
@iteration@
@append_method@
	protected function container_output_label(): string { return '@output_label@'; }

	public function supports_box_interpolation(flavor $flavor): bool { return @scalar_interpolation@; }

	protected function bootstraps_null_write(): bool { return @null_bootstrap@; }

	public function mutates_referenced_value(): bool { return @reference_mutation@; }

	public function supports_instance_field(): bool { return @field_admission@; }

	public function supports_static_property(): bool { return false; }

	public function supports_default_static_property(): bool { return @static_default@; }

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $operation === collection_cardinality::count ? type_int64::instance() : type_bool::instance();
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		$method = $operation === collection_cardinality::count ? '@count_method@' : '@empty_method@';
		return '(' . $receiver . ').' . $method . '()';
	}

	/** STATIC PROPERTIES */
	private static ?self $instance = null;

	/** METHODS */
	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['@header@'];
	}

@export_factory@@scalar_crossing@	public function accepts_scalar(type_definition $source): bool
	{
		return self::integer_input($source) || match (boxed_operations::scalar_identity($source)) { @sources@ => true, default => false };
	}

	public function admits_extraction(type_definition $target, conversion_context $context): bool
	{
		return match ($context) {
@targets@			default => false,
		};
	}

	public function box_cpp(ast_expression $syntax, string $value): string
	{
		$source = $syntax->value_type();
		if (self::integer_input($source)) {
			$integer = type_registry::integer();
			$conversion = $source === $integer ? value_conversion::identity : value_conversion::integer_widen;
			return 'scpp::@name@::from_integer(' . $integer->lower_cpp_exact_argument($syntax, $conversion, $value) . ')';
		}
		return match (boxed_operations::scalar_identity($source)) {
@factories@			default => throw new \LogicException('Unprepared boxing operation'),
		};
	}

	public function supports_compound(binary_operator $operator): bool
	{
		return match ($operator) { @compounds@ => true, default => false };
	}

	public function supports_update(update_operator $operator): bool
	{
		return match ($operator) { @updates@ => true, default => false };
	}

	protected function flavor_mask(ast_node $site): int /** uint8 */
	{
		return match ($site->source()->flavor) { @flavor_mask@ };
	}

	/** STATIC METHODS */
	public static function instance(): self
	{
		return self::$instance ??= new self('@name@');
	}
}
