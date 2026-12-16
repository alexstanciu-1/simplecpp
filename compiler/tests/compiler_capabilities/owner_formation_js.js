use OwnerModel.Payload as JsPayload;

function retain_imported_js(owner: weak<JsPayload>): weak<JsPayload> { return owner; }
