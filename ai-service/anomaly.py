"""Anomaly detection on one monthly series (for example: Travel expense of one cost center).

Two detectors look at the same series:
  1. Robust z-score  - "how far from the usual level, measured with the median (not the average)"
  2. Isolation Forest - an ML model that isolates points that are easy to separate from the rest

Both detectors must also pass a materiality rule (at least 50% away from the usual level).

Step 0 (both use it): remove the slow trend. Each value is divided by the median of its
neighbours (rolling window), so a normal rise because of inflation is not called an anomaly.
ratio 1.0 = normal, 6.0 = six times the usual level.
"""
import numpy as np
import pandas as pd
from sklearn.ensemble import IsolationForest


def detect(series, z_threshold=3.5, contamination=0.03, window=5, min_change=0.5):
    y = np.array(series, dtype=float)
    n = len(y)

    # Step 0: usual level around each month = rolling median of the neighbours
    local = np.array(pd.Series(y).rolling(window, center=True, min_periods=1).median(), dtype=float)
    local[local <= 0] = np.nan
    ratio = np.where(np.isnan(local), 1.0, y / local)

    # Detector 1: robust z-score on the ratios (median and MAD are not distorted by the spike itself)
    med = np.median(ratio)
    mad = np.median(np.abs(ratio - med)) or 1e-9
    z = 0.6745 * (ratio - med) / mad
    # Materiality rule: a point must also be at least `min_change` (50%) away from the usual level.
    # Without it, very stable lines (e.g. salary, +-1%) would flag every small normal change.
    material = np.abs(ratio - 1) >= min_change
    z_flags = (np.abs(z) > z_threshold) & material

    # Detector 2: Isolation Forest on the ratios
    forest = IsolationForest(contamination=contamination, random_state=42)
    if_flags = (forest.fit_predict(ratio.reshape(-1, 1)) == -1) & material

    points = []
    for i in range(n):
        if z_flags[i] or if_flags[i]:
            kind = "higher" if ratio[i] > 1 else "lower"
            points.append({
                "index": i,
                "value": round(float(y[i]), 2),
                "usual": None if np.isnan(local[i]) else round(float(local[i]), 2),
                "ratio": round(float(ratio[i]), 2),
                "z_score": round(float(z[i]), 2),
                "by_zscore": bool(z_flags[i]),
                "by_isolation_forest": bool(if_flags[i]),
                "confirmed_by_both": bool(z_flags[i] and if_flags[i]),
                "reason": f"{ratio[i]:.1f}x {kind} than the usual level of its neighbouring months",
            })

    return {
        "n": n,
        "zscore_indices": [i for i in range(n) if z_flags[i]],
        "isolation_forest_indices": [i for i in range(n) if if_flags[i]],
        "confirmed_indices": [i for i in range(n) if z_flags[i] and if_flags[i]],
        "points": points,
    }
