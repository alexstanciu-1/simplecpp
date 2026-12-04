"""Source-only invoice edits. Both workloads preserve the OpenM3 model."""
import difflib


def feature(app, include_sync=True):
    paths=[]
    def change(name,a,b):
        p=app/name
        old=p.read_text()
        assert old.count(a)==1,name
        new=old.replace(a,b)
        p.write_text(new)
        diff=list(difflib.unified_diff(old.splitlines(),new.splitlines()))
        print(name,sum(l.startswith('+') for l in diff[2:]),sum(l.startswith('-') for l in diff[2:]),flush=True)
        paths.append(name)
    change('samples/invoice/main.phs','if (count($args) !== 2 && !$sql', '''$audit = count($args) === 3 && $args[2] === "--audit";
if ($audit) {
    try {
        $catalog = load_invoice_models($args[1]);
        $audit_schema = intended_schema($catalog, "App");
        $columns int = 0;
        $relations int = 0;
        $indexed int = 0;
        $sequences int = 0;
        foreach ($audit_schema->tables as $table_name => $entry) {
            $columns += count($entry->columns);
            $relations += count($entry->relations);
            foreach ($entry->columns as $col) {
                if ($col->indexed) { $indexed += 1; }
                if ($col->sequence !== "") { $sequences += 1; }
            }
        }
        echo "models ", count($catalog), " tables ", count($audit_schema->tables), "\\n";
        echo "columns ", $columns, " relations ", $relations, "\\n";
        echo "indexed ", $indexed, " sequences ", $sequences, "\\n";
        return 0;
    } catch (Exception $failure) {
        echo $failure->get_message(), "\\n";
        return 1;
    }
}
if (count($args) !== 2 && !$sql''')
    change('samples/invoice/app/load_models.phs','\t\tif (hash_contains($types, $name)) { throw new Exception("Duplicate model $name"); }','''        if ($name === "") {
            throw new Exception("Unnamed model in $file");
        }
        if ($model->model_namespace !== $model_namespace) {
            throw new Exception("Model namespace mismatch in $file");
        }
        if (hash_contains($types, $name)) {
            throw new Exception("Duplicate model $name in $file");
        }
        if (count($model->properties) === 0 && $name === "App") {
            throw new Exception("App has no entry properties");
        }
        foreach ($model->properties as $key => $property) {
            if ($key === "") {
                throw new Exception("Unnamed property in $name");
            }
            if ($property->type === "") {
                throw new Exception("Missing type for $name.$key");
            }
            if ($property->sub && $property->weak_ref) {
                throw new Exception("Conflicting ownership at $name.$key");
            }
            if ($property->sequence !== "") {
                if ($property->is_list) {
                    throw new Exception("Sequence on a list at $name.$key");
                }
            }
        }'''.replace('$property->sequence !== ""','$property->owner_column !== ""').replace('if ($property->is_list)','if ($property->type === "string")').replace('Sequence on a list','Owner column on text'))
    change('modules/orm/schema.phs','\t$text = "";\n\tforeach ($schema->paths','''    $table_count = count($schema->tables);
    $column_count int = 0;
    $relation_count int = 0;
    $primary_count int = 0;
    $implicit_count int = 0;
    $sequence_count int = 0;
    foreach ($schema->tables as $table_name => $physical) {
        $column_count += count($physical->columns);
        $relation_count += count($physical->relations);
        foreach ($physical->columns as $key => $field) {
            if ($field->primary) {
                $primary_count += 1;
            }
            if ($field->implicit) {
                $implicit_count += 1;
            }
            if ($field->sequence !== "") {
                $sequence_count += 1;
            }
        }
    }
    if ($table_count === 0) {
        return "empty schema\\n";
    }
    $text = "tables=$table_count columns=$column_count relations=$relation_count\\n";
    $text .= "primary=$primary_count implicit=$implicit_count sequences=$sequence_count\\n";
    foreach ($schema->paths''')
    change('modules/orm/mariadb/ddl.phs','\tforeach (ordered_tables($schema) as $name) {','''    $ordered = ordered_tables($schema);
    $table_count = count($ordered);
    if ($table_count === 0) {
        return "-- empty invoice schema\\n";
    }
    $statements[] = "-- invoice schema tables=$table_count\\n";
    $position int = 0;
    foreach ($ordered as $name) {
        $position += 1;
        $physical = $schema->tables[$name];
        $field_count = count($physical->columns);
        $relation_count = count($physical->relations);
        $keys int = 0;
        $automatic int = 0;
        foreach ($physical->columns as $field) {
            if ($field->indexed && !$field->primary) {
                $keys += 1;
            }
            if ($field->auto_increment) {
                $automatic += 1;
            }
        }
        $summary = "-- table $position/$table_count $name";
        $summary .= " columns=$field_count indexes=$keys";
        $summary .= " relations=$relation_count auto=$automatic\\n";
        $statements[] = $summary;''')
    if not include_sync:
        return paths
    change('modules/orm/mariadb/schema_sync.phs','\tforeach (ordered_tables($schema) as $name) {','''    $ordered = ordered_tables($schema);
    $existing_count int = 0;
    $new_count int = 0;
    $columns_seen int = 0;
    $columns_planned int = 0;
    foreach ($ordered as $candidate) {
        $physical = $schema->tables[$candidate];
        $snapshot = json_node_member($tables, $candidate);
        if (!isset($snapshot)) {
            $new_count += 1;
            $columns_planned += count($physical->columns);
            continue;
        }
        $existing_count += 1;
        $known_table = snapshot_object($tables, $candidate, $candidate);
        $known_columns = snapshot_object($known_table, "columns", "$candidate.columns");
        foreach ($physical->columns as $column_name => $field) {
            if (json_node_has($known_columns, $column_name)) {
                $columns_seen += 1;
            } else {
                $columns_planned += 1;
            }
        }
    }
    $statements[] = "-- invoice sync existing=$existing_count new=$new_count columns_seen=$columns_seen columns_new=$columns_planned\\n";
    foreach ($ordered as $name) {''')
    return paths

def edit_writer(app):
    writer = app / 'samples/invoice/app/invoice_writes.phs'
    text = writer.read_text()
    start = text.index('$owners vector<string> = [];', text.index('function merge_invoice_batch('))
    end = text.index('$locked = lock_edit_invoices', start)
    writer.write_text(text[:start] + '''$owners vector<string> = [];
	$seen_owners hash<bool,int> = [];
	foreach ($records as $record) {
		$id int = $record->Id;
		if ($id < 1 || $id > OrmIdentity::MAX_ID) {
			throw new Exception("Invalid invoice identity for merge");
		}
		if (!hash_contains($seen_owners, $id)) {
			$seen_owners[$id] = true;
			$owners[] = (string)$id;
		}
	}
	$batch_customers hash<int,int> = [];
	foreach ($expected_customers as $invoice_id => $customer_id) {
		if (!hash_contains($seen_owners, $invoice_id)) {
			continue;
		}
		$batch_customers[$invoice_id] = $customer_id;
	}
	$check_customers = count($batch_customers) > 0;
	''' + text[end:].replace('hash_contains($expected_customers, $owner)',
                              'hash_contains($batch_customers, $owner)', 1)
                         .replace('$expected_customers[$owner]', '$batch_customers[$owner]', 1))
