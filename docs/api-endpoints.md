# Calma API endpoints

REST API of the Laravel backend (83 endpoints, ERD & Schema v4). The machine-readable version is [`api/openapi.yaml`](api/openapi.yaml)
(open it on https://editor.swagger.io) and a ready Postman collection is in [`api/psych-api.postman_collection.json`](api/psych-api.postman_collection.json).

## Conventions
- **Base URL (local):** `http://localhost:8000`, every path starts with `/api`.
- **Headers on every request:** `Accept: application/json`. After login also `Authorization: Bearer <token>`.
- **Body:** JSON, except where a file is uploaded (`multipart/form-data`): doctor registration, doctor profile photo, articles, audios and voice messages.
- **Updates use `POST`** (not PUT), because PHP does not read file uploads sent with PUT.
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
| GET | `/api/admin/doctors` | Admin | List doctor profiles |
| GET | `/api/admin/doctors/{doctor}` | Admin | Open a doctor's file |
| DELETE | `/api/admin/doctors/{doctor}` | Admin | Delete a doctor and all his data |
| POST | `/api/admin/doctors/{doctor}/approve` | Admin | Approve a doctor (status=active) |
| PATCH | `/api/admin/doctors/{doctor}/approve` | Admin | Approve a doctor (status=active) (PATCH, same as POST) |
| GET | `/api/admin/doctors/{doctor}/documents/{type}` | Admin | View the ID card or the certificate (private file) |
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
| GET | `/api/posts` | Patient or doctor | List posts (patient posts are anonymous) |
| POST | `/api/posts` | Patient or doctor | Create a post (patient or doctor) |
| GET | `/api/posts/{post}` | Patient or doctor | Get one post |
| POST | `/api/posts/{post}` | The post's author | Edit my post |
| DELETE | `/api/posts/{post}` | The post's author | Delete my post |

## Patient

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/doctors` | Patient | Browse the approved doctors |
| GET | `/api/doctors/{doctor}` | Patient | One approved doctor (with the weekly schedule) |
| GET | `/api/doctors/{doctor}/slots?date=YYYY-MM-DD` | Patient | Free and booked call slots of one day |
| GET | `/api/payments` | Patient | My payments |
| GET | `/api/payments/methods` | Patient | Payment methods that work now (`card`, `vodafone_cash`, `instapay`) |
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
| GET | `/api/doctor/schedules` | Doctor | My weekly working hours |
| POST | `/api/doctor/schedules` | Doctor | Add working hours for one day |
| POST | `/api/doctor/schedules/{schedule}` | Doctor | Edit working hours |
| DELETE | `/api/doctor/schedules/{schedule}` | Doctor | Delete working hours |
| GET | `/api/doctor/payouts` | Doctor | My money: held, released and the next release date |

## Doctor chats and calls (patient and doctor)

| Method | URL | Who | What it does |
|---|---|---|---|
| GET | `/api/doctor-chats` | Patient or doctor | My chats, newest message first, with `unread_count` |
| POST | `/api/doctor-chats` | Patient | Open (or get) my chat with a doctor `{"doctor_id"}` |
| GET | `/api/doctor-chats/{chat}` | Both sides of the chat | One chat |
| GET | `/api/doctor-chats/{chat}/messages` | Both sides | Messages (newest first, paginated); marks the other side's messages as read |
| POST | `/api/doctor-chats/{chat}/messages` | Both sides | Send `message` and/or `file` (multipart) |
| GET | `/api/doctor-chats/{chat}/messages/{message}/file` | Both sides | Download a file sent in the chat (private) |
| POST | `/api/doctor-chats/{chat}/pay` | Patient | Pay `chat_price` to keep chatting `{"method"}` |
| POST | `/api/doctor-chats/{chat}/close` | Doctor | Close the chat |
| POST | `/api/doctor-chats/{chat}/reopen` | Doctor | Open it again |
| GET | `/api/calls` | Patient or doctor | My calls (`?status=`, `?upcoming=1`) |
| POST | `/api/calls` | Patient | Book a call in a free slot and pay for it |
| GET | `/api/calls/{call}` | Both sides | One call with its payment |
| POST | `/api/calls/{call}/cancel` | Both sides | Cancel (patient: at least 12 hours before; the money is refunded) |
| POST | `/api/calls/{call}/start` | Doctor | Start a paid call (from 10 minutes before its time) |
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
  "name": "Ahmed Ali",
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
- The response contains `user` (with a calculated `age`) and `user.patient`, and a `token`.

### Register a doctor: `POST /api/auth/register` (multipart/form-data)
| Field | Required | Notes |
|---|---|---|
| name, email, password, password_confirmation | yes | `role` = `doctor` |
| birth_date | yes | older than 16 years |
| specialization | yes | |
| contact_links | yes | `contact_links[phones][]` (1 to 3 phones, 8 to 15 digits, may start with `+`) and `contact_links[clinic_url]` (optional). A JSON string `{"phones": [...], "clinic_url": "..."}` works too, and so do the short fields `phone` + `clinic_url` |
| photo | yes | profile picture, image up to 4 MB (public) |
| id_card_img, certificate_img | yes | images up to 4 MB (private) |
| call_price, chat_price | no | EGP. Without `call_price` the doctor cannot be booked for calls; without `chat_price` the chat stays free messages only |
| bio | no | **max 300 characters** |

The response has no token: the status is `pending` until an admin approves. Login answers `403` with `status: pending` (or `status: rejected` + `can_resubmit: true`, see below).

### Edit my own data
Send **only the fields you want to change**. Fields that are not allowed are ignored. The answer contains the updated `user`.

| | Can edit | Cannot edit |
|---|---|---|
| **Patient:** `POST /api/patient/profile` | `name`, `birth_date` (still **older than 16**), `marital_status` | `email`, `gender` |
| **Doctor:** `POST /api/doctor/profile` (multipart when sending a photo) | `name`, `contact_links` (phones and/or clinic_url; send `contact_links[clinic_url]` empty to clear), `call_price`, `chat_price`, `bio` (**max 300 characters**), `photo`, `specialization` | `email`, `birth_date`, ID card, certificate, `status` |

- **Doctor + specialization:** if the specialization really changes, the account goes back to `pending`. The answer has `requires_approval: true`, the doctor is logged out, and cannot log in until an admin approves again. **Any other change keeps the doctor `active`.**
- A new photo replaces (and deletes) the old one.
- Change password: `POST /api/auth/change-password` with `{"current_password", "password", "password_confirmation"}`. The other devices are logged out.

### Rejected doctor: register the data again
1. The admin rejects a doctor. When that doctor tries to log in, the answer is `403` with `{"status": "rejected", "can_resubmit": true}`. The app shows a button **"إعادة تسجيل البيانات"**.
2. The button opens a form with the registration data (name, birth_date, specialization, contact_links, photo, ID card, certificate, optional prices and bio) **plus the doctor's email and password** (to prove who they are).
3. `POST /api/auth/doctor/resubmit` (multipart/form-data) sends everything. The profile becomes `pending` again (old files are deleted) and shows up in the admin's pending list. Only a **rejected** doctor can use it, anyone else gets `403`.

### Delete my account
`POST /api/auth/delete-account` with `{"current_password": "..."}` (patient or doctor; an admin gets `403`).
- **Permanent.** The app should show a confirmation message first, then ask for the password.
- Deletes the account and everything that belongs to it: patient or doctor profile, chat messages and **voice recordings**, mood logs, completed challenges, posts, and for a doctor the ID card, certificate and photo.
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
`POST /api/posts` with `{"content": "..."}`; `GET /api/posts?type=doctor|patient` (newest first, 15 per page); edit with `POST /api/posts/{id}` and delete with `DELETE /api/posts/{id}` (only the author).

Every post:
```json
{
  "id": 7, "type": "patient", "is_anonymous": true, "is_mine": false,
  "content": "تجربتي مع القلق...", "created_at": "2026-11-15T10:00:00.000000Z",
  "author": null
}
```
- **Patient post:** `author` is always `null`. No name and no id of the writer is ever returned, to anyone. `is_mine` is `true` only for the writer, so the app knows which posts they can edit or delete.
- **Doctor post:** `type: "doctor"`, `is_anonymous: false`, and `author` = `{doctor_id, name, specialization, contact_links, bio, photo_url}`.
- **Admin moderation:** `GET /api/admin/posts` returns every post **with the real author** (the admin sees who wrote an anonymous post) and `DELETE /api/admin/posts/{id}` removes any post. There is no "hide": a post is deleted.

### Mood: pop-up challenge and report
- `POST /api/patient/mood-logs` answers `{ "mood_log": {...}, "challenge": {...} }`. When `mood_score` is **1 or 2**, `challenge` is a random positive challenge (show it as a pop-up); otherwise it is `null`.
- `GET /api/patient/mood-logs/report` returns what the charts need: `weekly` (last 7 days) and `monthly` (last 30 days), each with `average`, `entries` and `days` (one row per day: `date`, `average`, `entries`, `moving_average` = average of the last 3 days with data; `null` where there is no data); `previous_month` (the 30 days before) and `comparison` = `{difference, trend}` with `trend` = `up`, `down` or `same`.

### Doctors for patients
`GET /api/doctors?specialization=psych` lists **approved doctors only**, each as `{id, name, specialization, bio, contact_links, call_price, chat_price, photo_url}`; `?search=` looks in the name. Date of birth, status and documents are never shown. `GET /api/doctors/{id}` returns one (404 if not approved).

### Admin dashboard
- `GET /api/admin/stats`: `patients`, `doctors {active, pending, rejected}`, `posts`, `articles`, `audios`, `calls`, `payments` and `payouts` totals.
- Review a doctor: `GET /api/admin/doctors?status=pending`, open the file with `GET /api/admin/doctors/{id}` (it has links to the ID card and certificate), view each image with `GET /api/admin/doctors/{id}/documents/id_card` or `.../certificate` (private files, admin only).
- Decide: approve or reject with `POST` **or** `PATCH` on `/api/admin/doctors/{id}/approve` and `/reject`. Rejecting logs the doctor out at once. `DELETE /api/admin/doctors/{id}` and `DELETE /api/admin/patients/{id}` delete an account with all its data.

### Articles
Patients read articles with `GET /api/articles?category_id=`. The articles are collected automatically: the command `php artisan articles:fetch` reads the RSS feeds in `ARTICLE_FEEDS` every day, skips links already saved, and puts each article in the categories (anxiety, sleep, depression) whose keywords it contains. The admin can still add articles by hand.

### A doctor who is not active
A doctor can use the API only while `status = active`. If the admin rejects a doctor, or the doctor changes the specialization, the old token is refused with `403 {"message": "...", "status": "pending|rejected"}`.

### Doctor working hours: `POST /api/doctor/schedules`
```json
{ "day_of_week": "mon", "start_time": "12:00", "end_time": "14:00", "slot_minutes": 60 }
```
- `day_of_week`: `sat`, `sun`, `mon`, `tue`, `wed`, `thu`, `fri`. Times are **Cairo time** (24 hours). `slot_minutes`: 15 to 120.
- Two periods on the same day cannot overlap. A day can have more than one period (for example 10:00-12:00 and 18:00-21:00).

### Book a call
1. `GET /api/doctors/{id}/slots?date=2026-12-14` answers `{date, timezone, call_price, slots: [{starts_at, ends_at, local_time, slot_minutes, available}]}`. `starts_at` is UTC, `local_time` is Cairo time for the screen.
2. `POST /api/calls` `{"doctor_id": 3, "type": "video", "scheduled_at": "<starts_at of a free slot>", "method": "card"}`.
   - `type`: `voice` or `video`. `method`: `card`, `vodafone_cash` or `instapay` (see `GET /api/payments/methods`).
   - The answer has `call` (status `pending`), `payment` and `checkout_url`. **Open `checkout_url`** (Paymob page) when it is not `null`. With `PAYMENTS_DRIVER=fake` (demo) the payment is `paid` at once and `checkout_url` is `null`.
   - An unpaid booking is cancelled after 30 minutes and the slot is free again. A taken slot, a time that is not a slot start, outside the hours or in the past: `422` on `scheduled_at`.
3. The doctor sees the call in `GET /api/calls?upcoming=1`, starts it with `POST /api/calls/{id}/start` (from 10 minutes before), and either side ends it with `POST /api/calls/{id}/end`. A call that nobody started within 30 minutes becomes `missed`.
4. The voice/video connection itself (WebRTC, Agora, ...) is made by the app; the API keeps the booking, the status and the money.

### Doctor chat and its price
- The patient opens the chat with `POST /api/doctor-chats {"doctor_id"}` (one chat per doctor). The first **3 patient messages are free** (`free_messages_left`). After that, sending answers `402 {"requires_payment": true, "chat_price": "100.00"}`.
- `POST /api/doctor-chats/{id}/pay {"method": "card"}` pays `chat_price` and opens the chat for **7 days** (`paid_until`, `is_paid`). Paying again adds 7 more days.
- The doctor can always answer. Files (jpg, png, webp, pdf or audio; up to 10 MB) are private: only the two sides can download them.

### Payments and the doctor's money
- Every payment: `{id, type: call|chat, amount, method, gateway: paymob, status: pending|paid|failed|refunded, paid_at}`.
- When a call **ends**, the doctor's share is `held` and released **2 days later** (`due_at`). For a chat the 2 days start from the payment. The hourly job releases it (`status: released`).
- `GET /api/doctor/payouts` answers `{summary: {held, released, next_due_at}, payouts: {...paginated}}`.
- A cancelled call (12 hours or more before, or by the doctor) is refunded and its payout is cancelled. The admin can refund any paid payment with `POST /api/admin/payments/{id}/refund`.
