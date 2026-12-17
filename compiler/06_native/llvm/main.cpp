#include "batch.hpp"
#include <iostream>
#include <set>
#include <sys/stat.h>
#include <llvm/Support/JSON.h>
#include <llvm/Support/SHA256.h>
#include <llvm/ADT/StringExtras.h>
#include <llvm/Support/MemoryBuffer.h>

using namespace scpp::llvm_backend;
using namespace llvm;

static int run() {
    auto input = MemoryBuffer::getSTDIN();
    if (!input) throw std::runtime_error("cannot read batch");
    auto data = json::parse((*input)->getBuffer());
    if (!data) throw std::runtime_error(toString(data.takeError()));
    auto* obj = data->getAsObject();
    bool imports = obj && obj->getInteger("version") == 2;
    if (!obj || (imports ? obj->size() != 8 : obj->size() != 7 || obj->getInteger("version") != 1))
        throw std::runtime_error("invalid LLVM batch schema");
    auto count = obj->getInteger("lanes").value_or(0);
    auto level = obj->getInteger("level").value_or(-1);
    auto functions = obj->getBoolean("functions"), globals = obj->getBoolean("data");
    auto pie = obj->getBoolean("pie");
    auto* rows = obj->getArray("units");
    if (count < 1 || count > 256 || level < 0 || level > 3 || !functions || !globals || !pie || !rows || rows->empty())
        throw std::runtime_error("invalid LLVM batch configuration");
    Options options{unsigned(count), unsigned(level), *pie, *functions, *globals, {}};
    if (imports) {
        auto* bundle = obj->getObject("bundle");
        if (!bundle || bundle->size() != 2 || !bundle->getString("path") || !bundle->getString("digest"))
            throw std::runtime_error("invalid LLVM helper descriptor");
        auto bytes = MemoryBuffer::getFile(*bundle->getString("path"), false, false, true);
        if (!bytes) throw std::runtime_error("cannot open helper bitcode");
        options.bitcode = (*bytes)->getBuffer().str();
        auto digest = SHA256::hash(arrayRefFromStringRef(options.bitcode));
        if (toHex(digest, true) != *bundle->getString("digest"))
            throw std::runtime_error("helper bitcode digest mismatch");
    }
    std::vector<Unit> jobs;
    std::set<std::pair<dev_t, ino_t>> files;
    for (auto& row : *rows) {
        auto* pair = row.getAsArray();
        if (!pair || pair->size() != (imports ? 3 : 2)) throw std::runtime_error("invalid LLVM job");
        auto checked = [&](size_t index) {
            auto name = (*pair)[index].getAsString();
            if (!name || name->empty() || name->contains('\0')) throw std::runtime_error("invalid path");
            auto path = name->str();
            struct stat info{};
            if (lstat(path.c_str(), &info) || !S_ISREG(info.st_mode) ||
                !files.emplace(info.st_dev, info.st_ino).second ||
                (index == 1 && (info.st_size || info.st_nlink != 1)))
                throw std::runtime_error("invalid or duplicate batch file: " + path);
            return path;
        };
        Unit unit{checked(0), checked(1), {}};
        if (imports) {
            auto* symbols = (*pair)[2].getAsObject();
            if (!symbols) throw std::runtime_error("invalid LLVM helper selection");
            for (auto& [name, flag] : *symbols) {
                if (!flag.getAsBoolean()) throw std::runtime_error("invalid helper replacement policy");
                unit.symbols.emplace(name.str(), *flag.getAsBoolean());
            }
        }
        jobs.push_back(std::move(unit));
    }
    auto results = compile(options, jobs);
    bool failed = false;
    json::Array response;
    for (auto& r : results) {
        failed |= r.status != "ok";
        response.emplace_back(json::Object{{"status", r.status}, {"diagnostic", json::fixUTF8(r.diagnostic)},
            {"imported", r.imported}, {"import", r.import_ms}, {"parse", r.parse_ms}, {"optimize", r.optimize_ms}, {"codegen", r.codegen_ms}});
    }
    outs() << json::Value(std::move(response)) << '\n';
    return failed ? 3 : 0;
}

int main() {
    try { return run(); }
    catch (const std::exception& e) { std::cerr << e.what() << '\n'; return 2; }
}
