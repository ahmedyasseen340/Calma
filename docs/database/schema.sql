-- ============================================================================
-- Calma: PostgreSQL schema (hosted on Supabase)
-- Matches the Laravel migrations in backend/database/migrations.
--
-- The Laravel migrations are the source of truth: run `php artisan migrate --seed`.
-- This file is the same schema as plain SQL, for documentation and quick review.
--
-- Laravel creates its "enum" columns on PostgreSQL as VARCHAR + a CHECK constraint, shown the same way here.
--
-- Version: supervisor's ERD & Schema v4 (users.name + birth_date, contact_links json, call/chat prices,
-- doctor schedules, doctor chats, calls, payments and doctor payouts).
--
-- Business rules enforced by the API (not by SQL, because they depend on today's date):
--   * users.birth_date      : patients and doctors must be older than 16 years at registration
--   * doctor_profiles.bio   : at most 300 characters
--   * calls.scheduled_at    : must be a free slot of the doctor's schedule (Africa/Cairo time), in the future
--   * doctor_payouts.due_at : 2 days after the call ended (call) or after the payment (chat)
--   * mood_logs.mood_score  : 1 to 5
--   * users.email           : stored in lower case (PostgreSQL is case-sensitive, the API lower-cases it)
-- ============================================================================

-- ---------------------------------------------------------------- users ----
CREATE TABLE users (
  id                BIGSERIAL PRIMARY KEY,
  name              VARCHAR(255) NOT NULL,                 -- full name
  email             VARCHAR(255) NOT NULL,
  email_verified_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,   -- Laravel default column
  password          VARCHAR(255) NOT NULL,                 -- bcrypt hash
  birth_date        DATE NULL,                             -- age > 16 (checked by the API); NULL only for admins
  role              VARCHAR(255) NOT NULL DEFAULT 'patient'
                    CHECK (role IN ('patient', 'doctor', 'admin')),
  remember_token    VARCHAR(100) NULL,                     -- Laravel default column
  created_at        TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  updated_at        TIMESTAMP(0) WITHOUT TIME ZONE NULL,   -- Laravel default column
  CONSTRAINT users_email_unique UNIQUE (email)
);
CREATE INDEX users_role_index ON users (role);

-- ------------------------------------------------------ doctor_profiles ----
CREATE TABLE doctor_profiles (
  id              BIGSERIAL PRIMARY KEY,
  user_id         BIGINT NOT NULL,
  specialization  VARCHAR(255) NOT NULL,
  id_card_img     VARCHAR(255) NOT NULL,                   -- private file
  certificate_img VARCHAR(255) NOT NULL,                   -- private file
  contact_links   JSON NULL,                               -- {"phones": ["010..."], "clinic_url": "https://..."}
  photo           VARCHAR(255) NULL,                       -- profile picture (public), required by the API (not in v4, kept for the screens)
  bio             TEXT NULL,                               -- max 300 characters (API)
  call_price      NUMERIC(10,2) NULL,                      -- EGP for one call
  chat_price      NUMERIC(10,2) NULL,                      -- EGP for chat access (7 days)
  status          VARCHAR(255) NOT NULL DEFAULT 'pending'
                  CHECK (status IN ('pending', 'active', 'rejected')),
  CONSTRAINT doctor_profiles_user_id_unique UNIQUE (user_id),
  CONSTRAINT doctor_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

-- ------------------------------------------------------------- patients ----
CREATE TABLE patients (
  id             BIGSERIAL PRIMARY KEY,
  user_id        BIGINT NOT NULL,
  gender         VARCHAR(255) NOT NULL CHECK (gender IN ('male', 'female')),
  marital_status VARCHAR(255) NOT NULL CHECK (marital_status IN ('single', 'married')),
  CONSTRAINT patients_user_id_unique UNIQUE (user_id),
  CONSTRAINT patients_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

-- ----------------------------------------------------------- challenges ----
CREATE TABLE challenges (
  id   BIGSERIAL PRIMARY KEY,
  text VARCHAR(255) NOT NULL,
  type VARCHAR(255) NOT NULL CHECK (type IN ('breathing', 'walking', 'reading'))
);

-- -------------------------------------------------------- chat_messages ----
CREATE TABLE chat_messages (
  id            BIGSERIAL PRIMARY KEY,
  patient_id    BIGINT NOT NULL,
  message       TEXT NOT NULL,                             -- for voice messages: the transcript
  reply         TEXT NULL,
  is_danger     BOOLEAN NOT NULL DEFAULT FALSE,
  voice_path     VARCHAR(255) NULL,                        -- private recording, NULL for text messages
  voice_analysis JSON NULL,                                -- {"emotion": "sad", "emotion_score": 0.81} from the tone of voice
  created_at    TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chat_messages_patient_id_foreign FOREIGN KEY (patient_id) REFERENCES patients (id) ON DELETE CASCADE
);
CREATE INDEX chat_messages_patient_id_created_at_index ON chat_messages (patient_id, created_at);
CREATE INDEX chat_messages_is_danger_index ON chat_messages (is_danger);

-- ------------------------------------------------------------ mood_logs ----
CREATE TABLE mood_logs (
  id           BIGSERIAL PRIMARY KEY,
  patient_id   BIGINT NOT NULL,
  challenge_id BIGINT NULL,
  mood_score   SMALLINT NOT NULL,                          -- 1 to 5
  logged_at    TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT mood_logs_patient_id_foreign   FOREIGN KEY (patient_id)   REFERENCES patients (id)   ON DELETE CASCADE,
  CONSTRAINT mood_logs_challenge_id_foreign FOREIGN KEY (challenge_id) REFERENCES challenges (id) ON DELETE SET NULL
);
CREATE INDEX mood_logs_patient_id_logged_at_index ON mood_logs (patient_id, logged_at);

-- ------------------------------------------------- patient_challenges ----
CREATE TABLE patient_challenges (
  id           BIGSERIAL PRIMARY KEY,
  patient_id   BIGINT NOT NULL,
  challenge_id BIGINT NOT NULL,
  completed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT patient_challenges_patient_id_foreign   FOREIGN KEY (patient_id)   REFERENCES patients (id)   ON DELETE CASCADE,
  CONSTRAINT patient_challenges_challenge_id_foreign FOREIGN KEY (challenge_id) REFERENCES challenges (id) ON DELETE CASCADE
);
CREATE INDEX patient_challenges_patient_id_completed_at_index ON patient_challenges (patient_id, completed_at);

-- -------------------------------------------------------------- content ----
CREATE TABLE categories (
  id   BIGSERIAL PRIMARY KEY,
  name VARCHAR(255) NOT NULL,                              -- anxiety, sleep, depression
  CONSTRAINT categories_name_unique UNIQUE (name)
);

CREATE TABLE articles (
  id      BIGSERIAL PRIMARY KEY,
  title   VARCHAR(255) NOT NULL,
  summary TEXT NOT NULL,
  url     VARCHAR(255) NOT NULL,
  cover   VARCHAR(255) NULL
);

CREATE TABLE article_category (
  article_id  BIGINT NOT NULL,
  category_id BIGINT NOT NULL,
  PRIMARY KEY (article_id, category_id),
  CONSTRAINT article_category_article_id_foreign  FOREIGN KEY (article_id)  REFERENCES articles (id)   ON DELETE CASCADE,
  CONSTRAINT article_category_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
);

CREATE TABLE audios (
  id        BIGSERIAL PRIMARY KEY,
  title     VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL
);

-- ---------------------------------------------------------------- posts ----
CREATE TABLE posts (
  id         BIGSERIAL PRIMARY KEY,
  user_id    BIGINT NOT NULL,                              -- a patient or a doctor
  content    TEXT NOT NULL,                                -- API limit: 5000 characters
  created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT posts_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX posts_created_at_index ON posts (created_at);

-- ============================================================ ERD v4: consultations and payments ----

-- Weekly working hours of a doctor (Africa/Cairo local time), cut into slots of slot_minutes.
CREATE TABLE doctor_schedules (
  id           BIGSERIAL PRIMARY KEY,
  doctor_id    BIGINT NOT NULL,
  day_of_week  VARCHAR(255) NOT NULL CHECK (day_of_week IN ('sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri')),
  start_time   TIME(0) WITHOUT TIME ZONE NOT NULL,
  end_time     TIME(0) WITHOUT TIME ZONE NOT NULL,
  slot_minutes SMALLINT NOT NULL,                          -- 15 to 120 (API)
  is_active    BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT doctor_schedules_doctor_id_foreign FOREIGN KEY (doctor_id) REFERENCES doctor_profiles (id) ON DELETE CASCADE
);
CREATE INDEX doctor_schedules_doctor_id_day_of_week_index ON doctor_schedules (doctor_id, day_of_week);

-- One chat per (patient, doctor). The first messages are free; paying chat_price sets paid_until.
CREATE TABLE doctor_chats (
  id         BIGSERIAL PRIMARY KEY,
  patient_id BIGINT NOT NULL,
  doctor_id  BIGINT NOT NULL,
  status     VARCHAR(255) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'closed')),
  paid_until TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT doctor_chats_patient_id_doctor_id_unique UNIQUE (patient_id, doctor_id),
  CONSTRAINT doctor_chats_patient_id_foreign FOREIGN KEY (patient_id) REFERENCES patients (id) ON DELETE CASCADE,
  CONSTRAINT doctor_chats_doctor_id_foreign  FOREIGN KEY (doctor_id)  REFERENCES doctor_profiles (id) ON DELETE CASCADE
);
CREATE INDEX doctor_chats_doctor_id_index ON doctor_chats (doctor_id);

CREATE TABLE doctor_chat_messages (
  id         BIGSERIAL PRIMARY KEY,
  chat_id    BIGINT NOT NULL,
  sender     VARCHAR(255) NOT NULL CHECK (sender IN ('patient', 'doctor')),
  message    TEXT NULL,                                    -- NULL when the message is only a file
  file_path  VARCHAR(255) NULL,                            -- private file
  is_read    BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT doctor_chat_messages_chat_id_foreign FOREIGN KEY (chat_id) REFERENCES doctor_chats (id) ON DELETE CASCADE
);
CREATE INDEX doctor_chat_messages_chat_id_id_index ON doctor_chat_messages (chat_id, id);

-- Voice / video calls, booked in a free slot of the doctor's schedule.
CREATE TABLE calls (
  id           BIGSERIAL PRIMARY KEY,
  chat_id      BIGINT NOT NULL,
  type         VARCHAR(255) NOT NULL CHECK (type IN ('voice', 'video')),
  status       VARCHAR(255) NOT NULL DEFAULT 'pending'
               CHECK (status IN ('pending', 'ongoing', 'completed', 'missed', 'cancelled')),
  scheduled_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,   -- UTC
  started_at   TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  ended_at     TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  CONSTRAINT calls_chat_id_foreign FOREIGN KEY (chat_id) REFERENCES doctor_chats (id) ON DELETE CASCADE
);
CREATE INDEX calls_status_scheduled_at_index ON calls (status, scheduled_at);

-- What the patient pays: one call (call_id) or chat access (chat_id).
CREATE TABLE payments (
  id          BIGSERIAL PRIMARY KEY,
  call_id     BIGINT NULL,
  chat_id     BIGINT NULL,
  type        VARCHAR(255) NOT NULL CHECK (type IN ('call', 'chat')),
  amount      NUMERIC(10,2) NOT NULL,                      -- EGP
  method      VARCHAR(255) NOT NULL CHECK (method IN ('card', 'instapay', 'vodafone_cash')),
  gateway     VARCHAR(255) NOT NULL CHECK (gateway IN ('paymob', 'stripe')),
  gateway_ref VARCHAR(255) NULL,                           -- our reference at the gateway (+ ":" transaction id)
  status      VARCHAR(255) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'paid', 'failed', 'refunded')),
  paid_at     TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  created_at  TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- unpaid payments expire after 30 minutes
  CONSTRAINT payments_call_id_unique UNIQUE (call_id),
  CONSTRAINT payments_call_id_foreign FOREIGN KEY (call_id) REFERENCES calls (id) ON DELETE SET NULL,
  CONSTRAINT payments_chat_id_foreign FOREIGN KEY (chat_id) REFERENCES doctor_chats (id) ON DELETE SET NULL
);
CREATE INDEX payments_status_created_at_index ON payments (status, created_at);
CREATE INDEX payments_gateway_ref_index ON payments (gateway_ref);

-- The doctor's share of a payment, held for 2 days after the session, then released.
CREATE TABLE doctor_payouts (
  id          BIGSERIAL PRIMARY KEY,
  payment_id  BIGINT NOT NULL,
  amount      NUMERIC(10,2) NOT NULL,
  due_at      TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
  status      VARCHAR(255) NOT NULL DEFAULT 'held' CHECK (status IN ('held', 'released', 'cancelled')),
  released_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  CONSTRAINT doctor_payouts_payment_id_unique UNIQUE (payment_id),
  CONSTRAINT doctor_payouts_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE CASCADE
);
CREATE INDEX doctor_payouts_status_due_at_index ON doctor_payouts (status, due_at);

-- --------------------------------- Laravel / Sanctum tables used by the API ----
-- Created by Laravel's own migrations. Listed here because the API depends on them.

-- Hashed 6-digit codes for "forgot password" (valid 15 minutes, one use).
CREATE TABLE password_reset_tokens (
  email      VARCHAR(255) PRIMARY KEY,
  token      VARCHAR(255) NOT NULL,
  created_at TIMESTAMP(0) WITHOUT TIME ZONE NULL
);

-- Login tokens (Sanctum).
CREATE TABLE personal_access_tokens (
  id             BIGSERIAL PRIMARY KEY,
  tokenable_type VARCHAR(255) NOT NULL,
  tokenable_id   BIGINT NOT NULL,
  name           VARCHAR(255) NOT NULL,
  token          VARCHAR(64)  NOT NULL,
  abilities      TEXT NULL,
  last_used_at   TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  expires_at     TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  created_at     TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  updated_at     TIMESTAMP(0) WITHOUT TIME ZONE NULL,
  CONSTRAINT personal_access_tokens_token_unique UNIQUE (token)
);
CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index
  ON personal_access_tokens (tokenable_type, tokenable_id);
