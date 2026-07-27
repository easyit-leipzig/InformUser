USE `easyit_leipzig`;

SELECT 'role' AS table_name, COUNT(*) AS row_count FROM `role`
UNION ALL SELECT 'user', COUNT(*) FROM `user`
UNION ALL SELECT 'account', COUNT(*) FROM `account`
UNION ALL SELECT 'message', COUNT(*) FROM `message`
UNION ALL SELECT 'message_user', COUNT(*) FROM `message_user`;

SELECT r.id, r.role, r.sender, r.sender_email, COUNT(a.user_id) AS users_in_role
FROM role r
LEFT JOIN account a ON a.role_id = r.id
GROUP BY r.id, r.role, r.sender, r.sender_email
ORDER BY r.id;

SELECT mu.id, mu.from_message, mu.to_user,
       CONCAT(u.firstname, ' ', u.lastname) AS recipient,
       m.title, mu.is_read, mu.archive
FROM message_user mu
JOIN message m ON m.id = mu.from_message
JOIN user u ON u.id = mu.to_user
ORDER BY mu.id;
