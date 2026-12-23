# mysqli, UI and Webview

Doc Status: normative

## Copying imported handles

These handles satisfy [Copyable](metaprogramming_contract.md#copy-construction)
by retaining the same native state. Each binding can end independently.
Replacing one binding leaves the others attached to the original state.
Copying grants no additional thread, borrowing or lifetime permissions.

- A `mysqli_layout` shares an immutable column description. Cursors made
  from that description have independent output slots.
- A `mysqli_result` shares buffered rows and one fetch position. Fetching
  through either alias advances the next read through both.
- A `mysqli_stmt` shares one prepared statement, execution state and close
  state. The existing confinement proof for `bind_param` applies throughout
  the receiver's lifetime. An alias before or after binding, including a
  copy through a generic call, cannot bypass that proof.
- A `ui_app` shares one event queue and exit state. Polling, removing an
  event or exiting through one alias affects every alias.
- A `ui_event` retains one delivered event and its associated window and
  view when present. Copying neither enqueues another event nor creates
  another reply ticket.
- A `webview` shares the browsing context, navigation and close state,
  and pending requests. Replying through one alias consumes the ticket
  for all aliases. Existing invalidation rules apply to every alias.

The UI thread requirements still apply to desktop handles. Retention does
not make toolkit operations or final toolkit cleanup safe on a worker.
The thread that first successfully initializes GTK owns desktop operations
and final release of application, window, event and Webview state. This
includes indirect release through the queue, a retained view, a capture,
frame abandonment, exception unwinding and shutdown. Native callers must
end these lifetimes on the owner thread. A wrong-thread last release terminates
before state destruction. No deferred disposal queue is provided.
Database handle aliasing alone grants no concurrent access.

A project selects each provider through its runtime module dependencies. Webview also selects UI. PHP projects can use mysqli receiver syntax when mysqli is selected. General database and desktop names follow the project general-API visibility rules. Generated bindings call the native target directly. Native SDK types stay in the compiled providers.

## mysqli

A PHP caller constructs a connection with `new mysqli(host, user, password, database, port, socket)`. Trailing arguments are optional. Construction preserves connection diagnostics even on failure. General callers use the checked `db_connect` result. Connection and statement status fields are read-only.

| Receiver | Operations | Status |
| --- | --- | --- |
| Connection | query, open_typed_cursor, prepare, set_charset, transaction_status, begin_transaction, commit, rollback, close | connect_errno, connect_error, errno (also errno_code), error, insert_id, affected_rows |
| Statement | bind_param, execute, execute_id_slice, execute_batch, execute_batch_row, get_result, open_cursor, open_typed_cursor, close | errno (also errno_code), error, insert_id, affected_rows |
| Cursor | next, advance, is_null, get_int, get_float, get_string, close | errno, error |
| Result | fetch_row, fetch_assoc | num_rows |

`$db->transaction_status()` and `db_transaction_status($db)` return a `mysqli_transaction_state` value. When `available` is true, `autocommit` and `in_transaction` come from the same last server-reported status word on that connection. Both can be true during an explicit transaction. Reading the value sends no command, performs no liveness check and preserves connection diagnostics. A failed or closed connection, an outstanding response, or a command failure without fresh status can yield `available == false`. In that case callers needing current state can query the server. Transaction ownership remains the caller’s decision.

A query returns a result handle for rows, true for successful execution without rows, or false on failure. Prepare and statement result retrieval return a handle or false. A fetched row is packed or keyed according to the fetch operation. SQL NULL occupies its column in that row. End of input returns a null dynamic value. Materialized result handles retain their rows across later executions or a connection close. Closing a connection invalidates its statements, including aliases.

PHP `bind_param(types, slots...)` retains named caller slots and reads their current values on each execute. The compiler must prove a fresh, confined local statement and stable parameter storage throughout use. The first implementation accepts ordinary synchronous frames and named integer, float, string or mixed slots. A guard observes the prepare result. A checked extraction into an exact statement local gives access to the same owner, with or without a guard. Both handles must stay confined. Publishing either handle, before or after binding, fails preparation. Property arguments, temporaries and shorter-lived slots cannot be retained. The general `db_execute(stmt, types, values)` consumes a packed parameter list for one execution. The type codes are i, d, s and b. The [publication](../runtime/metadata/mysqli_publication.json) gives each general spelling and its typed signature.

PHP `$stmt->execute_id_slice($ids, $offset, $count, $types, ...$values)` runs a prepared statement once. Its first `$count` placeholders receive consecutive entries of a `vector<int>`, starting at the zero-based offset. The remaining placeholders receive one scalar each, in order. The format describes only those scalars (`i` integer, `d` float, `s` string, `b` binary string). A literal null sends SQL NULL for any valid code. Use `""` for an empty scalar tail. A zero-length range is valid through the end position if the statement arity matches.

A local ID vector is borrowed at execution, after the scalar arguments have run. The caller can change or release the vector immediately on return, including before opening a typed cursor. The statement rebinds every placeholder on every successful call. Range, format and count failures return false and set statement diagnostics. The caller can correct the inputs and retry the same statement. A shorter final batch needs SQL with the corresponding number of placeholders.


### Streaming prepared rows

After a successful `execute()`, choose `open_cursor()` for forward-only reads. It returns a `mysqli_cursor` or false. Execute and open failures are available through the statement’s `errno` and `error`. The cursor binds the projection once and fetches without storing the whole result. `get_result()` remains available for buffered access.

```php
$opened = $stmt->open_cursor();
if ($opened === false) { throw new Exception($stmt->error); }
$cursor mysqli_cursor = $opened;
$row dynamic = null;
try {
    while (true) {
        $state = $cursor->next($row);
        if ($state === 0) { break; }
        if ($state < 0) { throw new Exception($cursor->error); }
        hydrate($row);
    }
} finally {
    $cursor->close();
}
```

`next($row)` returns **1** for a complete packed row, **0** for clean exhaustion or explicit successful close, and **−1** for failure. Only a complete row replaces the output. Columns use the projection order and conversions of buffered `fetch_row()`, including SQL NULL and binary strings. Retained values own their data. A row containing only NULLs still returns 1. On failure, the cursor preserves the diagnostic number and message across subsequent reads and closes.

While streaming, the cursor retains its statement and reserves its connection. EOF, explicit close, or destruction of the last cursor alias releases unread results, including subsequent result sets. The next command can use the same connection and a cached statement can execute again with updated binds. `close()` is idempotent and returns false if the cursor encountered an error. Explicitly closing the owning statement or connection interrupts an active cursor. Cleanup leaves commit and rollback to the caller. [Live cursor regression](../compiler/tests/fixtures/resource_modules/mysqli_cursor.phs)

### Typed cursor output slots

A query plan can keep an immutable `mysqli_layout` in a field and reuse it across executions. Supply one code per projected column in SQL order. Use `i` for signed 64-bit integers, `d` for binary64, and `s` for byte strings, including BLOBs or exact decimal text. These are Connector/C destination types. All slots carry a SQL NULL indicator. An empty layout or unknown code throws at construction. Opening a cursor checks projection width and binds each output buffer once for that execution. A width or bind failure returns false with a statement diagnostic and releases the result.

```php
$layout = new mysqli_layout("isd");  // id, description, amount
// After executing the prepared statement:
$opened = $stmt->open_typed_cursor($layout);
if ($opened === false) { throw new Exception($stmt->error); }
$cursor mysqli_cursor = $opened;
while (true) {
    $state = $cursor->advance();
    if ($state === 0) { break; }
    if ($state < 0) { throw new Exception($cursor->error); }
    if (!$cursor->is_null(0)) { $model->Id = $cursor->get_int(0); }
    $model->Description = $cursor->get_string(1);
    $model->Amount = $cursor->get_float(2);
}
```

Each cursor owns its buffers. A successful `advance()` publishes a complete current row without constructing a packed dynamic value. It recovers long columns before returning success. A conversion truncation on a numeric slot fails the read. An all-NULL row succeeds. Use zero-based indices and check `is_null` before reading a nullable slot. The getters reject a wrong kind, NULL, an out-of-range index, or a cursor outside a row. Returned strings own their bytes across subsequent fetches and close. EOF, failure, explicit close and exception cleanup follow the streaming contract above. [Typed cursor regression](../compiler/tests/fixtures/resource_modules/mysqli_typed_cursor.phs)

### Direct typed SELECTs

Use `$db->open_typed_cursor($sql, $layout)` (general spelling
`db_open_typed_cursor`) to execute a direct SQL query and stream its result.
For example, `$db->open_typed_cursor("SELECT id, label FROM items WHERE id IN (7,19)", new mysqli_layout("is"))`
returns a cursor or false. Opening sends the SQL as supplied. A query error, a
response without a result set, or a projection width mismatch returns false and
sets the connection diagnostic.

The cursor uses the same slot getters and row/EOF/error outcomes as a prepared
typed cursor. It reads one text-protocol row per advance. Integer and floating
slots validate the complete cell before publishing the row. String slots use the
server's byte length and return owned strings, including embedded NULs. The
connection is reserved while the result is active. EOF, explicit close and
destruction of the last cursor handle release unread results on that connection.
A read or cleanup error remains observable on the cursor and the connection.
[Direct SELECT regression](../compiler/tests/fixtures/resource_modules/mysqli_direct_cursor.phs)

### Connector/C typed parameter batches

`new mysqli_batch()` (general spelling `db_batch()`) creates an owned column batch. Add one vector per SQL placeholder, in placeholder order, with `add_ints`, `add_floats`, `add_strings`, or `add_blobs`. Each addition snapshots the vector. All columns must have the same positive row count. The first column fixes that count. `set_null(column, row)` marks an individual cell using zero-based indices. Both operations return false on invalid dimensions and preserve the batch. String and blob parameters carry explicit byte lengths. Pass exact decimal text as a string for a DECIMAL parameter.

```php
$batch = new mysqli_batch();
if (!$batch->add_ints($owners) || !$batch->add_strings($amounts)) { return false; }
return $statement->execute_batch($batch);
```

`execute_batch` sends the batch through Connector/C array binding on the existing prepared statement and connection. `execute_batch_row(batch, index)` uses ordinary prepared execution for one selected row. Both borrow the batch buffers only during the call. A handle alias refers to the same batch. After execution it can be reused or cleared with `clear()`, including before retrieving results. Both operations report execution failure through the statement diagnostics. The caller owns transactions, rollback and retry.

For a statement returning rows, consume the existing `get_result()` result. When the deployed server supports bulk `INSERT … RETURNING`, include an application correlation key alongside the generated ID. The fixture checks those pairs against the committed rows. Choose ordinary row execution for a server or statement that requires it. The provider never retries a failed bulk write automatically. [Live example](../compiler/tests/fixtures/resource_modules/mysqli_batch.phs)

## UI

The GTK provider owns an application event queue. Window operations and event pumping run on the UI thread. Poll pumps pending native work without blocking. Next-event removes the oldest queued event and returns an empty nullable when the queue is empty. Closing a window is visible to its aliases. A delivered window event keeps its window handle alive. Exit stops polling and clears queued events. A UI-only project requires GTK 3. [UI publication](../runtime/metadata/ui_publication.json)

## Webview

A window hosts one view. An explicitly supplied HTML document or local application folder is app-owned content. Local app loading starts at index.html and serves assets beneath the chosen folder. The page can call `window.scpp.invoke(command, payload)`. The host receives a webview_message event with a request ID, command and JSON payload. It can reply once with a JSON value or an error. Page replacement, navigation and close invalidate outstanding requests. Evaluating a script is available only for app-owned content.

Loading an HTTP or HTTPS URL creates a fresh browsing context without native command handlers. Ordinary website navigation stays within the website context. A privileged page confines navigation and scripts to app-owned content. The Linux provider requires WebKitGTK 4.1 (2.40 or later) and JSON-GLib. [Webview publication](../runtime/metadata/webview_publication.json)
