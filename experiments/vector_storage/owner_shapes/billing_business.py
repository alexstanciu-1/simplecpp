"""Check the billing-small business and model units in a folder-preserving C++ export."""
from pathlib import Path
import argparse
import re


def audit(root):
    billing = root / 'units/openm3_models/OpenM3/Billing'
    returns = (billing/'billing/returns.cpp').read_text()
    app = (billing/'App.cpp').read_text()
    invoice = (billing/'_support/record_Invoice.hpp').read_text()
    assert 'owner_InvoiceLine fn_issued_line(' in returns
    assert 'OpenM3_ns_Billing_ns_' not in returns and 'OpenM3::Billing::' not in returns
    assert re.search(r'if \(\(*\(var_line\)->Position == var_position\)+', returns)
    assert 'const auto binary_left =' in returns  # Effectful sibling expressions still use ordered snapshots.
    assert 'void method_App_set_BillingRuns(App& scpp_self, vector_BillingRun var_value);' in app
    assert '#include "_support/handle_BillingRun.hpp"' in app
    assert '"record_Customer.hpp"' not in invoice and '"record_Contract.hpp"' not in invoice
    assert 'struct Invoice' in invoice
    reopens = empty = 0
    tokens = re.compile(r'//[^\n]*|/\*[\s\S]*?\*/|"(?:\\.|[^"\\])*"|\'(?:\\.|[^\'\\])*\'|'
                        r'\bnamespace\s+([\w:]+)\s*\{|[{}]')
    for file in (*root.rglob('*.cpp'), *root.rglob('*.hpp')):
        source = file.read_text()
        stack = []
        last_scope, end = None, 0
        for match in tokens.finditer(source):
            if scope := match[1]:
                if scope == last_scope and not source[end:match.start()].strip():
                    reopens += 1
                stack.append((scope, match.end()))
            elif match[0] == '{':
                stack.append((None, match.end()))
            elif match[0] == '}':
                last_scope, opening = stack.pop()
                end = match.end()
                if last_scope and not source[opening:match.start()].strip():
                    empty += 1
    assert not (reopens or empty), (reopens, empty)
    print(f'returns.cpp: {len(returns.encode())} bytes, {returns.count("#include")} includes, '
          f'{returns.count("const auto binary_left =")} ordered binary expressions')
    print(f'App.cpp: {len(app.encode())} bytes; adjacent namespace reopenings: {reopens}; empty blocks: {empty}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('export', type=Path)
    audit(parser.parse_args().export)
