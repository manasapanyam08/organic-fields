-- Farm Direct MySQL Schema & Initial Seed Data

CREATE DATABASE IF NOT EXISTS farm_direct
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE farm_direct;

-- Customers / Users table for Sign In
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    phone VARCHAR(15) NOT NULL UNIQUE,
    email VARCHAR(160) NULL UNIQUE,
    address TEXT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Admins table
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Products table
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    unit VARCHAR(30) NOT NULL DEFAULT 'kg',
    expiry VARCHAR(50) NOT NULL,
    image VARCHAR(500) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Orders table
CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_phone VARCHAR(15) NOT NULL,
    address TEXT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    total_price DECIMAL(10, 2) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'Order Successful',
    delivery_date DATE NULL,
    delivery_time TIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_orders_phone (customer_phone),
    INDEX idx_orders_user (user_id)
) ENGINE=InnoDB;

-- Feedback table
CREATE TABLE IF NOT EXISTS feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    rating TINYINT NOT NULL,
    comments TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Seed default products (only if empty)
INSERT INTO products (name, price, unit, expiry, image, is_active)
SELECT * FROM (
    SELECT 'Fresh Tomatoes', 30.00, 'kg', '5 days', 'https://images.unsplash.com/photo-1546094096-0df4bcaaa337?w=500', 1
    UNION ALL SELECT 'Fresh Potatoes', 25.00, 'kg', '15 days', 'https://images.unsplash.com/photo-1518977676601-b53f82aba655?w=500', 1
    UNION ALL SELECT 'Fresh Apples', 120.00, 'kg', '7 days', 'https://images.unsplash.com/photo-1560806887-1e4cd0b6cbd6?w=500', 1
    UNION ALL SELECT 'Fresh Milk', 60.00, 'liter', '2 days', 'https://images.unsplash.com/photo-1563636619-e9143da7973b?w=500', 1
    UNION ALL SELECT 'Fresh Carrots', 40.00, 'kg', '7 days', 'https://images.unsplash.com/photo-1445282768818-728615cc910a?w=500', 1
    UNION ALL SELECT 'Fresh Bananas', 50.00, 'kg', '4 days', 'https://images.unsplash.com/photo-1571771894821-ce9b6c11b08e?w=500', 1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM products LIMIT 1);

-- Seed default customer account (9876543210 / customer@farmdirect.example, password: customer123)
INSERT IGNORE INTO users (name, phone, email, address, password_hash)
VALUES (
    'Demo Customer',
    '9876543210',
    'customer@farmdirect.example',
    'Andhra Pradesh, India',
    '$2y$12$snnHHl4Zlhxqadg2bbCquuylxah2fiDZkFX0rO80v0ocIMUacqL8W'
);

-- Seed default admin account (username: admin, password: admin123)
INSERT IGNORE INTO admins (username, password_hash)
VALUES (
    'admin',
    '$2y$12$Lxk7Bg3bgIoymoAoNhtEc.ye1Eqc2LaSGcaGAMU4laNuyjKqOof6e'
);
