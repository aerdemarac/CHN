# Dashboard — Backend Integration

This document describes the live role-based Dashboard (`pages/dashboard.php`) and its integration across authentication, hospital scoping, and database queries.

---

## 1. Authentication & Routing (`pages/dashboard.php`)

- Protected by `requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], false)` (`backend/auth.php`).
- Unauthenticated requests redirect to `login.php`.
- Prototype `pages/dashboard-test.php` was removed and replaced by `pages/dashboard.php`; `chnDashboardUrlForRole()` in `backend/auth.php`, `include/sidebar-menu-manager.php`, and `pages/appointments.php` now route directly to `pages/dashboard.php`.

---

## 2. Role-Based Live Data Queries

- **Patient:**
  - Upcoming (`pending` / `confirmed` from `CURDATE()` onward) and `completed` appointment counts from `appointment` joined with `doctor`, `user`, and `department` (`chnDepartmentLabel()`).
  - Medical cases sorted by state (`open` first) and triage tier (`orange` → `yellow` → `green`), showing latest `treatment_desc` (or `case_description` fallback).
  - Latest 2 submitted `feedback` items with response status (`response_date`).
- **Doctor:**
  - Scoped to the doctor's `department_id` and `doctor_id` via `chnGetUserHospitalScope()`.
  - Today's active appointments (`CURDATE()`, excluding `cancelled`) and open department cases with live search & tier filter (`js/dashboard.js`).
- **Healthcare Staff:**
  - Scoped via `chnGetUserHospitalScope()`.
  - Emergency alerts showing island-wide `pending` (`hospital_id IS NULL`) alerts and hospital-owned alerts (`gps_location`, `manual_address`, `account_address`, or `anon_name` / `Anonymous`).
  - Open case counts grouped by triage tier (`orange`, `yellow`, `green`) and today's hospital schedule.
- **Admin:**
  - User counts grouped by `role`, total establishment staff count, unanswered feedback count, and the 4 latest feedback items (open items first, linking to `feedback.php?view=pending`).
