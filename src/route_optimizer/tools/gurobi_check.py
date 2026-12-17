"""Report whether Gurobi is usable, without printing any license secrets.

    uv run python -m route_optimizer.tools.gurobi_check
"""

import os
import sys
from pathlib import Path

LICENSE_PATH = Path(__file__).resolve().parents[3] / "infra" / "gurobi" / "gurobi.lic"


def main() -> int:
    if LICENSE_PATH.exists():
        os.environ.setdefault("GRB_LICENSE_FILE", str(LICENSE_PATH))
        keys = sorted(
            line.split("=", 1)[0].strip()
            for line in LICENSE_PATH.read_text().splitlines()
            if "=" in line and not line.lstrip().startswith("#")
        )
        print(f"license file: {LICENSE_PATH} (keys: {', '.join(keys)})")
    else:
        print(f"license file: NOT FOUND at {LICENSE_PATH}")
        print("-> falling back to gurobipy's size-limited trial license")

    import gurobipy as gp

    try:
        with gp.Env(empty=True) as env:
            env.setParam("OutputFlag", 0)
            env.start()
            with gp.Model(env=env) as m:
                x = m.addVar(vtype=gp.GRB.BINARY)
                m.setObjective(x, gp.GRB.MAXIMIZE)
                m.optimize()
                print(f"gurobipy {'.'.join(map(str, gp.gurobi.version()))}: "
                      f"test solve status={m.Status} (2 = optimal)")
        return 0
    except gp.GurobiError as exc:
        print(f"Gurobi error: {exc}")
        return 1


if __name__ == "__main__":
    sys.exit(main())
