// Maintainer tool. Publish a self-contained optimization fragment and its ABI-only control.
#include <llvm/IR/Instructions.h>
#include <llvm/IR/Module.h>
#include <llvm/IR/Verifier.h>
#include <llvm/IRReader/IRReader.h>
#include <llvm/Support/JSON.h>
#include <llvm/Support/SourceMgr.h>
#include <llvm/Transforms/Utils/Cloning.h>
#include <set>

using namespace llvm;

// Stripping optimizer attributes is safe only for the simple pointer and full-width offset ABI used here.
static bool plain(const Function& fn) {
    if (fn.isVarArg() || fn.getCallingConv() != CallingConv::C || fn.getAddressSpace() ||
        (!fn.getReturnType()->isVoidTy() && !fn.getReturnType()->isPointerTy())) return false;
    for (auto& arg : fn.args()) {
        if ((!arg.getType()->isPointerTy() && !arg.getType()->isIntegerTy(64)) || arg.hasPassPointeeByValueCopyAttr() ||
            arg.hasStructRetAttr() || arg.hasInRegAttr() || arg.hasByRefAttr()) return false;
    }
    return true;
}

int main(int argc, char** argv) {
    if (argc != 4) return 1;
    LLVMContext context;
    SMDiagnostic error;
    auto input = parseIRFile(argv[1], error, context);
    auto policy = MemoryBuffer::getFile(argv[2]);
    if (!input) {
        error.print(argv[0], errs());
        return 1;
    }
    if (!policy || input->getTargetTriple() != "x86_64-pc-linux-gnu") return 1;
    auto manifest = ExitOnError()(json::parse((*policy)->getBuffer()));
    auto* groups = manifest.getAsObject() ? manifest.getAsObject()->getObject("groups") : nullptr;
    auto* names = groups ? groups->getArray("replace") : nullptr;
    // A primitive package enumerates its complete ABI. Legacy profiles select by prefix.
    auto* exports = manifest.getAsObject() ? manifest.getAsObject()->getArray("exports") : nullptr;
    std::set<StringRef> published;
    if (exports) for (auto& item : *exports) {
        auto name = item.getAsString();
        if (!name || !published.insert(*name).second) return 1;
        auto* fn = input->getFunction(*name);
        // Address-taken inline callbacks have one coalesced definition at link time.
        // Publish their ABI only. The body selection below still requires external linkage.
        if (!fn || fn->isDeclaration() || !plain(*fn)) return 1;
        if (!fn->hasExternalLinkage() && !(fn->hasLinkOnceODRLinkage() && fn->hasAddressTaken())) return 1;
    }
    if (!names || (!exports && names->empty())) return 1;
    std::set<StringRef> selected;
    for (auto& item : *names) {
        auto name = item.getAsString();
        if (!name || (exports && !published.contains(*name)) || !selected.insert(*name).second) return 1;
        auto* fn = input->getFunction(*name);
        if (!fn || fn->isDeclaration() || !fn->hasExternalLinkage()) return 1;
    }
    ValueToValueMapTy map;
    auto module = CloneModule(*input, map, [&](const GlobalValue* g) { return selected.contains(g->getName()); });
    module->setSourceFileName("");
    module->setModuleIdentifier("");
    module->setTargetTriple("");
    module->setDataLayout("");
    while (!module->named_metadata_empty()) module->named_metadata_begin()->eraseFromParent();
    // Never carry target features, alias metadata or module-level policy into the caller.
    for (auto& fn : *module) {
        if (fn.isDeclaration()) continue;
        fn.setLinkage(GlobalValue::AvailableExternallyLinkage);
        for (auto& block : fn) for (auto& inst : block) {
            inst.dropUnknownNonDebugMetadata();
            if (auto* call = dyn_cast<CallBase>(&inst)) call->setAttributes({});
        }
    }
    for (bool abi : {false, true}) {
        if (abi) for (auto& fn : *module) if (!fn.isDeclaration()) fn.deleteBody();
        for (auto& g : make_early_inc_range(module->globals())) {
            g.removeDeadConstantUsers();
            if (!g.use_empty()) {
                errs() << "unexpected global dependency: " << g.getName() << '\n';
                return 1;
            }
            g.eraseFromParent();
        }
        for (auto& fn : make_early_inc_range(*module)) {
            fn.removeDeadConstantUsers();
            const bool exported = exports ? published.contains(fn.getName()) : fn.getName().starts_with("scpp_owner_");
            if (!selected.contains(fn.getName()) && !exported && fn.use_empty()) {
                fn.eraseFromParent();
                continue;
            }
            if ((selected.contains(fn.getName()) || !fn.use_empty()) && !plain(fn)) {
                errs() << "unsupported ownership ABI: " << fn.getName() << '\n';
                return 1;
            }
            bool safe = fn.doesNotThrow(), terminal = fn.doesNotReturn();
            fn.setAttributes({});
            if (safe) fn.setDoesNotThrow();
            if (terminal) fn.setDoesNotReturn();
        }
        if (!module->alias_empty() || !module->ifunc_empty() || verifyModule(*module, &errs())) return 1;
        std::error_code ec;
        raw_fd_ostream out(std::string(argv[3]) + (abi ? ".abi.ll" : ".ll"), ec);
        if (ec) return 1;
        out << "; Generated by scpp_llvm_visibility from owners.cpp. Do not edit.\n";
        module->print(out, nullptr);
        out.close();
        if (out.has_error()) return 1;
    }
}
