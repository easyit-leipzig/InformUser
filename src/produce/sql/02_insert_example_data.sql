USE `easyit_leipzig`;
SET NAMES utf8mb4;

INSERT INTO `role` (`id`, `role`, `sender`, `sender_email`, `description`, `activ`) VALUES
(1, 'administrator', 'easyIT Leipzig Administration', 'admin@easyit-leipzig.test', 'Test-Absender und Administratoren', 1),
(2, 'tutor',         'easyIT Leipzig Nachhilfe',      'nachhilfe@easyit-leipzig.test', 'Tutorinnen und Tutoren', 1),
(3, 'student',       'easyIT Leipzig Teilnehmer',     'teilnehmer@easyit-leipzig.test', 'Teilnehmende der Nachhilfe', 1),
(4, 'parent',        'easyIT Leipzig Elternservice',  'eltern@easyit-leipzig.test', 'Eltern und Sorgeberechtigte', 1);

INSERT INTO `user` (`id`, `username`, `password_hash`, `firstname`, `lastname`, `email`, `opt_in`, `activ`) VALUES
(1, 'admin', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6',   'Olaf',  'Thiele',    'olaf.thiele@example.test', 1, 1),
(2, 'tutor1', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6',  'Anna',  'Lehmann',   'anna.lehmann@example.test', 1, 1),
(3, 'tutor2', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6',  'Martin','Krause',    'martin.krause@example.test', 1, 1),
(4, 'student1', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6','Lia',   'Beispiel',  'lia.beispiel@example.test', 1, 1),
(5, 'student2', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6','Jonas', 'Muster',    'jonas.muster@example.test', 1, 1),
(6, 'student3', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6','Mia',   'Test',      'mia.test@example.test', 0, 1),
(7, 'parent1', '$2y$12$pXXLfs02PLGd1TSLbEvd5.aZ6vDdCVTIxTb//qwPJaIBbn8lOzkx6', 'Sabine','Beispiel',  'sabine.beispiel@example.test', 1, 1);

INSERT INTO `account` (`user_id`, `role_id`, `activ`) VALUES
(1, 1, 1),
(2, 2, 1),
(3, 2, 1),
(4, 3, 1),
(5, 3, 1),
(6, 3, 1),
(7, 4, 1);

INSERT INTO `message` (`id`, `title`, `content`, `from_role`, `from_user`, `to_role`, `to_user`, `valid_to`, `is_read`) VALUES
(1, 'Willkommen in der Testumgebung', '<p>Diese Nachricht prüft die interne Nachrichtenfunktion.</p>', 1, 0, 3, 0, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 0),
(2, 'Einzelinformation', '<p>Diese Nachricht ist ausschließlich für Lia Beispiel bestimmt.</p>', 0, 1, 0, 4, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 0);

INSERT INTO `message_user` (`from_message`, `to_user`, `is_read`, `archive`) VALUES
(1, 4, 0, 0),
(1, 5, 0, 0),
(1, 6, 0, 0),
(2, 4, 0, 0);
