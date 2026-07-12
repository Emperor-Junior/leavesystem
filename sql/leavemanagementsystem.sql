-- =========================================================
-- Leave Management System - Database Schema & Seed Data
-- File/DB name intentionally uses letters and numbers only
-- (no hyphens/underscores) for shared-hosting compatibility.
-- Import this file via phpMyAdmin (Import tab) or:
--   mysql -u root -p < leavemanagementsystem.sql
--
-- NOTE: If you need to re-import this file (e.g. to reset demo data),
-- the DROP DATABASE line below wipes any existing leavemanagementsystem
-- database first, so re-running this file never hits duplicate-key errors.
-- =========================================================

DROP DATABASE IF EXISTS leavemanagementsystem;
CREATE DATABASE IF NOT EXISTS leavemanagementsystem CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE leavemanagementsystem;

-- ---------------------------------------------------------
-- Grades: each grade owns a configurable 2-stage approval chain
-- ---------------------------------------------------------
CREATE TABLE grades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grade_name VARCHAR(100) NOT NULL,
    staff_category ENUM('professional','subprofessional') NOT NULL,
    stage1_role ENUM('supervisor','director','chief_director','head_of_service','none') NOT NULL,
    stage2_role ENUM('supervisor','director','chief_director','head_of_service','none') NOT NULL DEFAULT 'none',
    rank_order INT DEFAULT 0
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Directorates: organisational units. Each can optionally record
-- who currently heads it (for reference/reporting - actual leave
-- approval routing still uses each employee's individually assigned
-- approvers in employee_approval_chain, not this table).
-- ---------------------------------------------------------
CREATE TABLE directorates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    director_id INT NULL,
    chief_director_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Users: every account, with role-flags (a user can hold several)
-- ---------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_no VARCHAR(50) UNIQUE,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(30),
    department VARCHAR(100),
    directorate_id INT NULL,
    grade_id INT,
    date_joined DATE,
    is_admin TINYINT(1) DEFAULT 0,
    is_hr TINYINT(1) DEFAULT 0,
    is_schedule_officer TINYINT(1) DEFAULT 0,
    is_supervisor TINYINT(1) DEFAULT 0,
    is_director TINYINT(1) DEFAULT 0,
    is_chief_director TINYINT(1) DEFAULT 0,
    is_head_of_service TINYINT(1) DEFAULT 0,
    status ENUM('pending','active','disabled') DEFAULT 'pending',
    onboarded TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (grade_id) REFERENCES grades(id),
    FOREIGN KEY (directorate_id) REFERENCES directorates(id)
) ENGINE=InnoDB;

-- directorates.director_id / chief_director_id reference users, which didn't exist
-- yet when the directorates table was created above - add those FKs now.
ALTER TABLE directorates
    ADD FOREIGN KEY (director_id) REFERENCES users(id),
    ADD FOREIGN KEY (chief_director_id) REFERENCES users(id);

-- ---------------------------------------------------------
-- Each employee's named approvers (only the relevant ones for
-- their grade's chain need to be filled)
-- ---------------------------------------------------------
CREATE TABLE employee_approval_chain (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    supervisor_id INT,
    director_id INT,
    chief_director_id INT,
    head_of_service_id INT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    FOREIGN KEY (director_id) REFERENCES users(id),
    FOREIGN KEY (chief_director_id) REFERENCES users(id),
    FOREIGN KEY (head_of_service_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE leave_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE leave_entitlements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_category ENUM('professional','subprofessional') NOT NULL,
    leave_type_id INT NOT NULL,
    days_per_year DECIMAL(5,1) NOT NULL,
    FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE CASCADE,
    UNIQUE KEY uniqcattype (staff_category, leave_type_id)
) ENGINE=InnoDB;

CREATE TABLE leave_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    leave_type_id INT NOT NULL,
    year INT NOT NULL,
    brought_forward_days DECIMAL(5,1) DEFAULT 0,
    days_allocated DECIMAL(5,1) DEFAULT 0,
    days_used DECIMAL(5,1) DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (leave_type_id) REFERENCES leave_types(id),
    UNIQUE KEY uniqusertypeyear (user_id, leave_type_id, year)
) ENGINE=InnoDB;

CREATE TABLE leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    leave_type_id INT NOT NULL,
    stage1_role ENUM('supervisor','director','chief_director','head_of_service','none') NOT NULL,
    stage2_role ENUM('supervisor','director','chief_director','head_of_service','none') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    total_days DECIMAL(5,1) NOT NULL,
    reason TEXT,
    attachment_path VARCHAR(255),
    current_stage ENUM('stage1','stage2','hr_processing','completed') DEFAULT 'stage1',
    status ENUM('pending','approved','rejected','processed') DEFAULT 'pending',
    relief_officer_id INT NULL,
    relief_officer_name VARCHAR(150) NULL,
    relief_assigned_by INT NULL,
    relief_assigned_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (leave_type_id) REFERENCES leave_types(id),
    FOREIGN KEY (relief_officer_id) REFERENCES users(id),
    FOREIGN KEY (relief_assigned_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE leave_approvals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    leave_request_id INT NOT NULL,
    approver_id INT NOT NULL,
    stage ENUM('stage1','stage2') NOT NULL,
    approver_role ENUM('supervisor','director','chief_director','head_of_service') NOT NULL,
    decision ENUM('pending','approved','rejected') DEFAULT 'pending',
    decision_note TEXT,
    decided_at TIMESTAMP NULL,
    FOREIGN KEY (leave_request_id) REFERENCES leave_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (approver_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE letter_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_type ENUM('approved','rejected') NOT NULL,
    title VARCHAR(150),
    body TEXT NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    updated_by INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE leave_letters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    leave_request_id INT NOT NULL UNIQUE,
    letter_type ENUM('approved','rejected') NOT NULL,
    processed_by INT NOT NULL,
    letter_body TEXT,
    pdf_path VARCHAR(255),
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (leave_request_id) REFERENCES leave_requests(id),
    FOREIGN KEY (processed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE staff_bulk_uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uploaded_by INT NOT NULL,
    filename VARCHAR(255),
    total_rows INT,
    successful_rows INT,
    failed_rows INT,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    message VARCHAR(255) NOT NULL,
    link VARCHAR(255),
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    actor_id INT NOT NULL,
    action VARCHAR(255) NOT NULL,
    target_table VARCHAR(100),
    target_id INT,
    details TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- =========================================================
-- Seed data
-- =========================================================

-- Grades matching the specified hierarchy:
--  Below Deputy Director -> Supervisor -> Director
--  Deputy Director        -> Director   -> Chief Director
--  Director                -> Chief Director -> Head of Civil Service
--  Chief Director           -> Head of Civil Service (single stage)
INSERT INTO grades (grade_name, staff_category, stage1_role, stage2_role, rank_order) VALUES
('Officer', 'subprofessional', 'supervisor', 'director', 1),
('Senior Officer', 'subprofessional', 'supervisor', 'director', 2),
('Principal Officer', 'professional', 'supervisor', 'director', 3),
('Assistant Director', 'professional', 'supervisor', 'director', 4),
('Deputy Director', 'professional', 'director', 'chief_director', 5),
('Director', 'professional', 'chief_director', 'head_of_service', 6),
('Chief Director', 'professional', 'head_of_service', 'none', 7);

INSERT INTO leave_types (name) VALUES
('Annual Leave'), ('Sick Leave'), ('Maternity Leave'), ('Paternity Leave'),
('Study Leave'), ('Compassionate Leave'), ('Unpaid Leave');

-- Example default entitlements (edit freely from HR > Leave Entitlements)
INSERT INTO leave_entitlements (staff_category, leave_type_id, days_per_year) VALUES
('professional', 1, 30), ('subprofessional', 1, 21),
('professional', 2, 15), ('subprofessional', 2, 15),
('professional', 3, 90), ('subprofessional', 3, 90),
('professional', 4, 10), ('subprofessional', 4, 10),
('professional', 5, 20), ('subprofessional', 5, 10),
('professional', 6, 5), ('subprofessional', 6, 5);

-- Default letter templates
INSERT INTO letter_templates (template_type, title, body, is_active) VALUES
('approved', 'Leave Approval Letter',
'TO WHOM IT MAY CONCERN

This is to certify that {{employee_name}} ({{staff_no}}), {{department}} department, has been granted {{leave_type}} from {{start_date}} to {{end_date}} ({{total_days}} working days).

{{relief_officer_name}} will act in this capacity during the period of leave.

This letter is issued for official/record purposes.

_______________________
{{hr_officer_name}}
Human Resources', 1),
('rejected', 'Leave Denial Letter',
'TO WHOM IT MAY CONCERN

This is to inform {{employee_name}} ({{staff_no}}), {{department}} department, that the application for {{leave_type}} from {{start_date}} to {{end_date}} ({{total_days}} working days) has not been approved.

Please liaise with your supervisor for further information.

_______________________
{{hr_officer_name}}
Human Resources', 1);

-- ---------------------------------------------------------
-- Sample directorates (edit/add more from Admin > Manage Directorates)
-- ---------------------------------------------------------
INSERT INTO directorates (name) VALUES
('Finance'), ('Human Resources'), ('IT/Admin'),
('Office of the Chief Director'), ('Office of the Head of Civil Service');

-- ---------------------------------------------------------
-- Demo / seed accounts (DELETE OR CHANGE PASSWORDS BEFORE GOING LIVE)
-- Password for each account = the value shown in the comment.
-- All password hashes below are bcrypt, compatible with PHP password_verify().
-- ---------------------------------------------------------

-- Admin: [email protected] / password: Admin@123
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_admin, status, onboarded)
VALUES ('ADMIN001', 'System Administrator', '[email protected]',
'$2b$10$KRpA/CLwe4uvTs6XVSRN1Ous8ae/byNx7QD1BgYmTqSYQbO9peLRO', 'IT/Admin',
(SELECT id FROM directorates WHERE name='IT/Admin'), 1, 'active', 1);

-- HR: [email protected] / password: HR001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_hr, status, onboarded)
VALUES ('HR001', 'Head of HR', '[email protected]',
'$2b$10$.8L4/4NMoNEMdqvb15oxiekQZBBSorcXbTAGTrr3RxwHvayti3f0G', 'Human Resources',
(SELECT id FROM directorates WHERE name='Human Resources'), 1, 'active', 1);

-- Schedule Officer: [email protected] / password: SCH001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_schedule_officer, status, onboarded)
VALUES ('SCH001', 'HR Schedule Officer', '[email protected]',
'$2b$10$6z0ZwIyxvvLo/SfPjXkW3ex5Qw1ovQwGy60VVWk0MCl4NdAGY.jW.', 'Human Resources',
(SELECT id FROM directorates WHERE name='Human Resources'), 1, 'active', 1);

-- Supervisor: [email protected] / password: SUP001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_supervisor, status, onboarded)
VALUES ('SUP001', 'Sample Supervisor', '[email protected]',
'$2b$10$BMI5W4HnPSIT9Sr6BlrWausJIgacyTqeCVJCbXABEuFlHkIR8/PVS', 'Finance',
(SELECT id FROM directorates WHERE name='Finance'), 1, 'active', 1);

-- Director: [email protected] / password: DIR001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_director, status, onboarded)
VALUES ('DIR001', 'Sample Director', '[email protected]',
'$2b$10$A4KugEqYkEQ1JJVQLxYKYO2oRyfwekIwu4m/JlCD1BSDPKL/m2/da', 'Finance',
(SELECT id FROM directorates WHERE name='Finance'), 1, 'active', 1);

-- Chief Director: [email protected] / password: CD001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_chief_director, status, onboarded)
VALUES ('CD001', 'Sample Chief Director', '[email protected]',
'$2b$10$wxVBcGdjoNAvzboesoeRKODtGBv1D25H.9XYCYtyOvB6SuxIp7K1i', 'Office of the Chief Director',
(SELECT id FROM directorates WHERE name='Office of the Chief Director'), 1, 'active', 1);

-- Head of Civil Service: [email protected] / password: HOS001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, is_head_of_service, status, onboarded)
VALUES ('HOS001', 'Head of the Civil Service', '[email protected]',
'$2b$10$cP9ITw3Vi1xYv9VKTChoX.vM.hXB8784IAvf8AuP8O9x7vUdNyMme', 'Office of the Head of Civil Service',
(SELECT id FROM directorates WHERE name='Office of the Head of Civil Service'), 1, 'active', 1);

-- Sample Employee (Officer grade, below Deputy Director): [email protected] / password: EMP001
INSERT INTO users (staff_no, full_name, email, password_hash, department, directorate_id, grade_id, status, onboarded)
VALUES ('EMP001', 'Sample Employee', '[email protected]',
'$2b$10$Okaro1u09TqrlMFZnxqvlOkZIJNgEZ77/IttuoAYJiW0nfpIBNPfC', 'Finance',
(SELECT id FROM directorates WHERE name='Finance'),
(SELECT id FROM grades WHERE grade_name='Officer'), 'pending', 0);

-- Record who heads the Finance directorate, for reference
UPDATE directorates SET
    director_id = (SELECT id FROM users WHERE staff_no='DIR001'),
    chief_director_id = (SELECT id FROM users WHERE staff_no='CD001')
WHERE name = 'Finance';

-- Approval-chain rows (required even if empty, app expects one row per user)
INSERT INTO employee_approval_chain (user_id, supervisor_id, director_id, chief_director_id, head_of_service_id)
SELECT id, NULL, NULL, NULL, NULL FROM users WHERE staff_no IN ('ADMIN001','HR001','SCH001','SUP001','DIR001','CD001','HOS001');

-- Pre-link the sample employee's chain to the sample Supervisor/Director for a ready-to-test flow
INSERT INTO employee_approval_chain (user_id, supervisor_id, director_id, chief_director_id, head_of_service_id)
SELECT emp.id,
       (SELECT id FROM users WHERE staff_no='SUP001'),
       (SELECT id FROM users WHERE staff_no='DIR001'),
       (SELECT id FROM users WHERE staff_no='CD001'),
       (SELECT id FROM users WHERE staff_no='HOS001')
FROM users emp WHERE emp.staff_no = 'EMP001';

-- =========================================================
-- End of file
-- =========================================================
