-- SuperaHome - estrutura do banco (MySQL 8 / utf8mb4)
-- Idempotente: pode ser executado mais de uma vez.

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME NOT NULL,
    last_login_at DATETIME NULL,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS homes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS home_members (
    home_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role    ENUM('owner','admin','member') NOT NULL DEFAULT 'member',
    PRIMARY KEY (home_id, user_id),
    KEY idx_members_user (user_id),
    CONSTRAINT fk_members_home FOREIGN KEY (home_id) REFERENCES homes(id) ON DELETE CASCADE,
    CONSTRAINT fk_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conexão de uma casa com a nuvem de um fabricante de hub (Tuya, SmartThings...)
CREATE TABLE IF NOT EXISTS hub_connections (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    home_id             INT UNSIGNED NOT NULL,
    provider            VARCHAR(40) NOT NULL,
    provider_account_id VARCHAR(190) NULL,
    access_token_enc    TEXT NULL,          -- criptografado (Crypto::encrypt)
    refresh_token_enc   TEXT NULL,          -- criptografado (Crypto::encrypt)
    token_expires_at    DATETIME NULL,
    status              ENUM('active','error','revoked') NOT NULL DEFAULT 'active',
    created_at          DATETIME NOT NULL,
    updated_at          DATETIME NOT NULL,
    KEY idx_conn_home (home_id),
    CONSTRAINT fk_conn_home FOREIGN KEY (home_id) REFERENCES homes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    home_id            INT UNSIGNED NOT NULL,
    hub_connection_id  INT UNSIGNED NOT NULL,
    provider_device_id VARCHAR(190) NOT NULL,
    name               VARCHAR(100) NOT NULL,
    type               VARCHAR(30) NOT NULL,   -- light, switch, sensor, lock, cover, climate
    room               VARCHAR(100) NULL,
    state              JSON NOT NULL,
    online             TINYINT(1) NOT NULL DEFAULT 1,
    updated_at         DATETIME NOT NULL,
    UNIQUE KEY uq_device_provider (hub_connection_id, provider_device_id),
    KEY idx_devices_home (home_id),
    CONSTRAINT fk_devices_home FOREIGN KEY (home_id) REFERENCES homes(id) ON DELETE CASCADE,
    CONSTRAINT fk_devices_conn FOREIGN KEY (hub_connection_id) REFERENCES hub_connections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scenes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    home_id    INT UNSIGNED NOT NULL,
    name       VARCHAR(100) NOT NULL,
    actions    JSON NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_scenes_home (home_id),
    CONSTRAINT fk_scenes_home FOREIGN KEY (home_id) REFERENCES homes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Proteção contra tentativas repetidas de login
CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(190) NOT NULL,
    ip           VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    KEY idx_attempts_email (email, attempted_at),
    KEY idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
