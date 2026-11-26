<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

requireLogin();
$role = currentUserRole();
$uid = currentUserId();
$canManage = hasRole(['admin', 'owner']);

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!$canManage) {
        setFlash('error', 'Only owners or admins can delete rentals.');
        redirect('rentals.php');
    }
    $rentalId = (int)($_POST['rental_id'] ?? 0);

    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            "SELECT r.property_id, p.owner_id
             FROM Rentals r
             JOIN Properties p ON r.property_id = p.property_id
             WHERE r.rental_id = ?"
        );
        $find->execute([$rentalId]);
        $rental = $find->fetch();

        if ($rental && ($role === 'admin' || (int)$rental['owner_id'] === $uid)) {
            $del = $pdo->prepare('DELETE FROM Rentals WHERE rental_id = ?');
            $del->execute([$rentalId]);
            syncPropertyStatus($pdo, (int)$rental['property_id']);
            $pdo->commit();
            setFlash('success', 'Rental deleted and property availability updated.');
        } else {
            $pdo->rollBack();
            setFlash('error', 'Rental not found or access denied.');
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('error', 'Could not delete rental: ' . $e->getMessage());
    }
    redirect('rentals.php');
}

// Handle Create / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    if (!$canManage) {
        setFlash('error', 'Only owners or admins can manage rentals.');
        redirect('rentals.php');
    }

    $action     = $_POST['action'];
    $rentalId   = (int)($_POST['rental_id'] ?? 0);
    $propertyId = (int)($_POST['property_id'] ?? 0);
    $tenantId   = (int)($_POST['tenant_id'] ?? 0);
    $startDate  = $_POST['start_date'] ?? '';
    $endDate    = trim($_POST['end_date'] ?? '') !== '' ? $_POST['end_date'] : null;
    $rentAmount = (float)($_POST['rent_amount'] ?? 0);
    $status     = $_POST['status'] ?? 'active';

    if (!in_array($status, ['active', 'completed', 'cancelled'], true)) {
        $status = 'active';
    }

    if ($propertyId <= 0 || $tenantId <= 0 || $startDate === '' || $rentAmount <= 0) {
        setFlash('error', 'Property, tenant, start date, and positive rent amount are required.');
        redirect($action === 'update' ? "rentals.php?edit=$rentalId" : 'rentals.php');
    }

    if ($endDate !== null && $endDate < $startDate) {
        setFlash('error', 'End date cannot be earlier than start date.');
        redirect($action === 'update' ? "rentals.php?edit=$rentalId" : 'rentals.php');
    }

    // Verify property ownership if owner
    $propCheck = $pdo->prepare('SELECT owner_id FROM Properties WHERE property_id = ?');
    $propCheck->execute([$propertyId]);
    $propOwner = $propCheck->fetchColumn();
    if (!$propOwner || ($role === 'owner' && (int)$propOwner !== $uid)) {
        setFlash('error', 'Selected property is invalid or does not belong to you.');
        redirect('rentals.php');
    }

    $pdo->beginTransaction();
    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO Rentals (property_id, tenant_id, start_date, end_date, rent_amount, status) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$propertyId, $tenantId, $startDate, $endDate, $rentAmount, $status]);
            syncPropertyStatus($pdo, $propertyId);
            $pdo->commit();
            setFlash('success', 'Rental created and property status synchronized.');
        } else {
            $oldStmt = $pdo->prepare('SELECT property_id FROM Rentals WHERE rental_id = ?');
            $oldStmt->execute([$rentalId]);
            $oldPropertyId = (int)$oldStmt->fetchColumn();

            $stmt = $pdo->prepare('UPDATE Rentals SET property_id = ?, tenant_id = ?, start_date = ?, end_date = ?, rent_amount = ?, status = ? WHERE rental_id = ?');
            $stmt->execute([$propertyId, $tenantId, $startDate, $endDate, $rentAmount, $status, $rentalId]);

            if ($oldPropertyId > 0 && $oldPropertyId !== $propertyId) {
                syncPropertyStatus($pdo, $oldPropertyId);
            }
            syncPropertyStatus($pdo, $propertyId);
            $pdo->commit();
            setFlash('success', 'Rental updated successfully.');
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('error', 'Failed to save rental: ' . $e->getMessage());
    }
    redirect('rentals.php');
}

// Edit state
$editRental = null;
if ($canManage && isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $sqlEdit = 'SELECT r.* FROM Rentals r JOIN Properties p ON r.property_id = p.property_id WHERE r.rental_id = ?';
    $paramsEdit = [$editId];
    if ($role === 'owner') {
        $sqlEdit .= ' AND p.owner_id = ?';
        $paramsEdit[] = $uid;
    }
    $stmt = $pdo->prepare($sqlEdit);
    $stmt->execute($paramsEdit);
    $editRental = $stmt->fetch() ?: null;
}

// Dropdown options
$preselectedProperty = (int)($_GET['property_id'] ?? ($editRental['property_id'] ?? 0));
if ($canManage) {
    if ($role === 'owner') {
        $pStmt = $pdo->prepare("SELECT property_id, title, rent, status FROM Properties WHERE owner_id = ? ORDER BY title ASC");
        $pStmt->execute([$uid]);
    } else {
        $pStmt = $pdo->query("SELECT property_id, title, rent, status FROM Properties ORDER BY title ASC");
    }
    $propertyOptions = $pStmt->fetchAll();
    $tenantOptions = $pdo->query("SELECT user_id, name, email FROM Users WHERE role = 'tenant' ORDER BY name ASC")->fetchAll();
}

// Filters
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$sql = "SELECT r.rental_id, r.property_id, p.title AS property, u.name AS tenant, o.name AS owner_name,
               r.start_date, r.end_date, r.rent_amount, r.status
        FROM Rentals r
        JOIN Properties p ON r.property_id = p.property_id
        JOIN Users u ON r.tenant_id = u.user_id
        JOIN Users o ON p.owner_id = o.user_id
        WHERE 1=1";
$params = [];

if ($role === 'owner') {
    $sql .= ' AND p.owner_id = ?';
    $params[] = $uid;
} elseif ($role === 'tenant') {
    $sql .= ' AND r.tenant_id = ?';
    $params[] = $uid;
}
if (in_array($statusFilter, ['active', 'completed', 'cancelled'], true)) {
    $sql .= ' AND r.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $sql .= ' AND (p.title LIKE ? OR u.name LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY r.rental_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rentals = $stmt->fetchAll();

$pageTitle = 'Rentals';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>Rentals &amp; Leases</h2>
        <p><?php echo $canManage ? 'Assign tenants to properties and automatically sync property availability.' : 'View your active and past lease agreements.'; ?></p>
    </div>
</div>

<div class="<?php echo $canManage ? 'crud-layout' : ''; ?>">
    <?php if ($canManage): ?>
        <div class="card">
            <h3 class="card-title">
                <span><?php echo $editRental ? 'Edit Rental #' . (int)$editRental['rental_id'] : 'Create New Rental'; ?></span>
                <?php if ($editRental): ?>
                    <a href="rentals.php" class="btn btn-sm btn-secondary">Cancel</a>
                <?php endif; ?>
            </h3>

            <form method="post" action="rentals.php">
                <input type="hidden" name="action" value="<?php echo $editRental ? 'update' : 'create'; ?>">
                <?php if ($editRental): ?>
                    <input type="hidden" name="rental_id" value="<?php echo (int)$editRental['rental_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="property_id">Property</label>
                    <select id="property_id" name="property_id" required onchange="fillPropertyRent(this)">
                        <option value="">-- Select Property --</option>
                        <?php foreach ($propertyOptions as $prop): ?>
                            <?php if (!$editRental && $prop['status'] !== 'available' && (int)$prop['property_id'] !== $preselectedProperty) continue; ?>
                            <option value="<?php echo (int)$prop['property_id']; ?>"
                                    data-rent="<?php echo e($prop['rent']); ?>"
                                    <?php echo $preselectedProperty === (int)$prop['property_id'] ? 'selected' : ''; ?>>
                                <?php echo e($prop['title']); ?> (<?php echo formatMoney($prop['rent']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tenant_id">Tenant</label>
                    <?php $selTenant = (int)($editRental['tenant_id'] ?? 0); ?>
                    <select id="tenant_id" name="tenant_id" required>
                        <option value="">-- Select Tenant --</option>
                        <?php foreach ($tenantOptions as $t): ?>
                            <option value="<?php echo (int)$t['user_id']; ?>" <?php echo $selTenant === (int)$t['user_id'] ? 'selected' : ''; ?>>
                                <?php echo e($t['name']); ?> (<?php echo e($t['email']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo e($editRental['start_date'] ?? date('Y-m-d')); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="end_date">End Date (Optional)</label>
                        <input type="date" id="end_date" name="end_date" value="<?php echo e($editRental['end_date'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="rent_amount">Agreed Rent (৳)</label>
                        <input type="number" step="0.01" min="1" id="rent_amount" name="rent_amount" value="<?php echo e($editRental['rent_amount'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="status">Lease Status</label>
                        <?php $selStatus = $editRental['status'] ?? 'active'; ?>
                        <select id="status" name="status">
                            <option value="active" <?php echo $selStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="completed" <?php echo $selStatus === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $selStatus === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn-block">
                    <?php echo $editRental ? 'Update Rental' : 'Create Rental'; ?>
                </button>
            </form>
        </div>

        <script>
        function fillPropertyRent(select) {
            const opt = select.options[select.selectedIndex];
            const rent = opt ? opt.getAttribute('data-rent') : '';
            const rentInput = document.getElementById('rent_amount');
            if (rent && !rentInput.value) {
                rentInput.value = rent;
            } else if (rent && <?php echo $editRental ? 'false' : 'true'; ?>) {
                rentInput.value = rent;
            }
        }
        <?php if ($preselectedProperty > 0 && !$editRental): ?>
        window.addEventListener('DOMContentLoaded', () => {
            fillPropertyRent(document.getElementById('property_id'));
        });
        <?php endif; ?>
        </script>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">
            <span><?php echo $role === 'tenant' ? 'My Rentals' : 'All Rentals'; ?> (<?php echo count($rentals); ?>)</span>
        </h3>

        <form method="get" action="rentals.php" class="filter-bar">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Search property or tenant...">
            <select name="status">
                <option value="">All Statuses</option>
                <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="completed" <?php echo $statusFilter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a href="rentals.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Property</th>
                        <th>Tenant</th>
                        <th>Start</th>
                        <th>End</th>
                        <th>Rent</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rentals): ?>
                        <?php foreach ($rentals as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['rental_id']; ?></td>
                                <td>
                                    <div class="prop-cell">
                                        <img class="prop-thumb" src="<?php echo e(propertyImage((int)$row['property_id'])); ?>" alt="<?php echo e($row['property']); ?>">
                                        <strong><?php echo e($row['property']); ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <div class="avatar-cell">
                                        <span class="avatar-chip"><?php echo e(userInitials($row['tenant'])); ?></span>
                                        <span><?php echo e($row['tenant']); ?></span>
                                    </div>
                                </td>
                                <td><?php echo e($row['start_date']); ?></td>
                                <td><?php echo e($row['end_date'] ?: 'Ongoing'); ?></td>
                                <td><strong><?php echo formatMoney($row['rent_amount']); ?></strong></td>
                                <td><?php echo statusBadge($row['status']); ?></td>
                                <?php if ($canManage): ?>
                                    <td>
                                        <div class="btn-group">
                                            <a href="rentals.php?edit=<?php echo (int)$row['rental_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                            <form method="post" action="rentals.php" style="display:inline;" onsubmit="return confirm('Delete this rental? Related payments and maintenance requests will also be removed.');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="rental_id" value="<?php echo (int)$row['rental_id']; ?>">
                                                <button type="submit" class="btn-sm btn-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $canManage ? 8 : 7; ?>" class="empty-state">No rentals found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
