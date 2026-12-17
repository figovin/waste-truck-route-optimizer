# Gurobi license

Put the license file you downloaded from the Gurobi portal at:

    infra/gurobi/gurobi.lic

It is gitignored (`*.lic`) — never commit it, never paste its contents anywhere.

The Python solver reads it via `GRB_LICENSE_FILE`. `gurobi_mip.py` defaults that
variable to the path above when the file exists, so no shell setup is needed.

For a Docker-run solver, mount it read-only at `/opt/gurobi/gurobi.lic`.

Check it works (prints status only, no secrets):

    uv run python -m route_optimizer.tools.gurobi_check
