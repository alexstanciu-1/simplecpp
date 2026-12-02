function jsLookup(id:int):int {
    let rows = query { Invoices.{Id WHERE Id=id} };
    return rows[0].Id;
}
