<?php
class UserModel
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function register($email, $password, $nickname)
    {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (Email, Password, Nickname, role) VALUES (?, ?, ?, 'participant')"
        );
        return $stmt->execute([$email, $hashedPassword, $nickname]);
    }

    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE ID = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByEmail($email)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE Email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByNickname($nickname)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE Nickname = ?");
        $stmt->execute([$nickname]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updatePasswordByEmail($email, $newPassword)
    {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("UPDATE users SET Password = ? WHERE Email = ?");
        return $stmt->execute([$hashedPassword, $email]);
    }

    public function updateRoleById($id, $role)
    {
        $stmt = $this->pdo->prepare("UPDATE users SET role = ? WHERE ID = ?");
        return $stmt->execute([$role, $id]);
    }
}
