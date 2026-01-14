<?php
session_start();
require_once "db_connection.php";

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$success = "";
$showRegister = isset($_GET['register']);

// =========================
// REGISTRATION
// =========================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['register'])) {
    $username = trim($_POST["username"]);
    $email = trim($_POST["email"]);
    $password = $_POST["password"];
    $confirmPassword = $_POST["confirm_password"];

    // Validation
    if (strlen($username) < 3) {
        $error = "Username musí mít alespoň 3 znaky.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Neplatný email.";
    } elseif (strlen($password) < 3) {
        $error = "Heslo musí mít alespoň 3 znaky.";
    } elseif ($password !== $confirmPassword) {
        $error = "Hesla se neshodují.";
    } else {
        // Check if username or email already exists
        $stmt = $pdo->prepare("SELECT * FROM users WHERE Username = ? OR Email = ?");
        $stmt->execute([$username, $email]);

        if ($stmt->fetch()) {
            $error = "Username nebo email již existuje.";
        } else {
            // Insert new user with starting balance
            $stmt = $pdo->prepare("INSERT INTO users (Username, Email, Password, Balance, Is_Admin) VALUES (?, ?, ?, 5.00, 0)");
            $stmt->execute([$username, $email, $password]);

            $success = "Registrace úspěšná! Máte $5 startovacího kreditu. Nyní se můžete přihlásit.";
            $showRegister = false;
        }
    }
}

// =========================
// LOGIN
// =========================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['login'])) {
    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE Email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user["Password"] !== $password) {
        $error = "Špatný email nebo heslo.";
    } else {
        $_SESSION['user_id'] = $user['UserID'];
        $_SESSION['username'] = $user['Username'];
        $_SESSION['is_admin'] = (bool)$user['Is_Admin'];

        header("Location: dashboard.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?= $showRegister ? 'Registrace' : 'Přihlášení' ?> - Steam Market</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>

<div class="login-box">
    <h2><?= $showRegister ? 'Registrace' : 'Přihlášení' ?></h2>

    <?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <?php if ($success): ?>
        <p class="success"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <?php if ($showRegister): ?>
        <!-- REGISTRATION FORM -->
        <form method="POST">
            <input type="hidden" name="register" value="1">

            <label>Username:</label>
            <input type="text" name="username" required minlength="3">

            <label>Email:</label>
            <input type="email" name="email" required>

            <label>Heslo:</label>
            <input type="password" name="password" required minlength="3">

            <label>Potvrdit heslo:</label>
            <input type="password" name="confirm_password" required minlength="3">

            <button type="submit">Registrovat se</button>
        </form>

        <p style="text-align: center; margin-top: 20px;">
            Již máte účet? <a href="index.php">Přihlásit se</a>
        </p>

    <?php else: ?>
        <!-- LOGIN FORM -->
        <form method="POST">
            <input type="hidden" name="login" value="1">

            <label>Email:</label>
            <input type="email" name="email" required>

            <label>Heslo:</label>
            <input type="password" name="password" required>

            <button type="submit">Přihlásit se</button>
        </form>

        <p style="text-align: center; margin-top: 20px;">
            Nemáte účet? <a href="index.php?register=1">Registrovat se</a>
        </p>
    <?php endif; ?>

</div>

</body>
</html>