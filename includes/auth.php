<?php

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'role' => $_SESSION['role'] ?? '',
        'full_name' => $_SESSION['full_name'] ?? '',
        'profile_photo' => $_SESSION['profile_photo'] ?? null,
    ];
}

function require_login(): void
{
    if (!current_user()) {
        header('Location: ' . url('login.php'));
        exit;
    }
}

function require_role(string $role): void
{
    require_login();
    $u = current_user();
    if ($u['role'] !== $role) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
}

function refresh_user_session(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare(
        'SELECT id, username, role, full_name, profile_photo, active FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || !(int) $row['active']) {
        return;
    }
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['username'] = $row['username'];
    $_SESSION['role'] = $row['role'];
    $_SESSION['full_name'] = $row['full_name'];
    $_SESSION['profile_photo'] = $row['profile_photo'] ?? null;
}

function login_user(string $username, string $password): bool
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, role, full_name, profile_photo, active FROM users WHERE username = ? LIMIT 1'
    );
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    if (!$row || !(int) $row['active']) {
        return false;
    }
    if (!password_verify($password, $row['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    refresh_user_session($pdo, (int) $row['id']);
    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function redirect_after_login(): void
{
    $u = current_user();
    if ($u['role'] === 'admin') {
        header('Location: ' . url('admin/dashboard.php'));
    } elseif ($u['role'] === 'customer') {
        header('Location: ' . url('customer/dashboard.php'));
    } else {
        header('Location: ' . url('tech/dashboard.php'));
    }
    exit;
}

function profile_redirect_url(string $role): string
{
    if ($role === 'admin') {
        return url('admin/dashboard.php');
    }
    if ($role === 'customer') {
        return url('customer/dashboard.php');
    }
    return url('tech/dashboard.php');
}

function load_customer_profile(int $userId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT id, username, full_name, phone, address, email, profile_photo
         FROM users WHERE id = ? AND role = 'customer' AND active = 1"
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function load_user_profile(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, username, role, full_name, email, phone, address, profile_photo FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
