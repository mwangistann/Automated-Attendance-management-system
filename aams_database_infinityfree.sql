
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- DEPARTMENTS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE departments (
    dept_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dept_name   VARCHAR(100) NOT NULL,
    dept_code   VARCHAR(20)  NOT NULL UNIQUE,
    description TEXT,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO departments (dept_name, dept_code, description) VALUES
  ('Information Technology','IT',  'ICT and software development'),
  ('Human Resources',       'HR',  'Staff welfare and recruitment'),
  ('Finance',               'FIN', 'Accounts and budgeting'),
  ('Operations',            'OPS', 'Day-to-day operations management'),
  ('Administration',        'ADM', 'General administration');

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- ROLES
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE roles (
    role_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_name   ENUM('Administrator','Manager','Employee') NOT NULL UNIQUE,
    description VARCHAR(255)
) ENGINE=InnoDB;

INSERT INTO roles (role_name, description) VALUES
  ('Administrator', 'Full system access'),
  ('Manager',       'Verify attendance, generate reports'),
  ('Employee',      'Mark own attendance, view own history');

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- USERS
-- Any real email works (Gmail, Yahoo, etc.)
-- These seed accounts use @gmail.com â€” update to real emails in production
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE users (
    user_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id    VARCHAR(20)  NOT NULL UNIQUE,
    first_name     VARCHAR(60)  NOT NULL,
    last_name      VARCHAR(60)  NOT NULL,
    email          VARCHAR(150) NOT NULL UNIQUE,
    phone          VARCHAR(20),
    password_hash  VARCHAR(255) NOT NULL DEFAULT 'PLACEHOLDER',
    role_id        INT UNSIGNED NOT NULL,
    dept_id        INT UNSIGNED NOT NULL,
    job_title      VARCHAR(100),
    start_date     DATE,
    profile_photo  VARCHAR(255),
    status         ENUM('Active','Inactive','Pending') NOT NULL DEFAULT 'Active',
    remember_token VARCHAR(100),
    last_login     DATETIME,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_u_role FOREIGN KEY (role_id) REFERENCES roles(role_id)       ON UPDATE CASCADE,
    CONSTRAINT fk_u_dept FOREIGN KEY (dept_id) REFERENCES departments(dept_id) ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Seed users (passwords activated by setup.php)
INSERT INTO users (employee_id,first_name,last_name,email,phone,password_hash,role_id,dept_id,job_title,start_date,status) VALUES
  ('EMP-0001','Admin','User',   'admin@gmail.com',   '+254700000001','PLACEHOLDER',1,5,'System Administrator',CURDATE(),'Active'),
  ('EMP-0002','Brian','Otieno', 'manager@gmail.com', '+254711000002','PLACEHOLDER',2,2,'HR Manager',          '2024-01-15','Active'),
  ('EMP-0003','Kelvin','Kamau', 'employee@gmail.com','+254722000003','PLACEHOLDER',3,1,'Software Developer',  '2025-01-10','Active'),
  ('EMP-0004','Alice','Wanjiku','alice@gmail.com',   '+254733000004','PLACEHOLDER',3,1,'Systems Analyst',     '2024-03-01','Active'),
  ('EMP-0005','Carol','Achieng','carol@gmail.com',   '+254744000005','PLACEHOLDER',3,3,'Accountant',          '2024-06-01','Active');

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- SYSTEM SETTINGS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE system_settings (
    setting_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key   VARCHAR(80)  NOT NULL UNIQUE,
    setting_value VARCHAR(255) NOT NULL,
    description   VARCHAR(255),
    updated_by    INT UNSIGNED,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO system_settings (setting_key,setting_value,description) VALUES
  ('org_name',              'AAMS Organization','Organisation display name'),
  ('work_start_time',       '08:00:00',         'Official work start time'),
  ('work_end_time',         '17:00:00',         'Official work end time'),
  ('grace_period_mins',     '10',               'Minutes allowed before Late'),
  ('late_alert_enabled',    '1',                'Notify manager on late arrival'),
  ('absence_alert_enabled', '1',                'Alert on unrecorded attendance'),
  ('session_timeout_mins',  '60',               'Auto-logout after N idle minutes');

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- ATTENDANCE
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE attendance (
    attendance_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL,
    work_date           DATE         NOT NULL,
    check_in            DATETIME,
    check_out           DATETIME,
    status              ENUM('Present','Late','Absent','Half-Day','Leave','Holiday') NOT NULL DEFAULT 'Absent',
    check_in_note       VARCHAR(255),
    ip_address          VARCHAR(45),
    verified_by         INT UNSIGNED,
    verified_at         DATETIME,
    verification_status ENUM('Unverified','Approved','Flagged') NOT NULL DEFAULT 'Unverified',
    flag_reason         VARCHAR(255),
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_date (user_id,work_date),
    CONSTRAINT fk_att_u FOREIGN KEY (user_id)     REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_att_v FOREIGN KEY (verified_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- ATTENDANCE CORRECTIONS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE attendance_corrections (
    correction_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id       INT UNSIGNED NOT NULL,
    requested_by        INT UNSIGNED NOT NULL,
    reason              TEXT         NOT NULL,
    requested_check_in  DATETIME,
    requested_check_out DATETIME,
    status              ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by         INT UNSIGNED,
    review_note         VARCHAR(255),
    reviewed_at         DATETIME,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cor_a FOREIGN KEY (attendance_id) REFERENCES attendance(attendance_id) ON DELETE CASCADE,
    CONSTRAINT fk_cor_r FOREIGN KEY (requested_by)  REFERENCES users(user_id),
    CONSTRAINT fk_cor_rv FOREIGN KEY (reviewed_by)  REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- LEAVE REQUESTS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE leave_requests (
    leave_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    leave_type  ENUM('Annual','Sick','Maternity','Paternity','Unpaid','Other') NOT NULL DEFAULT 'Annual',
    start_date  DATE NOT NULL,
    end_date    DATE NOT NULL,
    reason      TEXT,
    status      ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT UNSIGNED,
    review_note VARCHAR(255),
    reviewed_at DATETIME,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lv_u  FOREIGN KEY (user_id)     REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_lv_rv FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- NOTIFICATIONS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE notifications (
    notif_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED,
    type       ENUM('late_arrival','absence','leave_request','correction_request',
                    'report_ready','account_approved','security','general')
               NOT NULL DEFAULT 'general',
    title      VARCHAR(150) NOT NULL,
    message    TEXT         NOT NULL,
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    action_url VARCHAR(255),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_u FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- AUDIT LOG
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE audit_log (
    log_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED,
    action       VARCHAR(100) NOT NULL,
    target_table VARCHAR(60),
    target_id    INT UNSIGNED,
    description  TEXT,
    ip_address   VARCHAR(45),
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_u FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- PASSWORD RESETS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE TABLE password_resets (
    reset_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token      VARCHAR(100) NOT NULL UNIQUE,
    expires_at DATETIME     NOT NULL,
    used       TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rst_u FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- USEFUL VIEWS
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE OR REPLACE VIEW v_attendance_detail AS
SELECT a.attendance_id, a.work_date,
       u.employee_id,
       CONCAT(u.first_name,' ',u.last_name) AS full_name,
       d.dept_name, r.role_name,
       a.check_in, a.check_out, a.status,
       a.verification_status,
       CONCAT(v.first_name,' ',v.last_name) AS verified_by_name,
       a.verified_at, a.flag_reason,
       TIMESTAMPDIFF(MINUTE,a.check_in,a.check_out) AS work_minutes
FROM   attendance a
JOIN   users u       ON a.user_id     = u.user_id
JOIN   departments d ON u.dept_id     = d.dept_id
JOIN   roles r       ON u.role_id     = r.role_id
LEFT JOIN users v    ON a.verified_by = v.user_id;

CREATE OR REPLACE VIEW v_today_summary AS
SELECT d.dept_name,
       COUNT(*) AS total,
       SUM(a.status='Present')  AS present,
       SUM(a.status='Late')     AS late,
       SUM(a.status='Absent')   AS absent,
       SUM(a.verification_status='Unverified') AS pending,
       ROUND(100*SUM(a.status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
FROM   attendance a
JOIN   users u       ON a.user_id = u.user_id
JOIN   departments d ON u.dept_id = d.dept_id
WHERE  a.work_date = CURDATE()
GROUP  BY d.dept_id, d.dept_name;

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- PERFORMANCE INDEXES
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
CREATE INDEX idx_att_date   ON attendance (work_date);
CREATE INDEX idx_att_status ON attendance (status);
CREATE INDEX idx_att_uid    ON attendance (user_id, work_date);
CREATE INDEX idx_usr_email  ON users (email);
CREATE INDEX idx_usr_status ON users (status);
CREATE INDEX idx_notif_uid  ON notifications (user_id, is_read);
CREATE INDEX idx_audit_uid  ON audit_log (user_id);

-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
-- SAMPLE ATTENDANCE DATA
-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
INSERT INTO attendance (user_id,work_date,check_in,check_out,status,verification_status) VALUES
(3,DATE_SUB(CURDATE(),INTERVAL 5 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'08:02:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'17:05:00'),'Present','Approved'),
(3,DATE_SUB(CURDATE(),INTERVAL 4 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'08:52:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'17:00:00'),'Late',   'Approved'),
(3,DATE_SUB(CURDATE(),INTERVAL 3 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 3 DAY),'07:58:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 3 DAY),'17:10:00'),'Present','Approved'),
(3,DATE_SUB(CURDATE(),INTERVAL 2 DAY),NULL,NULL,'Absent','Approved'),
(3,DATE_SUB(CURDATE(),INTERVAL 1 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'08:01:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'17:00:00'),'Present','Unverified'),
(2,DATE_SUB(CURDATE(),INTERVAL 5 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'08:00:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'17:00:00'),'Present','Approved'),
(2,DATE_SUB(CURDATE(),INTERVAL 4 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'08:05:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'17:00:00'),'Present','Approved'),
(2,DATE_SUB(CURDATE(),INTERVAL 3 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 3 DAY),'09:15:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 3 DAY),'17:00:00'),'Late',   'Approved'),
(2,DATE_SUB(CURDATE(),INTERVAL 2 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 2 DAY),'08:00:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 2 DAY),'17:00:00'),'Present','Approved'),
(2,DATE_SUB(CURDATE(),INTERVAL 1 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'08:00:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'17:00:00'),'Present','Approved'),
(4,DATE_SUB(CURDATE(),INTERVAL 5 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'07:55:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 5 DAY),'17:00:00'),'Present','Approved'),
(4,DATE_SUB(CURDATE(),INTERVAL 4 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'08:00:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 4 DAY),'17:00:00'),'Present','Approved'),
(4,DATE_SUB(CURDATE(),INTERVAL 3 DAY),NULL,NULL,'Absent','Approved'),
(4,DATE_SUB(CURDATE(),INTERVAL 2 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 2 DAY),'08:03:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 2 DAY),'17:00:00'),'Present','Unverified'),
(4,DATE_SUB(CURDATE(),INTERVAL 1 DAY),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'08:00:00'),TIMESTAMP(DATE_SUB(CURDATE(),INTERVAL 1 DAY),'17:00:00'),'Present','Unverified');

SELECT 'Database created! Now visit http://localhost/aams_v5/setup.php to activate passwords.' AS next_step;
