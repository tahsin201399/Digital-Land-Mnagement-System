<?php
// billboards.php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'db_connect.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'new_billboard') {
        $parcel = $_POST['parcel_number'];
        $owner_nid = $_POST['owner_nid'];
        $license = $_POST['license_number'];
        $size = $_POST['size_sqm'];
        $fee = $_POST['annual_fee'];
        
        $lStmt = $pdo->prepare("SELECT land_id FROM land WHERE parcel_number = ?");
        $lStmt->execute([$parcel]);
        $land = $lStmt->fetch();
        
        $uStmt = $pdo->prepare("SELECT user_id FROM user WHERE nid_number = ?");
        $uStmt->execute([$owner_nid]);
        $user = $uStmt->fetch();
        
        if ($land && $user) {
            try {
                $pdo->prepare("INSERT INTO billboard (land_id, owner_user_id, license_number, size_sqm, installation_date, annual_fee) VALUES (?, ?, ?, ?, CURDATE(), ?)")
                    ->execute([$land['land_id'], $user['user_id'], $license, $size, $fee]);
                $message = "Billboard registered successfully.";
            } catch(Exception $e) {
                $error = "Database Error: " . $e->getMessage();
            }
        } else {
            $error = "Parcel or User NID not found.";
        }
    }
}

$billboards = $pdo->query("SELECT b.*, l.parcel_number, u.full_name as owner_name 
                           FROM billboard b 
                           JOIN land l ON b.land_id = l.land_id 
                           JOIN user u ON b.owner_user_id = u.user_id 
                           ORDER BY b.installation_date DESC LIMIT 50")->fetchAll();

include 'header.php';
?>
<div class="header-section" style="margin-bottom: 2rem;">
    <h1>Billboard Management</h1>
    <p class="text-secondary">Manage commercial billboards and tracking.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="grid grid-cols-2">
    <div>
        <h2>Register Billboard</h2>
        <div class="card">
            <form method="POST" action="">
                <input type="hidden" name="action" value="new_billboard">
                <div class="form-group">
                    <label>Parcel Number</label>
                    <input type="text" name="parcel_number" required>
                </div>
                <div class="form-group">
                    <label>Agent/Owner NID</label>
                    <input type="text" name="owner_nid" required>
                </div>
                <div class="form-group">
                    <label>License Number (8 chars max)</label>
                    <input type="text" name="license_number" maxlength="8" required>
                </div>
                <div class="grid grid-cols-2">
                    <div class="form-group">
                        <label>Size (sqm)</label>
                        <input type="number" step="0.01" name="size_sqm" required>
                    </div>
                    <div class="form-group">
                        <label>Annual Fee</label>
                        <input type="number" step="0.01" name="annual_fee" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Register</button>
            </form>
        </div>
    </div>
    
    <div>
        <h2>Active Billboards</h2>
        <div class="card log-card">
            <?php if (count($billboards) > 0): ?>
                <table style="font-size:0.8rem;">
                    <thead>
                        <tr>
                            <th>License</th>
                            <th>Parcel</th>
                            <th>Owner</th>
                            <th>Fee / Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($billboards as $b): ?>
                        <tr>
                            <td><?= htmlspecialchars($b['license_number']) ?></td>
                            <td><?= htmlspecialchars($b['parcel_number']) ?></td>
                            <td><?= htmlspecialchars($b['owner_name']) ?></td>
                            <td>
                                $<?= number_format($b['annual_fee'], 2) ?><br>
                                <span class="badge <?= $b['status']=='active'?'badge-success':($b['status']=='suspended'?'badge-warning':'badge-danger') ?>"><?= ucfirst($b['status']) ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-secondary">No billboards registered.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>
