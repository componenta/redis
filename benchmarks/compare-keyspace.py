#!/usr/bin/env python3
"""Compare identical public keyspace workloads against an exact Git baseline."""

import argparse
import json
from pathlib import Path
import statistics
import subprocess
import tempfile


def positive_int(value):
    result = int(value)
    if result < 1:
        raise argparse.ArgumentTypeError("must be positive")
    return result


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--baseline", default="577091c30c50b5a1132c646fa4b2a2818e5d78e7")
parser.add_argument("--php", default="php")
parser.add_argument("--pairs", type=positive_int, default=7)
parser.add_argument("--iterations", type=positive_int, default=300_000)
parser.add_argument("--samples", type=positive_int, default=7)
args = parser.parse_args()
if args.samples < 3:
    parser.error("--samples must be at least 3")

root = Path(__file__).resolve().parent.parent
baseline = subprocess.run(
    ["git", "show", f"{args.baseline}:src/RedisKeyspace.php"],
    cwd=root, check=True, capture_output=True,
).stdout
rounds = []
with tempfile.TemporaryDirectory(prefix="componenta-keyspace-") as temporary:
    baseline_path = Path(temporary) / "RedisKeyspace.php"
    baseline_path.write_bytes(baseline)
    sources = {"before": baseline_path, "after": root / "src/RedisKeyspace.php"}
    for pair in range(args.pairs):
        row = {}
        order = ("before", "after") if pair % 2 == 0 else ("after", "before")
        for variant in order:
            run = subprocess.run([
                args.php, str(root / "benchmarks/keyspace.php"), str(sources[variant]),
                str(args.iterations), str(args.samples),
            ], cwd=root, text=True, capture_output=True, check=True)
            row[variant] = json.loads(run.stdout)
        rounds.append(row)

summary = {}
for case in rounds[0]["before"]["results"]:
    before = [row["before"]["results"][case] for row in rounds]
    after = [row["after"]["results"][case] for row in rounds]
    if isinstance(before[0], dict):
        ratios = [new["median_ns"] / old["median_ns"] for old, new in zip(before, after)]
        summary[case] = {
            "before_median_ns": statistics.median(value["median_ns"] for value in before),
            "after_median_ns": statistics.median(value["median_ns"] for value in after),
            "paired_median_ratio": statistics.median(ratios),
            "paired_min_ratio": min(ratios),
            "paired_max_ratio": max(ratios),
        }
    else:
        summary[case] = {"before": statistics.median(before), "after": statistics.median(after)}

print(json.dumps({"baseline": args.baseline, "summary": summary, "rounds": rounds}, indent=2))
