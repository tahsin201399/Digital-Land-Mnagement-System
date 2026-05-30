<?php
session_start();
if (!isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

require_once 'db_connect.php';

$message  = '';
$error    = '';
$is_admin = isset($_SESSION['admin_id']);


if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && $_POST['action'] === 'create_work_order'
    && $is_admin) {

    $land_id    = $_POST['land_id'];
    $work_type  = $_POST['work_type'];
    $start_date = $_POST['start_date'];
    $end_date   = $_POST['end_date'];
    $admin_id   = $_SESSION['admin_id'];

     $check = $pdo->prepare(
        "SELECT land_id FROM land WHERE land_id = ?"
    );
    $check->execute([$land_id]);
    $land = $check->fetch();

    if (!$land) {
        $error = "Land not found.";

    } else {

        try {
            $pdo->beginTransaction();

                       $pdo->prepare(
                "INSERT INTO work_order
                 (land_id, work_type, start_date,
                  end_date, status, assigned_admin_id)
                 VALUES (?, ?, ?, ?, 'pending', ?)"
            )->execute([
                $land_id,
                $work_type,
                $start_date,
                $end_date,
                $admin_id
            ]);

           
            $pdo->prepare(
                "INSERT INTO land_history
                 (land_id, event_type, description, event_date)
                 VALUES (?, 'work_order',
                         'Work order created by admin.', CURDATE())"
            )->execute([$land_id]);

            $pdo->commit();
            $message = "Work order created successfully.";

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Database Error: " . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && $_POST['action'] === 'update_status'
    && $is_admin) {

    $work_order_id = $_POST['work_order_id'];
    $new_status    = $_POST['new_status'];

    // Check work order exists
    $check = $pdo->prepare(
        "SELECT work_order_id FROM work_order
         WHERE work_order_id = ?"
    );
    $check->execute([$work_order_id]);
    $order = $check->fetch();

    if (!$order) {
        $error = "Work order not found.";

    } else {

        try {
            $pdo->beginTransaction();

                        $pdo->prepare(
                "UPDATE work_order
                 SET status = ?
                 WHERE work_order_id = ?"
            )->execute([$new_status, $work_order_id]);

            $pdo->commit();
            $message = "Work order status updated to: " . $new_status;

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Update Error: " . $e->getMessage();
        }
    }
}

include 'header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-success">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<?php if ($is_admin): ?>
<div>
    <h2>Create Work Order</h2>
    <div class="card">
        <form method="POST" action="">

            <input type="hidden" name="action"
                   value="create_work_order">

            <div class="form-group">
                <label>Land ID</label>
                <input type="number" name="land_id" required>
            </div>

            <div class="form-group">
                <label>Work Type</label>
                <select name="work_type" required>
                    <option value="road_construction">
                        Road Construction</option>
                    <option value="survey">
                        Survey</option>
                    <option value="demolition">
                        Demolition</option>
                    <option value="utility_install">
                        Utility Install</option>
                    <option value="inspection">
                        Inspection</option>
                </select>
            </div>

            <div class="form-group">
                <label>Start Date</label>
                <input type="date" name="start_date">
            </div>

            <div class="form-group">
                <label>End Date</label>
                <input type="date" name="end_date">
            </div>

            <button type="submit" class="btn btn-primary">
                Create Work Order
            </button>
        </form>
    </div>
</div>

<div>
    <h2>Update Work Order Status</h2>
    <div class="card">
        <form method="POST" action="">

            <input type="hidden" name="action"
                   value="update_status">

            <div class="form-group">
                <label>Work Order ID</label>
                <input type="number" name="work_order_id" required>
            </div>

            <div class="form-group">
                <label>New Status</label>
                <select name="new_status" required>
                    <option value="pending">Pending</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">
                Update Status
            </button>
        </form>
    </div>
</div>
                   
<?php else: ?>
<div class="card">
    <p>Work orders are managed by administrators only.</p>
</div>

<?php endif; ?>

<?php include 'footer.php'; ?>

