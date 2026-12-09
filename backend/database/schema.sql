-- MySQL 8.0.46 / InnoDB. Select the target database before importing.
-- WARNING: This RESET script deletes ALL data in the seven application tables.
-- Back up the database and stop application access before running it.
-- No CREATE DATABASE, USE, CREATE USER or GRANT statements are included.
-- DDL implicitly commits; a failed import cannot be rolled back as a whole.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Drop children first. Keep foreign-key checks enabled.
DROP TABLE IF EXISTS reactions;
DROP TABLE IF EXISTS user_items;
DROP TABLE IF EXISTS home_states;
DROP TABLE IF EXISTS bottles;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS sessions;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    google_sub VARCHAR(255) COLLATE utf8mb4_bin NOT NULL,
    created_at DATETIME NOT NULL,
    last_sync_time DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY users_google_sub_unique (google_sub)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessions (
    id VARCHAR(255) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    payload LONGTEXT NOT NULL,
    last_activity INT NOT NULL,
    PRIMARY KEY (id),
    KEY sessions_user_id_index (user_id),
    KEY sessions_last_activity_index (last_activity),
    CONSTRAINT sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_default TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    CONSTRAINT items_type_check CHECK (type IN ('decoration', 'ribbon')),
    CONSTRAINT items_is_default_check CHECK (is_default IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bottles (
    uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    content VARCHAR(140) NOT NULL,
    category VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ribbon_id BIGINT UNSIGNED NULL,
    return_time DATETIME NOT NULL,
    PRIMARY KEY (uuid),
    KEY bottles_category_return_time_index (category, return_time),
    KEY bottles_return_time_index (return_time),
    KEY bottles_user_id_return_time_index (user_id, return_time),
    KEY bottles_ribbon_id_index (ribbon_id),
    CONSTRAINT bottles_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT bottles_ribbon_id_foreign FOREIGN KEY (ribbon_id) REFERENCES items (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE home_states (
    user_id BIGINT UNSIGNED NOT NULL,
    slot1 CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    slot2 CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    slot3 CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    slot4 CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (user_id),
    KEY home_states_slot1_index (slot1),
    KEY home_states_slot2_index (slot2),
    KEY home_states_slot3_index (slot3),
    KEY home_states_slot4_index (slot4),
    CONSTRAINT home_states_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT home_states_slot1_foreign FOREIGN KEY (slot1) REFERENCES bottles (uuid) ON DELETE SET NULL,
    CONSTRAINT home_states_slot2_foreign FOREIGN KEY (slot2) REFERENCES bottles (uuid) ON DELETE SET NULL,
    CONSTRAINT home_states_slot3_foreign FOREIGN KEY (slot3) REFERENCES bottles (uuid) ON DELETE SET NULL,
    CONSTRAINT home_states_slot4_foreign FOREIGN KEY (slot4) REFERENCES bottles (uuid) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_items (
    user_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, item_id),
    KEY user_items_item_id_index (item_id),
    CONSTRAINT user_items_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT user_items_item_id_foreign FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reactions (
    bottle_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    decoration_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (bottle_uuid, user_id),
    KEY reactions_user_id_index (user_id),
    KEY reactions_decoration_id_index (decoration_id),
    CONSTRAINT reactions_bottle_uuid_foreign FOREIGN KEY (bottle_uuid) REFERENCES bottles (uuid) ON DELETE CASCADE,
    CONSTRAINT reactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT reactions_decoration_id_foreign FOREIGN KEY (decoration_id) REFERENCES items (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Decoration names follow frontend/src/data/reactions.js.
-- Ribbon IDs 101..110 follow the order in ribbonColors.js:
-- red, blue, green, yellow, white, black, pink, purple, orange, lightblue.
INSERT INTO items (id, name, type, is_default) VALUES
    (1, 'ハート', 'decoration', 1),
    (2, 'ハグ', 'decoration', 0),
    (3, 'ハート(手)', 'decoration', 0),
    (4, '握手', 'decoration', 0),
    (5, '祈り', 'decoration', 0),
    (6, '頭爆発', 'decoration', 0),
    (7, 'ぴえん', 'decoration', 0),
    (8, '溶ける顔', 'decoration', 0),
    (9, '涙', 'decoration', 0),
    (10, '号泣', 'decoration', 0),
    (11, 'しょんぼり', 'decoration', 0),
    (12, '目', 'decoration', 0),
    (13, '叫び', 'decoration', 0),
    (101, '赤いリボン', 'ribbon', 1),
    (102, '青いリボン', 'ribbon', 1),
    (103, '緑のリボン', 'ribbon', 0),
    (104, '黄色いリボン', 'ribbon', 0),
    (105, '白いリボン', 'ribbon', 0),
    (106, '黒いリボン', 'ribbon', 0),
    (107, 'ピンクのリボン', 'ribbon', 0),
    (108, '紫のリボン', 'ribbon', 0),
    (109, 'オレンジのリボン', 'ribbon', 0),
    (110, '水色のリボン', 'ribbon', 0);
