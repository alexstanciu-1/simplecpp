	public function runtime_method(string $name): ?published_runtime_call
	{
		return match ($name) {
@bindings@
			default => null,
		};
	}
