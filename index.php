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
$occupancyRate = $totalProperties > 0 ? round((($totalProperties - $availableProperties) / $totalProperties) * 100) : 0;
?>

<section class="hero-banner">
    <div class="hero-content">
        <span class="hero-eyebrow">Smart Rental &amp; Property DBMS</span>
        <h2><?php echo isLoggedIn() ? 'Welcome back, ' . e($_SESSION['name']) : 'Modern House &amp; Property Rental Management'; ?></h2>
        <p>Manage verified listings, tenant leases, monthly rent collections, maintenance tickets, and property reviews from one unified workspace.</p>
        <div class="hero-actions">
            <?php if (!isLoggedIn()): ?>
                <a href="login.php" class="btn">Sign In to Workspace</a>
                <a href="register.php" class="btn hero-btn-ghost">Create Account</a>
            <?php else: ?>
                <a href="properties.php" class="btn">Browse Properties</a>
                <a href="rentals.php" class="btn hero-btn-ghost">Manage Rentals</a>
                <a href="payments.php" class="btn hero-btn-ghost">Rent Payments</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="hero-media">
        <img src="assets/images/hero-residence.jpg" alt="Modern luxury residential apartment building">
        <div class="hero-floating-badge">
            <span>Portfolio Occupancy</span>
            <strong><?php echo $occupancyRate; ?>% Occupied · <?php echo $availableProperties; ?> Open</strong>
        </div>
    </div>
</section>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info-col">
            <span class="stat-label"><?php echo $role === 'owner' ? 'My Properties' : 'Total Properties'; ?></span>
            <span class="stat-value"><?php echo $totalProperties; ?></span>
            <span class="stat-sub"><?php echo $availableProperties; ?> currently available</span>
        </div>
        <span class="stat-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
        </span>
    </div>
    <div class="stat-card stat-success">
        <div class="stat-info-col">
            <span class="stat-label"><?php echo $role === 'tenant' ? 'My Active Rentals' : 'Active Rentals'; ?></span>
            <span class="stat-value"><?php echo $activeRentals; ?></span>
            <span class="stat-sub">Ongoing lease agreements</span>
        </div>
        <span class="stat-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
        </span>
    </div>
    <div class="stat-card stat-info">
        <div class="stat-info-col">
            <span class="stat-label"><?php echo $role === 'tenant' ? 'My Total Paid' : 'Rent Collected'; ?></span>
            <span class="stat-value"><?php echo formatMoney($totalPayments); ?></span>
            <span class="stat-sub">Recorded payment total</span>
        </div>
        <span class="stat-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
        </span>
    </div>
    <div class="stat-card stat-warning">
        <div class="stat-info-col">
            <span class="stat-label">Open Maintenance</span>
            <span class="stat-value"><?php echo $openMaintenance; ?></span>
            <span class="stat-sub">Pending or in progress</span>
        </div>
        <span class="stat-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
        </span>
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
                    "SELECT pay.payment_id, p.property_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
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
                    "SELECT pay.payment_id, p.property_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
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
                    "SELECT pay.payment_id, p.property_id, p.title, u.name AS tenant, pay.amount, pay.payment_date, pay.method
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
                                    <td><strong><?php echo e($row['title']); ?></strong></td>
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
                                    <td><strong><?php echo e($row['title']); ?></strong></td>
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
        <span>Featured Available Properties</span>
        <?php if (isLoggedIn()): ?>
            <a href="properties.php?status=available" class="btn btn-sm btn-secondary">Explore All</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-sm">Sign in to Manage</a>
        <?php endif; ?>
    </div>
    <?php if ($availableList): ?>
        <div class="property-grid">
            <?php foreach ($availableList as $prop): ?>
                <article class="property-tile">
                    <div class="property-media">
                        <img src="<?php echo e(propertyImage((int)$prop['property_id'])); ?>" alt="<?php echo e($prop['title']); ?>">
                        <div class="property-media-badge"><?php echo statusBadge('available'); ?></div>
                        <div class="property-media-price"><?php echo formatMoney($prop['rent']); ?> <span>/ month</span></div>
                    </div>
                    <div class="property-body">
                        <h4><?php echo e($prop['title']); ?></h4>
                        <div class="property-address">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:2px;"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            <span><?php echo e($prop['address']); ?></span>
                        </div>
                        <div class="avatar-cell" style="margin-top:4px;">
                            <span class="avatar-chip"><?php echo e(userInitials($prop['owner_name'])); ?></span>
                            <span class="text-muted">Owner: <strong><?php echo e($prop['owner_name']); ?></strong></span>
                        </div>
                        <div class="property-meta-footer">
                            <?php if ((int)$prop['review_count'] > 0): ?>
                                <span><?php echo renderStars((int)round($prop['avg_rating'])); ?> <span class="text-muted">(<?php echo (int)$prop['review_count']; ?>)</span></span>
                            <?php else: ?>
                                <span class="text-muted">New listing</span>
                            <?php endif; ?>
                            <?php if (hasRole(['admin', 'owner'])): ?>
                                <a href="rentals.php?property_id=<?php echo (int)$prop['property_id']; ?>" class="btn btn-sm">Assign Tenant</a>
                            <?php elseif (!isLoggedIn()): ?>
                                <a href="login.php" class="btn btn-sm btn-secondary">Rent Details</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="empty-state">All properties are currently rented out.</p>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
