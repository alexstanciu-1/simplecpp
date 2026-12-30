function consume_js(reader: json_pull_reader): bool {
    let started: bool = reader.start("true", "js.json", 1);
    let value: bool = reader.read_boolean();
    let done: bool = reader.finish_document();
    return started && value && done;
}
