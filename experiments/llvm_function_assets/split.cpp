// Experiment on verified Stage 3 IR. Give each exported function its own module.
// Preserve stable external symbol identities and fail on unsupported private sharing.
#include <llvm/ADT/SmallPtrSet.h>
#include <llvm/ADT/StringExtras.h>
#include <llvm/IR/Constants.h>
#include <llvm/IR/InstIterator.h>
#include <llvm/IR/Verifier.h>
#include <llvm/IRReader/IRReader.h>
#include <llvm/Support/FileSystem.h>
#include <llvm/Support/SHA256.h>
#include <llvm/Support/SourceMgr.h>
#include <llvm/Transforms/Utils/Cloning.h>
#include <map>
#include <iostream>
#include <sstream>
#include <set>

using namespace llvm;
using Group = SmallPtrSet<const GlobalValue *, 16>;

static void trace(const Value *value, Group &owned) {
    if (auto *global = dyn_cast<GlobalValue>(value)) {
        if (!global->hasLocalLinkage() || !owned.insert(global).second) return;
        if (auto *fn = dyn_cast<Function>(global)) {
            for (auto &ins : instructions(*fn))
                for (auto &operand : ins.operands()) trace(operand.get(), owned);
            return;
        }
    }
    if (auto *constant = dyn_cast<Constant>(value))
        for (auto &operand : constant->operands()) trace(operand.get(), owned);
}

static int split(const std::string &input, const std::string &output) {
    std::error_code indexError;
    raw_fd_ostream index(output+"/index",indexError);
    if (indexError) return 1;
    SMDiagnostic diag;
    LLVMContext ctx;
    auto module = parseIRFile(input,diag,ctx);
    if (!module) { diag.print("split",errs()); return 1; }
    if (!module->alias_empty() || !module->ifunc_empty()) return 1;
    std::map<std::string,Group> groups;
    for (auto &fn : *module) {
        if (fn.isDeclaration() || fn.hasLocalLinkage()) continue;
        auto &owned = groups[fn.getName().str()];
        owned.insert(&fn);
        for (auto &ins : instructions(fn))
            for (auto &operand : ins.operands()) trace(operand.get(), owned);
    }
    for (auto &g : module->globals()) {
        if (g.isDeclaration() || g.hasLocalLinkage()) continue;
        auto &owned = groups[g.getName().str()];
        owned.insert(&g);
        trace(g.getInitializer(),owned);
    }
    Group previous;
    for (auto &[name,owned] : groups) {
        for (auto *g : owned) {
            if (previous.insert(g).second) continue;
            auto *data = dyn_cast<GlobalVariable>(g);
            if (!data || !data->isConstant() || !data->hasGlobalUnnamedAddr()) {
                errs() << "shared local identity needs its own asset: " << g->getName() << "\n";return 1;
            }
        }
        ValueToValueMapTy values;
        auto asset = CloneModule(*module,values,[&](const GlobalValue *g){return owned.contains(g);});
        for (auto it=asset->begin();it!=asset->end();) {
            Function &f=*it++;
            f.removeDeadConstantUsers();
            if (f.isDeclaration() && f.use_empty()) f.eraseFromParent();
        }
        for (auto it=asset->global_begin();it!=asset->global_end();) {
            GlobalVariable &g=*it++;
            g.removeDeadConstantUsers();
            if (g.isDeclaration() && g.use_empty()) g.eraseFromParent();
        }
        for (auto &g : asset->globals()) {
            if (g.hasLocalLinkage() && g.isConstant() && g.hasGlobalUnnamedAddr()) g.setName("");
        }
        for (auto &f : *asset) {
            for (auto &arg : f.args()) arg.setName("");
            for (auto &bb : f) {
                bb.setName("");
                for (auto &ins : bb) ins.setName("");
            }
        }
        asset->setModuleIdentifier(name);
        asset->setSourceFileName(name);
        if (verifyModule(*asset,&errs())) return 1;
        std::error_code ec;
        auto hash=toHex(SHA256::hash(arrayRefFromStringRef(name)),true);
        raw_fd_ostream out(output+"/"+hash+".ll",ec);
        if (ec) return 1;
        asset->print(out,nullptr);
        index << hash << " " << name << "\n";
    }
    return 0;
}

int main() {
    std::string line, input, output;
    std::cout << "ready" << std::endl;
    while (std::getline(std::cin,line)) {
        std::istringstream request(line);
        if (!(request >> input >> output)) return 1;
        std::cout << (split(input,output) == 0 ? "ok" : "invalid") << std::endl;
    }
}
