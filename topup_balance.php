<?php
session_start();
require_once "db_connection.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$currentUserID = $_SESSION['user_id'];

// Get current user info
$stmt = $pdo->prepare("SELECT Username, Balance FROM users WHERE UserID = ?");
$stmt->execute([$currentUserID]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   ADD FUNDS
========================= */
if ($_SERVER['REQUEST_METHOD'] === "POST" && isset($_POST['add_funds'])) {
    $amount = floatval($_POST['amount']);

    if ($amount > 0 && $amount <= 500) {
        $stmt = $pdo->prepare("UPDATE users SET Balance = Balance + ? WHERE UserID = ?");
        $stmt->execute([$amount, $currentUserID]);

        $_SESSION['success'] = "Úspěšně jste přidali $" . number_format($amount, 2) . " na váš účet!";
        header("Location: dashboard.php");
        exit();
    } else {
        $error = "Neplatná částka. Můžete přidat $0.01 - $500.";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Přidat Peníze - Steam Market</title>
    <link rel="stylesheet" href="css/topup_balance.css">
</head>
<body>

<div class="topup-container">
    <h1>💰 Přidat Peníze</h1>

    <div class="current-balance">
        <div style="font-size: 14px; color: #aaa; margin-bottom: 5px;">Váš aktuální balance:</div>
        <strong>$<?= number_format($currentUser['Balance'], 2) ?></strong>
    </div>

    <?php if (isset($error)): ?>
        <div class="error-alert">
            ❌ <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="topupForm">
        <input type="hidden" name="add_funds" value="1">

        <div class="amount-buttons">
            <button type="button" class="amount-btn" onclick="selectAmount(5)">$5</button>
            <button type="button" class="amount-btn" onclick="selectAmount(10)">$10</button>
            <button type="button" class="amount-btn" onclick="selectAmount(25)">$25</button>
            <button type="button" class="amount-btn" onclick="selectAmount(50)">$50</button>
            <button type="button" class="amount-btn" onclick="selectAmount(100)">$100</button>
            <button type="button" class="amount-btn" onclick="selectAmount(250)">$250</button>
        </div>

        <div class="custom-amount">
            <label>Nebo zadejte vlastní částku:</label>
            <input type="number"
                   name="amount"
                   id="amountInput"
                   step="0.01"
                   min="0.01"
                   max="500"
                   placeholder="0.00"
                   required>
        </div>

        <div class="info-text">
            ℹ️ Minimální částka: $0.01 | Maximum: $500
        </div>

        <button type="submit" class="submit-btn">✅ Potvrdit a Přidat</button>
    </form>

    <a href="dashboard.php" class="back-link">← Zpět na Dashboard</a>
</div>

<script>
    function selectAmount(amount) {
        // Remove selected class from all buttons
        document.querySelectorAll('.amount-btn').forEach(btn => {
            btn.classList.remove('selected');
        });

        // Add selected class to clicked button
        event.target.classList.add('selected');

        // Set the input value
        document.getElementById('amountInput').value = amount;
    }

    // Remove selection when typing custom amount
    document.getElementById('amountInput').addEventListener('input', function() {
        document.querySelectorAll('.amount-btn').forEach(btn => {
            btn.classList.remove('selected');
        });
    });
</script>

</body>
</html>