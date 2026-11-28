# Top Bar Notifications — Backend & Frontend Integration

This document describes the live event-driven notification system powering `include/top-bar.php` and `js/topbar.js` using the 3-column `notification` table (`notification_id`, `user_id`, `message`).

---

## 1. Shared Notification Helpers (`backend/auth.php`)

- `chnCreateNotification(PDO $pdo, int $userId, string $message)`: Inserts a non-PII notification for one user inside the active PDO transaction.
- `chnCreateRoleNotification(PDO $pdo, string $role, string $message)`: Inserts a non-PII notification for all active, non-banned users of a given role.

---

## 2. Static Event-Driven Notification Triggers

All notifications are written inside the same PDO transaction as the triggering state change (no cron jobs or polling timers):

- **Appointments:**
  - `backend/book_appointment.php`: Notifies both patient and doctor on booking or rescheduling.
  - `backend/manage_appointment.php`: Notifies the doctor when a patient cancels; notifies the patient when a doctor cancels or completes.
- **Medical Cases, Diagnoses & Treatments:**
  - `backend/create_case.php`: Notifies the assigned doctor (when opened by patient) or the patient (when opened by doctor).
  - `backend/update_case.php`: Notifies the patient when a case is closed/reopened or its triage color changes.
  - `backend/add_diagnosis.php`: Notifies the patient when a new diagnosis note is added (without exposing clinical text).
  - `backend/manage_treatment.php`: Notifies the patient when a treatment is added or marked completed.
- **Feedback & Emergencies:**
  - `backend/create_feedback.php` & `backend/respond_feedback.php`: Notifies admins on new feedback and notifies the author when answered.
  - `backend/create_emergency.php` & `backend/manage_emergency.php`: Notifies `healthcare_staff` on new alerts and notifies registered callers when their alert is claimed or resolved.

---

## 3. Top Bar Loading & Clearing (`include/top-bar.php`, `js/topbar.js`)

- **Initial Load:** When a live authenticated session is active and `$chnNotifications` was not manually injected by a prototype page, `include/top-bar.php` queries the total count and newest 20 rows from `notification` for `$_SESSION['user_id']`.
- **GET `backend/get_notifications.php`:** Returns `{ notifications, total_count }` for the signed-in user.
- **POST `backend/clear_notifications.php`:** Hard-deletes either a single owned item (`notification_id`, enforced with `WHERE notification_id = :id AND user_id = :user_id`) or all notifications for the signed-in user (`clear_all: true`). `js/topbar.js` updates the badge count, dropdown list, and empty state dynamically without page reloads.
