# Patient Treatments Integration

Patient-only read-only page listing all treatments across the signed-in patient's medical cases, with server-side filtering.

## Access & Navigation
- **Role:** `patient` only (`requireRole(['patient'], false)`).
- **Sidebar entry:** `treatments` in `include/sidebar-menu-manager.php` under the Patient `health` group (`nav.treatments` in `lang/{en,tr,ru}.php`).

## Files
- **Page:** `pages/treatments.php`
- **Stylesheet:** `css/treatments.css`
- **Translations:** `lang/en/treatments.php`, `lang/tr/treatments.php`, `lang/ru/treatments.php` (plus shared `cases.*` labels from `lang/*/cases.php`)

## Filtering & Queries
All queries are scoped to the authenticated patient (`p.user_id = :user_id`) using parameterized PDO:
- **Status (`status`):** `''` (all), `'active'`, or `'inactive'` (`Completed`).
- **Date range (`start_date`, `end_date`):** Validated with `YYYY-MM-DD` format + `checkdate()`, and rejects `start_date > end_date`. Filters `t.treatment_date`.
- **Department (`department`):** Whitelisted against departments where the patient actually has at least one treatment.
- **Ordering:** `t.treatment_status ASC` (`active` first), then `t.treatment_date DESC, t.treatment_id DESC`.

## Card Details & Linking
Each treatment card displays the description, status badge, a deep link to `medical-cases.php?case=<id>#case-details`, treatment date, completion date (when completed), responsible doctor, hospital, and localized department name.
