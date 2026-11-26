<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

requireLogin();
$role = currentUserRole();
$uid = currentUserId();
$canManageStatus = hasRole(['admin', 'owner']);

// Quick status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_status') {
    if (!$canManageStatus) {
        setFlash('error', 'Only owners or admins can update maintenance status.');
        redirect('maintenance.php');
    }
    $requestId = (int)($_POST['request_id'] ?? 0);
    $status = $_POST['status'] ?? 'pending';
    if (!in_array($status, ['pending', 'in_progress', 'resolved'], true)) {
        $status = 'pending';
    }
    if ($role === 'owner') {
        $stmt = $pdo->prepare(
            'UPDATE MaintenanceRequests
             SET status = ?
             WHERE request_id = ?
               AND rental_id IN (
                   SELECT r.rental_id
                   FROM Rentals r
                   JOIN Properties p ON r.property_id = p.property_id
                   WHERE p.owner_id = ?
               )'
        );
        $stmt->execute([$status, $requestId, $uid]);
    } else {
        $stmt = $pdo->prepare('UPDATE MaintenanceRequests SET status = ? WHERE request_id = ?');
        $stmt->execute([$status, $requestId]);
    }
    setFlash('success', 'Maintenance status updated.');
    redirect('maintenance.php');
}

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $requestId = (int)($_POST['request_id'] ?? 0);
    if ($role === 'admin') {
        $stmt = $pdo->prepare('DELETE FROM MaintenanceRequests WHERE request_id = ?');
        $stmt->execute([$requestId]);
    } elseif ($role === 'owner') {
        $stmt = $pdo->prepare(
            'DELETE FROM MaintenanceRequests
             WHERE request_id = ?
               AND rental_id IN (
                   SELECT r.rental_id
                   FROM Rentals r
                   JOIN Properties p ON r.property_id = p.property_id
                   WHERE p.owner_id = ?
               )'
        );
        $stmt->execute([$requestId, $uid]);
    } else {
        $stmt = $pdo->prepare(
            'DELETE FROM MaintenanceRequests
             WHERE request_id = ?
               AND rental_id IN (
                   SELECT rental_id FROM Rentals WHERE tenant_id = ?
               )'
        );
        $stmt->execute([$requestId, $uid]);
    }
    setFlash('success', 'Maintenance request deleted.');
    redirect('maintenance.php');
}

// Create / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    $action      = $_POST['action'];
    $requestId   = (int)($_POST['request_id'] ?? 0);
    $rentalId    = (int)($_POST['rental_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $requestDate = $_POST['request_date'] ?? date('Y-m-d');
    $status      = $canManageStatus ? ($_POST['status'] ?? 'pending') : 'pending';

    if (!in_array($status, ['pending', 'in_progress', 'resolved'], true)) {
        $status = 'pending';
    }

    if ($rentalId <= 0 || $description === '') {
        setFlash('error', 'Please select a rental and describe the issue.');
        redirect($action === 'update' ? "maintenance.php?edit=$requestId" : 'maintenance.php');
    }

    // Check rental ownership/tenancy
    $allowed = true;
    if ($role === 'owner') {
        $c = $pdo->prepare('SELECT 1 FROM Rentals r JOIN Properties p ON r.property_id = p.property_id WHERE r.rental_id = ? AND p.owner_id = ?');
        $c->execute([$rentalId, $uid]);
        $allowed = (bool)$c->fetchColumn();
    } elseif ($role === 'tenant') {
        $c = $pdo->prepare('SELECT 1 FROM Rentals WHERE rental_id = ? AND tenant_id = ?');
        $c->execute([$rentalId, $uid]);
        $allowed = (bool)$c->fetchColumn();
    }

    if (!$allowed) {
        setFlash('error', 'Unauthorized rental selected.');
        redirect('maintenance.php');
    }

    if ($action === 'create') {
        $stmt = $pdo->prepare('INSERT INTO MaintenanceRequests (rental_id, description, request_date, status) VALUES (?, ?, ?, ?)');
        $stmt->execute([$rentalId, $description, $requestDate, $status]);
        setFlash('success', 'Maintenance request submitted.');
    } else {
        if ($role === 'tenant') {
            $stmt = $pdo->prepare(
                'UPDATE MaintenanceRequests
                 SET rental_id = ?, description = ?, request_date = ?
                 WHERE request_id = ?
                   AND rental_id IN (SELECT rental_id FROM Rentals WHERE tenant_id = ?)'
            );
            $stmt->execute([$rentalId, $description, $requestDate, $requestId, $uid]);
        } elseif ($role === 'owner') {
            $stmt = $pdo->prepare(
                'UPDATE MaintenanceRequests
                 SET rental_id = ?, description = ?, request_date = ?, status = ?
                 WHERE request_id = ?
                   AND rental_id IN (
                       SELECT r.rental_id
                       FROM Rentals r
                       JOIN Properties p ON r.property_id = p.property_id
                       WHERE p.owner_id = ?
                   )'
            );
            $stmt->execute([$rentalId, $description, $requestDate, $status, $requestId, $uid]);
        } else {
            $stmt = $pdo->prepare('UPDATE MaintenanceRequests SET rental_id = ?, description = ?, request_date = ?, status = ? WHERE request_id = ?');
            $stmt->execute([$rentalId, $description, $requestDate, $status, $requestId]);
        }
        setFlash('success', 'Maintenance request updated.');
    }
    redirect('maintenance.php');
}

// Edit state
$editRequest = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $sqlEdit = 'SELECT m.* FROM MaintenanceRequests m JOIN Rentals r ON m.rental_id = r.rental_id JOIN Properties p ON r.property_id = p.property_id WHERE m.request_id = ?';
    $paramsEdit = [$editId];
    if ($role === 'owner') {
        $sqlEdit .= ' AND p.owner_id = ?';
        $paramsEdit[] = $uid;
    } elseif ($role === 'tenant') {
        $sqlEdit .= ' AND r.tenant_id = ?';
        $paramsEdit[] = $uid;
    }
    $stmt = $pdo->prepare($sqlEdit);
    $stmt->execute($paramsEdit);
    $editRequest = $stmt->fetch() ?: null;
}

// Rental dropdown
$rSql = "SELECT r.rental_id, p.title, u.name AS tenant_name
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
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$sql = "SELECT m.request_id, r.rental_id, u.name AS tenant, p.title AS property,
               m.description, m.status, m.request_date
        FROM MaintenanceRequests m
        JOIN Rentals r ON m.rental_id = r.rental_id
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
if (in_array($statusFilter, ['pending', 'in_progress', 'resolved'], true)) {
    $sql .= ' AND m.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $sql .= ' AND (p.title LIKE ? OR u.name LIKE ? OR m.description LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY m.request_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$pageTitle = 'Maintenance';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>Maintenance Requests</h2>
        <p>Submit repair issues and track resolution progress from pending to resolved.</p>
    </div>
</div>

<div class="crud-layout">
    <div class="card">
        <h3 class="card-title">
            <span><?php echo $editRequest ? 'Edit Request #' . (int)$editRequest['request_id'] : 'New Maintenance Request'; ?></span>
            <?php if ($editRequest): ?>
                <a href="maintenance.php" class="btn btn-sm btn-secondary">Cancel</a>
            <?php endif; ?>
        </h3>

        <?php if (!$rentalOptions): ?>
            <p class="empty-state">No rentals available to submit a maintenance request.</p>
        <?php else: ?>
            <form method="post" action="maintenance.php">
                <input type="hidden" name="action" value="<?php echo $editRequest ? 'update' : 'create'; ?>">
                <?php if ($editRequest): ?>
                    <input type="hidden" name="request_id" value="<?php echo (int)$editRequest['request_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="rental_id">Rental</label>
                    <?php $selRental = (int)($editRequest['rental_id'] ?? 0); ?>
                    <select id="rental_id" name="rental_id" required>
                        <option value="">-- Select Rental --</option>
                        <?php foreach ($rentalOptions as $rental): ?>
                            <option value="<?php echo (int)$rental['rental_id']; ?>" <?php echo $selRental === (int)$rental['rental_id'] ? 'selected' : ''; ?>>
                                #<?php echo (int)$rental['rental_id']; ?> — <?php echo e($rental['title']); ?> (<?php echo e($rental['tenant_name']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description">Issue Description</label>
                    <textarea id="description" name="description" placeholder="Describe the repair or maintenance issue..." required><?php echo e($editRequest['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="request_date">Request Date</label>
                        <input type="date" id="request_date" name="request_date" value="<?php echo e($editRequest['request_date'] ?? date('Y-m-d')); ?>" required>
                    </div>

                    <?php if ($canManageStatus): ?>
                        <div class="form-group">
                            <label for="status">Status</label>
                            <?php $selStatus = $editRequest['status'] ?? 'pending'; ?>
                            <select id="status" name="status">
                                <option value="pending" <?php echo $selStatus === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="in_progress" <?php echo $selStatus === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                <option value="resolved" <?php echo $selStatus === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-block">
                    <?php echo $editRequest ? 'Update Request' : 'Submit Request'; ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title">
            <span>Maintenance Queue (<?php echo count($requests); ?>)</span>
        </h3>

        <form method="get" action="maintenance.php" class="filter-bar">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Search property, tenant, or description...">
            <select name="status">
                <option value="">All Statuses</option>
                <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="in_progress" <?php echo $statusFilter === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                <option value="resolved" <?php echo $statusFilter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a href="maintenance.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Property &amp; Tenant</th>
                        <th>Description</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($requests): ?>
                        <?php foreach ($requests as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['request_id']; ?></td>
                                <td>
                                    <strong><?php echo e($row['property']); ?></strong><br>
                                    <span class="text-muted">Tenant: <?php echo e($row['tenant']); ?> (Rental #<?php echo (int)$row['rental_id']; ?>)</span>
                                </td>
                                <td><?php echo e($row['description']); ?></td>
                                <td><?php echo e($row['request_date']); ?></td>
                                <td>
                                    <?php if ($canManageStatus): ?>
                                        <form method="post" action="maintenance.php" class="inline-form">
                                            <input type="hidden" name="action" value="quick_status">
                                            <input type="hidden" name="request_id" value="<?php echo (int)$row['request_id']; ?>">
                                            <select name="status" onchange="this.form.submit()">
                                                <option value="pending" <?php echo $row['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                <option value="in_progress" <?php echo $row['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                                <option value="resolved" <?php echo $row['status'] === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                                            </select>
                                        </form>
                                    <?php else: ?>
                                        <?php echo statusBadge($row['status']); ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <a href="maintenance.php?edit=<?php echo (int)$row['request_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                        <form method="post" action="maintenance.php" style="display:inline;" onsubmit="return confirm('Delete this maintenance request?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="request_id" value="<?php echo (int)$row['request_id']; ?>">
                                            <button type="submit" class="btn-sm btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty-state">No maintenance requests found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
