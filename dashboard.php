<?php
session_start();
require_once "db_connection.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$isAdmin = $_SESSION['is_admin'] ?? false;
$currentUserID = $_SESSION['user_id'];

/* =========================
   LOGOUT
========================= */
if (isset($_GET["logout"])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

/* =========================
   BUY SKIN
========================= */
if ($_SERVER['REQUEST_METHOD'] === "POST" && ($_POST['action'] ?? '') === "buy_skin") {
    $listingID = $_POST['listing_id'];

    // Get listing details
    $stmt = $pdo->prepare("
        SELECT 
            listings.ListingID,
            listings.UserID as SellerID,
            listings.SkinID,
            skins.Price,
            skins.Skin_Name
        FROM listings
        JOIN skins ON listings.SkinID = skins.SkinID
        WHERE listings.ListingID = ? AND listings.Is_Active = 1
    ");
    $stmt->execute([$listingID]);
    $listing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($listing) {
        // Check if trying to buy own listing
        if ($listing['SellerID'] == $currentUserID) {
            $_SESSION['error'] = "Nemůžete koupit svůj vlastní skin!";
        } else {
            // Get buyer's balance
            $stmt = $pdo->prepare("SELECT Balance FROM users WHERE UserID = ?");
            $stmt->execute([$currentUserID]);
            $buyer = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($buyer['Balance'] < $listing['Price']) {
                $_SESSION['error'] = "Nemáte dostatek prostředků! Potřebujete $" . $listing['Price'];
            } else {
                // Start transaction
                $pdo->beginTransaction();

                try {
                    // Deduct money from buyer
                    $stmt = $pdo->prepare("UPDATE users SET Balance = Balance - ? WHERE UserID = ?");
                    $stmt->execute([$listing['Price'], $currentUserID]);

                    // Add money to seller
                    $stmt = $pdo->prepare("UPDATE users SET Balance = Balance + ? WHERE UserID = ?");
                    $stmt->execute([$listing['Price'], $listing['SellerID']]);

                    // Add to buyer's inventory
                    $stmt = $pdo->prepare("
                        INSERT INTO inventory (UserID, SkinID, Purchase_Price)
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$currentUserID, $listing['SkinID'], $listing['Price']]);

                    // Create transaction record
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (BuyerID, ListingID, Paid_Price)
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$currentUserID, $listingID, $listing['Price']]);

                    // Deactivate listing
                    $stmt = $pdo->prepare("UPDATE listings SET Is_Active = 0 WHERE ListingID = ?");
                    $stmt->execute([$listingID]);

                    $pdo->commit();
                    $_SESSION['success'] = "Úspěšně jste koupili " . $listing['Skin_Name'] . " za $" . $listing['Price'] . "!";

                } catch (Exception $e) {
                    $pdo->rollBack();
                    $_SESSION['error'] = "Chyba při nákupu: " . $e->getMessage();
                }
            }
        }
    }

    header("Location: dashboard.php");
    exit();
}

/* =========================
   SELL FROM INVENTORY
========================= */
if ($_SERVER['REQUEST_METHOD'] === "POST" && ($_POST['action'] ?? '') === "sell_from_inventory") {
    $inventoryID = $_POST['inventory_id'];
    $sellPrice = $_POST['sell_price'];

    // Get inventory item details
    $stmt = $pdo->prepare("SELECT SkinID, UserID FROM inventory WHERE InventoryID = ? AND UserID = ?");
    $stmt->execute([$inventoryID, $currentUserID]);
    $inventoryItem = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($inventoryItem) {
        // Create new listing
        $stmt = $pdo->prepare("INSERT INTO listings (SkinID, UserID, Is_Active) VALUES (?, ?, 1)");
        $stmt->execute([$inventoryItem['SkinID'], $currentUserID]);

        // Update skin price (optional - sets new market price)
        $stmt = $pdo->prepare("UPDATE skins SET Price = ? WHERE SkinID = ?");
        $stmt->execute([$sellPrice, $inventoryItem['SkinID']]);

        // Remove from inventory (since it's now listed for sale)
        $stmt = $pdo->prepare("DELETE FROM inventory WHERE InventoryID = ?");
        $stmt->execute([$inventoryID]);

        $_SESSION['success'] = "Skin byl úspěšně vystaven na prodej za $" . number_format($sellPrice, 2) . "!";
    } else {
        $_SESSION['error'] = "Tento skin neexistuje ve vašem inventáři.";
    }

    header("Location: dashboard.php#inventory");
    exit();
}

/* =========================
   USER – SELL SKIN (CREATE NEW)
========================= */
if ($_SERVER['REQUEST_METHOD'] === "POST" && ($_POST['action'] ?? '') === "sell_skin") {

    // vložení skinu
    $stmt = $pdo->prepare("
        INSERT INTO skins (Skin_Name, Weapon, Rarity, Float_Value, Price, Image_URL)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
            $_POST['Skin_Name'],
            $_POST['Weapon'],
            $_POST['Rarity'],
            $_POST['Float_Value'],
            $_POST['Price'],
            $_POST['Image_URL']
    ]);

    $skinID = $pdo->lastInsertId();

    // vytvoření listingu
    $stmt = $pdo->prepare("
        INSERT INTO listings (SkinID, UserID, Is_Active)
        VALUES (?, ?, 1)
    ");

    $stmt->execute([
            $skinID,
            $currentUserID
    ]);

    header("Location: dashboard.php#sell-skin");
    exit();
}

/* =========================
   ADMIN – UPDATE
========================= */
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === "POST") {

    if (($_POST["action"] ?? '') === "update_skin") {

        $stmt = $pdo->prepare("
            UPDATE skins SET 
                Skin_Name=?,
                Weapon=?,
                Rarity=?,
                Float_Value=?,
                Price=?,
                Image_URL=?
            WHERE SkinID=?
        ");

        $stmt->execute([
                $_POST["Skin_Name"],
                $_POST["Weapon"],
                $_POST["Rarity"],
                $_POST["Float_Value"],
                $_POST["Price"],
                $_POST["Image_URL"],
                $_POST["id"]
        ]);

        header("Location: dashboard.php#edit-skin");
        exit();
    }

    if (($_POST["action"] ?? '') === "update_listing") {

        $stmt = $pdo->prepare("
            UPDATE listings SET Is_Active=?
            WHERE ListingID=?
        ");

        $stmt->execute([
                $_POST["Is_Active"],
                $_POST["id"]
        ]);

        header("Location: dashboard.php#edit-listing");
        exit();
    }

    if (($_POST["action"] ?? '') === "update_user_balance") {
        $userID = intval($_POST["user_id"]);
        $newBalance = floatval($_POST["new_balance"]);

        $stmt = $pdo->prepare("UPDATE users SET Balance = ? WHERE UserID = ?");
        $stmt->execute([$newBalance, $userID]);

        $_SESSION['success'] = "Balance uživatele byl úspěšně upraven!";
        header("Location: dashboard.php#manage-users");
        exit();
    }
}

/* =========================
   ADMIN – DELETE
========================= */
if ($isAdmin && isset($_GET['delete_skin'])) {
    $pdo->prepare("DELETE FROM skins WHERE SkinID=?")->execute([$_GET['delete_skin']]);
    header("Location: dashboard.php");
    exit();
}

if ($isAdmin && isset($_GET['delete_listing'])) {
    $pdo->prepare("DELETE FROM listings WHERE ListingID=?")->execute([$_GET['delete_listing']]);
    header("Location: dashboard.php");
    exit();
}

/* =========================
   DATA FETCH
========================= */

// Get current user info
$stmt = $pdo->prepare("SELECT Username, Balance FROM users WHERE UserID = ?");
$stmt->execute([$currentUserID]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Active listings
$listings = $pdo->query("
    SELECT 
        listings.ListingID,
        listings.UserID as SellerID,
        listings.Is_Active,
        skins.SkinID,
        skins.Skin_Name,
        skins.Weapon,
        skins.Rarity,
        skins.Float_Value,
        skins.Price,
        skins.Image_URL,
        users.Username AS Seller
    FROM listings
    JOIN skins ON listings.SkinID = skins.SkinID
    JOIN users ON listings.UserID = users.UserID
    WHERE listings.Is_Active = 1
")->fetchAll(PDO::FETCH_ASSOC);

// User's inventory
$inventory = $pdo->prepare("
    SELECT 
        inventory.InventoryID,
        inventory.Purchase_Price,
        inventory.Acquired_At,
        skins.SkinID,
        skins.Skin_Name,
        skins.Weapon,
        skins.Rarity,
        skins.Float_Value,
        skins.Image_URL,
        skins.Price as Current_Price
    FROM inventory
    JOIN skins ON inventory.SkinID = skins.SkinID
    WHERE inventory.UserID = ?
    ORDER BY inventory.Acquired_At DESC
");
$inventory->execute([$currentUserID]);
$userInventory = $inventory->fetchAll(PDO::FETCH_ASSOC);

// User's transaction history
$transactions = $pdo->prepare("
    SELECT 
        transactions.TransactionID,
        transactions.Paid_Price,
        transactions.Purchased_At,
        skins.Skin_Name,
        skins.Weapon,
        skins.Image_URL,
        users.Username as Seller
    FROM transactions
    JOIN listings ON transactions.ListingID = listings.ListingID
    JOIN skins ON listings.SkinID = skins.SkinID
    JOIN users ON listings.UserID = users.UserID
    WHERE transactions.BuyerID = ?
    ORDER BY transactions.Purchased_At DESC
    LIMIT 10
");
$transactions->execute([$currentUserID]);
$userTransactions = $transactions->fetchAll(PDO::FETCH_ASSOC);

// All skins (for admin)
if ($isAdmin) {
    $skins = $pdo->query("SELECT * FROM skins")->fetchAll(PDO::FETCH_ASSOC);
    $allUsers = $pdo->query("SELECT UserID, Username, Email, Balance FROM users ORDER BY Username")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Steam Market</title>
    <link rel="stylesheet" href="css/dashboard.css">
</head>
<body>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Steam Market</h1>
    <div style="text-align: right;">
        <p style="margin: 5px 0; font-size: 18px;">
            Uživatel: <strong><?= htmlspecialchars($currentUser['Username']) ?></strong>
            <?php if ($isAdmin): ?>
                <span style="color: #ffd700;">[ADMIN]</span>
            <?php endif; ?>
        </p>
        <p style="margin: 5px 0; font-size: 20px; color: #4bb8ff;">
            💰 Balance: <strong>$<?= number_format($currentUser['Balance'], 2) ?></strong>
            <a href="topup_balance.php" style="margin-left: 10px; padding: 6px 12px; font-size: 14px; background: #28a745; color: white; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: 600;">
                ➕ Přidat peníze
            </a>
        </p>
        <a href="dashboard.php?logout=1" style="color:#ff6b6b;font-weight:bold;">Odhlásit se</a>
    </div>
</div>

<?php if (isset($_SESSION['error'])): ?>
    <div class="alert error-alert">
        ❌ <?= htmlspecialchars($_SESSION['error']) ?>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['success'])): ?>
    <div class="alert success-alert">
        ✅ <?= htmlspecialchars($_SESSION['success']) ?>
    </div>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<hr>

<!-- =========================
     NAVIGATION TABS
========================= -->
<div class="tabs">
    <a href="#marketplace" class="tab-link active" onclick="showTab('marketplace')">🛒 Marketplace</a>
    <a href="#inventory" class="tab-link" onclick="showTab('inventory')">🎒 Můj inventář (<?= count($userInventory) ?>)</a>
    <a href="#history" class="tab-link" onclick="showTab('history')">📜 Historie nákupů</a>
</div>

<!-- =========================
     MARKETPLACE TAB
========================= -->
<div id="marketplace" class="tab-content active">
    <h2>Aktivní Listingy</h2>
    <div class="items-grid">
        <?php foreach ($listings as $l): ?>
            <?php $rarityClass = "rarity-" . str_replace(" ", "", $l["Rarity"]); ?>
            <div class="item-card">
                <h3 class="<?= $rarityClass ?>"><?= htmlspecialchars($l['Skin_Name']) ?></h3>
                <div class="skin-image-container">
                    <img src="<?= htmlspecialchars($l['Image_URL']) ?>" class="skin-image" alt="<?= htmlspecialchars($l['Skin_Name']) ?>">
                </div>
                <p><strong>Prodávající:</strong> <?= htmlspecialchars($l['Seller']) ?></p>
                <p><strong>Zbraň:</strong> <?= htmlspecialchars($l['Weapon']) ?></p>
                <p><strong>Float:</strong> <?= $l['Float_Value'] ?></p>
                <p style="font-size: 24px; color: #4bb8ff; font-weight: bold; margin: 10px 0;">
                    $<?= number_format($l['Price'], 2) ?>
                </p>

                <?php if ($l['SellerID'] == $currentUserID): ?>
                    <button disabled style="width: 100%; background: #666; cursor: not-allowed;">Váš skin</button>
                <?php else: ?>
                    <form method="POST" style="margin: 0; padding: 0; background: none; box-shadow: none;">
                        <input type="hidden" name="action" value="buy_skin">
                        <input type="hidden" name="listing_id" value="<?= $l['ListingID'] ?>">
                        <button type="submit" style="width: 100%; background: #28a745;">Koupit</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- =========================
     INVENTORY TAB
========================= -->
<div id="inventory" class="tab-content">
    <h2>Můj inventář</h2>

    <?php if (empty($userInventory)): ?>
        <p style="text-align: center; padding: 40px; color: #888;">
            Váš inventář je prázdný. Kupte si nějaké skiny na Marketplace!
        </p>
    <?php else: ?>
        <div class="items-grid">
            <?php foreach ($userInventory as $item): ?>
                <?php $rarityClass = "rarity-" . str_replace(" ", "", $item["Rarity"]); ?>
                <div class="item-card">
                    <h3 class="<?= $rarityClass ?>"><?= htmlspecialchars($item['Skin_Name']) ?></h3>
                    <div class="skin-image-container">
                        <img src="<?= htmlspecialchars($item['Image_URL']) ?>" class="skin-image" alt="<?= htmlspecialchars($item['Skin_Name']) ?>">
                    </div>
                    <p><strong>Zbraň:</strong> <?= htmlspecialchars($item['Weapon']) ?></p>
                    <p><strong>Float:</strong> <?= $item['Float_Value'] ?></p>
                    <p><strong>Koupeno za:</strong> $<?= number_format($item['Purchase_Price'], 2) ?></p>
                    <p><strong>Aktuální cena:</strong> $<?= number_format($item['Current_Price'], 2) ?></p>
                    <p style="font-size: 12px; color: #999; margin-bottom: 15px;">
                        Získáno: <?= date('d.m.Y H:i', strtotime($item['Acquired_At'])) ?>
                    </p>

                    <!-- Sell from inventory button -->
                    <button onclick="showSellModal(<?= $item['InventoryID'] ?>, '<?= htmlspecialchars($item['Skin_Name'], ENT_QUOTES) ?>', <?= $item['Current_Price'] ?>)"
                            style="background: #ff9800; width: 100%;">
                        💰 Prodat na marketu
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Sell Modal -->
<div id="sellModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 1000; justify-content: center; align-items: center;">
    <div style="background: #0a2540; padding: 30px; border-radius: 15px; max-width: 400px; width: 90%; box-shadow: 0 0 30px rgba(0,0,0,0.5);">
        <h3 style="margin-top: 0;">Prodat skin</h3>
        <p id="sellSkinName" style="color: #4bb8ff; font-weight: bold; font-size: 18px;"></p>

        <form method="POST" id="sellForm">
            <input type="hidden" name="action" value="sell_from_inventory">
            <input type="hidden" name="inventory_id" id="sellInventoryId">

            <label style="display: block; margin: 15px 0 5px;">Prodejní cena ($):</label>
            <input type="number"
                   name="sell_price"
                   id="sellPrice"
                   step="0.01"
                   min="0.01"
                   required
                   style="width: 100%; padding: 12px; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: white; border-radius: 8px; font-size: 16px;">

            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button type="submit" style="flex: 1; background: #28a745;">Potvrdit prodej</button>
                <button type="button" onclick="closeSellModal()" style="flex: 1; background: #dc3545;">Zrušit</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================
     TRANSACTION HISTORY TAB
========================= -->
<div id="history" class="tab-content">
    <h2>Historie nákupů</h2>

    <?php if (empty($userTransactions)): ?>
        <p style="text-align: center; padding: 40px; color: #888;">
            Zatím jste nic nekoupili.
        </p>
    <?php else: ?>
        <table>
            <thead>
            <tr>
                <th>Obrázek</th>
                <th>Skin</th>
                <th>Zbraň</th>
                <th>Prodávající</th>
                <th>Cena</th>
                <th>Datum</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($userTransactions as $t): ?>
                <tr>
                    <td>
                        <img src="<?= htmlspecialchars($t['Image_URL']) ?>"
                             style="width: 80px; border-radius: 6px;">
                    </td>
                    <td><?= htmlspecialchars($t['Skin_Name']) ?></td>
                    <td><?= htmlspecialchars($t['Weapon']) ?></td>
                    <td><?= htmlspecialchars($t['Seller']) ?></td>
                    <td style="color: #4bb8ff; font-weight: bold;">
                        $<?= number_format($t['Paid_Price'], 2) ?>
                    </td>
                    <td><?= date('d.m.Y H:i', strtotime($t['Purchased_At'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- =========================
     SELL SKIN TAB
========================= -->
<div id="sell" class="tab-content">
    <h2>Prodat nový skin</h2>

    <form method="POST">
        <input type="hidden" name="action" value="sell_skin">

        <label>Název skinu:</label>
        <input type="text" name="Skin_Name" required>

        <label>Zbraň:</label>
        <input type="text" name="Weapon" required>

        <label>Rarita:</label>
        <select name="Rarity" required style="width: 100%; padding: 10px; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: white; border-radius: 8px; margin-bottom: 16px;">
            <option value="Consumer">Consumer</option>
            <option value="Industrial">Industrial</option>
            <option value="Milspec">Milspec</option>
            <option value="Restricted">Restricted</option>
            <option value="Classified">Classified</option>
            <option value="Covert">Covert</option>
            <option value="Contraband">Contraband</option>
        </select>

        <label>Float (0–1):</label>
        <input type="number" step="0.0001" min="0" max="1" name="Float_Value" required>

        <label>Cena ($):</label>
        <input type="number" step="0.01" min="0.01" name="Price" required>

        <label>URL obrázku:</label>
        <input type="text" name="Image_URL" required>

        <button type="submit">Vystavit na market</button>
    </form>
</div>

<?php if ($isAdmin): ?>
    <hr style="margin-top: 50px;">

    <h2>ADMIN PANEL</h2>

    <!-- User Management -->
    <h3 id="manage-users">Správa Uživatelů</h3>
    <table border="1" cellpadding="8" style="width:100%;border-collapse:collapse;">
        <tr>
            <th>ID</th><th>Username</th><th>Email</th><th>Balance</th><th>Akce</th>
        </tr>
        <?php foreach ($allUsers as $u): ?>
            <tr>
                <td><?= $u['UserID'] ?></td>
                <td><?= htmlspecialchars($u['Username']) ?></td>
                <td><?= htmlspecialchars($u['Email']) ?></td>
                <td style="color: #4bb8ff; font-weight: bold;">$<?= number_format($u['Balance'], 2) ?></td>
                <td>
                    <a href="dashboard.php?edit_user=<?= $u['UserID'] ?>#edit-user">Upravit Balance</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>

    <?php if (isset($_GET['edit_user'])):
        $stmt = $pdo->prepare("SELECT * FROM users WHERE UserID=?");
        $stmt->execute([$_GET['edit_user']]);
        $editUser = $stmt->fetch(PDO::FETCH_ASSOC);
        ?>
        <h3 id="edit-user">Upravit Balance - <?= htmlspecialchars($editUser['Username']) ?></h3>

        <form method="POST">
            <input type="hidden" name="action" value="update_user_balance">
            <input type="hidden" name="user_id" value="<?= $editUser['UserID'] ?>">

            <label>Nový Balance ($):</label>
            <input type="number" step="0.01" min="0" name="new_balance" value="<?= $editUser['Balance'] ?>" required>

            <button>Uložit</button>
        </form>
    <?php endif; ?>

    <hr style="margin: 30px 0;">

    <h3>Správa Skinů</h3>
    <table border="1" cellpadding="8" style="width:100%;border-collapse:collapse;">
        <tr>
            <th>ID</th><th>Název</th><th>Zbraň</th><th>Rarita</th><th>Float</th><th>Cena</th><th>Akce</th>
        </tr>
        <?php foreach ($skins as $s): ?>
            <tr>
                <td><?= $s['SkinID'] ?></td>
                <td><?= htmlspecialchars($s['Skin_Name']) ?></td>
                <td><?= htmlspecialchars($s['Weapon']) ?></td>
                <td><?= htmlspecialchars($s['Rarity']) ?></td>
                <td><?= $s['Float_Value'] ?></td>
                <td>$<?= $s['Price'] ?></td>
                <td>
                    <a href="dashboard.php?edit_skin=<?= $s['SkinID'] ?>#edit-skin">Edit</a> |
                    <a href="dashboard.php?delete_skin=<?= $s['SkinID'] ?>" style="color:red"
                       onclick="return confirm('Smazat skin?')">Delete</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>

    <?php if (isset($_GET['edit_skin'])):
        $stmt = $pdo->prepare("SELECT * FROM skins WHERE SkinID=?");
        $stmt->execute([$_GET['edit_skin']]);
        $editSkin = $stmt->fetch(PDO::FETCH_ASSOC);
        ?>
        <h3 id="edit-skin">Upravit Skin</h3>

        <form method="POST">
            <input type="hidden" name="action" value="update_skin">
            <input type="hidden" name="id" value="<?= $editSkin['SkinID'] ?>">

            <input type="text" name="Skin_Name" value="<?= htmlspecialchars($editSkin['Skin_Name']) ?>">
            <input type="text" name="Weapon" value="<?= htmlspecialchars($editSkin['Weapon']) ?>">
            <input type="text" name="Rarity" value="<?= htmlspecialchars($editSkin['Rarity']) ?>">
            <input type="text" name="Float_Value" value="<?= $editSkin['Float_Value'] ?>">
            <input type="text" name="Price" value="<?= $editSkin['Price'] ?>">
            <input type="text" name="Image_URL" value="<?= htmlspecialchars($editSkin['Image_URL']) ?>">
            <button>Uložit</button>
        </form>
    <?php endif; ?>

<?php endif; ?>

<script>
    function showTab(tabName) {
        // Hide all tabs
        const contents = document.querySelectorAll('.tab-content');
        const links = document.querySelectorAll('.tab-link');

        contents.forEach(c => c.classList.remove('active'));
        links.forEach(l => l.classList.remove('active'));

        // Show selected tab
        document.getElementById(tabName).classList.add('active');
        event.target.classList.add('active');
    }

    function showSellModal(inventoryId, skinName, currentPrice) {
        document.getElementById('sellInventoryId').value = inventoryId;
        document.getElementById('sellSkinName').textContent = skinName;
        document.getElementById('sellPrice').value = currentPrice;
        document.getElementById('sellModal').style.display = 'flex';
    }

    function closeSellModal() {
        document.getElementById('sellModal').style.display = 'none';
    }

    // Close modal when clicking outside
    document.getElementById('sellModal')?.addEventListener('click', function(e) {
        if (e.target === this) {
            closeSellModal();
        }
    });
</script>

</body>
</html>