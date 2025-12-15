<?php
session_start();
require_once 'config/db.php';
require_once 'models/UserModel.php';
$UserModel = new UserModel($pdo);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['nickname'], $_POST['email'], $_POST['password'], $_POST['confirm_password'])) {
        $nickname = htmlspecialchars($_POST['nickname'], ENT_QUOTES, 'UTF-8');
        $email = htmlspecialchars($_POST['email'], ENT_QUOTES, 'UTF-8');
        $password = $_POST['password'];
        $confirmPassword = $_POST['confirm_password'];

        if ($password !== $confirmPassword) {
            $error = "Пароли не совпадают";
        } else {
            if ($UserModel->getByEmail($email)) {
                $error = "Пользователь с таким email уже существует";
            } elseif ($UserModel->getByNickname($nickname)) {
                $error = "Пользователь с таким ником уже существует";
            } else {
                if ($UserModel->register($email, $password, $nickname)) {
                    $_SESSION['user_id'] = $pdo->lastInsertId();
                    $_SESSION['user_role'] = 'participant';
                    $_SESSION['username'] = $nickname;
                    header("Location: main.php");
                    exit;
                } else {
                    $error = "Ошибка при регистрации.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Регистрация - ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/signup.css">
</head>

<body>
<?php include 'header.php'; ?>

<main class="signup-page">
    <div class="container">
        <div class="brand-row">
            <div class="brand-mark">🏃‍♀️</div>
            <h2 class="form-title">Регистрация</h2>
        </div>

        <form method="post">
            <div class="form-floating">
                <label for="nickname">Ник пользователя</label>
                <input type="text" id="nickname" name="nickname" maxlength="30" placeholder="Укажите ник..." required
                       value="<?= isset($_POST['nickname']) ? htmlspecialchars($_POST['nickname'], ENT_QUOTES, 'UTF-8') : '' ?>">
            </div>

            <div class="form-floating">
                <label for="email">Электронная почта</label>
                <input type="email" id="email" name="email" maxlength="50" placeholder="youremail@example.com" required
                       value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email'], ENT_QUOTES, 'UTF-8') : '' ?>">
            </div>

            <div class="form-row">
                <div class="form-floating half">
                    <label for="password">Пароль</label>
                    <input type="password" id="password" name="password" maxlength="255" placeholder="Укажите пароль..." required>
                </div>

                <div class="form-floating half">
                    <label for="confirm_password">Подтвердите пароль</label>
                    <input type="password" id="confirm_password" name="confirm_password" maxlength="255" placeholder="Подтвердите пароль..." required>
                </div>
            </div>

            <button class="signup-btn" type="submit">Зарегистрироваться</button>
        </form>

        <?php if (isset($error)): ?>
            <div class="error-message"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
    </div>
</main>

</body>
</html>
