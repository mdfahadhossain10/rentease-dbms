<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

requireLogin();
$role = currentUserRole();
$uid = currentUserId();
$canWriteReview = hasRole(['admin', 'tenant']);

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $reviewId = (int)($_POST['review_id'] ?? 0);
    if ($role === 'admin') {
        $stmt = $pdo->prepare('DELETE FROM Reviews WHERE review_id = ?');
        $stmt->execute([$reviewId]);
        setFlash('success', 'Review deleted.');
    } elseif ($role === 'tenant') {
        $stmt = $pdo->prepare('DELETE FROM Reviews WHERE review_id = ? AND tenant_id = ?');
        $stmt->execute([$reviewId, $uid]);
        setFlash('success', 'Your review was deleted.');
    } else {
        setFlash('error', 'You do not have permission to delete this review.');
    }
    redirect('reviews.php');
}

// Handle Create / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    if (!$canWriteReview) {
        setFlash('error', 'Only tenants or admins can submit or edit reviews.');
        redirect('reviews.php');
    }

    $action     = $_POST['action'];
    $reviewId   = (int)($_POST['review_id'] ?? 0);
    $propertyId = (int)($_POST['property_id'] ?? 0);
    $tenantId   = $role === 'tenant' ? $uid : (int)($_POST['tenant_id'] ?? 0);
    $rating     = (int)($_POST['rating'] ?? 0);
    $comment    = trim($_POST['comment'] ?? '');
    $reviewDate = $_POST['review_date'] ?? date('Y-m-d');

    if ($propertyId <= 0 || $tenantId <= 0 || $rating < 1 || $rating > 5) {
        setFlash('error', 'Please select a property, tenant, and rating between 1 and 5.');
        redirect($action === 'update' ? "reviews.php?edit=$reviewId" : 'reviews.php');
    }

    if ($action === 'create') {
        $stmt = $pdo->prepare('INSERT INTO Reviews (property_id, tenant_id, rating, comment, review_date) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$propertyId, $tenantId, $rating, $comment, $reviewDate]);
        setFlash('success', 'Review published successfully.');
    } else {
        if ($role === 'tenant') {
            $stmt = $pdo->prepare('UPDATE Reviews SET property_id = ?, rating = ?, comment = ?, review_date = ? WHERE review_id = ? AND tenant_id = ?');
            $stmt->execute([$propertyId, $rating, $comment, $reviewDate, $reviewId, $uid]);
        } else {
            $stmt = $pdo->prepare('UPDATE Reviews SET property_id = ?, tenant_id = ?, rating = ?, comment = ?, review_date = ? WHERE review_id = ?');
            $stmt->execute([$propertyId, $tenantId, $rating, $comment, $reviewDate, $reviewId]);
        }
        setFlash('success', 'Review updated successfully.');
    }
    redirect('reviews.php');
}

// Edit state
$editReview = null;
if ($canWriteReview && isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    if ($role === 'tenant') {
        $stmt = $pdo->prepare('SELECT * FROM Reviews WHERE review_id = ? AND tenant_id = ?');
        $stmt->execute([$editId, $uid]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM Reviews WHERE review_id = ?');
        $stmt->execute([$editId]);
    }
    $editReview = $stmt->fetch() ?: null;
}

$propertyOptions = $pdo->query('SELECT property_id, title FROM Properties ORDER BY title ASC')->fetchAll();
$tenantOptions = $pdo->query("SELECT user_id, name FROM Users WHERE role = 'tenant' ORDER BY name ASC")->fetchAll();

// Filters
$propFilter = (int)($_GET['property_id'] ?? 0);
$ratingFilter = (int)($_GET['rating'] ?? 0);

$sql = "SELECT rv.review_id, rv.property_id, rv.tenant_id, p.title AS property, u.name AS tenant,
               rv.rating, rv.comment, rv.review_date
        FROM Reviews rv
        JOIN Properties p ON rv.property_id = p.property_id
        JOIN Users u ON rv.tenant_id = u.user_id
        WHERE 1=1";
$params = [];

if ($role === 'owner') {
    $sql .= ' AND p.owner_id = ?';
    $params[] = $uid;
}
if ($propFilter > 0) {
    $sql .= ' AND rv.property_id = ?';
    $params[] = $propFilter;
}
if ($ratingFilter >= 1 && $ratingFilter <= 5) {
    $sql .= ' AND rv.rating = ?';
    $params[] = $ratingFilter;
}
$sql .= ' ORDER BY rv.review_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reviews = $stmt->fetchAll();

$pageTitle = 'Reviews';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>Property Reviews &amp; Ratings</h2>
        <p>Tenant feedback and star ratings across listed rental properties.</p>
    </div>
</div>

<div class="<?php echo $canWriteReview ? 'crud-layout' : ''; ?>">
    <?php if ($canWriteReview): ?>
        <div class="card">
            <h3 class="card-title">
                <span><?php echo $editReview ? 'Edit Review #' . (int)$editReview['review_id'] : 'Write a Review'; ?></span>
                <?php if ($editReview): ?>
                    <a href="reviews.php" class="btn btn-sm btn-secondary">Cancel</a>
                <?php endif; ?>
            </h3>

            <form method="post" action="reviews.php">
                <input type="hidden" name="action" value="<?php echo $editReview ? 'update' : 'create'; ?>">
                <?php if ($editReview): ?>
                    <input type="hidden" name="review_id" value="<?php echo (int)$editReview['review_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="property_id">Property</label>
                    <?php $selProp = (int)($editReview['property_id'] ?? 0); ?>
                    <select id="property_id" name="property_id" required>
                        <option value="">-- Select Property --</option>
                        <?php foreach ($propertyOptions as $prop): ?>
                            <option value="<?php echo (int)$prop['property_id']; ?>" <?php echo $selProp === (int)$prop['property_id'] ? 'selected' : ''; ?>>
                                <?php echo e($prop['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($role === 'admin'): ?>
                    <div class="form-group">
                        <label for="tenant_id">Tenant</label>
                        <?php $selTenant = (int)($editReview['tenant_id'] ?? 0); ?>
                        <select id="tenant_id" name="tenant_id" required>
                            <option value="">-- Select Tenant --</option>
                            <?php foreach ($tenantOptions as $t): ?>
                                <option value="<?php echo (int)$t['user_id']; ?>" <?php echo $selTenant === (int)$t['user_id'] ? 'selected' : ''; ?>>
                                    <?php echo e($t['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label for="rating">Rating</label>
                        <?php $selRating = (int)($editReview['rating'] ?? 5); ?>
                        <select id="rating" name="rating" required>
                            <option value="5" <?php echo $selRating === 5 ? 'selected' : ''; ?>>5 — Excellent (★★★★★)</option>
                            <option value="4" <?php echo $selRating === 4 ? 'selected' : ''; ?>>4 — Good (★★★★☆)</option>
                            <option value="3" <?php echo $selRating === 3 ? 'selected' : ''; ?>>3 — Average (★★★☆☆)</option>
                            <option value="2" <?php echo $selRating === 2 ? 'selected' : ''; ?>>2 — Poor (★★☆☆☆)</option>
                            <option value="1" <?php echo $selRating === 1 ? 'selected' : ''; ?>>1 — Very Poor (★☆☆☆☆)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="review_date">Review Date</label>
                        <input type="date" id="review_date" name="review_date" value="<?php echo e($editReview['review_date'] ?? date('Y-m-d')); ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="comment">Comment</label>
                    <textarea id="comment" name="comment" placeholder="Share your experience living here..."><?php echo e($editReview['comment'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn-block">
                    <?php echo $editReview ? 'Update Review' : 'Publish Review'; ?>
                </button>
            </form>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">
            <span>All Reviews (<?php echo count($reviews); ?>)</span>
        </h3>

        <form method="get" action="reviews.php" class="filter-bar">
            <select name="property_id">
                <option value="0">All Properties</option>
                <?php foreach ($propertyOptions as $prop): ?>
                    <option value="<?php echo (int)$prop['property_id']; ?>" <?php echo $propFilter === (int)$prop['property_id'] ? 'selected' : ''; ?>>
                        <?php echo e($prop['title']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="rating">
                <option value="0">All Ratings</option>
                <?php for ($r = 5; $r >= 1; $r--): ?>
                    <option value="<?php echo $r; ?>" <?php echo $ratingFilter === $r ? 'selected' : ''; ?>>
                        <?php echo $r; ?> Star<?php echo $r > 1 ? 's' : ''; ?>
                    </option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($propFilter > 0 || $ratingFilter > 0): ?>
                <a href="reviews.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Property</th>
                        <th>Tenant</th>
                        <th>Rating</th>
                        <th>Comment</th>
                        <th>Date</th>
                        <?php if ($canWriteReview): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($reviews): ?>
                        <?php foreach ($reviews as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['review_id']; ?></td>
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
                                <td><?php echo renderStars((int)$row['rating']); ?></td>
                                <td><?php echo e($row['comment'] ?: '—'); ?></td>
                                <td><?php echo e($row['review_date']); ?></td>
                                <?php if ($canWriteReview): ?>
                                    <td>
                                        <?php if ($role === 'admin' || (int)$row['tenant_id'] === $uid): ?>
                                            <div class="btn-group">
                                                <a href="reviews.php?edit=<?php echo (int)$row['review_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                                <form method="post" action="reviews.php" style="display:inline;" onsubmit="return confirm('Delete this review?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="review_id" value="<?php echo (int)$row['review_id']; ?>">
                                                    <button type="submit" class="btn-sm btn-danger">Delete</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $canWriteReview ? 7 : 6; ?>" class="empty-state">No reviews found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
