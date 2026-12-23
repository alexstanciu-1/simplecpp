// C++ flavor admits strict literal tests on opaque query results.
// PHS observes rows with is_success or take and inspects the connection error.
bool command_succeeded(mysqli db, string sql) {
    result_or_bool<mysqli_result> reply = db_query(db, sql);
    return reply === true && reply !== false;
}

bool command_failed(mysqli db, string sql) {
    result_or_bool<mysqli_result> reply = db_query(db, sql);
    return reply === false && reply !== true;
}
