bool consume_cpp(json_pull_reader reader) {
    bool started = reader->start("null", "cpp.json", 1);
    bool value = reader->read_null();
    bool done = reader->finish_document();
    return started && value && done;
}
