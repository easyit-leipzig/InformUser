USE `easyit_leipzig`;
ALTER TABLE `user` ADD COLUMN IF NOT EXISTS `password_hash` VARCHAR(255) NULL AFTER `username`;
UPDATE `user` SET `password_hash` = '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6' WHERE `username` = 'admin';
