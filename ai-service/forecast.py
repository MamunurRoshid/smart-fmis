"""Monthly forecasting: compare Naive, Linear Regression, Random Forest and XGBoost.

Idea: turn the time series into a normal table.
    row = the last N months (+ month-of-year)   ->   target = the next month
Every window is divided by its own average, so the models learn the *shape*
(trend / seasonality) instead of the absolute size. This also lets tree models
(Random Forest, XGBoost) handle series that grow over time.
"""
import numpy as np
from sklearn.ensemble import RandomForestRegressor
from sklearn.linear_model import LinearRegression
from xgboost import XGBRegressor

N_LAGS = 3
MODELS = ["linear", "random_forest", "xgboost"]


def _make_model(name):
    if name == "random_forest":
        return RandomForestRegressor(n_estimators=100, random_state=42)
    if name == "xgboost":
        return XGBRegressor(n_estimators=100, max_depth=3, learning_rate=0.1, random_state=42)
    return LinearRegression()


def _month_features(month):
    """Month of year as a circle (so December is next to January)."""
    angle = 2 * np.pi * (month - 1) / 12
    return [np.sin(angle), np.cos(angle)]


def _row(window, month):
    """One feature row from the last N values. month = calendar month of the value to predict (or None)."""
    scale = float(np.mean(window)) or 1.0
    feats = list(np.array(window) / scale)
    if month is not None:
        feats += _month_features(month)
    return feats, scale


def _month_of(index, start_month):
    return None if start_month is None else (start_month - 1 + index) % 12 + 1


def _build_table(y, start_month):
    X, t = [], []
    for i in range(N_LAGS, len(y)):
        feats, scale = _row(y[i - N_LAGS:i], _month_of(i, start_month))
        X.append(feats)
        t.append(y[i] / scale)
    return np.array(X), np.array(t)


def _fit_predict_next(name, history, start_month):
    """Train on `history` and predict the single next value."""
    X, t = _build_table(history, start_month)
    model = _make_model(name).fit(X, t)
    feats, scale = _row(history[-N_LAGS:], _month_of(len(history), start_month))
    return float(model.predict([feats])[0] * scale)


def _metrics(actual, predicted):
    a, p = np.array(actual), np.array(predicted)
    err = a - p
    ss_tot = float(np.sum((a - a.mean()) ** 2))
    return {
        "mae": round(float(np.mean(np.abs(err))), 2),
        "rmse": round(float(np.sqrt(np.mean(err ** 2))), 2),
        "mape": round(float(np.mean(np.abs(err / a)) * 100), 2),
        "r2": round(1 - float(np.sum(err ** 2)) / ss_tot, 4) if ss_tot else 0.0,
    }


def compare_models(series, start_month=None, test_size=None):
    """Walk-forward test: for each of the last `test_size` months, train only on the months before it
    and predict it. This mimics real use (no peeking into the future). Returns metrics per model."""
    y = list(map(float, series))
    n = len(y)
    test_size = test_size or min(6, max(2, n // 5))
    first_test = n - test_size
    actual = y[first_test:]

    results = {"naive": _metrics(actual, [y[i - 1] for i in range(first_test, n)])}  # "same as last month"
    for name in MODELS:
        preds = [_fit_predict_next(name, y[:i], start_month) for i in range(first_test, n)]
        results[name] = _metrics(actual, preds)
    return results


def forecast(series, horizon=3, model=None, start_month=None):
    """Compare all models, then forecast `horizon` months with `model` (default: lowest MAE)."""
    y = list(map(float, series))
    comparison = compare_models(y, start_month)
    best = min(MODELS, key=lambda m: comparison[m]["mae"])
    chosen = model if model in MODELS else best

    history = y[:]
    predictions = []
    for _ in range(horizon):  # one month at a time; each prediction becomes input for the next
        nxt = _fit_predict_next(chosen, history, start_month)
        predictions.append(round(nxt, 2))
        history.append(nxt)

    return {
        "model_used": chosen,
        "best_model": best,
        "predictions": predictions,
        "comparison": comparison,
    }
