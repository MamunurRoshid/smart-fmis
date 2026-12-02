"""Budget overrun risk: "at the current spending speed, will the budget run out before the year ends?"

Method (rule-based, fully explainable):
  1. speed      = average monthly spending (last 3 months if we have them, else spent / months passed)
  2. projected  = spent so far + speed x months left
  3. compare projected with the budget -> LOW / MEDIUM / HIGH
Every answer also lists the reasons, so an officer can see WHY it was flagged.
"""

HIGH_AT = 1.00    # projected spend above 100% of the budget
MEDIUM_AT = 0.90  # projected spend between 90% and 100%


def assess(budget, spent, elapsed_months, total_months=12, series=None):
    left = max(total_months - elapsed_months, 0)
    utilization = spent / budget if budget else 0.0
    time_used = elapsed_months / total_months if total_months else 0.0

    # spending speed per month
    if series and len(series) >= 3:
        speed = sum(series[-3:]) / 3
        speed_basis = "average of the last 3 months"
    elif elapsed_months > 0:
        speed = spent / elapsed_months
        speed_basis = "average since the start of the year"
    else:
        speed, speed_basis = 0.0, "no spending history yet"

    projected = spent + speed * left
    projected_ratio = projected / budget if budget else 0.0
    overrun = max(projected - budget, 0.0)

    # in which month will the money run out (counted from the start of the year)?
    runs_out_in = None
    if speed > 0 and spent < budget:
        extra_months = (budget - spent) / speed
        if extra_months <= left:
            runs_out_in = round(elapsed_months + extra_months, 1)
    elif spent >= budget:
        runs_out_in = float(elapsed_months)

    if projected_ratio > HIGH_AT or utilization >= 1:
        level = "HIGH"
    elif projected_ratio >= MEDIUM_AT:
        level = "MEDIUM"
    else:
        level = "LOW"

    reasons = [
        f"{utilization:.0%} of the budget is spent after {elapsed_months} of {total_months} months ({time_used:.0%} of the year).",
        f"Spending speed is {speed:,.0f} per month ({speed_basis}).",
        f"At this speed the year will end at {projected:,.0f}, which is {projected_ratio:.0%} of the budget.",
    ]
    if overrun > 0:
        reasons.append(f"Expected overrun: {overrun:,.0f}.")
    if runs_out_in is not None and spent < budget:
        reasons.append(f"The budget may run out around month {runs_out_in}.")
    if utilization > time_used + 0.10:
        reasons.append("Spending is running ahead of the calendar.")

    return {
        "risk_level": level,
        "utilization_pct": round(utilization * 100, 1),
        "time_elapsed_pct": round(time_used * 100, 1),
        "monthly_speed": round(speed, 2),
        "projected_total": round(projected, 2),
        "projected_pct": round(projected_ratio * 100, 1),
        "expected_overrun": round(overrun, 2),
        "runs_out_in_month": runs_out_in,
        "reasons": reasons,
    }
