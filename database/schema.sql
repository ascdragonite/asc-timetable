-- ============================================================
-- HUST Timetable Management System
-- Database Schema
-- ============================================================

-- Users (authentication + roles)
CREATE TABLE IF NOT EXISTS users (
    user_id       INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'lecturer', 'student') NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Courses
CREATE TABLE courses (
    course_id   INT AUTO_INCREMENT PRIMARY KEY,
    course_name VARCHAR(150) NOT NULL,
    credits     INT         NOT NULL CHECK (credits > 0)
);

-- Rooms
CREATE TABLE rooms (
    room_id   INT AUTO_INCREMENT PRIMARY KEY,
    room_name VARCHAR(100) NOT NULL,
    capacity  INT         NOT NULL CHECK (capacity > 0)
);

-- Lecturers (profile record, linked to a login account)
-- user_id is nullable: admin can create the profile first,
-- then link a login account separately
CREATE TABLE lecturers (
    lecturer_id INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    email       VARCHAR(150) UNIQUE NOT NULL,
    user_id     INT UNIQUE NULL,
    CONSTRAINT fk_lecturer_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE SET NULL
);

-- Timeslots
CREATE TABLE timeslots (
    timeslot_id  INT AUTO_INCREMENT PRIMARY KEY,
    day_of_week  ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    CHECK (end_time > start_time)
);

-- Timetables (semester containers)
CREATE TABLE timetables (
    timetable_id  INT AUTO_INCREMENT PRIMARY KEY,
    semester      VARCHAR(50) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (semester, academic_year)
);

-- Sections (central entity — FKs filled in progressively)
-- course_id is required at creation time
-- lecturer, room, timeslot, timetable are assigned later
CREATE TABLE sections (
    section_id   INT AUTO_INCREMENT PRIMARY KEY,
    section_name VARCHAR(100) NOT NULL,
    class_size   INT NOT NULL CHECK (class_size > 0),
    course_id    INT NOT NULL,
    lecturer_id  INT NULL,
    room_id      INT NULL,
    timeslot_id  INT NULL,
    timetable_id INT NULL,
    CONSTRAINT fk_section_course
        FOREIGN KEY (course_id)    REFERENCES courses(course_id)    ON DELETE RESTRICT,
    CONSTRAINT fk_section_lecturer
        FOREIGN KEY (lecturer_id)  REFERENCES lecturers(lecturer_id) ON DELETE SET NULL,
    CONSTRAINT fk_section_room
        FOREIGN KEY (room_id)      REFERENCES rooms(room_id)         ON DELETE SET NULL,
    CONSTRAINT fk_section_timeslot
        FOREIGN KEY (timeslot_id)  REFERENCES timeslots(timeslot_id) ON DELETE SET NULL,
    CONSTRAINT fk_section_timetable
        FOREIGN KEY (timetable_id) REFERENCES timetables(timetable_id) ON DELETE SET NULL
);

-- ============================================================
-- Indexes (for conflict detection queries)
-- ============================================================
CREATE INDEX idx_sections_timeslot  ON sections(timeslot_id);
CREATE INDEX idx_sections_room      ON sections(room_id);
CREATE INDEX idx_sections_lecturer  ON sections(lecturer_id);
CREATE INDEX idx_sections_timetable ON sections(timetable_id);
