-- Tribal Wars Inspired Game - Database Schema

CREATE DATABASE IF NOT EXISTS tribalwars_game CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tribalwars_game;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    is_active TINYINT(1) DEFAULT 1,
    INDEX idx_username (username),
    INDEX idx_email (email)
) ENGINE=InnoDB;

-- Villages table
CREATE TABLE IF NOT EXISTS villages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL DEFAULT 'Aldeia',
    x INT NOT NULL,
    y INT NOT NULL,
    points INT DEFAULT 50,
    wood DECIMAL(15,2) DEFAULT 500.00,
    clay DECIMAL(15,2) DEFAULT 500.00,
    iron DECIMAL(15,2) DEFAULT 500.00,
    population INT DEFAULT 0,
    max_population INT DEFAULT 240,
    loyalty DECIMAL(5,2) DEFAULT 100.00,
    last_resource_update TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_coords (x, y),
    INDEX idx_user (user_id),
    INDEX idx_coords (x, y)
) ENGINE=InnoDB;

-- Buildings table
CREATE TABLE IF NOT EXISTS village_buildings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    village_id INT NOT NULL,
    building_type VARCHAR(30) NOT NULL,
    level INT DEFAULT 0,
    FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE CASCADE,
    UNIQUE KEY unique_building (village_id, building_type),
    INDEX idx_village (village_id)
) ENGINE=InnoDB;

-- Building queue
CREATE TABLE IF NOT EXISTS building_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    village_id INT NOT NULL,
    building_type VARCHAR(30) NOT NULL,
    target_level INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completes_at TIMESTAMP NOT NULL,
    FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE CASCADE,
    INDEX idx_village (village_id),
    INDEX idx_completes (completes_at)
) ENGINE=InnoDB;

-- Troops in villages
CREATE TABLE IF NOT EXISTS village_troops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    village_id INT NOT NULL,
    troop_type VARCHAR(30) NOT NULL,
    quantity INT DEFAULT 0,
    FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE CASCADE,
    UNIQUE KEY unique_troop (village_id, troop_type),
    INDEX idx_village (village_id)
) ENGINE=InnoDB;

-- Troop training queue
CREATE TABLE IF NOT EXISTS troop_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    village_id INT NOT NULL,
    troop_type VARCHAR(30) NOT NULL,
    quantity INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completes_at TIMESTAMP NOT NULL,
    FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE CASCADE,
    INDEX idx_village (village_id),
    INDEX idx_completes (completes_at)
) ENGINE=InnoDB;

-- Attack/defense commands
CREATE TABLE IF NOT EXISTS commands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_village_id INT NOT NULL,
    target_village_id INT NOT NULL,
    command_type ENUM('attack', 'support', 'return') NOT NULL,
    spear INT DEFAULT 0,
    sword INT DEFAULT 0,
    archer INT DEFAULT 0,
    light_cavalry INT DEFAULT 0,
    heavy_cavalry INT DEFAULT 0,
    ram INT DEFAULT 0,
    catapult INT DEFAULT 0,
    departure_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    arrival_time TIMESTAMP NOT NULL,
    is_returning TINYINT(1) DEFAULT 0,
    loot_wood DECIMAL(15,2) DEFAULT 0,
    loot_clay DECIMAL(15,2) DEFAULT 0,
    loot_iron DECIMAL(15,2) DEFAULT 0,
    FOREIGN KEY (source_village_id) REFERENCES villages(id) ON DELETE CASCADE,
    FOREIGN KEY (target_village_id) REFERENCES villages(id) ON DELETE CASCADE,
    INDEX idx_source (source_village_id),
    INDEX idx_target (target_village_id),
    INDEX idx_arrival (arrival_time)
) ENGINE=InnoDB;

-- Battle reports
CREATE TABLE IF NOT EXISTS reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    content TEXT NOT NULL,
    report_type ENUM('attack', 'defense', 'support', 'general') DEFAULT 'general',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Messages between players
CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    subject VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_receiver (receiver_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;
