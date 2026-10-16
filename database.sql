CREATE DATABASE IF NOT EXISTS cnhs_attendance
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE cnhs_attendance;

CREATE TABLE IF NOT EXISTS users (
    id INT NOT NULL AUTO_INCREMENT,
    user_type VARCHAR(50) NOT NULL,
    user_name VARCHAR(100) NOT NULL,
    user_id VARCHAR(50) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_legacy_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS attendance (
    id INT NOT NULL AUTO_INCREMENT,
    user_id VARCHAR(50) NOT NULL,
    date DATE NOT NULL,
    time_in DATETIME DEFAULT NULL,
    time_out DATETIME DEFAULT NULL,
    qr_code VARCHAR(255) DEFAULT NULL,
    hours_worked DECIMAL(5, 2) DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_qr_date (qr_code, date),
    KEY idx_legacy_attendance_user (user_id),
    CONSTRAINT fk_legacy_attendance_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cnhs_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_code VARCHAR(64) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    grade_level VARCHAR(30) NOT NULL,
    section VARCHAR(80) NOT NULL,
    guardian_name VARCHAR(150) DEFAULT NULL,
    guardian_phone VARCHAR(20) DEFAULT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cnhs_student_code (student_code),
    KEY idx_cnhs_student_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnhs_attendance_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    time_in DATETIME NOT NULL,
    time_out DATETIME DEFAULT NULL,
    hours_worked DECIMAL(7, 2) DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cnhs_student_attendance_day (student_id, attendance_date),
    CONSTRAINT fk_cnhs_attendance_student
        FOREIGN KEY (student_id) REFERENCES cnhs_students (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnhs_sms_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendance_id BIGINT UNSIGNED NOT NULL,
    recipient_phone VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending',
    provider_response TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_cnhs_sms_status_created (status, created_at),
    CONSTRAINT fk_cnhs_sms_attendance
        FOREIGN KEY (attendance_id) REFERENCES cnhs_attendance_records (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE cnhs_students
    MODIFY guardian_name VARCHAR(150) DEFAULT NULL,
    MODIFY guardian_phone VARCHAR(20) DEFAULT NULL;

INSERT IGNORE INTO cnhs_students (student_code, full_name, grade_level, section)
SELECT user_id, user_name, 'Not set', 'Not set'
FROM users
WHERE LOWER(user_type) = 'student';

INSERT IGNORE INTO cnhs_attendance_records (student_id, attendance_date, time_in, time_out, hours_worked)
SELECT students.id, legacy.date, legacy.time_in, legacy.time_out, legacy.hours_worked
FROM attendance AS legacy
INNER JOIN cnhs_students AS students
    ON students.student_code COLLATE utf8mb4_general_ci = legacy.user_id
WHERE legacy.date IS NOT NULL
    AND legacy.date <> '0000-00-00'
    AND legacy.time_in IS NOT NULL;