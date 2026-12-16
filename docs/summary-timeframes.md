# Choose a timeframe for a summary

The timeframe selector appears in the Patient Chart Summary widget on the patient demographics page. It sits above **Generate AI Summary**.

## Generate a summary for a timeframe

1. Open the patient's chart and go to the demographics page.
2. In the Patient Chart Summary widget, choose a timeframe. No timeframe is preselected, and a summary cannot be generated without one:
   - Last 3 Months
   - Last 6 Months
   - Last 1 Year
   - Last 2 Years
   - All Available Data
3. Select **Generate AI Summary**.
4. When generation finishes, select **View Full Summary**.

## Timeframe is required

The module does not assume a timeframe. If a request has no timeframe or an unsupported one, it returns an error and does not call the AI provider. Supported values are `3 months`, `6 months`, `1 year`, `2 years`, `5 years`, and `all`. Opening the summary page shows only an existing saved summary; it never generates one.

## Change the timeframe

1. Choose a different timeframe in the widget.
2. Select **Generate AI Summary** again.
3. Review the new result.

## Get a fresh summary

Select **Generate AI Summary** to request a new summary. Generation does not reuse an existing cached summary because its timeframe is not stored. Viewing a saved summary can still use the cache. The cache duration is set by an administrator and defaults to one hour.

The widget does not show which timeframe produced the latest saved summary. Do not assume it matches the timeframe you selected.

## What the timeframe changes

The selected timeframe limits the date range for many dated chart records. It also tells the configured model to focus on that period. It does not limit every part of the chart. For example, demographics, allergies, and social history are not limited by the selected timeframe.

## Privacy

The module de-identifies patient data before it sends the data to the configured AI provider, either OpenAI or a local model.
