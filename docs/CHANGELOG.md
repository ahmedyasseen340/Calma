# Changelog

Changes made to the backend and the database design, newest first.

## Database and API rebuilt from the Figma screens (database change)
The Figma screens (file Calma-UI-Design: pages Patient, Doctor and Main/Admin) are now the source of the design. ERD v4 is kept wherever the screens agree with it. This version **replaces** the ERD v4 migrations below, which were never pushed or run on Supabase: `2026_12_12_000001_apply_erd_v4_to_existing_tables` is now `2026_12_12_000001_update_tables_for_figma_screens`. Both migrations keep the existing Supabase data and have a full `down()`.

- `2026_12_12_000001_update_tables_for_figma_screens`
  - `users`: `first_name` + `last_name` stay; new **`birth_date`** (copied from `patients.dob` / `doctor_profiles.dob`).
  - `doctor_profiles`: `id_card_img` becomes **`national_id_front`**, new **`national_id_back`**; `phone` + `clinic_url` stay; new **`call_price`**, **`chat_price`** and **`submitted_at`**; `dob` removed.
  - `chat_messages`: `voice_path` + `voice_analysis` json (as in v4). `posts`: new **`updated_at`**.
- `2026_12_12_000002_create_consultation_tables`: **`doctor_schedules`** (one time range per day), **`doctor_chats`** (`trial_ends_at`, `paid_until`), **`doctor_chat_messages`**, **`calls`** (`duration_minutes`), **`payments`**, **`doctor_payouts`**, **`account_deletions`**.

Differences from ERD v4, each with the screen that causes it:
| v4 | Now | Screen |
|---|---|---|
| `users.name` | `first_name` + `last_name` | Sign up (patient and doctor): "First Name", "Second Name" |
| `contact_links` json | `phone` + `clinic_url` columns | Doctor sign up / Edit profile: "Clinic Phone Number", "Clinic Website URL" |
| `id_card_img` | `national_id_front` + `national_id_back` | Doctor sign up: "National ID (front and back)"; admin doctor request |
| free text specialization | 6 fixed specialties | Doctor sign up: specialization list |
| `doctor_schedules` with `slot_minutes`, `is_active`, many ranges | one time range per day, calls start every 30 minutes | Doctor "Set your availability" (day on/off, From/To) |
| call type voice/video, one length | voice only, 30 or 60 minutes, 30 = half the price; status `upcoming` | Patient "Book a Call" (Voice call, 1 hour / 30 min) |
| 3 free messages, 7-day chat, doctor can close the chat | 2-day free trial, then a monthly chat plan (`paid_until`, no auto-renew) | Patient chat "Free trial", "Monthly plan", "Subscriptions" (Renews on) |
| methods card, instapay, vodafone_cash | card, wallet, fawry (Fawry waits 24 hours, only for calls at least 24 hours ahead) | Patient "Payment method" |
| no table | `account_deletions` (reason only, no personal data) | Delete account: "Why are you leaving?" |
| no `posts.updated_at`, no `submitted_at` | added | "Edit Post"; admin "Submitted Date" |

Kept from v4 although the screens don't show them: `doctor_payouts` and the voice columns on `chat_messages`.

API:
- Register (patient JSON, doctor multipart with national ID front/back, certificate image or PDF, prices and availability), resubmit, profiles and `POST /api/delete-account` (`confirm`, optional `reason`, `details`).
- `GET|PUT /api/doctor/availability` replaces `/api/doctor/schedules`; `/api/doctors` search and specialization filter; `/api/doctors/{id}/slots?duration=30|60`; `/api/subscriptions`; `GET /api/posts/mine`; admin counts and the national ID documents.
- Docs: ERD (light/dark), schema mapping, `schema.sql`, `supabase-security.sql`, OpenAPI 5.0.0, Postman, `api-endpoints.md`, README files and `deployment.md`. 146 tests (SQLite and PostgreSQL 16).

## ERD & Schema v4 (replaced by the version above, never run): doctor consultations, calls and payments (database change)
Two new migrations, written so the existing Supabase data is kept (both have a full `down()`):
- `2026_12_12_000001_apply_erd_v4_to_existing_tables`
  - `users`: `first_name` + `last_name` become **`name`**; new **`birth_date`** (copied from the old `patients.dob` / `doctor_profiles.dob`).
  - `patients`: `dob` removed (now `users.birth_date`).
  - `doctor_profiles`: `phone` + `clinic_url` become **`contact_links`** json `{"phones": [...], "clinic_url": "..."}`; `dob` removed; `bio` is `TEXT` (still max 300 in the API); new **`call_price`** and **`chat_price`**. `photo` is kept (the screens use it).
  - `chat_messages`: `audio_path`, `emotion`, `emotion_score` become **`voice_path`** and **`voice_analysis`** json.
- `2026_12_12_000002_create_consultation_tables`: **`doctor_schedules`**, **`doctor_chats`**, **`doctor_chat_messages`**, **`calls`**, **`payments`**, **`doctor_payouts`**.

API:
- Register / profile / resubmit use `name`, `birth_date` (older than 16 for patients **and doctors**), `contact_links`, `call_price`, `chat_price`. Answers use the same names (`has_voice`, `voice_analysis`).
- Doctor working hours (`/api/doctor/schedules`), free slots (`/api/doctors/{id}/slots`), booking and running calls (`/api/calls`), doctor chats with files (`/api/doctor-chats`), payments (`/api/payments`), doctor money (`/api/doctor/payouts`), admin payments, payouts and refunds.
- Payments go through **Paymob** (card, Vodafone Cash, InstaPay; signed webhook) or a **fake** gateway for the demo (`PAYMENTS_DRIVER`). The doctor's payout is released 2 days after the session.
- Hourly job `php artisan payments:process` (and `POST /api/internal/payments/process` + `.github/workflows/process-payments.yml`): expires unpaid bookings after 30 minutes, marks missed calls, releases due payouts.
- Docs: new ERD (light/dark), schema mapping, `schema.sql`, OpenAPI, Postman and `api-endpoints.md`. 138 tests (SQLite and PostgreSQL 16).

## Server deployment and shared file storage (no database change)
- **Files in Supabase Storage:** `config/filesystems.php` keeps the disk names `local` (private) and `public`, and switches each one to a Supabase bucket with `PRIVATE_STORAGE=s3` / `PUBLIC_STORAGE=s3`. On a laptop nothing changes. Tests always use folders.
- **Docker + Render:** `backend/Dockerfile`, `render.yaml` and `docs/deployment.md` (step by step). The server gives the apps a stable `https://` address.
- **Forgot-password e-mail over HTTPS:** with `BREVO_API_KEY` the code is sent through Brevo's API (Render's free plan blocks SMTP). Without it the normal Laravel mailer is used.
- **Daily article import on a free host:** `POST /api/internal/articles/fetch` (secret `ARTICLE_CRON_TOKEN`) and the GitHub Actions workflow `.github/workflows/fetch-articles.yml`.

## Backend matched to the project chapters (no database change)
- **Anonymous patient posts:** a patient post never returns its author (`author: null`); doctor posts show the doctor. `GET /api/posts?type=doctor|patient`. `is_mine` marks the user's own posts.
- **Admin moderation:** `GET /api/admin/posts` (with the real author) and `DELETE /api/admin/posts/{id}`.
- **Admin dashboard:** `GET /api/admin/stats`, the doctor's file with the ID card and certificate (`GET /api/admin/doctors/{id}` and `/documents/{id_card|certificate}`), `GET /api/admin/patients`, delete a doctor or a patient (`DELETE`), approve/reject also with `PATCH`.
- **Doctors list for patients:** `GET /api/doctors` and `/api/doctors/{id}` (approved doctors only, with phone and clinic link).
- **Mood:** a low mood (1 or 2) returns a random positive challenge for the pop-up; `GET /api/patient/mood-logs/report` gives the weekly and monthly series, averages, a 3-day moving average and the comparison with the previous month.
- **Articles pipeline:** `php artisan articles:fetch` (scheduled daily) imports RSS/Atom feeds from `ARTICLE_FEEDS` and categorizes the articles by keywords.
- **Security:** a doctor who is not `active` is refused by every protected route, also with an old token; rejecting a doctor logs them out.

## Database moved to PostgreSQL (Supabase)
- The team database is now **PostgreSQL on Supabase** (one shared database) instead of a local MySQL. `docs/database/schema.sql` is rewritten for PostgreSQL; the tables and columns are the same.
- New `docs/database/supabase-security.sql` turns on Row Level Security on every table so the Supabase public API cannot read or write them.
- **Emails are saved in lower case** (middleware + model + a one-time migration), because PostgreSQL treats `A@x.com` and `a@x.com` as different. Login, register, forgot password and the doctor re-submit are case-insensitive.
- `.env.example` and the READMEs describe the Supabase connection and the rules for a shared database.

## Delete my account
- `POST /api/auth/delete-account` (patient or doctor, needs the current password) deletes the account and all its data for good: profile, chat messages and voice recordings, mood logs, completed challenges, posts, and a doctor's ID card, certificate and photo. No database change (uses the existing `ON DELETE CASCADE`).

## Profile rules, rejected doctors, 3-screen forgot password
(Names below are the ones before ERD v4: `first_name`/`last_name` are now `name`, `dob` is `birth_date`, `phone`/`clinic_url` are `contact_links`.)
- **Patient** edits `first_name`, `last_name`, `dob` (still older than 16) and `marital_status`. Email and gender can no longer be edited.
- **Doctor** edits `first_name`, `last_name`, `phone`, `clinic_url`, `bio` (max 300), `photo` and `specialization`. Email cannot be edited. Changing the specialization sends the doctor back to `pending` (logged out until an admin approves again); any other change stays `active`.
- **Rejected doctor:** login answers `403` with `status: rejected` and `can_resubmit: true`. New `POST /api/auth/doctor/resubmit` lets the doctor send all the data again; the profile goes back to `pending`.
- **Forgot password** is now the 3 screens: email, then code (`POST /api/auth/verify-reset-code`, new), then new password + confirmation. Clear messages for a wrong email/code and for passwords that do not match.
- Removed the "email change with current password" option (the email is not editable any more). No database change.

## Edit or delete my posts, change specialization
- `POST /api/posts/{id}` edits and `DELETE /api/posts/{id}` removes a post. Only the author can; everyone else gets 403. No database change.
- A doctor can now change the `specialization`. The account then goes back to `pending`, the doctor is logged out, and an admin has to approve again.

## Edit own profile
- Patients (`POST /api/patient/profile`) and doctors (`POST /api/doctor/profile`) can edit their own data. Send only the fields to change.
- Changing the email needs the current password. New `POST /api/auth/change-password` (logs out the other devices).
- Role, doctor status and admin-verified data (specialization, date of birth, ID card, certificate) cannot be edited by the user.
- A new doctor photo replaces and deletes the old one. No database change.

## Doctor profile
- `contact_links` (JSON) split into two columns: `phone` and `clinic_url`.
- New `photo` (profile picture, public) and `bio` (max 300 characters) columns. Phone and photo are required when a doctor registers.
- Migration `update_doctor_profiles_contact_photo_bio` moves existing data to the new columns.

## Voice messages in the chatbot
- `POST /api/patient/chat/voice`: the patient records a message, the AI service transcribes it and detects the emotion in the tone of voice.
- New `chat_messages` columns: `audio_path`, `emotion` (`happy`, `sad`, `angry`, `anxious`, `neutral`), `emotion_score`.
- Recordings are stored privately and only the owner can play them back.

## Forgot password
- `POST /api/auth/forgot-password` and `POST /api/auth/reset-password` with a 6-digit code sent by email.
- Uses Laravel's built-in `password_reset_tokens` table (no new table).

## Posts
- New `posts` table. Patients and doctors can write and read posts.

## Patient data
- `patients` gets `dob`, `gender` (`male`, `female`) and `marital_status` (`single`, `married`).
- The patient must be older than 16 years at registration.

## Users
- `users.name` replaced by `first_name` and `last_name`.

## Initial backend
- Authentication with roles (patient, doctor, admin), admin approval of doctors.
- Text chat with the AI service, mood logs, daily challenges, articles, categories and audios.
