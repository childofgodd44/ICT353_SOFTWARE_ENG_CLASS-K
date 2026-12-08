-- XERON WIFI HUB - MySQL / MariaDB Schema for XAMPP (phpMyAdmin)
CREATE DATABASE IF NOT EXISTS xeron_wifi_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE xeron_wifi_hub;

CREATE TABLE IF NOT EXISTS packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    tagline VARCHAR(255) NOT NULL,
    price_ghs DECIMAL(10,2) NOT NULL,
    duration_hours INT NOT NULL,
    data_cap_mb INT NULL,
    speed_down_mbps INT NOT NULL,
    speed_up_mbps INT NOT NULL,
    max_devices INT NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(32) NOT NULL UNIQUE,
    device_label VARCHAR(100) NULL,
    mac_address VARCHAR(32) NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    customer_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS auth_sessions (
    token VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL,
    role ENUM('admin', 'user') NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vouchers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_code VARCHAR(32) NOT NULL UNIQUE,
    package_id INT NOT NULL,
    customer_id INT NOT NULL,
    status ENUM('available', 'active', 'exhausted', 'expired') NOT NULL DEFAULT 'active',
    data_used_mb DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    activated_at DATETIME NULL,
    expires_at DATETIME NULL,
    FOREIGN KEY (package_id) REFERENCES packages(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id INT NOT NULL,
    customer_id INT NOT NULL,
    amount_ghs DECIMAL(10,2) NOT NULL,
    method ENUM('MTN MoMo', 'Telecel Cash', 'Cash at Desk', 'Card') NOT NULL,
    reference VARCHAR(64) NOT NULL UNIQUE,
    paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (voucher_id) REFERENCES vouchers(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usage_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id INT NOT NULL,
    log_date DATE NOT NULL,
    mb_downloaded DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    mb_uploaded DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    session_minutes INT NOT NULL DEFAULT 0,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (voucher_id) REFERENCES vouchers(id)
) ENGINE=InnoDB;

CREATE OR REPLACE VIEW customer_report_view AS
SELECT
    c.id AS customer_id,
    c.full_name,
    c.phone,
    c.device_label,
    c.mac_address,
    v.voucher_code,
    p.name AS package_name,
    p.price_ghs,
    p.data_cap_mb,
    v.data_used_mb,
    v.status AS voucher_status,
    v.activated_at,
    v.expires_at,
    pay.method AS payment_method,
    pay.reference AS payment_reference,
    pay.paid_at
FROM customers c
JOIN vouchers v ON v.customer_id = c.id
JOIN packages p ON p.id = v.package_id
LEFT JOIN payments pay ON pay.voucher_id = v.id;

INSERT IGNORE INTO packages (code, name, tagline, price_ghs, duration_hours, data_cap_mb, speed_down_mbps, speed_up_mbps, max_devices) VALUES
('QUICK-2H', 'Quick Browse (2 Hours)', 'Good for checking emails, WhatsApp, and quick downloads.', 3.00, 2, 1500, 15, 5, 1),
('DAY-PASS', 'Full Day Pass (24 Hours)', 'Built for remote work, Zoom calls, and steady streaming.', 10.00, 24, 6144, 25, 10, 2),
('NIGHT-OWL', 'Night Owl (11 PM - 6 AM)', 'Heavy downloads and updates while the network is quiet.', 7.00, 7, 15360, 40, 15, 2),
('WEEKLY-25', 'Weekly Regular (7 Days)', 'A whole week for students and neighborhood regulars.', 35.00, 168, 25600, 30, 12, 2),
('MONTHLY-PRO', 'Monthly Desk & Home (30 Days)', 'Priority bandwidth for 3 devices without daily top-ups.', 120.00, 720, 102400, 50, 20, 3);

INSERT IGNORE INTO customers (id, full_name, phone, device_label, mac_address, notes) VALUES
(1, 'Kwame Mensah', '024-555-0142', 'ThinkPad X1', 'A4:83:E7:2B:19:0C', 'Sits near the window booth'),
(2, 'Abena Osei', '050-555-0198', 'iPhone 14', '7C:D1:C3:88:41:2A', 'Prefers MTN MoMo receipts');

ALTER TABLE vouchers
    MODIFY COLUMN status ENUM('pending_activation', 'available', 'active', 'exhausted', 'expired') NOT NULL DEFAULT 'pending_activation';

CREATE TABLE IF NOT EXISTS sms_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone_encrypted TEXT NOT NULL,
    message_encrypted TEXT NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'delivered',
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
