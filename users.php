<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

requireLogin();
if (!hasRole(['admin'])) {
    setFlash('error', 'Access denied. Only administrators can manage users.');
    redirect('index.php');
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $deleteId = (int)($_POST['user_id'] ?? 0);
    if ($deleteId === currentUserId()) {
        setFlash('error', 'You cannot delete your own logged-in admin account.');
    } elseif ($deleteId > 0) {
        $stmt = $pdo->prepare('DELETE FROM Users WHERE user_id = ?');
        $stmt->execute([$deleteId]);
        setFlash('success', 'User deleted successfully.');
    }
    redirect('users.php');
}

// Handle Add / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['create', 'update'], true)) {
    $action   = $_POST['action'];
    $userId   = (int)($_POST['user_id'] ?? 0);
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $role     = $_POST['role'] ?? 'tenant';
    $password = $_POST['password'] ?? '';

    if (!in_array($role, ['tenant', 'owner', 'admin'], true)) {
        $role = 'tenant';
    }

    if ($name === '' || $email === '') {
        setFlash('error', 'Name and email are required.');
        redirect($action === 'update' ? "users.php?edit=$userId" : 'users.php');
    }

    if ($action === 'create') {
        if (strlen($password) < 6) {
            setFlash('error', 'Password must be at least 6 characters.');
            redirect('users.php');
        }
        $check = $pdo->prepare('SELECT user_id FROM Users WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            setFlash('error', 'A user with that email already exists.');
            redirect('users.php');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO Users (name, email, phone, role, password) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, $phone, $role, $hash]);
        setFlash('success', 'User added successfully.');
    } else {
        $check = $pdo->prepare('SELECT user_id FROM Users WHERE email = ? AND user_id <> ?');
        $check->execute([$email, $userId]);
        if ($check->fetch()) {
            setFlash('error', 'Another user already uses that email address.');
            redirect("users.php?edit=$userId");
        }
        if ($password !== '') {
            if (strlen($password) < 6) {
                setFlash('error', 'New password must be at least 6 characters.');
                redirect("users.php?edit=$userId");
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE Users SET name = ?, email = ?, phone = ?, role = ?, password = ? WHERE user_id = ?');
            $stmt->execute([$name, $email, $phone, $role, $hash, $userId]);
        } else {
            $stmt = $pdo->prepare('UPDATE Users SET name = ?, email = ?, phone = ?, role = ? WHERE user_id = ?');
            $stmt->execute([$name, $email, $phone, $role, $userId]);
        }
        setFlash('success', 'User updated successfully.');
    }
    redirect('users.php');
}

// Edit state
$editUser = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $pdo->prepare('SELECT user_id, name, email, phone, role FROM Users WHERE user_id = ?');
    $stmt->execute([$editId]);
    $editUser = $stmt->fetch() ?: null;
}

// Filters
$search = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$sql = 'SELECT user_id, name, email, phone, role FROM Users WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($roleFilter, ['tenant', 'owner', 'admin'], true)) {
    $sql .= ' AND role = ?';
    $params[] = $roleFilter;
}
$sql .= ' ORDER BY user_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Users';
require_once __DIR__ . '/header.php';
?>

<div class="page-header">
    <div>
        <h2>User Management</h2>
        <p>Create, edit, filter, and manage tenant, owner, and administrator accounts.</p>
    </div>
</div>

<div class="crud-layout">
    <div class="card">
        <h3 class="card-title">
            <span><?php echo $editUser ? 'Edit User #' . (int)$editUser['user_id'] : 'Add New User'; ?></span>
            <?php if ($editUser): ?>
                <a href="users.php" class="btn btn-sm btn-secondary">Cancel</a>
            <?php endif; ?>
        </h3>

        <form method="post" action="users.php">
            <input type="hidden" name="action" value="<?php echo $editUser ? 'update' : 'create'; ?>">
            <?php if ($editUser): ?>
                <input type="hidden" name="user_id" value="<?php echo (int)$editUser['user_id']; ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name" value="<?php echo e($editUser['name'] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?php echo e($editUser['email'] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo e($editUser['phone'] ?? ''); ?>" placeholder="017XXXXXXXX">
            </div>

            <div class="form-group">
                <label for="role">Role</label>
                <?php $selectedRole = $editUser['role'] ?? 'tenant'; ?>
                <select id="role" name="role" required>
                    <option value="tenant" <?php echo $selectedRole === 'tenant' ? 'selected' : ''; ?>>Tenant</option>
                    <option value="owner" <?php echo $selectedRole === 'owner' ? 'selected' : ''; ?>>Owner</option>
                    <option value="admin" <?php echo $selectedRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
            </div>

            <div class="form-group">
                <label for="password"><?php echo $editUser ? 'New Password (leave blank to keep)' : 'Password'; ?></label>
                <input type="password" id="password" name="password" <?php echo $editUser ? '' : 'required minlength="6"'; ?>>
            </div>

            <button type="submit" class="btn-block">
                <?php echo $editUser ? 'Save Changes' : 'Add User'; ?>
            </button>
        </form>
    </div>

    <div class="card">
        <h3 class="card-title">
            <span>All Users (<?php echo count($users); ?>)</span>
        </h3>

        <form method="get" action="users.php" class="filter-bar">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Search name, email, or phone...">
            <select name="role">
                <option value="">All Roles</option>
                <option value="tenant" <?php echo $roleFilter === 'tenant' ? 'selected' : ''; ?>>Tenant</option>
                <option value="owner" <?php echo $roleFilter === 'owner' ? 'selected' : ''; ?>>Owner</option>
                <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Admin</option>
            </select>
            <button type="submit" class="btn-sm">Filter</button>
            <?php if ($search !== '' || $roleFilter !== ''): ?>
                <a href="users.php" class="btn btn-sm btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($users): ?>
                        <?php foreach ($users as $row): ?>
                            <tr>
                                <td>#<?php echo (int)$row['user_id']; ?></td>
                                <td>
                                    <div class="avatar-cell">
                                        <span class="avatar-chip"><?php echo e(userInitials($row['name'])); ?></span>
                                        <strong><?php echo e($row['name']); ?></strong>
                                    </div>
                                </td>
                                <td><?php echo e($row['email']); ?></td>
                                <td><?php echo e($row['phone'] ?: '—'); ?></td>
                                <td><?php echo statusBadge($row['role']); ?></td>
                                <td>
                                    <div class="btn-group">
                                        <a href="users.php?edit=<?php echo (int)$row['user_id']; ?>" class="btn btn-sm btn-info">Edit</a>
                                        <?php if ((int)$row['user_id'] !== currentUserId()): ?>
                                            <form method="post" action="users.php" style="display:inline;" onsubmit="return confirm('Delete this user and all their linked records?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="user_id" value="<?php echo (int)$row['user_id']; ?>">
                                                <button type="submit" class="btn-sm btn-danger">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="empty-state">No users matched your filter.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
