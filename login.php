<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (isLoggedIn()) {
    redirect('index.php');
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailValue = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($emailValue === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, name, email, role, password FROM Users WHERE email = ?');
        $stmt->execute([$emailValue]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if (!IS_VERCEL_RUNTIME && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            setFlash('success', 'Welcome back, ' . $user['name'] . '!');
            redirect('index.php');
        } else {
            $error = 'Invalid email or password.';
        }
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/header.php';
?>

<div class="auth-wrapper">
    <div class="card">
        <h2 class="card-title">Sign In to RentEase</h2>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?php echo e($emailValue); ?>" placeholder="you@example.com" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Enter your password" required>
            </div>

            <button type="submit" class="btn-block">Login</button>
        </form>

        <p class="text-muted" style="margin-top:14px;text-align:center;">
            Don't have an account? <a href="register.php">Create one here</a>
        </p>

        <div class="demo-box">
            <h4>Demo Accounts (Password: <code>123456</code>)</h4>
            <div class="btn-group">
                <button type="button" class="btn-secondary btn-sm" onclick="fillLogin('admin@rentease.com')">Fill Admin</button>
                <button type="button" class="btn-secondary btn-sm" onclick="fillLogin('rahim@rentease.com')">Fill Owner</button>
                <button type="button" class="btn-secondary btn-sm" onclick="fillLogin('nusrat@rentease.com')">Fill Tenant</button>
            </div>
        </div>
    </div>
</div>

<script>
function fillLogin(email) {
    document.getElementById('email').value = email;
    document.getElementById('password').value = '123456';
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
