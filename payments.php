<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

requireLogin();
$role = currentUserRole();
$uid = currentUserId();
$canEditDelete = hasRole(['admin', 'owner']);

// Helper to verify rental belongs to current user when owner/tenant
function canAccessRentalForPayment(PDO $pdo, int $rentalId, string $role, int $uid): bool
{
    if ($role === 'admin') {
        return true;
    }
    if ($role === 'owner') {
        $stmt = $pdo->prepare('SELECT 1 FROM Rentals r JOIN Properties p ON r.property_id = p.property_id WHERE r.rental_id = ? AND p.owner_id = ?');
        $stmt->execute([$rentalId, $uid]);
        return (bool)$stmt->fetchColumn();
    }
    $stmt = $pdo->prepare('SELECT 1 FROM Rentals WHERE rental_id = ? AND tenant_id = ?');
    $stmt->execute([$rentalId, $uid]);
    return (bool)$stmt->fetchColumn();
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!$canEditDelete) {
        setFlash('error', 'Only owners or admins can delete payment records.');
        redirect('payments.php');
    }
    $paymentId = (int)($_POST['payment_id'] ?? 0);
    if ($role === 'owner') {
        $stmt = $pdo->prepare(
            'DELETE FROM Payments
             WHERE payment_id = ?
               AND rental_id IN (
                   SELECT r.rental_id
                   FROM Rentals r
                   JOIN Properties p ON r.property_id = p.property_id
                   WHERE p.owner_id = ?
               )'
        );
        $stmt->execute([$paymentId, $uid]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM Payments WHERE payment_id = ?');
        $stmt->execute([$paymentId]);
    }
    setFlash('success', 'Payment record deleted.');
    redirect('payments.php');
}

// Handle Create / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    $action      = $_POST['action'];
    $paymentId   = (int)($_POST['payment_id'] ?? 0);
    $rentalId    = (int)($_POST['rental_id'] ?? 0);
    $amount      = (float)($_POST['amount'] ?? 0);
    $paymentDate = $_POST['payment_date'] ?? '';
    $method      = $_POST['method'] ?? 'cash';

    if (!in_array($method, ['cash', 'bank', 'online'], true)) {
        $method = 'cash';
    }

    if ($action === 'update' && !$canEditDelete) {
        setFlash('error', 'Only owners or admins can edit payment records.');
        redirect('payments.php');
    }

    if ($rentalId <= 0 || $amount <= 0 || $paymentDate === '') {
        setFlash('error', 'Please select a rental, enter a positive amount, and choose a valid date.');
        redirect($action === 'update' ? "payments.php?edit=$paymentId" : 'payments.php');
    }

    if (!canAccessRentalForPayment($pdo, $rentalId, $role, $uid)) {
        setFlash('error', 'You are not authorized to record a payment for that rental.');
        redirect('payments.php');
    }

    if ($action === 'create') {
        $stmt = $pdo->prepare('INSERT INTO Payments (rental_id, amount, payment_date, method) VALUES (?, ?, ?, ?)');
        $stmt->execute([$rentalId, $amount, $paymentDate, $method]);
        setFlash('success', 'Payment recorded successfully.');
    } else {
        $stmt = $pdo->prepare('UPDATE Payments SET rental_id = ?, amount = ?, payment_date = ?, method = ? WHERE payment_id = ?');
        $stmt->execute([$rentalId, $amount, $paymentDate, $method, $paymentId]);
        setFlash('success', 'Payment updated successfully.');
    }
    redirect('payments.php');
}

// Edit state
$editPayment = null;
if ($canEditDelete && isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $sqlEdit = 'SELECT pay.* FROM Payments pay JOIN Rentals r ON pay.rental_id = r.rental_id JOIN Properties p ON r.property_id = p.property_id WHERE pay.payment_id = ?';
    $paramsEdit = [$editId];
    if ($role === 'owner') {
        $sqlEdit .= ' AND p.owner_id = ?';
        $paramsEdit[] = $uid;
    }
    $stmt = $pdo->prepare($sqlEdit);
    $stmt->execute($paramsEdit);
    $editPayment = $stmt->fetch() ?: null;
}

// Rental dropdown scoped by role
$rSql = "SELECT r.rental_id, p.title, u.name AS tenant_name, r.rent_amount
         FROM Rentals r
         JOIN Properties p ON r.property_id = p.property_id
         JOIN Users u ON r.tenant_id = u.user_id
         WHERE 1=1";
$rParams = [];
if ($role === 'owner') {
    $rSql .= ' AND p.owner_id = ?';
    $rParams[] = $uid;
} elseif ($role === 'tenant') {
    $rSql .= ' AND r.tenant_id = ?';
    $rParams[] = $uid;
}
$rSql .= ' ORDER BY r.rental_id DESC';
$rStmt = $pdo->prepare($rSql);
$rStmt->execute($rParams);
$rentalOptions = $rStmt->fetchAll();

// Filters
$methodFilter = $_GET['method'] ?? '';
$search = trim($_GET['q'] ?? '');

$sql = "SELECT pay.payment_id, r.rental_id, u.name AS tenant, p.title AS property,
               pay.amount, pay.payment_date, pay.method
        FROM Payments pay
        JOIN Rentals r ON pay.rental_id = r.rental_id
        JOIN Properties p ON r.property_id = p.property_id
        JOIN Users u ON r.tenant_id = u.user_id
        WHERE 1=1";
$params = [];

if ($role === 'owner') {
    $sql .= ' AND p.owner_id = ?';
    $params[] = $uid;
} elseif ($role === 'tenant') {
    $sql .= ' AND r.tenant_id = ?';
    $params[] = $uid;
}
if (in_array($methodFilter, ['cash', 'bank', 'online'], true)) {
    $sql .= ' AND pay.method = ?';
    $params[] = $methodFilter;
}
if ($search !== '') {
    $sql .= ' AND (p.title LIKE ? OR u.name LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY pay.payment_date DESC, pay.payment_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$filteredTotal = array_sum(array_map(fn($item) => (float)$item['amount'], $payments));

$pageTitle = 'Payments';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>Rent Payments</h2>
        <p>Record and track rent payments across cash, bank transfer, and online channels.</p>
    </div>
    <div class="stat-card stat-info" style="padding:10px 18px;margin:0;">
        <span class="stat-label" style="font-size:0.72rem;">Displayed Total</span>
        <span class="stat-value" style="font-size:1.3rem;"><?php echo formatMoney($filteredTotal); ?></span>
    </div>
</div>

<div class="crud-layout">
    <div class="card">
        <h3 class="card-title">
            <span><?php echo $editPayment ? 'Edit Payment #' . (int)$editPayment['payment_id'] : 'Record Payment'; ?></span>
            <?php if ($editPayment): ?>
                <a href="payments.php" class="btn btn-sm btn-secondary">Cancel</a>
            <?php endif; ?>
        </h3>

        <?php if (!$rentalOptions): ?>
            <p class="empty-state">No rentals available to record a payment against.</p>
        <?php else: ?>
            <form method="post" action="payments.php">
                <input type="hidden" name="action" value="<?php echo $editPayment ? 'update' : 'create'; ?>">
                <?php if ($editPayment): ?>
                    <input type="hidden" name="payment_id" value="<?php echo (int)$editPayment['payment_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="rental_id">Rental Agreement</label>
                    <?php $selRental = (int)($editPayment['rental_id'] ?? 0); ?>
                    <select id="rental_id" name="rental_id" required onchange="fillRentalAmount(this)">
                        <option value="">-- Select Rental --</option>
                        <?php foreach ($rentalOptions as $rental): ?>
                            <option value="<?php echo (int)$rental['rental_id']; ?>"
                                    data-amount="<?php echo e($rental['rent_amount']); ?>"
                                    <?php echo $selRental === (int)$rental['rental_id'] ? 'selected' : ''; ?>>
                                #<?php echo (int)$rental['rental_id']; ?> — <?php echo e($rental['title']); ?> (<?php echo e($rental['tenant_name']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="amount">Amount (৳)</label>
                    <input type="number" step="0.01" min="1" id="amount" name="amount" value="<?php echo e($editPayment['amount'] ?? ''); ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_date">Payment Date</label>
                        <input type="date" id="payment_date" name="payment_date" value="<?php echo e($editPayment['payment_date'] ?? date('Y-m-d')); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="method">Method</label>
                        <?php $selMethod = $editPayment['method'] ?? 'cash'; ?>
                        <select id="method" name="method">
                            <option value="cash" <?php echo $selMethod === 'cash' ? 'selected' : ''; ?>>Cash</option>
                            <option value="bank" <?php echo $selMethod === 'bank' ? 'selected' : ''; ?>>Bank</option>
                            <option value="online" <?php echo $selMethod === 'online' ? 'selected' : ''; ?>>Online</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn-block">
                    <?php echo $editPayment ? 'Update Payment' : 'Add Payment'; ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title">
            <span>Payment History (<?php echo count($payments); ?>)</span>
        </h3>

        <form method="get" action="payments.php" class="filter-bar">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Search property or tenant...">
            <select name="method">
                <option value="">All Methods</option>
                <option value="cash" <?php echo $methodFilter === 'cash' ? 'selected' : ''; ?>>Cash</option>
                <option value="bank" <?php echo $methodFilter === 'bank' ? 'selected' : ''; ?>>Bank</option>
                <option value="online" <?php echo $methodFilter === 'online' ? 'selected' : ''; ?>>Online</option>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($search !== '' || $methodFilter !== ''): ?>
                <a href="payments.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Rental</th>
                        <th>Property</th>
                        <th>Tenant</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Method</th>
                        <?php if ($canEditDelete): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($payments): ?>
                        <?php foreach ($payments as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['payment_id']; ?></td>
                                <td>Rental #<?php echo (int)$row['rental_id']; ?></td>
                                <td><strong><?php echo e($row['property']); ?></strong></td>
                                <td><?php echo e($row['tenant']); ?></td>
                                <td><strong><?php echo formatMoney($row['amount']); ?></strong></td>
                                <td><?php echo e($row['payment_date']); ?></td>
                                <td><?php echo statusBadge($row['method']); ?></td>
                                <?php if ($canEditDelete): ?>
                                    <td>
                                        <div class="btn-group">
                                            <a href="payments.php?edit=<?php echo (int)$row['payment_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                            <form method="post" action="payments.php" style="display:inline;" onsubmit="return confirm('Delete this payment record?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="payment_id" value="<?php echo (int)$row['payment_id']; ?>">
                                                <button type="submit" class="btn-sm btn-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $canEditDelete ? 8 : 7; ?>" class="empty-state">No payments found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function fillRentalAmount(select) {
    const opt = select.options[select.selectedIndex];
    const amt = opt ? opt.getAttribute('data-amount') : '';
    if (amt && <?php echo $editPayment ? 'false' : 'true'; ?>) {
        document.getElementById('amount').value = amt;
    }
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
