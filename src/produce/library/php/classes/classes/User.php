<?php
class User
{
    private $pdo;
    public function __construct($pdo) { $this->pdo = $pdo; }
    public function getUserByRoleId($roleId)
    {
        $statement = $this->pdo->prepare('SELECT u.* FROM user u JOIN account a ON a.user_id = u.id WHERE a.role_id = ?');
        $statement->execute([(int) $roleId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
