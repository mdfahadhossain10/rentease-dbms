<?php
require_once __DIR__ . '/helpers.php';
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? e($pageTitle) . ' | RentEase' : 'RentEase - House & Property Rental DBMS'; ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="brand">
            <span class="brand-icon">R</span>
            <span class="brand-text">
                <h1>RentEase</h1>
                <span>Property &amp; Rental Management</span>
            </span>
        </a>
        <nav class="main-nav">
            <a href="index.php" class="<?php echo $currentPage === 'index.php' ? 'active' : ''; ?>">Dashboard</a>
            <?php if (isLoggedIn()): ?>
                <?php if (hasRole(['admin'])): ?>
                    <a href="users.php" class="<?php echo $currentPage === 'users.php' ? 'active' : ''; ?>">Users</a>
                <?php endif; ?>
                <a href="properties.php" class="<?php echo $currentPage === 'properties.php' ? 'active' : ''; ?>">Properties</a>
                <a href="rentals.php" class="<?php echo $currentPage === 'rentals.php' ? 'active' : ''; ?>">Rentals</a>
                <a href="payments.php" class="<?php echo $currentPage === 'payments.php' ? 'active' : ''; ?>">Payments</a>
                <a href="maintenance.php" class="<?php echo $currentPage === 'maintenance.php' ? 'active' : ''; ?>">Maintenance</a>
                <a href="reviews.php" class="<?php echo $currentPage === 'reviews.php' ? 'active' : ''; ?>">Reviews</a>
                <div class="nav-user">
                    <span class="user-pill">
                        <span><?php echo e($_SESSION['name']); ?></span>
                        <span class="user-role"><?php echo e($_SESSION['role']); ?></span>
                    </span>
                    <a href="logout.php" class="btn-nav-logout">Logout</a>
                </div>
            <?php else: ?>
                <div class="nav-user">
                    <a href="login.php" class="<?php echo $currentPage === 'login.php' ? 'active' : ''; ?>">Login</a>
                    <a href="register.php" class="<?php echo $currentPage === 'register.php' ? 'active' : ''; ?>">Register</a>
                </div>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container">
    <?php if ($flash): ?>
        <div class="alert alert-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['message']); ?>
        </div>
    <?php endif; ?>
