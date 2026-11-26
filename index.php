<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$pageTitle = 'Dashboard';
require_once __DIR__ . '/header.php';

$role = currentUserRole();
$uid = currentUserId();

// Summary KPIs
if ($role === 'owner') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Properties WHERE owner_id = ?");
    $stmt->execute([$uid]);
    $totalProperties = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Properties WHERE owner_id = ? AND status = 'available'");
    $stmt->execute([$uid]);
    $availableProperties = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Rentals r JOIN Properties p ON r.property_id = p.property_id WHERE p.owner_id = ? AND r.status = 'active'");
    $stmt->execute([$uid]);
    $activeRentals = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(pay.amount), 0) FROM Payments pay JOIN Rentals r ON pay.rental_id = r.rental_id JOIN Properties p ON r.property_id = p.property_id WHERE p.owner_id = ?");
    $stmt->execute([$uid]);
    $totalPayments = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM MaintenanceRequests m JOIN Rentals r ON m.rental_id = r.rental_id JOIN Properties p ON r.property_id = p.property_id WHERE p.owner_id = ? AND m.status <> 'resolved'");
    $stmt->execute([$uid]);
    $openMaintenance = (int)$stmt->fetchColumn();
} elseif ($role === 'tenant') {
    $totalProperties = (int)$pdo->query("SELECT COUNT(*) FROM Properties")->fetchColumn();
    $availableProperties = (int)$pdo->query("SELECT COUNT(*) FROM Properties WHERE status = 'available'")->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Rentals WHERE tenant_id = ? AND status = 'active'");
    $stmt->execute([$uid]);
    $activeRentals = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(pay.amount), 0) FROM Payments pay JOIN Rentals r ON pay.rental_id = r.rental_id WHERE r.tenant_id = ?");
    $stmt->execute([$uid]);
    $totalPayments = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM MaintenanceRequests m JOIN Rentals r ON m.rental_id = r.rental_id WHERE r.tenant_id = ? AND m.status <> 'resolved'");
    $stmt->execute([$uid]);
    $openMaintenance = (int)$stmt->fetchColumn();
} else {
    $totalProperties = (int)$pdo->query("SELECT COUNT(*) FROM Properties")->fetchColumn();
    $availableProperties = (int)$pdo->query("SELECT COUNT(*) FROM Properties WHERE status = 'available'")->fetchColumn();
    $activeRentals = (int)$pdo->query("SELECT COUNT(*) FROM Rentals WHERE status = 'active'")->fetchColumn();
    $totalPayments = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM Payments")->fetchColumn();
    $openMaintenance = (int)$pdo->query("SELECT COUNT(*) FROM MaintenanceRequests WHERE status <> 'resolved'")->fetchColumn();
}

// Available properties showcase
$availStmt = $pdo->query(
    "SELECT p.property_id, p.title, p.address, p.rent, u.name AS owner_name,
            COALESCE(AVG(rv.rating), 0) AS avg_rating, COUNT(rv.review_id) AS review_count
     FROM Properties p
     JOIN Users u ON p.owner_id = u.user_id
     LEFT JOIN Reviews rv ON p.property_id = rv.property_id
     WHERE p.status = 'available'
     GROUP BY p.property_id
     ORDER BY p.property_id DESC
     LIMIT 6"
);
$availableList = $availStmt->fetchAll();
?>

<div class="page-header">
    <div>
        <h2><?php echo isLoggedIn() ? 'Welcome back, ' . e($_SESSION['name']) : 'Welcome to RentEase'; ?></h2>
        <p>House &amp; Property Rental Management System — track properties, leases, rent payments, maintenance, and reviews.</p>
    </div>
    <div class="btn-group">
        <?php if (!isLoggedIn()): ?>
            <a href="login.php" class="btn">Sign In</a>
            <a href="register.php" class="btn btn-secondary">Register</a>
        <?php else: ?>
            <a href="properties.php" class="btn">Manage Properties</a>
            <a href="rentals.php" class="btn btn-secondary">Manage Rentals</a>
        <?php endif; ?>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-label"><?php echo $role === 'owner' ? 'My Properties' : 'Total Properties'; ?></span>
        <span class="stat-value"><?php echo $totalProperties; ?></span>
        <span class="stat-sub"><?php echo $availableProperties; ?> currently available</span>
    </div>
    <div class="stat-card stat-success">
        <span class="stat-label"><?php echo $role === 'tenant' ? 'My Active Rentals' : 'Active Rentals'; ?></span>
        <span class="stat-value"><?php echo $activeRentals; ?></span>
        <span class="stat-sub">Ongoing lease agreements</span>
    </div>
    <div class="stat-card stat-info">
        <span class="stat-label"><?php echo $role === 'tenant' ? 'My Total Paid' : 'Rent Collected'; ?></span>
        <span class="stat-value"><?php echo formatMoney($totalPayments); ?></span>
        <span class="stat-sub">Recorded payment total</span>
    </div>
    <div class="stat-card stat-warning">
        <span class="stat-label">Open Maintenance</span>
        <span class="stat-value"><?php echo $openMaintenance; ?></span>
        <span class="stat-sub">Pending or in progress</span>
    </div>
</div>

<?php if (isLoggedIn()): ?>
    <div class="dashboard-grid">
        <div class="card">
            <div class="card-title">
                <span>Recent Payments</span>
                <a href="payments.php" class="btn btn-sm btn-secondary">View All</a>
            </div>
            <?php
            if ($role === 'owner') {
                $payStmt = $pdo->prepare(
                    "SELECT pay.payment_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
                     FROM Payments pay
                     JOIN Rentals r ON pay.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     JOIN Users u ON r.tenant_id = u.user_id
                     WHERE p.owner_id = ?
                     ORDER BY pay.payment_date DESC, pay.payment_id DESC LIMIT 5"
                );
                $payStmt->execute([$uid]);
            } elseif ($role === 'tenant') {
                $payStmt = $pdo->prepare(
                    "SELECT pay.payment_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
                     FROM Payments pay
                     JOIN Rentals r ON pay.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     JOIN Users u ON r.tenant_id = u.user_id
                     WHERE r.tenant_id = ?
                     ORDER BY pay.payment_date DESC, pay.payment_id DESC LIMIT 5"
                );
                $payStmt->execute([$uid]);
            } else {
                $payStmt = $pdo->query(
                    "SELECT pay.payment_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
                     FROM Payments pay
                     JOIN Rentals r ON pay.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     JOIN Users u ON r.tenant_id = u.user_id
                     ORDER BY pay.payment_date DESC, pay.payment_id DESC LIMIT 5"
                );
            }
            $recentPayments = $payStmt->fetchAll();
            ?>
            <?php if ($recentPayments): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Property</th><th>Tenant</th><th>Amount</th><th>Date</th><th>Method</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentPayments as $row): ?>
                                <tr>
                                    <td><?php echo e($row['title']); ?></td>
                                    <td><?php echo e($row['tenant']); ?></td>
                                    <td><strong><?php echo formatMoney($row['amount']); ?></strong></td>
                                    <td><?php echo e($row['payment_date']); ?></td>
                                    <td><?php echo statusBadge($row['method']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty-state">No payments recorded yet.</p>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-title">
                <span>Recent Maintenance Requests</span>
                <a href="maintenance.php" class="btn btn-sm btn-secondary">View All</a>
            </div>
            <?php
            if ($role === 'owner') {
                $mStmt = $pdo->prepare(
                    "SELECT m.request_id, p.title, m.description, m.request_date, m.status
                     FROM MaintenanceRequests m
                     JOIN Rentals r ON m.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     WHERE p.owner_id = ?
                     ORDER BY m.request_id DESC LIMIT 5"
                );
                $mStmt->execute([$uid]);
            } elseif ($role === 'tenant') {
                $mStmt = $pdo->prepare(
                    "SELECT m.request_id, p.title, m.description, m.request_date, m.status
                     FROM MaintenanceRequests m
                     JOIN Rentals r ON m.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     WHERE r.tenant_id = ?
                     ORDER BY m.request_id DESC LIMIT 5"
                );
                $mStmt->execute([$uid]);
            } else {
                $mStmt = $pdo->query(
                    "SELECT m.request_id, p.title, m.description, m.request_date, m.status
                     FROM MaintenanceRequests m
                     JOIN Rentals r ON m.rental_id = r.rental_id
                     JOIN Properties p ON r.property_id = p.property_id
                     ORDER BY m.request_id DESC LIMIT 5"
                );
            }
            $recentMaint = $mStmt->fetchAll();
            ?>
            <?php if ($recentMaint): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Property</th><th>Issue</th><th>Date</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentMaint as $row): ?>
                                <tr>
                                    <td><?php echo e($row['title']); ?></td>
                                    <td><?php echo e(mb_strimwidth($row['description'], 0, 50, '...')); ?></td>
                                    <td><?php echo e($row['request_date']); ?></td>
                                    <td><?php echo statusBadge($row['status']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty-state">No maintenance requests found.</p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-title">
        <span>Available Properties for Rent</span>
        <?php if (isLoggedIn()): ?>
            <a href="properties.php?status=available" class="btn btn-sm btn-secondary">Explore All</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-sm">Sign in to Manage</a>
        <?php endif; ?>
    </div>
    <?php if ($availableList): ?>
        <div class="property-grid">
            <?php foreach ($availableList as $prop): ?>
                <div class="property-tile">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                        <h4><?php echo e($prop['title']); ?></h4>
                        <?php echo statusBadge('available'); ?>
                    </div>
                    <div class="property-price"><?php echo formatMoney($prop['rent']); ?> <span class="text-muted">/ month</span></div>
                    <div class="text-muted"><?php echo e($prop['address']); ?></div>
                    <div class="text-muted">Owner: <strong><?php echo e($prop['owner_name']); ?></strong></div>
                    <div style="margin-top:auto;padding-top:6px;display:flex;justify-content:space-between;align-items:center;">
                        <?php if ((int)$prop['review_count'] > 0): ?>
                            <span><?php echo renderStars((int)round($prop['avg_rating'])); ?> <span class="text-muted">(<?php echo (int)$prop['review_count']; ?>)</span></span>
                        <?php else: ?>
                            <span class="text-muted">No reviews yet</span>
                        <?php endif; ?>
                        <?php if (hasRole(['admin', 'owner'])): ?>
                            <a href="rentals.php?property_id=<?php echo (int)$prop['property_id']; ?>" class="btn btn-sm">Assign Tenant</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="empty-state">All properties are currently rented out.</p>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
