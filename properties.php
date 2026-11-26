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
        setFlash('error', 'Only owners or admins can delete properties.');
        redirect('properties.php');
    }
    $propId = (int)($_POST['property_id'] ?? 0);
    if ($role === 'owner') {
        $stmt = $pdo->prepare('DELETE FROM Properties WHERE property_id = ? AND owner_id = ?');
        $stmt->execute([$propId, $uid]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM Properties WHERE property_id = ?');
        $stmt->execute([$propId]);
    }
    setFlash('success', 'Property deleted successfully.');
    redirect('properties.php');
}

// Handle Create / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    if (!$canManage) {
        setFlash('error', 'Only owners or admins can modify properties.');
        redirect('properties.php');
    }

    $action  = $_POST['action'];
    $propId  = (int)($_POST['property_id'] ?? 0);
    $ownerId = $role === 'owner' ? $uid : (int)($_POST['owner_id'] ?? 0);
    $title   = trim($_POST['title'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $rent    = (float)($_POST['rent'] ?? 0);
    $status  = $_POST['status'] ?? 'available';

    if (!in_array($status, ['available', 'rented'], true)) {
        $status = 'available';
    }

    if ($ownerId <= 0 || $title === '' || $address === '' || $rent <= 0) {
        setFlash('error', 'Please fill in all property fields with a positive rent amount.');
        redirect($action === 'update' ? "properties.php?edit=$propId" : 'properties.php');
    }

    if ($action === 'create') {
        $stmt = $pdo->prepare('INSERT INTO Properties (owner_id, title, address, rent, status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$ownerId, $title, $address, $rent, $status]);
        setFlash('success', 'Property added successfully.');
    } else {
        if ($role === 'owner') {
            $stmt = $pdo->prepare('UPDATE Properties SET title = ?, address = ?, rent = ?, status = ? WHERE property_id = ? AND owner_id = ?');
            $stmt->execute([$title, $address, $rent, $status, $propId, $uid]);
        } else {
            $stmt = $pdo->prepare('UPDATE Properties SET owner_id = ?, title = ?, address = ?, rent = ?, status = ? WHERE property_id = ?');
            $stmt->execute([$ownerId, $title, $address, $rent, $status, $propId]);
        }
        setFlash('success', 'Property updated successfully.');
    }
    redirect('properties.php');
}

// Edit state
$editProp = null;
if ($canManage && isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    if ($role === 'owner') {
        $stmt = $pdo->prepare('SELECT * FROM Properties WHERE property_id = ? AND owner_id = ?');
        $stmt->execute([$editId, $uid]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM Properties WHERE property_id = ?');
        $stmt->execute([$editId]);
    }
    $editProp = $stmt->fetch() ?: null;
}

// Owners list for admin dropdown
$owners = $pdo->query("SELECT user_id, name FROM Users WHERE role IN ('owner', 'admin') ORDER BY name ASC")->fetchAll();

// Filters
$search = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT p.property_id, p.owner_id, u.name AS owner_name, p.title, p.address, p.rent, p.status,
               COALESCE(AVG(rv.rating), 0) AS avg_rating, COUNT(rv.review_id) AS review_count
        FROM Properties p
        JOIN Users u ON p.owner_id = u.user_id
        LEFT JOIN Reviews rv ON p.property_id = rv.property_id
        WHERE 1=1";
$params = [];

if ($role === 'owner') {
    $sql .= ' AND p.owner_id = ?';
    $params[] = $uid;
}
if ($search !== '') {
    $sql .= ' AND (p.title LIKE ? OR p.address LIKE ? OR u.name LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($statusFilter, ['available', 'rented'], true)) {
    $sql .= ' AND p.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' GROUP BY p.property_id ORDER BY p.property_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$properties = $stmt->fetchAll();

$pageTitle = 'Properties';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>Properties</h2>
        <p><?php echo $canManage ? 'Add, update, and monitor property listings and availability.' : 'Browse all properties, monthly rents, and tenant ratings.'; ?></p>
    </div>
</div>

<div class="<?php echo $canManage ? 'crud-layout' : ''; ?>">
    <?php if ($canManage): ?>
        <div class="card">
            <h3 class="card-title">
                <span><?php echo $editProp ? 'Edit Property #' . (int)$editProp['property_id'] : 'Add Property'; ?></span>
                <?php if ($editProp): ?>
                    <a href="properties.php" class="btn btn-sm btn-secondary">Cancel</a>
                <?php endif; ?>
            </h3>

            <form method="post" action="properties.php">
                <input type="hidden" name="action" value="<?php echo $editProp ? 'update' : 'create'; ?>">
                <?php if ($editProp): ?>
                    <input type="hidden" name="property_id" value="<?php echo (int)$editProp['property_id']; ?>">
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                    <div class="form-group">
                        <label for="owner_id">Owner</label>
                        <select id="owner_id" name="owner_id" required>
                            <option value="">-- Select Owner --</option>
                            <?php $selOwner = (int)($editProp['owner_id'] ?? 0); ?>
                            <?php foreach ($owners as $o): ?>
                                <option value="<?php echo (int)$o['user_id']; ?>" <?php echo $selOwner === (int)$o['user_id'] ? 'selected' : ''; ?>>
                                    <?php echo e($o['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="title">Property Title</label>
                    <input type="text" id="title" name="title" value="<?php echo e($editProp['title'] ?? ''); ?>" placeholder="e.g. Lakeview 3BHK Apartment" required>
                </div>

                <div class="form-group">
                    <label for="address">Full Address</label>
                    <textarea id="address" name="address" placeholder="House, Road, Area, City" required><?php echo e($editProp['address'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="rent">Monthly Rent (৳)</label>
                        <input type="number" step="0.01" min="1" id="rent" name="rent" value="<?php echo e($editProp['rent'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="status">Status</label>
                        <?php $selStatus = $editProp['status'] ?? 'available'; ?>
                        <select id="status" name="status">
                            <option value="available" <?php echo $selStatus === 'available' ? 'selected' : ''; ?>>Available</option>
                            <option value="rented" <?php echo $selStatus === 'rented' ? 'selected' : ''; ?>>Rented</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn-block">
                    <?php echo $editProp ? 'Update Property' : 'Add Property'; ?>
                </button>
            </form>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">
            <span><?php echo $role === 'owner' ? 'My Properties' : 'All Properties'; ?> (<?php echo count($properties); ?>)</span>
        </h3>

        <form method="get" action="properties.php" class="filter-bar">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Search title, address, or owner...">
            <select name="status">
                <option value="">All Statuses</option>
                <option value="available" <?php echo $statusFilter === 'available' ? 'selected' : ''; ?>>Available</option>
                <option value="rented" <?php echo $statusFilter === 'rented' ? 'selected' : ''; ?>>Rented</option>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a href="properties.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title &amp; Address</th>
                        <th>Owner</th>
                        <th>Monthly Rent</th>
                        <th>Rating</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($properties): ?>
                        <?php foreach ($properties as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['property_id']; ?></td>
                                <td>
                                    <div class="prop-cell">
                                        <img class="prop-thumb" src="<?php echo e(propertyImage((int)$row['property_id'])); ?>" alt="<?php echo e($row['title']); ?>">
                                        <div>
                                            <strong><?php echo e($row['title']); ?></strong><br>
                                            <span class="text-muted"><?php echo e($row['address']); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="avatar-cell">
                                        <span class="avatar-chip"><?php echo e(userInitials($row['owner_name'])); ?></span>
                                        <span><?php echo e($row['owner_name']); ?></span>
                                    </div>
                                </td>
                                <td><strong><?php echo formatMoney($row['rent']); ?></strong></td>
                                <td>
                                    <?php if ((int)$row['review_count'] > 0): ?>
                                        <?php echo renderStars((int)round($row['avg_rating'])); ?>
                                        <span class="text-muted">(<?php echo number_format((float)$row['avg_rating'], 1); ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">No reviews</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo statusBadge($row['status']); ?></td>
                                <?php if ($canManage): ?>
                                    <td>
                                        <div class="btn-group">
                                            <a href="properties.php?edit=<?php echo (int)$row['property_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                            <form method="post" action="properties.php" style="display:inline;" onsubmit="return confirm('Delete this property? All related rentals and reviews will also be removed.');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="property_id" value="<?php echo (int)$row['property_id']; ?>">
                                                <button type="submit" class="btn-sm btn-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $canManage ? 7 : 6; ?>" class="empty-state">No properties found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($properties): ?>
<div class="card">
    <h3 class="card-title">
        <span>Property Photo Gallery</span>
        <span class="text-muted"><?php echo count($properties); ?> listing(s)</span>
    </h3>
    <div class="property-grid">
        <?php foreach ($properties as $row): ?>
            <article class="property-tile">
                <div class="property-media">
                    <img src="<?php echo e(propertyImage((int)$row['property_id'])); ?>" alt="<?php echo e($row['title']); ?>">
                    <div class="property-media-badge"><?php echo statusBadge($row['status']); ?></div>
                    <div class="property-media-price"><?php echo formatMoney($row['rent']); ?> <span>/ month</span></div>
                </div>
                <div class="property-body">
                    <h4><?php echo e($row['title']); ?></h4>
                    <div class="property-address">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:2px;"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        <span><?php echo e($row['address']); ?></span>
                    </div>
                    <div class="property-meta-footer">
                        <?php if ((int)$row['review_count'] > 0): ?>
                            <span><?php echo renderStars((int)round($row['avg_rating'])); ?> <span class="text-muted">(<?php echo number_format((float)$row['avg_rating'], 1); ?>)</span></span>
                        <?php else: ?>
                            <span class="text-muted">No reviews yet</span>
                        <?php endif; ?>
                        <?php if ($canManage && $row['status'] === 'available'): ?>
                            <a href="rentals.php?property_id=<?php echo (int)$row['property_id']; ?>" class="btn btn-sm">Assign</a>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
