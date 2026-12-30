def consume_py(reader: json_pull_reader) -> bool:
    started: bool = reader.start("-42", "python.json", 1)
    value: int = reader.read_integer()
    done: bool = reader.finish_document()
    return started and value == -42 and done
