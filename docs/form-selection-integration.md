# Form Selection

## Overview

Form selection controls which registered clinical forms and Layout-Based Forms (LBFs) the Patient Chart Summary collects. It helps focus summary requests on relevant form types.

It is not a complete control for every chart source. The module also collects standard chart sections, such as problems, medications, allergies, and vitals, outside the form selector.

## Who uses form selection

An OpenEMR administrator with the required `admin` / `super` access configures form selection. Clinicians use the resulting summaries from the patient chart.

## Set up form selection

1. In OpenEMR, open the **Modules** menu and select **Data Forms Selector**.
2. On the **Forms Discovery & Selection** page, review the checkboxes under **Registered Forms** and **Layout-Based Forms (LBF)**.
3. Select the form types that should be collected. The page lists forms available in the OpenEMR site.
4. Review the **Data Field Options** section. The page provides **Exclude empty/zero fields**, but it does not provide controls to select individual fields.
5. Select **Save Configuration**.

The **Data Forms Selector** menu item is shown to users with `admin` / `super` access. The current page and save action do not check this access separately. Confirm direct-route access controls before production use. See the [developer guide](developer-guide.md) for module details.

## Default behavior

If no forms are selected, the current collection behavior includes all registered and layout-based form types. An empty selection does not mean “collect no forms.”

The selector does not let an administrator choose individual fields. **Exclude empty/zero fields** is the only field-related option. Its effect is not applied consistently, so do not rely on it as a guaranteed filter.

## How selected forms reach a summary

When a clinician requests a summary, the module follows this flow:

**Collect chart data and selected form records → de-identify and check the request → send a formatted request to the configured AI provider (currently OpenAI) → store the generated summary for reuse**

The module also caches collected chart data locally. The configured **Cache Duration (seconds)** controls cache duration.

Form selection filters which form records are collected. It does not disable separate chart sections, such as demographics, problems, medications, allergies, vitals, labs, and social history. The current summary request uses some of those standard sections. It does not currently include the extracted values from selected form records in the provider prompt. See [Current limits and planned improvements](#current-limits-and-planned-improvements).

## What clinicians see

The **Patient Chart Summary** widget appears in the patient chart. It offers **Select Timeframe** with **Last 3 Months**, **Last 6 Months**, **Last 1 Year**, **Last 2 Years**, and **All Available Data**. No timeframe is preselected; the clinician must choose one before generating a summary.

The clinician selects **Generate AI Summary** to request a summary. The widget shows the request status and, when generation succeeds, a **View Full Summary** link. The full summary page displays the generated text and its generated time.

The request asks the provider to organize the summary into problems, medications, allergies, recent diagnostics, recent encounters, clinical trends, and assessment and recommendations. The result depends on the data that the current request actually includes. The timeframe filters date-based records where supported; it does not limit every chart section.

For clinician workflow and safe use, see the [Using summaries](../README.md#using-summaries) section in the README.

## Privacy and safety

The module runs de-identification before it sends a summary request to the configured AI provider. It removes known direct identifiers, keeps limited clinical context such as age and sex, and checks for common identifying patterns. If that check finds a pattern, the request stops.

The provider receives a formatted, de-identified request, not the raw chart record. However, the check is pattern-based. It cannot guarantee that all identifying details in clinical free text or other data have been removed. Treat the request as external processing. Confirm that the provider and workflow meet organizational privacy requirements before use.

Collected chart data and generated summaries are cached locally. Protect the OpenEMR site and its cache storage under the organization’s normal access and retention controls. Clinicians must verify generated content against the patient chart and use clinical judgment.

## Current limits and planned improvements

### Current limits

- The selector filters form records, but it does not control every chart section collected for a summary.
- The current provider prompt does not include extracted values from selected forms. It can include the names of selected form types as context.
- The page does not offer individual field selection. The effect of **Exclude empty/zero fields** is not consistent.
- Timeframe filters do not apply to every chart section. A cached summary may also be reused across timeframe choices until it expires.
- **All Available Data** removes the date cutoff, but collection and prompt limits still apply.
- The de-identification check looks for common patterns. It is not a guarantee that every identifying detail is removed.

### Planned

- Add field-level selection and a preview of the data that will be used.
- Apply form and field choices consistently to the data sent for summarization.
- Make cache behavior reflect the selected timeframe and form configuration.
- Strengthen privacy checks for clinical free text and document the approved provider workflow.
