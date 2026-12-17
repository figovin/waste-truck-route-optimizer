"""The three independent methods behind one calling convention: solve(instance, options)."""

from . import greedy_nn, gurobi_mip, lns_sa

METHODS = {"greedy": greedy_nn.solve, "lns_sa": lns_sa.solve, "gurobi": gurobi_mip.solve}
