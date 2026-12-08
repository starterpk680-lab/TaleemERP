<?php
declare(strict_types=1);

$configFile = dirname(__DIR__).'/config.php';
$config = is_file($configFile) ? require $configFile : [];

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

function app_config(string $key, mixed $fallback = null): mixed
{
    global $config;
    return $config[$key] ?? $fallback;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $host = (string) app_config('db_host', '127.0.0.1');
    $name = (string) app_config('db_name', '');
    if ($name === '') throw new RuntimeException('Database setup is required. Open install.php to connect MariaDB.');
    $dsn = "mysql:host={$host};port=".(int) app_config('db_port', 3306).";dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, (string) app_config('db_user', ''), (string) app_config('db_password', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): ?array { $found = q($sql, $params)->fetch(); return $found ?: null; }
function csrf_token(): string { if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8').'">'; }
function verify_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) { http_response_code(419); exit('Your session expired. Refresh the page and try again.'); }
}
function e(mixed $value): string { return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money(float|int|string $value): string { return 'Rs '.number_format((float) $value, 0); }
function current_user(): ?array
{
    static $loaded = false; static $user = null;
    if ($loaded) return $user;
    $loaded = true;
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id) $user = row('SELECT id,name,email,role,institution_id,status,permissions_json,must_change_password FROM users WHERE id=?', [$id]);
    if ($user && $user['status'] !== 'active') { session_destroy(); $user = null; }
    return $user;
}
function require_user(): array
{
    $user = current_user();
    if (!$user) { header('Location: ?page=login'); exit; }
    return $user;
}
function is_super_admin(?array $user = null): bool { return ($user ?? current_user())['role'] === 'super_admin'; }
function tenant_id(?array $user = null): int
{
    $user ??= current_user();
    if (!$user || is_super_admin($user) || empty($user['institution_id'])) throw new RuntimeException('An institution workspace is required.');
    return (int) $user['institution_id'];
}
function can(string $permission, ?array $user = null): bool
{
    $user ??= current_user();
    if (!$user) return false;
    if (is_super_admin($user) || $user['role'] === 'institution_admin') return true;
    $custom = json_decode((string) ($user['permissions_json'] ?? ''), true);
    if (is_array($custom) && count($custom)) return in_array($permission, $custom, true);
    $defaults = [
        'accountant' => ['dashboard.view','students.view','fees.view','fees.create','fees.collect','reports.view'],
        'teacher' => ['dashboard.view','students.view','attendance.view','attendance.create','exams.view','exams.create','classes.view'],
        'admission_officer' => ['dashboard.view','students.view','students.create','students.edit','classes.view'],
        'parent' => ['dashboard.view','parent.view'],
        'student' => ['dashboard.view','student.view'],
        'staff' => ['dashboard.view'],
    ];
    return in_array($permission, $defaults[$user['role']] ?? [], true);
}
function need(string $permission): void
{
    if (!can($permission)) { http_response_code(403); $_SESSION['flash'] = ['error', 'Access denied', 'Your account does not have permission to perform this action.']; header('Location: ?page=dashboard'); exit; }
}
function flash(string $type, string $title, string $message): void { $_SESSION['flash'] = [$type, $title, $message]; }
function go(string $page): never { header('Location: ?page='.rawurlencode($page)); exit; }
function audit(string $action, string $entity = '', ?int $entityId = null, array $details = []): void
{
    $user = current_user();
    q('INSERT INTO audit_logs (institution_id,user_id,action,entity,entity_id,details_json,ip_address,created_at) VALUES (?,?,?,?,?,?,?,NOW())', [
        $user['institution_id'] ?? null, $user['id'] ?? null, $action, $entity ?: null, $entityId,
        json_encode($details, JSON_UNESCAPED_UNICODE), substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
    ]);
}
function app_branding(): array
{
    static $branding = null;
    if ($branding !== null) return $branding;
    $branding = ['name' => 'TaleemERP', 'tagline' => 'A better day at school starts here.', 'primary' => '#1f6047', 'body_font' => 'Inter', 'heading_font' => 'Inter', 'font_size' => 14, 'heading_weight' => 700];
    try {
        foreach (rows('SELECT setting_key,setting_value FROM platform_settings') as $setting) {
            $value = json_decode((string) $setting['setting_value'], true);
            $branding[$setting['setting_key']] = $value ?? $setting['setting_value'];
        }
    } catch (Throwable) {}
    return $branding;
}
function app_title(): string { return (string) (app_branding()['name'] ?? 'TaleemERP'); }
function valid_date(string $date): bool { $dt = DateTime::createFromFormat('Y-m-d', $date); return $dt && $dt->format('Y-m-d') === $date; }
