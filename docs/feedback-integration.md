# Feedback & Support — Backend & Frontend Integration

This document describes the live Feedback & Support implementation in CHN (`pages/feedback.php`, `js/feedback.js`, `css/feedback.css`, `backend/create_feedback.php`, and `backend/respond_feedback.php`).

---

## 1. Access & Unified Page (`pages/feedback.php`)

- Protected by `requireRole(['patient', 'doctor', 'healthcare_staff', 'admin'], false)` (`backend/auth.php`).
- Unauthenticated users are redirected to `login.php`.
- The former redundant `pages/complaints-test.php` prototype (and its standalone assets/sidebar link) has been removed so `pages/feedback.php` is the single shared entry point for submitting feedback/complaints and replying to them.

---

## 2. Database Usage (`db/schema.sql`)

Uses the existing `feedback`, `response`, and `notification` tables without schema changes:
- **`feedback`**: `feedback_id`, `user_id`, `feedback_msg` (`VARCHAR(255)`), `feedback_date` (`DATE`).
- **`response`**: `response_id`, `feedback_id` (`UNIQUE` FK), `response_msg` (`VARCHAR(255)`), `response_date` (`DATE`).
- **`notification`**: Notifies active `admin` accounts when new feedback is submitted, and notifies the author when an admin responds.

---

## 3. Backend Endpoints

### A. `backend/create_feedback.php` (`POST` JSON)
- **Auth:** `requireRole(['patient', 'doctor', 'healthcare_staff'], true)`.
- **Validation:** Requires non-empty `feedback_msg` (`<= 255` UTF-8 characters) restricted to CHN's allowed English/Turkish Latin alphabet, digits, whitespace, and standard punctuation (`chnIsValidFeedbackText()`).
- **Transaction:** Inserts into `feedback` (`user_id = $_SESSION['user_id']`, `feedback_date = CURDATE()`) and creates notifications for active admins.
- **Responses:** `201 Created` (`ok: true`, created entry payload), `400 INVALID_CHARACTERS`, `422 INVALID_INPUT`, `401`/`403`, `500 SERVER_ERROR`.

### B. `backend/respond_feedback.php` (`POST` JSON)
- **Auth:** `requireRole(['admin'], true)`.
- **Validation:** Requires `feedback_id > 0` and valid `response_msg` (`<= 255` UTF-8 characters via `chnIsValidFeedbackText()`).
- **Send-Once Enforcement:** Locks the target `feedback` row (`FOR UPDATE`), verifies no row exists in `response` (`uq_response_feedback_id`), inserts the single read-only response (`response_date = CURDATE()`), and notifies the feedback author.
- **Responses:** `200 OK` (`ok: true`, created response payload), `400 INVALID_CHARACTERS`, `404 FEEDBACK_NOT_FOUND`, `409 ALREADY_ANSWERED`, `422 INVALID_INPUT`, `401`/`403`, `500 SERVER_ERROR`.

---

## 4. Frontend Behavior (`js/feedback.js`)

- **Non-admin (`patient`, `doctor`, `healthcare_staff`):** Validates the 255-character limit and permitted character set on `input`, `paste`, `blur`, and `submit`; submits via `fetch()` to `backend/create_feedback.php`; and prepends the new entry directly into the user's history list.
- **Admin (`admin`):** Displays summary metrics, search (`q`), and status filtering (`All`, `Pending response`, `Answered`), with inline **Respond** forms on pending items that POST to `backend/respond_feedback.php` and transition entries to a read-only answered state without reloading.
