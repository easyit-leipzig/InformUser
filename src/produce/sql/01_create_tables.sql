USE `easyit_leipzig`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `message_user`;
DROP TABLE IF EXISTS `message`;
DROP TABLE IF EXISTS `account`;
DROP TABLE IF EXISTS `user`;
DROP TABLE IF EXISTS `role`;

CREATE TABLE `role` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role` VARCHAR(100) NOT NULL,
  `sender` VARCHAR(150) NOT NULL,
  `sender_email` VARCHAR(190) NOT NULL,
  `description` TEXT NULL,
  `activ` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_name` (`role`),
  KEY `idx_role_sender_email` (`sender_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `firstname` VARCHAR(100) NOT NULL,
  `lastname` VARCHAR(100) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `opt_in` TINYINT(1) NOT NULL DEFAULT 1,
  `activ` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_username` (`username`),
  UNIQUE KEY `uq_user_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `account` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `role_id` INT UNSIGNED NOT NULL,
  `activ` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_user_role` (`user_id`, `role_id`),
  KEY `idx_account_role_id` (`role_id`),
  CONSTRAINT `fk_account_user`
    FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_account_role`
    FOREIGN KEY (`role_id`) REFERENCES `role` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `content` MEDIUMTEXT NOT NULL,
  `curr_datetime` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `from_role` INT UNSIGNED NOT NULL DEFAULT 0,
  `from_user` INT UNSIGNED NOT NULL DEFAULT 0,
  `to_role` INT UNSIGNED NOT NULL DEFAULT 0,
  `to_user` INT UNSIGNED NOT NULL DEFAULT 0,
  `valid_to` DATE NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_message_from_role` (`from_role`),
  KEY `idx_message_from_user` (`from_user`),
  KEY `idx_message_to_role` (`to_role`),
  KEY `idx_message_to_user` (`to_user`),
  KEY `idx_message_valid_to` (`valid_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message_user` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `from_message` INT UNSIGNED NOT NULL,
  `to_user` INT UNSIGNED NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `archive` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_message_user` (`from_message`, `to_user`),
  KEY `idx_message_user_to_user_read` (`to_user`, `is_read`),
  CONSTRAINT `fk_message_user_message`
    FOREIGN KEY (`from_message`) REFERENCES `message` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_message_user_user`
    FOREIGN KEY (`to_user`) REFERENCES `user` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
