<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (isLoggedIn()) {
    redirect('index.php');
}

$error = '';
$formData = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'role' => 'tenant',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['name']  = trim($_POST['name'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $formData['phone'] = trim($_POST['phone'] ?? '');
    $formData['role']  = $_POST['role'] ?? 'tenant';
    $password          = $_POST['password'] ?? '';
    $confirmPassword   = $_POST['confirm_password'] ?? '';

    if (!in_array($formData['role'], ['tenant', 'owner'], true)) {
        $formData['role'] = 'tenant';
    }

    if ($formData['name'] === '' || $formData['email'] === '' || $password === '') {
        $error = 'Name, email, and password are required.';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id FROM Users WHERE email = ?');
        $stmt->execute([$formData['email']]);
        if ($stmt->fetch()) {
            $error = 'This email is already registered.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare('INSERT INTO Users (name, email, phone, role, password) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([
                $formData['name'],
                $formData['email'],
                $formData['phone'],
                $formData['role'],
                $hash,
            ]);

            setFlash('success', 'Registration successful! Please sign in with your new account.');
            redirect('login.php');
        }
    }
}

$pageTitle = 'Register';
require_once __DIR__ . '/header.php';
?>

<div class="auth-wrapper">
    <div class="card">
        <h2 class="card-title">Create an Account</h2>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>

        <form method="post" action="register.php">
            <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name" value="<?php echo e($formData['name']); ?>" placeholder="e.g. Nusrat Jahan" required>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?php echo e($formData['email']); ?>" placeholder="you@example.com" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" value="<?php echo e($formData['phone']); ?>" placeholder="017XXXXXXXX">
                </div>

                <div class="form-group">
                    <label for="role">Account Role</label>
                    <select id="role" name="role" required>
                        <option value="tenant" <?php echo $formData['role'] === 'tenant' ? 'selected' : ''; ?>>Tenant</option>
                        <option value="owner" <?php echo $formData['role'] === 'owner' ? 'selected' : ''; ?>>Property Owner</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="6" required>
                </div>
            </div>

            <button type="submit" class="btn-block">Register</button>
        </form>

        <p class="text-muted" style="margin-top:14px;text-align:center;">
            Already registered? <a href="login.php">Sign in here</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
