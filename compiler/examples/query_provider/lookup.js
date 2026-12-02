function js_lookup(id:int):int {
    let q = query /* contextual */ { Invoices.{Number WHERE Id=id} };
    return q.id;
}
