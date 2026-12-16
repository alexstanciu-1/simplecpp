use OwnerModel::Payload as CppPayload;

shared<CppPayload> retain_imported_cpp(shared<CppPayload> owner) { return owner; }
