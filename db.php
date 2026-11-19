<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Dhaka');

// Change these values to match your local MySQL installation.
$host = '127.0.0.1';
$database = 'societycare';
$username = 'root';
$password = '';

try {
    $db = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $error) {
    http_response_code(500);
    exit('Could not connect to MySQL. Start MySQL, import SocietyCare.sql, and check db.php.');
}

function row(string $sql, array $values = []): array|false
{
    global $db;
    $query = $db->prepare($sql);
    $query->execute($values);
    return $query->fetch();
}

function rows(string $sql, array $values = []): array
{
    global $db;
    $query = $db->prepare($sql);
    $query->execute($values);
    return $query->fetchAll();
}

function execute_sql(string $sql, array $values = []): void
{
    global $db;
    $query = $db->prepare($sql);
    $query->execute($values);
}

function user(): array|false
{
    if (empty($_SESSION['user_id'])) return false;
    $account = row('SELECT user_id, full_name, phone, house_flat FROM Account WHERE user_id = ? AND is_active = 1', [$_SESSION['user_id']]);
    if (!$account) return false;
    $roles = rows('SELECT ar.role_code, r.role_name FROM AccountRole ar JOIN Role r ON r.role_code = ar.role_code WHERE ar.user_id = ?', [$account['user_id']]);
    $account['roles'] = array_column($roles, 'role_code');
    $account['role_names'] = array_column($roles, 'role_name');
    return $account;
}

function has_role(array $account, string $role): bool
{
    return in_array($role, $account['roles'], true);
}

function clean(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
