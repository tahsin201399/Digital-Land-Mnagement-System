<?php
// audit_log.php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'db_connect.php';

$sql = "SELECT a.*, admin.full_name as admin_name, u.full_name as user_name 
                     FROM audit_log a
                     LEFT JOIN admin ON a.admin_id = admin.admin_id
                     LEFT JOIN user u ON a.user_id = u.user_id
                     ORDER BY a.log_date DESC LIMIT 100";
$logs = $pdo->query($sql)->fetchAll();

include 'header.php';
?>

<div class="header-section" style="margin-bottom: 2rem;">
    <h1>System Audit Log</h1>
    <p class="text-secondary">Centralized immutable logging of modifications.</p>
</div>

<div class="card">
    <?php if (count($logs) > 0): ?>
        <table>
            <thead>
                <tr>
                    <th>Date / Time</th>
                    <th>Action</th>
                    <th>Table</th>
                    <th>User / Admin</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($logs as $l): ?>
                <tr>
                    <td><?= date('Y-m-d H:i:s', strtotime($l['log_date'])) ?></td>
                    <td><span class="badge <?= $l['action'] === 'DELETE' ? 'badge-danger' : ($l['action'] === 'INSERT' ? 'badge-success' : 'badge-info') ?>"><?= $l['action'] ?></span></td>
                    <td><?= htmlspecialchars($l['table_name']) ?></td>
                    <td>
                        <?= $l['admin_name'] ? "Admin: ".$l['admin_name'] : ($l['user_name'] ? "User: ".$l['user_name'] : "System") ?>
                    </td>
                    <td><?= htmlspecialchars($l['remarks'] ?? 'N/A') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p class="text-secondary">No audit logs found.</p>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>
