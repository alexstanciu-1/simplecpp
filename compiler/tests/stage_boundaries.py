"""Protect retired decisions in helpers that do not carry stage attributes."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from check_stages import LEXER, PHP, check_decisions, decision_sites


def probe(stage, expression, expected=None):
    source = f'''<?php
    trait Helper {{
        private function apply() {{
            /* shared_scratch::FRAME_BYTES */
            $message = 'new lowered_descriptor()';
            {expression};
        }}
    }}'''
    with TemporaryDirectory() as work:
        path = Path(work) / 'helper.php'
        path.write_text(source)
        _, tokens = json.loads(subprocess.check_output([PHP, '-r', LEXER, '--', path]))
    sites = list(decision_sites(stage, 'helper.php', tokens))
    try:
        check_decisions(sites)
    except ValueError as error:
        if expected and f'Helper::apply reintroduced {expected} in {stage}' in str(error):
            return
        raise
    if expected:
        raise AssertionError(f'Undetected {stage} decision in {expression}')


probe('PREPARATION', 'shared_scratch /* size */ ::FRAME_BYTES', 'shared_scratch::frame_bytes')
probe('PREPARATION', 'generic_collection_layout::of($result)', 'generic_collection_layout::of')
probe('PREPARATION', 'vector_storage_kind::transferable($value)', 'vector_storage_kind::transferable')
probe('PREPARATION', 'generic_copy::of($actual)', 'generic_copy::of')
probe('PREPARATION', 'Generic_Requirements::callback_provider($signature)')
probe('PREPARATION', 'Physical_Storage::binding_position($x, $types)', 'physical_storage::binding_position')
probe('LOWERING', 'Collection_Roles::source_observation($family, $name)', 'collection_roles::source_observation')
probe('LOWERING', 'Mt_Rules::worker_local($local)', 'mt_rules::worker_local')
probe('LLVM_2', r'new \scpp\compiler\lowered_descriptor($role, $key)', 'new lowered_descriptor')
probe('LLVM_2', 'lowered_descriptor::range($key)', 'lowered_descriptor::range')
probe('LLVM_2', '$this->verify_acquisition($slot, true)')
probe('PREPARATION', 'Mt_Rules::worker_local($local)')
probe('LOWERING', 'shared_scratch::fits($count)')
