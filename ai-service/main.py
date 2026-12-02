from fastapi import FastAPI
from pydantic import BaseModel, Field

import anomaly as an
import forecast as fc
import risk as rk

app = FastAPI(title="SmartFMIS AI Service", version="0.1.0")


@app.get("/health")
def health():
    """Laravel (and you) can call this to check that the AI service is alive."""
    return {"status": "ok", "service": "smartfmis-ai", "version": "0.1.0"}


# ---------------------------------------------------------------- forecast
class ForecastRequest(BaseModel):
    type: str = "expenditure"                       # expenditure | income
    series: list[float] = Field(min_length=12)      # monthly totals, oldest first
    horizon: int = Field(default=3, ge=1, le=12)    # how many months ahead
    model: str | None = None                        # linear | random_forest | xgboost (default: best one)
    start_month: int | None = Field(default=None, ge=1, le=12)  # calendar month of series[0] (7 = July)


@app.post("/forecast")
def forecast(req: ForecastRequest):
    result = fc.forecast(req.series, req.horizon, req.model, req.start_month)
    return {"type": req.type, "n": len(req.series), "horizon": req.horizon, **result}


# -------------------------------------------------------------------- risk
class RiskRequest(BaseModel):
    budget: float = Field(gt=0)                     # annual allocation
    spent: float = Field(ge=0)                      # spent so far this year
    elapsed_months: int = Field(ge=0, le=12)        # months passed in the financial year
    total_months: int = Field(default=12, ge=1, le=12)
    series: list[float] | None = None               # monthly spending so far (optional, oldest first)


@app.post("/risk")
def risk(req: RiskRequest):
    return rk.assess(req.budget, req.spent, req.elapsed_months, req.total_months, req.series)


# ----------------------------------------------------------------- anomaly
class AnomalyRequest(BaseModel):
    type: str = "expenditure"
    series: list[float] = Field(min_length=8)       # monthly values of ONE cost center / ONE code
    z_threshold: float = Field(default=3.5, gt=0)
    contamination: float = Field(default=0.03, gt=0, lt=0.5)


@app.post("/anomaly")
def anomaly(req: AnomalyRequest):
    return {"type": req.type, **an.detect(req.series, req.z_threshold, req.contamination)}
