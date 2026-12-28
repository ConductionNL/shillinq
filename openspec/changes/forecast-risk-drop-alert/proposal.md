# Forecast-shortfall alert at quarter end

A quarter-end batch whose year-end forecast is under the 1225-hour norm raises a `FORECAST_RISK_DROP` alert next to the informative `QUARTER_END` alert. The register lists the type but no code emitted it.

Decision: the quarter-end notice stays; the shortfall alert accompanies it at warning urgency. The service is renamed to `HoursAlertService` (`buildQuarterAlert`), as class names are English.

Story: ConductionNL/shillinq#4469
