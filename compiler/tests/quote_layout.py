"""Independent expected object sets for adding a nontrivial field to the Stage 1 Stay record."""
import os


def stay_layout_objects():
    if os.environ.get("SCPP_LLVM_BACKEND") != "fresh":
        return ["booking"]
    # Fresh LLVM embeds Stay in by-value signatures, construction, copies and projections.
    return [
        "airport", "beach", "booking", "catalog", "garden", "harbor", "hill", "hotel",
        "lakeside", "marina", "market", "old_town", "orchard", "park", "provider_a",
        "provider_b", "provider_c", "quayside", "riverside", "square", "station", "village",
    ]
