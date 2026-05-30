<?php
require_once 'db_connect.php';

$message = "";
$error = "";
$documents = [];
$selected_status = $_GET['status'] ?? 'all';
$selected_land_id = $_GET['land_id'] ?? '';

function calculateDocumentStatus($expiry_date, $current_status) {
    if ($current_status === 'revoked') {
        return 'revoked';
    }

    if (empty($expiry_date)) {
        return 'valid';
    }

    $today = new DateTime(date('Y-m-d'));
    $expiry = new DateTime($expiry_date);
    $daysLeft = (int)$today->diff($expiry)->format('%r%a');

    if ($daysLeft < 0) {
        return 'expired';
    }

    if ($daysLeft <= 30) {
        return 'expiring_soon';
    }

    return 'valid';
}

function getStatusBadge($status) {
    $labels = [
        'valid' => 'Valid',
        'expiring_soon' => 'Expiring Soon',
        'expired' => 'Expired',
        'revoked' => 'Revoked'
    ];

    $colors = [
        'valid' => '#10b981',
        'expiring_soon' => '#f59e0b',
        'expired' => '#ef4444',
        'revoked' => '#94a3b8'
    ];

    $label = $labels[$status] ?? 'Unknown';
    $color = $colors[$status] ?? '#94a3b8';

    return '<span style="background:' . $color . '; color:white; padding:5px 10px; border-radius:999px; font-size:12px; font-weight:600;">' . $label . '</span>';
}

try {
    $updateStatus = $pdo->prepare("
        UPDATE document_registration
        SET doc_status = CASE
            WHEN doc_status = 'revoked' THEN 'revoked'
            WHEN expiry_date IS NULL THEN 'valid'
            WHEN expiry_date < CURDATE() THEN 'expired'
            WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring_soon'
            ELSE 'valid'
        END
    ");
    $updateStatus->execute();
} catch (Exception $e) {
    $error = "Document status update failed: " . $e->getMessage();
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["register_document"])) {
    $land_id = trim($_POST["land_id"]);
    $document_type = trim($_POST["document_type"]);
    $title = trim($_POST["title"]);
    $registered_by_admin = trim($_POST["registered_by_admin"]);
    $expiry_date = !empty($_POST["expiry_date"]) ? $_POST["expiry_date"] : null;
    $verified = isset($_POST["verified"]) ? 1 : 0;

    try {
        $pdo->beginTransaction();

        $checkLand = $pdo->prepare("SELECT land_id FROM land WHERE land_id = ?");
        $checkLand->execute([$land_id]);

        if ($checkLand->rowCount() == 0) {
            throw new Exception("Land record not found. Please enter a valid Land ID.");
        }

        if (!empty($registered_by_admin)) {
            $checkAdmin = $pdo->prepare("SELECT admin_id FROM admin WHERE admin_id = ? AND is_active = 1");
            $checkAdmin->execute([$registered_by_admin]);

            if ($checkAdmin->rowCount() == 0) {
                throw new Exception("Active admin record not found. Please enter a valid Admin ID.");
            }
        } else {
            $registered_by_admin = null;
        }

        $doc_status = calculateDocumentStatus($expiry_date, 'valid');

        $insert = $pdo->prepare("
            INSERT INTO document_registration
            (
                land_id,
                document_type,
                title,
                registered_by_admin,
                expiry_date,
                doc_status,
                verified
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $insert->execute([
            $land_id,
            $document_type,
            $title,
            $registered_by_admin,
            $expiry_date,
            $doc_status,
            $verified
        ]);

        $document_id = $pdo->lastInsertId();

        $historyText = "Document registered: $document_type. Title: $title. Status: $doc_status.";

        $landHistory = $pdo->prepare("
            INSERT INTO land_history
            (
                land_id,
                event_type,
                description,
                event_date,
                recorded_by_admin
            )
            VALUES (?, 'status_change', ?, CURDATE(), ?)
        ");
        $landHistory->execute([$land_id, $historyText, $registered_by_admin]);

        $audit = $pdo->prepare("
            INSERT INTO audit_log
            (
                table_name,
                action,
                record_id,
                admin_id,
                remarks
            )
            VALUES ('document_registration', 'INSERT', ?, ?, ?)
        ");
        $audit->execute([$document_id, $registered_by_admin, "New document registered for land ID $land_id."]);

        $pdo->commit();
        $message = "Document registered successfully.";

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_document_status"])) {
    $document_id = trim($_POST["document_id"]);
    $new_status = trim($_POST["new_status"]);
    $admin_id = !empty($_POST["status_admin_id"]) ? trim($_POST["status_admin_id"]) : null;

    try {
        $pdo->beginTransaction();

        $checkDocument = $pdo->prepare("SELECT document_id, land_id FROM document_registration WHERE document_id = ?");
        $checkDocument->execute([$document_id]);
        $document = $checkDocument->fetch(PDO::FETCH_ASSOC);

        if (!$document) {
            throw new Exception("Document record not found.");
        }

        if (!empty($admin_id)) {
            $checkAdmin = $pdo->prepare("SELECT admin_id FROM admin WHERE admin_id = ? AND is_active = 1");
            $checkAdmin->execute([$admin_id]);

            if ($checkAdmin->rowCount() == 0) {
                throw new Exception("Active admin record not found. Please enter a valid Admin ID.");
            }
        }

        $update = $pdo->prepare("UPDATE document_registration SET doc_status = ? WHERE document_id = ?");
        $update->execute([$new_status, $document_id]);

        $historyText = "Document ID $document_id status updated to $new_status.";
        $landHistory = $pdo->prepare("
            INSERT INTO land_history
            (
                land_id,
                event_type,
                description,
                event_date,
                recorded_by_admin
            )
            VALUES (?, 'status_change', ?, CURDATE(), ?)
        ");
        $landHistory->execute([$document['land_id'], $historyText, $admin_id]);

        $audit = $pdo->prepare("
            INSERT INTO audit_log
            (
                table_name,
                action,
                record_id,
                admin_id,
                remarks
            )
            VALUES ('document_registration', 'UPDATE', ?, ?, ?)
        ");
        $audit->execute([$document_id, $admin_id, "Document status updated to $new_status."]);

        $pdo->commit();
        $message = "Document status updated successfully.";

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

try {
    $where = [];
    $params = [];

    if ($selected_status !== 'all') {
        $where[] = "dr.doc_status = ?";
        $params[] = $selected_status;
    }

    if (!empty($selected_land_id)) {
        $where[] = "dr.land_id = ?";
        $params[] = $selected_land_id;
    }

    $sql = "
        SELECT
            dr.document_id,
            dr.land_id,
            l.parcel_number,
            l.location,
            dr.document_type,
            dr.title,
            dr.registration_date,
            dr.expiry_date,
            dr.doc_status,
            dr.verified,
            a.full_name AS registered_by
        FROM document_registration dr
        INNER JOIN land l ON dr.land_id = l.land_id
        LEFT JOIN admin a ON dr.registered_by_admin = a.admin_id
    ";

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= "
        ORDER BY
            CASE dr.doc_status
                WHEN 'expired' THEN 1
                WHEN 'expiring_soon' THEN 2
                WHEN 'valid' THEN 3
                WHEN 'revoked' THEN 4
                ELSE 5
            END,
            dr.expiry_date ASC,
            dr.document_id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $error = "Document list loading failed: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Registration & Expiry Tracking</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="container">
    <div class="card">
        <h2 style="color:white;">Document Registration & Expiry Tracking</h2>
        <p style="color:#94a3b8;">Manage deeds, survey certificates, tax clearances, mutation orders, court orders, and automatically flag expiring or expired documents.</p>

        <?php if ($message): ?>
            <p style="color:#10b981; margin-top:20px;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p style="color:#ef4444; margin-top:20px;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <h3 style="color:white; margin-top:25px;">Register New Document</h3>

        <form method="POST">
            <div class="form-group">
                <label>Land ID</label>
                <input type="number" name="land_id" required>
            </div>

            <div class="form-group">
                <label>Document Type</label>
                <select name="document_type" required>
                    <option value="deed">Deed</option>
                    <option value="survey_certificate">Survey Certificate</option>
                    <option value="tax_clearance">Tax Clearance</option>
                    <option value="court_order">Court Order</option>
                    <option value="mutation_order">Mutation Order</option>
                    <option value="other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label>Document Title</label>
                <input type="text" name="title" placeholder="Example: Registered Sale Deed 2026" required>
            </div>

            <div class="form-group">
                <label>Expiry Date</label>
                <input type="date" name="expiry_date">
            </div>

            <div class="form-group">
                <label>Registered By Admin ID</label>
                <input type="number" name="registered_by_admin" required>
            </div>

            <div class="form-group">
                <label style="display:flex; align-items:center; gap:10px; color:#f8fafc;">
                    <input type="checkbox" name="verified" value="1" style="width:auto;">
                    Mark as verified
                </label>
            </div>

            <button type="submit" name="register_document" class="btn btn-primary">Register Document</button>
        </form>

        <hr style="margin:30px 0; border-color:#334155;">

        <h3 style="color:white;">Filter Documents</h3>

        <form method="GET">
            <div class="form-group">
                <label>Land ID</label>
                <input type="number" name="land_id" value="<?php echo htmlspecialchars($selected_land_id); ?>" placeholder="Optional">
            </div>

            <div class="form-group">
                <label>Document Status</label>
                <select name="status">
                    <option value="all" <?php if ($selected_status == 'all') echo 'selected'; ?>>All Documents</option>
                    <option value="valid" <?php if ($selected_status == 'valid') echo 'selected'; ?>>Valid</option>
                    <option value="expiring_soon" <?php if ($selected_status == 'expiring_soon') echo 'selected'; ?>>Expiring Soon</option>
                    <option value="expired" <?php if ($selected_status == 'expired') echo 'selected'; ?>>Expired</option>
                    <option value="revoked" <?php if ($selected_status == 'revoked') echo 'selected'; ?>>Revoked</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Apply Filter</button>
        </form>

        <hr style="margin:30px 0; border-color:#334155;">

        <h3 style="color:white;">Update Document Status</h3>

        <form method="POST">
            <div class="form-group">
                <label>Document ID</label>
                <input type="number" name="document_id" required>
            </div>

            <div class="form-group">
                <label>New Status</label>
                <select name="new_status" required>
                    <option value="valid">Valid</option>
                    <option value="expiring_soon">Expiring Soon</option>
                    <option value="expired">Expired</option>
                    <option value="revoked">Revoked</option>
                </select>
            </div>

            <div class="form-group">
                <label>Admin ID</label>
                <input type="number" name="status_admin_id" required>
            </div>

            <button type="submit" name="update_document_status" class="btn btn-primary">Update Status</button>
        </form>

        <hr style="margin:30px 0; border-color:#334155;">

        <h3 style="color:white;">Registered Documents</h3>

        <?php if (empty($documents)): ?>
            <p style="color:#f59e0b; margin-top:20px;">No document records found.</p>
        <?php endif; ?>

        <?php if (!empty($documents)): ?>
            <div style="overflow-x:auto; margin-top:20px;">
                <table style="width:100%; border-collapse:collapse; color:white;">
                    <thead>
                        <tr style="background:#0f172a;">
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Document ID</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Land / Parcel</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Type</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Title</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Expiry Date</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Status</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Verified</th>
                            <th style="padding:12px; border:1px solid #334155; text-align:left;">Registered By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documents as $row): ?>
                            <tr>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo htmlspecialchars($row['document_id']); ?></td>
                                <td style="padding:12px; border:1px solid #334155;">
                                    Land ID: <?php echo htmlspecialchars($row['land_id']); ?><br>
                                    Parcel: <?php echo htmlspecialchars($row['parcel_number']); ?><br>
                                    <span style="color:#94a3b8;"><?php echo htmlspecialchars($row['location']); ?></span>
                                </td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo htmlspecialchars(str_replace('_', ' ', ucwords($row['document_type'], '_'))); ?></td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo htmlspecialchars($row['title'] ?? 'N/A'); ?></td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo htmlspecialchars($row['expiry_date'] ?? 'No expiry'); ?></td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo getStatusBadge($row['doc_status']); ?></td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo $row['verified'] ? 'Yes' : 'No'; ?></td>
                                <td style="padding:12px; border:1px solid #334155;"><?php echo htmlspecialchars($row['registered_by'] ?? 'N/A'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
