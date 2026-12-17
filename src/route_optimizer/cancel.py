"""Cooperative stop requests for running solves (POST /cancel/{token}).

Solvers poll `requested(token)`; Gurobi terminates and reports its incumbent, LNS-SA
returns its best solution so far. Tokens are kept, so a stop sent before the solve
starts is honoured as soon as it begins.
"""

_tokens: set[str] = set()


def request(token: str) -> None:
    _tokens.add(token)


def requested(token: str | None) -> bool:
    return token is not None and token in _tokens
