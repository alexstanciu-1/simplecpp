// Generated from the non-appendable hash recipe.
namespace scpp\compiler {
final class application_hash_type extends hash_type_definition implements application_collection_type
{
    private weak<application_hash_type> $identity;
    private ?runtime_function $presence = null;
    public function __construct(owned_callable_type $value, type_string $key)
    {
        parent::__construct('hash<' . $value->name . ',' . $key->name . '>', $value, $key);
        $this->identity = weak($this);
    }
    public static function concrete_recipe(): string { return @recipe@; }
    public override function recipe_arguments(): hash<string,string> { return @arguments@; }
    public override function cpp_type(): string {
        return 'scpp_hash_' . Cpp_Identifier::qualified_path($this->value_type->name) . '_by_' . Cpp_Identifier::qualified_path($this->key_type->name);
    }
    public override function cpp_headers(): vector<string> { return [@header@]; }
    public override function presence_function(): runtime_function {
        $current = $this->presence;
        if ($current !== null) { return $current; }
        $owner = lock($this->identity);
        if ($owner === null) { throw new \Exception("Unpublished hash"); }
        $created = new runtime_function('hash_contains', [$owner, $this->key_type], type_bool::instance(), 'has', @header@,
            const_reference_mask: 3, receiver_method: true, php_exact_inputs: 2);
        $this->presence = $created;
        return $created;
    }
@members@
}
}
