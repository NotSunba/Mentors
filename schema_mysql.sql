-- School Mentorship Portal: database schema (MySQL 8 / MariaDB 10.3+)
-- Based on SRS section 3.4 (Data Requirements) and 4.3 (ERD entities)

CREATE DATABASE IF NOT EXISTS mentorship_portal;
USE mentorship_portal;

-- USER: students, teachers/mentors and admins (FR1, FR2, FR3)
CREATE TABLE users (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  email           VARCHAR(255) NOT NULL UNIQUE,
  password_hash   VARCHAR(255),                 -- hashed, never plain text (NFR3). NULL when the user signs in by SSO
  sso_id          VARCHAR(255) UNIQUE,          -- filled in when real school SSO is added later ("SSO-ready")
  name            VARCHAR(150) NOT NULL,
  role            ENUM('student','teacher','admin') NOT NULL,
  subjects        VARCHAR(255),                 -- profile: subjects (FR3)
  bio             TEXT,                         -- profile: bio (FR3)
  availability    VARCHAR(255),                 -- profile: general availability (FR3)
  mentee_capacity INT NOT NULL DEFAULT 3,       -- teachers: max mentees per term
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- APPLICATION: a student applying to a mentor (FR4, FR5)
CREATE TABLE applications (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  student_id  INT NOT NULL,
  mentor_id   INT NOT NULL,
  statement   TEXT NOT NULL,
  status      ENUM('Pending','Accepted','Declined','Waitlisted') NOT NULL DEFAULT 'Pending',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at  DATETIME NULL,
  UNIQUE KEY one_application_per_pair (student_id, mentor_id),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (mentor_id)  REFERENCES users(id)
) ENGINE=InnoDB;

-- ALLOCATION: current and past mentor-mentee pairings (FR6, FR7, FR16)
CREATE TABLE allocations (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  application_id INT NULL,
  student_id     INT NOT NULL,
  mentor_id      INT NOT NULL,
  allocated_by   INT NULL,                      -- the teacher or admin who made it
  status         ENUM('Active','Ended') NOT NULL DEFAULT 'Active',
  started_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at       DATETIME NULL,                 -- set when an admin reassigns (history is kept)
  FOREIGN KEY (application_id) REFERENCES applications(id),
  FOREIGN KEY (student_id)     REFERENCES users(id),
  FOREIGN KEY (mentor_id)      REFERENCES users(id),
  FOREIGN KEY (allocated_by)   REFERENCES users(id)
) ENGINE=InnoDB;

-- TIME_SLOT: times a mentor publishes (FR8)
CREATE TABLE time_slots (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  mentor_id  INT NOT NULL,
  starts_at  DATETIME NOT NULL,
  is_booked  TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY no_duplicate_slot (mentor_id, starts_at),   -- a mentor can't publish the same time twice
  FOREIGN KEY (mentor_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- SESSION_LOG: scheduled and completed sessions (FR9, FR12, FR13, FR14)
CREATE TABLE session_logs (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  slot_id        INT NOT NULL,
  allocation_id  INT NOT NULL,
  student_id     INT NOT NULL,
  mentor_id      INT NOT NULL,
  status         ENUM('Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Confirmed',
  attendance     ENUM('Present','Late','Absent') NULL,
  outcome        TEXT,                          -- visible to student and mentor
  private_notes  TEXT,                          -- mentor and admin only (NFR9): the back end must enforce this
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Double-booking lock (FR10, BR2). MySQL has no "partial unique index", so we use a helper column:
  -- it holds the slot id while the session is active and NULL once cancelled.
  -- A UNIQUE index then allows only ONE active session per slot (many NULLs are allowed).
  active_slot_id INT GENERATED ALWAYS AS (CASE WHEN status <> 'Cancelled' THEN slot_id ELSE NULL END) STORED,
  UNIQUE KEY one_active_session_per_slot (active_slot_id),

  FOREIGN KEY (slot_id)       REFERENCES time_slots(id),
  FOREIGN KEY (allocation_id) REFERENCES allocations(id),
  FOREIGN KEY (student_id)    REFERENCES users(id),
  FOREIGN KEY (mentor_id)     REFERENCES users(id)
) ENGINE=InnoDB;

-- AUDIT_LOG: key actions, append-only (FR17)
CREATE TABLE audit_log (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NULL,
  action      VARCHAR(255) NOT NULL,
  details     TEXT,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- Entries "cannot be edited" (FR17): block UPDATE and DELETE at database level.
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log entries cannot be edited';

CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_log
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log entries cannot be deleted';