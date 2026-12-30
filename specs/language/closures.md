# Closures and callable boundaries

Doc Status: normative

A closure's prepared signature owns parameter types, passing modes and result type. Value captures snapshot their inputs once and follow ordinary copy and handle identity rules. A reference capture retains the original storage and requires a proven lifetime at its use site. Borrowed receivers cannot outlive their object.

Adapting a concrete closure to a callable requires an admitted signature. Reference parameters retain type and access requirements. A reference result needs a stable origin. An escaping callable cannot retain a borrow admitted only for the current call. See [native reference safety](../native_reference_safety.md) and [callable adaptation](../../compiler/docs/inline_adapters.md).

A PHP arrow or block closure can declare one trailing by-value pack. Within the body, `T ...$values` binds an owned `vector<T>`. A matching callable destination supplies the omitted element type in `...$values`. The marker is part of the signature, including when the pack is empty at a call.

## Captures and ownership cycles

A PHP arrow implicitly captures an external local it reads by value. For
example, `$owner->read = fn(): int => $owner->id;` snapshots the shared
handle `$owner`. The callable keeps a strong reference to the same object.
Storing the callable on that object creates a cycle through the callable's
environment. When the original local leaves scope, its release leaves the
capture's strong reference in place. The destructor runs when the last
strong reference is released, under the [ownership contract](../ownership_slice.md#public-api-and-states).

Assigning an empty callable of the same signature to the field releases
that field's ownership of the environment. For a `function<int()>` field,
a default-initialized local supplies the empty callable.

```php
$empty function<int()>;
$owner->read = $empty;
```

With the local `$owner` as the only remaining strong reference, its scope
exit runs the destructor. A saved copy of the old callable keeps the
environment and its capture alive until that copy is released.

## Callable presence and reset

Testing presence observes whether a callable has a target without invoking it. Reset releases the stored target and its owned captures. A concrete closure retains its own type and capture lifetime.
