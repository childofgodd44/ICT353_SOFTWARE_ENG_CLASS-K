-- XERON Student & IT Store Database Schema (Regulates MiFi & IT Tool Offers)
USE xeron_wifi_hub;

CREATE TABLE IF NOT EXISTS store_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(32) NOT NULL UNIQUE,
    category VARCHAR(48) NOT NULL,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NOT NULL,
    price_ghs DECIMAL(10,2) NOT NULL,
    stock_qty INT NOT NULL DEFAULT 0,
    student_only TINYINT(1) NOT NULL DEFAULT 0,
    max_per_customer INT NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pickup_code VARCHAR(24) NOT NULL UNIQUE,
    item_id INT NOT NULL,
    customer_name VARCHAR(120) NOT NULL,
    phone_encrypted TEXT NOT NULL,
    student_id VARCHAR(64) NULL,
    amount_ghs DECIMAL(10,2) NOT NULL,
    payment_method ENUM('MTN MoMo', 'Telecel Cash', 'Cash at Desk') NOT NULL,
    status ENUM('reserved', 'picked_up', 'cancelled') NOT NULL DEFAULT 'reserved',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES store_items(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO store_items (sku, category, name, description, price_ghs, stock_qty, student_only, max_per_customer) VALUES
('MIFI-STU-250', 'Student Offer', 'Portable 4G Student MiFi', 'For students outside Wi-Fi range. Unlocked 4G pocket router, 3000 mAh battery, up to 10 devices.', 250.00, 14, 1, 1),
('IT-CAT6-5M', 'IT Tool', 'CAT6 Ethernet Patch Cable (5m)', 'Shielded gigabit LAN cable for laptops, routers, and lab switches.', 25.00, 30, 0, 5),
('IT-CRIMP-KIT', 'IT Tool', 'RJ45 Crimping & Cable Tester Kit', 'Essential networking toolkit with crimper, wire stripper, and 10 RJ45 connectors.', 85.00, 8, 0, 2),
('IT-USBC-ETH', 'IT Tool', 'USB-C to Gigabit Ethernet Adapter', 'Plug-and-play wired LAN adapter for ultrabooks without an RJ45 port.', 65.00, 12, 0, 3),
('IT-USB-64G', 'IT Tool', '64 GB Bootable OS & Recovery Drive', 'Pre-loaded with Windows/Linux recovery tools and basic network drivers.', 45.00, 15, 0, 3),
('IT-SVC-TUNE', 'IT Service', 'Basic IT Service & Wi-Fi Tune-Up', 'Driver fix, malware cleanup, or router/MiFi APN setup at the desk.', 40.00, 99, 0, 5);

CREATE TABLE IF NOT EXISTS store_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trace_id VARCHAR(48) NOT NULL UNIQUE,
    idempotency_key VARCHAR(64) NOT NULL UNIQUE,
    order_id INT NOT NULL,
    encrypted_payload TEXT NOT NULL,
    sha256_checksum VARCHAR(64) NOT NULL,
    status ENUM('pending', 'verified', 'failed', 'refunded') NOT NULL DEFAULT 'verified',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES store_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    reviewer_name VARCHAR(120) NOT NULL,
    rating TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES store_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;
