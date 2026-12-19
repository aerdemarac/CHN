# CHN — Cyprus Health-Care Network

**Cyprus Health-Care Network (CHN)** is an island-wide public healthcare coordination platform and desktop application developed as an **undergraduate graduation project** at **Eastern Mediterranean University (EMU)**.

The platform unifies patient services, clinical case workflows, multi-hospital administration, and emergency response coordination across public hospitals in a single web and desktop experience.

---

## Project Overview

CHN connects patients, doctors, healthcare staff, and system administrators under one role-based network:

- **Patients** can register with email verification, manage profile details, open or track medical cases, book/reschedule/cancel appointments, submit feedback, and initiate emergency requests.
- **Doctors** manage department-scoped cases, record diagnoses and ICD codes, manage active/completed treatments, and oversee daily appointments.
- **Healthcare Staff** monitor hospital-scoped clinical schedules and claim, coordinate, and resolve island-wide emergency alerts.
- **Administrators** oversee public hospitals and standardized departments, manage user accounts and roles, audit emergency logs, and respond to user feedback and complaints.

---

## Core Features

- **Authentication & Security:** Session-based authentication with 30-minute inactivity timeout, email verification, brute-force lockout protection, account suspension enforcement, server-side input validation, and prepared-statement SQL queries.
- **Multi-Hospital & Role-Based Architecture:** Hospital and department scoping for clinical personnel alongside island-wide oversight for administrators and patient access across all public hospitals.
- **Case-Based Medical Records:** Structured case management featuring urgency triage tiers (`orange`, `yellow`, `green`), diagnoses, and treatment lifecycle rules.
- **Appointment Scheduling:** Slot-aware booking and rescheduling with database-level double-booking prevention and cancellation window enforcement.
- **Emergency Request & Audit System:** Supports both authenticated and guest requests with GPS/address verification workflows, island-wide pending alert queues, atomic hospital claiming, and fraud auditing.
- **Event-Driven Notifications:** Top-bar notification feed populated automatically on key clinical, appointment, emergency, and feedback actions.
- **Feedback & Support:** Unified portal for submitting feedback or complaints and issuing one-time official administrative responses.
- **Multi-Language Interface:** Full localization across **English (`EN`)**, **Turkish (`TR`)**, and **Russian (`RU`)**.
- **AI Health Assistant:** Integrated conversational assistant widget for general health guidance.
- **Desktop Client:** Cross-platform Electron desktop wrapper communicating with the same shared PHP backend.

---

## Technology Stack

- **Backend:** Procedural PHP 8+ (Fetch + JSON API architecture)
- **Database:** MySQL / MariaDB (PDO with prepared statements, transactions, and triggers)
- **Frontend:** Vanilla HTML5, CSS3, and JavaScript
- **Desktop:** Electron
- **Integrations:** PHPMailer (SMTP email delivery), Gemini API (AI assistant)

---

## Development Team

Developed as a graduation project at **Eastern Mediterranean University** by:

| Member | Primary Focus |
| :--- | :--- |
| **Abdullah Erdem** | Development Lead, Back-End & Database, QA & Testing |
| **İzgi Han** | Back-End & Database, API & Auxiliary Services |
| **Şevket Alp** | Front-End Development, QA & Testing |
| **Melik Cem** | Front-End Development, API & Auxiliary Services |

---

## Local Setup (XAMPP)

1. Install and start **Apache** and **MySQL** via XAMPP.
2. Clone or place the repository in your Apache web root (e.g., `htdocs/CHN`).
3. Copy `.env.example` to `config/.env` and configure your local database, SMTP, and API settings.
4. Create the `chn_db` database in MySQL / phpMyAdmin and import the provided schema and seed SQL files.
5. Open `https://localhost/CHN/` in your browser (or launch the Electron desktop client).

---

## Disclaimer

CHN is an **academic graduation project** built for educational and demonstration purposes using sample data. It is not intended for clinical diagnosis or to replace official healthcare providers or emergency services (**112**).
