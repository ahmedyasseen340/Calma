# Calma API endpoints

REST API of the Laravel backend (83 endpoints, built from the Figma screens on top of the supervisor ERD & Schema v4). The machine-readable version is [`api/openapi.yaml`](api/openapi.yaml)
(open it on https://editor.swagger.io) and a ready Postman collection is in [`api/psych-api.postman_collection.json`](api/psych-api.postman_collection.json).

## Conventions
- **Base URL (local):** `http://localhost:8000`, every path starts with `/api`.
- **Headers on every request:** `Accept: application/json`. After login also `Authorization: Bearer <token>`.
- **Body:** JSON, except where a file is uploaded (`multipart/form-data`): doctor registration, doctor profile photo, articles, audios and voice messages.
- **Updates use `POST`** (not PUT), because PHP does not read file uploads sent with PUT. `/api/doctor/availability` (JSON only) accepts both `PUT` and `POST`.
- **Time:** the app shows Egypt time (`Africa/Cairo`); the API stores and returns UTC (`...Z`).
- **Roles:** `patient`, `doctor`, `admin`. A doctor can log in only after an admin approves the account.
- **Errors:** `401` not logged in, `403` wrong role (or doctor not approved yet), `404` not found / not yours, `422` validation (`{"message": "...", "errors": {"field": ["..."]}}`), `429` too many requests.

## Authentication

| Method | URL | Who | What it does |
|---|---|---|---|
| POST | `/api/auth/change-password` | Any logged-in user | Change my password |
| POST | `/api/auth/delete-account` | Patient or doctor | Delete my account (patient or doctor) |
| POST | `/api/auth/doctor/resubmit` | Public (a rejected doctor) | Rejected doctor: register the data again |
| POST | `/api/auth/forgot-password` | Public | Forgot password, screen 1: email the 6-digit code |
| POST | `/api/auth/login` | Public | Login |
| POST | `/api/auth/logout` | Any logged-in user | Logout (revokes the current token) |
| GET | `/api/auth/me` | Any logged-in user | Current user |
| POST | `/api/auth/register` | Public | Register a patient or a doctor |
| POST | `/api/auth/reset-password` | Public | Forgot password, screen 3: set the new password |
| POST | `/api/auth/verify-reset-code` | Public | Forgot password, screen 2: confirm the code |

## Admin

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/admin/doctors` | Admin | Doctor Registration Requests (`?status=`) with `counts` |
| GET | `/api/admin/doctors/{doctor}` | Admin | Open a doctor's file |
| DELETE | `/api/admin/doctors/{doctor}` | Admin | Delete a doctor and all his data |
| POST | `/api/admin/doctors/{doctor}/approve` | Admin | Approve a doctor (status=active) |
| PATCH | `/api/admin/doctors/{doctor}/approve` | Admin | Approve a doctor (status=active) (PATCH, same as POST) |
| GET | `/api/admin/doctors/{doctor}/documents/{type}` | Admin | View `national_id_front`, `national_id_back` or `certificate` (private file) |
| POST | `/api/admin/doctors/{doctor}/reject` | Admin | Reject a doctor (status=rejected) |
| PATCH | `/api/admin/doctors/{doctor}/reject` | Admin | Reject a doctor (status=rejected) (PATCH, same as POST) |
| GET | `/api/admin/patients` | Admin | List patients |
| DELETE | `/api/admin/patients/{patient}` | Admin | Delete a patient and all his data |
| GET | `/api/admin/posts` | Admin | Moderation: all posts with the real author |
| DELETE | `/api/admin/posts/{post}` | Admin | Delete any post |
| GET | `/api/admin/stats` | Admin | Dashboard statistics |
| GET | `/api/admin/payments` | Admin | All payments (`?status=`, `?type=call\|chat`) |
| POST | `/api/admin/payments/{payment}/refund` | Admin | Refund a paid payment (the doctor's payout is cancelled) |
| GET | `/api/admin/payouts` | Admin | All doctor payouts (`?status=held\|released\|cancelled`) |

## Admin: content management

| Method | URL | Who | What it does |
|---|---|---|---|
| POST | `/api/admin/articles` | Admin | Create article |
| POST | `/api/admin/articles/{article}` | Admin | Update article (POST so uploads work) |
| DELETE | `/api/admin/articles/{article}` | Admin | Delete article |
| POST | `/api/admin/audios` | Admin | Upload audio |
| POST | `/api/admin/audios/{audio}` | Admin | Update audio |
| DELETE | `/api/admin/audios/{audio}` | Admin | Delete audio |
| POST | `/api/admin/categories` | Admin | Create category |
| POST | `/api/admin/categories/{category}` | Admin | Update category |
| DELETE | `/api/admin/categories/{category}` | Admin | Delete category |

## Content (read only)

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/articles` | Any logged-in user | List articles (paginated) |
| GET | `/api/articles/{article}` | Any logged-in user | Get article |
| GET | `/api/audios` | Any logged-in user | List audios (paginated) |
| GET | `/api/audios/{audio}` | Any logged-in user | Get audio |
| GET | `/api/categories` | Any logged-in user | List categories |

## Posts

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/posts` | Patient or doctor | All Posts (`?type=`), or Your Posts with `?mine=1` (patient posts are anonymous) |
| POST | `/api/posts` | Patient or doctor | Create a post (patient or doctor) |
| GET | `/api/posts/{post}` | Patient or doctor | Get one post |
| POST | `/api/posts/{post}` | The post's author | Edit my post |
| DELETE | `/api/posts/{post}` | The post's author | Delete my post |

## Patient

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/doctors` | Patient | Doctors list (`?search=` name or specialty, `?specialization=`) |
| GET | `/api/doctors/{doctor}` | Patient | Doctor Profile: About, contacts, 2-day trial, plans and the week |
| GET | `/api/doctors/{doctor}/slots?date=YYYY-MM-DD&duration=60` | Patient | Book a Call: start times of one day (30 or 60 minutes) |
| GET | `/api/subscriptions` | Patient | Subscriptions (chat plans, Renews on) and Payment History |
| GET | `/api/payments` | Patient | My payments |
| GET | `/api/payments/methods` | Patient | Payment methods that work now (`card`, `wallet`, `fawry`) |
| GET | `/api/payments/{payment}` | Patient | One of my payments |
| GET | `/api/patient/challenges` | Patient | List challenges |
| POST | `/api/patient/challenges/{challenge}/complete` | Patient | Mark a challenge as completed |
| GET | `/api/patient/chat` | Patient | Chat history (newest first, paginated) |
| POST | `/api/patient/chat` | Patient | Send a message to the chatbot |
| POST | `/api/patient/chat/voice` | Patient | Send a voice message (tone-of-voice analysis) |
| GET | `/api/patient/chat/{message}/audio` | Patient | Play back one of my own recordings |
| GET | `/api/patient/mood-logs` | Patient | Mood logs (paginated) |
| POST | `/api/patient/mood-logs` | Patient | Log mood |
| GET | `/api/patient/mood-logs/report` | Patient | Mood report for the charts |
| POST | `/api/patient/profile` | Patient | Edit my own data (patient) |

## Doctor

| Method | URL | Who | What it does |
|---|---|---|---|
| POST | `/api/doctor/profile` | Doctor | Edit my own data (doctor) |
| GET | `/api/doctor/availability` | Doctor | Appointments & Pricing: my week and my two prices |
| PUT | `/api/doctor/availability` | Doctor | Replace the week and/or the prices |
| POST | `/api/doctor/availability` | Doctor | Same as PUT |
| GET | `/api/doctor/payouts` | Doctor | My money: held, released and the next release date |

## Doctor chats and calls (patient and doctor)

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/doctor-chats` | Patient or doctor | My chats, newest message first, with `unread_count` |
| POST | `/api/doctor-chats` | Patient | Open (or get) my chat with a doctor `{"doctor_id"}` (starts the 2-day free trial) |
| GET | `/api/doctor-chats/{chat}` | Both sides of the chat | One chat |
| GET | `/api/doctor-chats/{chat}/messages` | Both sides | Messages (newest first, paginated); marks the other side's messages as read |
| POST | `/api/doctor-chats/{chat}/messages` | Both sides | Send `message` and/or `file` (multipart) |
| GET | `/api/doctor-chats/{chat}/messages/{message}/file` | Both sides | Download a file sent in the chat (private) |
| POST | `/api/doctor-chats/{chat}/pay` | Patient | Pay the monthly chat plan `{"method"}` |
| GET | `/api/calls` | Patient or doctor | My calls (`?status=`, `?upcoming=1`, `?date=` for the doctor home with `summary`) |
| POST | `/api/calls` | Patient | Book a voice call (30 or 60 minutes) in a free time and pay for it |
| GET | `/api/calls/{call}` | Both sides | One call with its payment |
| POST | `/api/calls/{call}/cancel` | Both sides | Cancel (patient: at least 12 hours before; the money is refunded) |
| POST | `/api/calls/{call}/start` | Doctor | Start an `upcoming` (paid) call (from 10 minutes before its time) |
| POST | `/api/calls/{call}/end` | Both sides | End the call (the doctor's money is released 2 days later) |

## Server only

| Method | URL | Who | What it does |
|---|---|---|---|
| POST | `/api/payments/paymob/webhook` | Paymob (signed with HMAC) | Paymob tells us a payment succeeded or failed |
| POST | `/api/internal/payments/process` | GitHub Actions (`X-Cron-Token`) | Hourly: expire unpaid bookings, mark missed calls, release payouts |
| POST | `/api/internal/articles/fetch` | GitHub Actions (`X-Cron-Token`) | Daily article import |

## Main request bodies

### Register a patient: `POST /api/auth/register` (JSON)
```json
{
  "first_name": "Ahmed", "last_name": "Ali",
  "email": "ahmed@example.com",
  "password": "password123", "password_confirmation": "password123",
  "role": "patient",
  "birth_date": "2000-05-20",
  "gender": "male",
  "marital_status": "single"
}
```
- `birth_date`: the user must be **older than 16 years**, otherwise `422` (same rule for doctors).
- `gender`: `male` or `female`. `marital_status`: `single` or `married`.
- The response contains `user` (with `name` = first + last name and a calculated `age`) and `user.patient`, and a `token`.

### Register a doctor: `POST /api/auth/register` (multipart/form-data)
The six "Doctor Registration" screens are sent in **one** request at the end:

| Field | Required | Notes |
|---|---|---|
| first_name, last_name, email, password, password_confirmation | yes | `role` = `doctor` (screen 1) |
| birth_date | yes | older than 16 years (screen 1) |
| specialization | yes | one of: `General Psychiatry`, `Depression & Mood Disorders`, `Anxiety & Panic Disorders`, `Child & Adolescent Psychiatry`, `Addiction Psychiatry`, `Geriatric Psychiatry` (screen 2) |
| phone | yes | clinic phone, 8 to 15 digits, may start with `+` (screen 3) |
| clinic_url | no | clinic website (screen 3) |
| bio | no | About, **max 300 characters** (screen 3) |
| national_id_front, national_id_back | yes | images up to 4 MB, private (screen 4) |
| certificate_img | yes | image **or PDF** up to 4 MB, private (screen 4) |
| photo | yes | profile picture, image up to 4 MB, public (screen 4) |
| availability | yes | the week (screen 5): `availability[0][day_of_week]=mon`, `availability[0][start_time]=16:00`, `availability[0][end_time]=21:00`, ... One range per day, Egypt time; a day that is not sent is Unavailable |
| call_price | yes | EGP for **1 hour** voice call; the 30-minute call costs half (screen 6) |
| chat_price | yes | EGP for **one month** of chat (screen 6) |

The response has no token: the status is `pending` until an admin approves. Login answers `403` with `status: pending` (or `status: rejected` + `can_resubmit: true`, see below).

### Edit my own data
Send **only the fields you want to change**. Fields that are not allowed are ignored. The answer contains the updated `user`.

| | Can edit | Cannot edit |
|---|---|---|
| **Patient:** `POST /api/patient/profile` | `first_name`, `last_name`, `birth_date` (still **older than 16**), `marital_status` | `email`, `gender` |
| **Doctor:** `POST /api/doctor/profile` (multipart when sending a photo) | `first_name`, `last_name`, `birth_date`, `specialization`, `phone`, `clinic_url` (send it empty to clear), `bio` (**max 300 characters**), `photo`, `call_price`, `chat_price` | `email`, national ID, certificate, `status` |

The doctor edits the week and the prices together in **Appointments & Pricing** (`/api/doctor/availability`, below).

- **Doctor + specialization:** if the specialization really changes, the account goes back to `pending`. The answer has `requires_approval: true`, the doctor is logged out, and cannot log in until an admin approves again. **Any other change keeps the doctor `active`.**
- A new photo replaces (and deletes) the old one.
- Change password: `POST /api/auth/change-password` with `{"current_password", "password", "password_confirmation"}`. The other devices are logged out.

### Rejected doctor: register the data again
1. The admin rejects a doctor. When that doctor tries to log in, the answer is `403` with `{"status": "rejected", "can_resubmit": true}`. The app shows a button **"إعادة تسجيل البيانات"**.
2. The button opens a form with the registration data (first and last name, birth_date, specialization, phone, clinic_url, bio, photo, national ID front and back, certificate; the week and the prices are optional here) **plus the doctor's email and password** (to prove who they are).
3. `POST /api/auth/doctor/resubmit` (multipart/form-data) sends everything. The profile becomes `pending` again (old files are deleted) and shows up in the admin's pending list. Only a **rejected** doctor can use it, anyone else gets `403`.

### Delete my account
`POST /api/auth/delete-account` (patient or doctor; an admin gets `403`):
```json
{ "current_password": "...", "confirm": true, "reason": "found_another_app", "details": "optional text" }
```
- `confirm` must be `true` ("I understand my account can't be recovered"). `reason` (optional, "Why are you leaving?"): `not_useful`, `privacy_concerns` or `found_another_app`. `details` = "Tell us more" (optional, max 1000).
- When a reason or details are sent, they are saved in `account_deletions` with the role and the date only, **without** any link to the deleted user.
- **Permanent.** Deletes the account and everything that belongs to it: patient or doctor profile, chat messages and **voice recordings**, mood logs, completed challenges, posts, doctor chats (with their files) and calls, and for a doctor the national ID, certificate and photo. Payments stay as money records (their `chat_id` / `call_id` become `null`).
- All login tokens stop working immediately. The same email can register again later.

### Chat: `POST /api/patient/chat` (JSON) and `POST /api/patient/chat/voice` (multipart)
```json
{ "message": "أنا حاسس بقلق النهارده" }
```
Voice: send the recording in the `audio` field (mp3, wav, m4a, aac, ogg, webm, 3gp, amr, up to 10 MB). Response:
```json
{
  "chat": {
    "id": 12, "message": "أنا حاسس إني تعبان قوي", "reply": "أنا معاك، احكيلي أكتر",
    "is_danger": false, "has_voice": true,
    "voice_analysis": {"emotion": "sad", "emotion_score": 0.87}, "created_at": "2026-11-01T20:15:00.000000Z"
  },
  "ai_available": true
}
```
`voice_analysis.emotion` is one of `happy`, `sad`, `angry`, `anxious`, `neutral` (or `null`). It is an estimate from the tone of voice, not a diagnosis.

### Forgot password: 3 screens
| Screen | What the user does | Request | Answers |
|---|---|---|---|
| **1** | types the email and presses *Send code* | `POST /api/auth/forgot-password` `{"email"}` | `200` always (same answer whether or not the email exists). The app opens screen 2. |
| **2** | types the 6 digits and presses *Confirm* | `POST /api/auth/verify-reset-code` `{"email", "code"}` | wrong email or wrong/expired code: `422` with **"الإيميل أو الكود غير صحيح."** (the user stays on screen 2). Right code: `200 {"valid": true}` and the app opens screen 3 (keep the email and code in memory). |
| **3** | types the new password and its confirmation, presses *Save* | `POST /api/auth/reset-password` `{"email", "code", "password", "password_confirmation"}` | the two are different: `422` on `password` with **"كلمة المرور الجديدة وتأكيدها لازم يكونوا متطابقين."** Success: `200`, and the app opens the **login screen**. |

- The code is 6 digits, valid for 15 minutes, and 5 wrong guesses (on screen 2 or 3) cancel it.
- Verifying the code does **not** use it up; it is used up when the password is changed. After a reset, all old login tokens stop working.
- In development the email is written to `storage/logs/laravel.log` (`MAIL_MAILER=log`).

### Posts (patient posts are anonymous)
`POST /api/posts` with `{"content": "..."}`; `GET /api/posts?type=doctor|patient` (newest first, 15 per page) or `GET /api/posts?mine=1` (Your Posts); edit with `POST /api/posts/{id}` and delete with `DELETE /api/posts/{id}` (only the author).

Every post:
```json
{
  "id": 7, "type": "patient", "is_anonymous": true, "is_mine": false,
  "content": "تجربتي مع القلق...", "created_at": "2026-11-15T10:00:00.000000Z", "updated_at": null,
  "author": null
}
```
- **Patient post:** `author` is always `null`. No name and no id of the writer is ever returned, to anyone. `is_mine` is `true` only for the writer, so the app knows which posts they can edit or delete.
- **Doctor post:** `type: "doctor"`, `is_anonymous: false`, and `author` = `{doctor_id, name, specialization, photo_url}`.
- `updated_at` is `null` until the author edits the post (the app can show "edited").
- **Admin moderation:** `GET /api/admin/posts` returns every post **with the real author** (the admin sees who wrote an anonymous post) and `DELETE /api/admin/posts/{id}` removes any post. There is no "hide": a post is deleted.

### Mood: pop-up challenge and report
- `POST /api/patient/mood-logs` answers `{ "mood_log": {...}, "challenge": {...} }`. When `mood_score` is **1 or 2**, `challenge` is a random positive challenge (show it as a pop-up); otherwise it is `null`.
- `GET /api/patient/mood-logs/report` returns what the charts need: `weekly` (last 7 days) and `monthly` (last 30 days), each with `average`, `entries` and `days` (one row per day: `date`, `average`, `entries`, `moving_average` = average of the last 3 days with data; `null` where there is no data); `previous_month` (the 30 days before) and `comparison` = `{difference, trend}` with `trend` = `up`, `down` or `same`.

### Doctors for patients
`GET /api/doctors?search=sarah` lists **approved doctors only**, each as `{id, name, specialization, bio, phone, clinic_url, call_price, chat_price, photo_url}`. `?search=` looks in the name and the specialty ("Search by name or specialty"); `?specialization=` filters by one specialty. Date of birth, status and documents are never shown.

`GET /api/doctors/{id}` (Doctor Profile, 404 if not approved) adds:
- `free_trial_days`: `2` ("2-day free chatting trial").
- `plans` ("Choose a Plan"): `[{plan: "chat", title: "Chat with the doctor", price, period: "month"}, {plan: "call_60", title: "1h Voice Call", price, minutes: 60}, {plan: "call_30", title: "30mins Voice Call", price, minutes: 30}]`. The 30-minute price is half of `call_price`.
- `availability`: the seven days, Monday first, `[{day_of_week, available, start_time, end_time}]`.

### Admin dashboard
- `GET /api/admin/stats`: `patients`, `doctors {active, pending, rejected}`, `posts`, `articles`, `audios`, `calls`, `payments` and `payouts` totals.
- Review a doctor: `GET /api/admin/doctors?status=pending` (newest request first by `submitted_at`, plus `counts: {pending_requests, registered_doctors, verified_profiles}`), open the file with `GET /api/admin/doctors/{id}` (it has links to the documents), view each one with `GET /api/admin/doctors/{id}/documents/national_id_front`, `.../national_id_back` or `.../certificate` (private files, admin only).
- Decide: approve or reject with `POST` **or** `PATCH` on `/api/admin/doctors/{id}/approve` and `/reject`. Rejecting logs the doctor out at once. `DELETE /api/admin/doctors/{id}` and `DELETE /api/admin/patients/{id}` delete an account with all its data.

### Articles
Patients read articles with `GET /api/articles?category_id=`. The articles are collected automatically: the command `php artisan articles:fetch` reads the RSS feeds in `ARTICLE_FEEDS` every day, skips links already saved, and puts each article in the categories (anxiety, sleep, depression) whose keywords it contains. The admin can still add articles by hand.

### A doctor who is not active
A doctor can use the API only while `status = active`. If the admin rejects a doctor, or the doctor changes the specialization, the old token is refused with `403 {"message": "...", "status": "pending|rejected"}`.

### Appointments & Pricing: `PUT /api/doctor/availability`
```json
{
  "availability": [
    {"day_of_week": "mon", "start_time": "16:00", "end_time": "21:00"},
    {"day_of_week": "wed", "start_time": "16:00", "end_time": "21:00"}
  ],
  "call_price": 300,
  "chat_price": 100
}
```
- Send any of the three keys. `availability` **replaces the whole week**: a day that is not sent is Unavailable. One time range per day (`day_of_week`: `mon` ... `sun`), Egypt time, at least 30 minutes long.
- `call_price` is the price of the 1-hour voice call (the 30-minute call costs half); `chat_price` is the monthly chat plan.
- `GET /api/doctor/availability` answers `{availability: [7 days, Monday first], call_price, chat_price, plans, timezone}`.

### Book a call (voice only)
1. `GET /api/doctors/{id}/slots?date=2026-12-14&duration=60` answers `{date, timezone, duration_minutes, price, slots: [{starts_at, ends_at, local_time, duration_minutes, available}]}`. The start times are every 30 minutes inside the doctor's range of that day. `starts_at` is UTC, `local_time` is Egypt time for the screen.
2. `POST /api/calls` `{"doctor_id": 3, "duration_minutes": 60, "scheduled_at": "<starts_at of a free time>", "method": "card"}`.
   - `duration_minutes`: `30` or `60`. `method`: `card`, `wallet` or `fawry` (see `GET /api/payments/methods`).
   - The answer has `call` (status `pending` until paid), `payment` and `checkout_url`. **Open `checkout_url`** (Paymob page) when it is not `null`. With `PAYMENTS_DRIVER=fake` (demo) the payment is `paid` at once and `checkout_url` is `null`.
   - When the payment is paid the call becomes **`upcoming`**.
   - An unpaid card or wallet booking is cancelled after 30 minutes and the time is free again. **Fawry** is paid later at a kiosk, so it waits up to 24 hours, and a call paid with Fawry must be at least 24 hours ahead.
   - A taken time, a time that is not a start time, outside the hours or in the past: `422` on `scheduled_at`.
3. The doctor sees the call in `GET /api/calls?upcoming=1` (home screen: `GET /api/calls?date=2026-12-14` adds `summary: {date, total, left}`), starts it with `POST /api/calls/{id}/start` (from 10 minutes before), and either side ends it with `POST /api/calls/{id}/end`. Every call has `talked_minutes`. A call that nobody started within 30 minutes becomes `missed`.
4. The voice connection itself (WebRTC, Agora, ...) is made by the app; the API keeps the booking, the status and the money.

### Doctor chat: 2-day trial, then a monthly plan
- The patient opens the chat with `POST /api/doctor-chats {"doctor_id"}` (one chat per doctor). Both sides chat **free for 2 days** (`state: "trial"`, `trial_ends_at`, `trial_seconds_left`).
- After the trial, sending (by either side) answers `402 {"requires_payment": true, "state": "trial_ended", "plans": [...]}`.
- `POST /api/doctor-chats/{id}/pay {"method": "wallet"}` pays the monthly plan (`chat_price`) and opens the chat for **one month** (`paid_until`, `state: "subscribed"`). Paying again adds one more month. The plan does not renew by itself: after `paid_until` the state is `expired` and the patient pays again.
- `GET /api/subscriptions` shows the patient's chat plans (`renews_on` = `paid_until`) and the payment history.
- Files (jpg, png, webp, pdf or audio; up to 10 MB) are private: only the two sides can download them.

### Payments and the doctor's money
- Every payment: `{id, type: call|chat, amount, method: card|wallet|fawry, gateway: paymob, status: pending|paid|failed|refunded, paid_at}`.
- When a call **ends**, the doctor's share is `held` and released **2 days later** (`due_at`). For a chat the 2 days start from the payment. The hourly job releases it (`status: released`).
- `GET /api/doctor/payouts` answers `{summary: {held, released, next_due_at}, payouts: {...paginated}}`.
- A cancelled call (12 hours or more before, or by the doctor) is refunded and its payout is cancelled. The admin can refund any paid payment with `POST /api/admin/payments/{id}/refund`.
