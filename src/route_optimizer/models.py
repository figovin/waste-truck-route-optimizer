"""Wire-level problem definition shared by the API and all three solvers.

Laravel owns the data and sends an already profile-resolved snapshot; nothing
here touches a database.
"""

from typing import Literal

from pydantic import BaseModel, Field


class RegionRule(BaseModel):
    """One allowlist entry. `provinsi` allows every TPS; `value` is ignored then."""

    level: Literal["kota", "kecamatan", "provinsi"]
    value: str = ""


class Depot(BaseModel):
    id: int
    name: str
    lat: float
    lon: float
    kota: str = ""
    kecamatan: str = ""


class EndPoint(BaseModel):
    id: int
    name: str
    lat: float
    lon: float


class Tps(BaseModel):
    id: int
    name: str
    lat: float
    lon: float
    demand_ton: float
    kota: str = ""
    kecamatan: str = ""


class Vehicle(BaseModel):
    id: int
    code: str
    type: str = ""
    capacity_ton: float
    depot_id: int
    # a_ik: TPS i is allowed if it matches any region rule or is listed in tps_ids.
    regions: list[RegionRule] = Field(default_factory=list)
    tps_ids: list[int] = Field(default_factory=list)
    # b_fk: end points this vehicle may unload at.
    endpoint_ids: list[int] = Field(default_factory=list)


class Settings(BaseModel):
    """Profile-level modeling switches. Defaults reproduce the base model."""

    trips_per_vehicle: int = Field(1, ge=1, le=10)
    split_demand: bool = True
    split_chunk_ton: float = Field(5.0, gt=0)  # max size of one pickup when splitting
    split_auto: bool = True  # also cap chunks at the median capacity of the vehicles allowed for that TPS
    distance_source: Literal["osrm", "haversine"] = "osrm"


class Problem(BaseModel):
    depots: list[Depot]
    endpoints: list[EndPoint]
    tps: list[Tps]
    vehicles: list[Vehicle]
    settings: Settings = Field(default_factory=Settings)


class SolveOptions(BaseModel):
    # No solver has a time limit: Gurobi runs until optimal (or mip_gap), LNS-SA until T <= T_end.
    # Either can be stopped early with POST /cancel/{run_token}.
    seed: int = 0
    # Set by the caller so a running solve can be stopped via POST /cancel/{run_token}
    run_token: str | None = None
    # LNS-SA, classic SA cooling: T_k = T0 * cooling_rate**k per iteration, stop when T <= T_end,
    # i.e. after ceil(ln(end_temp_ratio) / ln(cooling_rate)) iterations.
    cooling_rate: float = Field(0.9998, gt=0, lt=1)
    start_temp_frac: float = 0.2  # T0 = frac * (f0 / number of initial routes)
    end_temp_ratio: float = Field(1e-3, gt=0, lt=1)  # T_end = ratio * T0
    # Gurobi
    mip_gap: float = 0.0
    threads: int | None = None
    allow_unserved: bool = False
    force: bool = False  # build the MILP even when estimate_size exceeds MAX_VARIABLES


class SolveRequest(BaseModel):
    problem: Problem
    options: SolveOptions = Field(default_factory=SolveOptions)
