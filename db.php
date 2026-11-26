<?php
$dbHost = getenv('DB_HOST');
$isVercel = getenv('VERCEL') || getenv('VERCEL_ENV');

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

if (!$dbHost && $isVercel) {
    // Serverless demo fallback using SQLite in /tmp when external MySQL env vars are not set
    $sqlitePath = sys_get_temp_dir() . '/rent_db.sqlite';
    $needsInit = !file_exists($sqlitePath) || filesize($sqlitePath) === 0;

    try {
        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON;');

        if ($needsInit) {
            initSqliteSchemaAndSeed($pdo);
        } else {
            $check = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='Users'")->fetchColumn();
            if (!$check) {
                initSqliteSchemaAndSeed($pdo);
            }
        }
    } catch (PDOException $e) {
        die('SQLite initialization error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
} else {
    $host = $dbHost ?: 'localhost';
    $port = getenv('DB_PORT') ?: '3306';
    $db = getenv('DB_NAME') ?: 'rent_db';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
    $charset = 'utf8mb4';

    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
    $sslCa = getenv('DB_SSL_CA');
    if ($sslCa && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
    }

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        die(
            '<div style="font-family:sans-serif;max-width:600px;margin:40px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:10px;">'
            . '<h2 style="margin-top:0;">Database Connection Error</h2>'
            . '<p>Could not connect to <code>' . htmlspecialchars($db, ENT_QUOTES, 'UTF-8') . '</code>. Make sure MySQL is running and <code>database.sql</code> is imported (or set <code>DB_HOST</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> environment variables).</p>'
            . '<p style="font-size:0.9rem;opacity:0.85;">Details: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
            . '</div>'
        );
    }
}

/**
 * Initialize SQLite tables and sample demo data for serverless preview deployments.
 */
function initSqliteSchemaAndSeed(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS Users (
            user_id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT UNIQUE NOT NULL,
            phone TEXT,
            role TEXT NOT NULL DEFAULT 'tenant' CHECK (role IN ('tenant', 'owner', 'admin')),
            password TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS Properties (
            property_id INTEGER PRIMARY KEY AUTOINCREMENT,
            owner_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            address TEXT NOT NULL,
            rent REAL NOT NULL,
            status TEXT DEFAULT 'available' CHECK (status IN ('available', 'rented')),
            FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS Rentals (
            rental_id INTEGER PRIMARY KEY AUTOINCREMENT,
            property_id INTEGER NOT NULL,
            tenant_id INTEGER NOT NULL,
            start_date TEXT NOT NULL,
            end_date TEXT DEFAULT NULL,
            rent_amount REAL NOT NULL,
            status TEXT DEFAULT 'active' CHECK (status IN ('active', 'completed', 'cancelled')),
            FOREIGN KEY (property_id) REFERENCES Properties(property_id) ON DELETE CASCADE,
            FOREIGN KEY (tenant_id) REFERENCES Users(user_id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS Payments (
            payment_id INTEGER PRIMARY KEY AUTOINCREMENT,
            rental_id INTEGER NOT NULL,
            amount REAL NOT NULL,
            payment_date TEXT NOT NULL,
            method TEXT DEFAULT 'cash' CHECK (method IN ('cash', 'bank', 'online')),
            FOREIGN KEY (rental_id) REFERENCES Rentals(rental_id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS MaintenanceRequests (
            request_id INTEGER PRIMARY KEY AUTOINCREMENT,
            rental_id INTEGER NOT NULL,
            description TEXT NOT NULL,
            request_date TEXT DEFAULT CURRENT_DATE,
            status TEXT DEFAULT 'pending' CHECK (status IN ('pending', 'in_progress', 'resolved')),
            FOREIGN KEY (rental_id) REFERENCES Rentals(rental_id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS Reviews (
            review_id INTEGER PRIMARY KEY AUTOINCREMENT,
            property_id INTEGER NOT NULL,
            tenant_id INTEGER NOT NULL,
            rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
            comment TEXT,
            review_date TEXT DEFAULT CURRENT_DATE,
            FOREIGN KEY (property_id) REFERENCES Properties(property_id) ON DELETE CASCADE,
            FOREIGN KEY (tenant_id) REFERENCES Users(user_id) ON DELETE CASCADE
        );
    ");

    $hash = '$2y$10$yBdDdtaheKU3kN6I.NU9fOY/l/Tfc7sMMHAFbbH62slzhaHxOBitO'; // 123456
    $pdo->exec("
        INSERT OR IGNORE INTO Users (user_id, name, email, phone, role, password) VALUES
        (1, 'System Admin', 'admin@rentease.com', '01700000001', 'admin', '$hash'),
        (2, 'Rahim Uddin', 'rahim@rentease.com', '01711112222', 'owner', '$hash'),
        (3, 'Karim Hasan', 'karim@rentease.com', '01811113333', 'owner', '$hash'),
        (4, 'Nusrat Jahan', 'nusrat@rentease.com', '01911114444', 'tenant', '$hash'),
        (5, 'Tanvir Ahmed', 'tanvir@rentease.com', '01611115555', 'tenant', '$hash');

        INSERT OR IGNORE INTO Properties (property_id, owner_id, title, address, rent, status) VALUES
        (1, 2, 'Lakeview 3BHK Apartment', 'House 14, Road 7, Dhanmondi, Dhaka', 28000.00, 'rented'),
        (2, 2, 'Cozy Studio Flat', 'Block C, Bashundhara R/A, Dhaka', 15000.00, 'available'),
        (3, 3, 'Green Park Family Suite', 'Sector 11, Uttara, Dhaka', 24000.00, 'rented'),
        (4, 3, 'Modern Loft Near Metro', 'Mirpur 10, Dhaka', 18500.00, 'available');

        INSERT OR IGNORE INTO Rentals (rental_id, property_id, tenant_id, start_date, end_date, rent_amount, status) VALUES
        (1, 1, 4, '2026-01-01', '2026-12-31', 28000.00, 'active'),
        (2, 3, 5, '2026-03-01', NULL, 24000.00, 'active');

        INSERT OR IGNORE INTO Payments (payment_id, rental_id, amount, payment_date, method) VALUES
        (1, 1, 28000.00, '2026-01-05', 'bank'),
        (2, 1, 28000.00, '2026-02-05', 'online'),
        (3, 2, 24000.00, '2026-03-04', 'cash');

        INSERT OR IGNORE INTO MaintenanceRequests (request_id, rental_id, description, request_date, status) VALUES
        (1, 1, 'Kitchen sink faucet is dripping and needs washer replacement.', '2026-02-12', 'resolved'),
        (2, 2, 'Bedroom AC cooling is weak, needs servicing.', '2026-03-10', 'pending');

        INSERT OR IGNORE INTO Reviews (review_id, property_id, tenant_id, rating, comment, review_date) VALUES
        (1, 1, 4, 5, 'Spacious rooms, great natural light, and responsive landlord.', '2026-02-20'),
        (2, 3, 5, 4, 'Quiet neighborhood and close to schools.', '2026-03-15');
    ");
}
