<?php

declare(strict_types=1);

const CONFIG_FILE = __DIR__ . '/config.php';

class ApiError extends RuntimeException
{
    private $statusCode;

    public function __construct(string $message, int $statusCode = 400)
    {
        $this->statusCode = $statusCode;
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}

$config = load_config();
date_default_timezone_set($config['timezone'] ?? 'Asia/Bangkok');
send_cors_headers($config);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $request = request_payload();
    $action = (string)($request['action'] ?? ($_GET['action'] ?? ''));
    $pdo = db($config);

    switch ($action) {
        case 'health':
            respond(health($pdo, $config));
            break;
        case 'login':
            respond(login_user($pdo, $request, $config));
            break;
        case 'getUserData':
            respond(get_user_data($pdo, $request, $config));
            break;
        case 'addData':
            respond(add_digit_number($pdo, $request));
            break;
        case 'updateProfile':
            respond(update_user_profile($pdo, $request));
            break;
        case 'deleteData':
            respond(delete_digit_number($pdo, $request));
            break;
        case 'cleanupExpiredRecords':
            respond(cleanup_expired_records($pdo, $request, $config));
            break;
        default:
            respond(['status' => 'error', 'message' => 'ไม่พบ Action ที่ระบุ'], 400);
    }
} catch (ApiError $error) {
    respond(['status' => 'error', 'message' => $error->getMessage()], $error->statusCode());
} catch (Throwable $error) {
    $message = !empty($config['debug'])
        ? $error->getMessage()
        : 'ระบบฐานข้อมูลขัดข้อง กรุณาลองใหม่อีกครั้ง';
    respond(['status' => 'error', 'message' => $message], 500);
}

function load_config(): array
{
    if (!is_file(CONFIG_FILE)) {
        send_cors_headers(['cors_allowed_origins' => ['*']]);
        respond([
            'status' => 'error',
            'message' => 'ยังไม่ได้สร้างไฟล์ api/config.php บนเซิร์ฟเวอร์',
        ], 500);
    }

    $config = require CONFIG_FILE;
    if (!is_array($config)) {
        respond(['status' => 'error', 'message' => 'รูปแบบ config.php ไม่ถูกต้อง'], 500);
    }

    return $config;
}

function send_cors_headers(array $config): void
{
    $allowed = $config['cors_allowed_origins'] ?? [];
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if (in_array('*', $allowed, true)) {
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json; charset=utf-8');
}

function db(array $config): PDO
{
    $db = $config['db'] ?? [];
    $host = $db['host'] ?? 'localhost';
    $port = (int)($db['port'] ?? 3306);
    $database = $db['database'] ?? '';
    $charset = $db['charset'] ?? 'utf8mb4';
    $username = $db['username'] ?? '';
    $password = $db['password'] ?? '';

    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function request_payload(): array
{
    $payload = [];
    $raw = file_get_contents('php://input');

    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    if (!$payload && $_POST) {
        $payload = $_POST;
    }

    return array_merge($_GET, $payload);
}

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function health(PDO $pdo, array $config): array
{
    $pdo->query('SELECT 1');

    return [
        'status' => 'ok',
        'message' => 'เชื่อมต่อ PHP API และ MariaDB สำเร็จ',
        'activeHistoryDays' => (int)($config['active_history_days'] ?? 45),
    ];
}

function login_user(PDO $pdo, array $request, array $config): array
{
    $username = normalize_username($request['username'] ?? '');
    $password = (string)($request['password'] ?? '');

    if ($username === '' || $password === '') {
        return ['status' => 'error', 'message' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน'];
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash, name FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        return ['status' => 'error', 'message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'];
    }

    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $update->execute([$hash, $user['id']]);
    }

    cleanup_expired_sessions($pdo);
    $token = create_session($pdo, (int)$user['id'], (int)($config['session_ttl_days'] ?? 14));

    return [
        'status' => 'ok',
        'user' => [
            'username' => $user['username'],
            'name' => $user['name'],
            'token' => $token,
        ],
    ];
}

function get_user_data(PDO $pdo, array $request, array $config): array
{
    $user = require_user($pdo, $request);
    $days = (int)($config['active_history_days'] ?? 45);

    $sql = "
        SELECT id, digit_number, DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS timestamp
        FROM records
        WHERE user_id = ? AND deleted_at IS NULL
    ";
    $params = [(int)$user['id']];

    if ($days > 0) {
        $cutoff = (new DateTimeImmutable('now'))->modify("-{$days} days")->format('Y-m-d H:i:s');
        $sql .= ' AND created_at >= ?';
        $params[] = $cutoff;
    }

    $sql .= ' ORDER BY created_at DESC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = array_map(static function (array $row): array {
        return [
            'id' => (int)$row['id'],
            'digitNumber' => $row['digit_number'],
            'timestamp' => $row['timestamp'],
        ];
    }, $stmt->fetchAll());

    return ['status' => 'ok', 'data' => $rows];
}

function add_digit_number(PDO $pdo, array $request): array
{
    $user = require_user($pdo, $request);
    $digit = normalize_digit($request['digitNumber'] ?? '');

    if ($digit === null) {
        return ['status' => 'error', 'message' => 'ข้อมูลต้องเป็นตัวเลข 10 หลักเท่านั้น'];
    }

    $stmt = $pdo->prepare('INSERT INTO records (user_id, digit_number, created_at) VALUES (?, ?, NOW())');
    $stmt->execute([(int)$user['id'], $digit]);

    return [
        'status' => 'ok',
        'message' => 'บันทึกข้อมูลเรียบร้อยแล้ว',
        'record' => [
            'id' => (int)$pdo->lastInsertId(),
            'digitNumber' => $digit,
            'timestamp' => date('Y-m-d H:i:s'),
        ],
    ];
}

function update_user_profile(PDO $pdo, array $request): array
{
    $user = require_user($pdo, $request);
    $newUsername = normalize_username($request['newUsername'] ?? '');
    $newPassword = (string)($request['newPassword'] ?? '');
    $newName = trim((string)($request['newName'] ?? ''));

    if ($newUsername === '' || $newName === '') {
        return ['status' => 'error', 'message' => 'กรุณากรอกชื่อผู้ใช้และชื่อแสดงผลให้ครบถ้วน'];
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
    $stmt->execute([$newUsername, (int)$user['id']]);
    if ($stmt->fetch()) {
        return ['status' => 'error', 'message' => 'ชื่อผู้ใช้งานใหม่นี้มีผู้ใช้รายอื่นใช้แล้ว'];
    }

    if ($newPassword !== '') {
        if (strlen($newPassword) < 4) {
            return ['status' => 'error', 'message' => 'รหัสผ่านใหม่ควรมีอย่างน้อย 4 ตัวอักษร'];
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $update = $pdo->prepare('UPDATE users SET username = ?, password_hash = ?, name = ? WHERE id = ?');
        $update->execute([$newUsername, $hash, $newName, (int)$user['id']]);
    } else {
        $update = $pdo->prepare('UPDATE users SET username = ?, name = ? WHERE id = ?');
        $update->execute([$newUsername, $newName, (int)$user['id']]);
    }

    return [
        'status' => 'ok',
        'message' => 'ปรับปรุงข้อมูลส่วนตัวเรียบร้อยแล้ว',
        'user' => [
            'username' => $newUsername,
            'name' => $newName,
        ],
    ];
}

function delete_digit_number(PDO $pdo, array $request): array
{
    $user = require_user($pdo, $request);
    $recordId = (int)($request['recordId'] ?? 0);

    if ($recordId > 0) {
        $stmt = $pdo->prepare('UPDATE records SET deleted_at = NOW() WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
        $stmt->execute([$recordId, (int)$user['id']]);

        if ($stmt->rowCount() > 0) {
            return ['status' => 'ok', 'message' => 'ลบข้อมูลจากรายการใช้งานเรียบร้อยแล้ว'];
        }

        return ['status' => 'error', 'message' => 'ไม่พบรายการข้อมูลที่ต้องการลบในระบบ'];
    }

    $digit = normalize_digit($request['digitNumber'] ?? '');
    if ($digit === null) {
        return ['status' => 'error', 'message' => 'ไม่พบหมายเลขที่ต้องการลบ'];
    }

    $timestamp = normalize_timestamp($request['timestamp'] ?? '');
    $params = [(int)$user['id'], $digit];
    $timeClause = '';

    if ($timestamp !== null) {
        $timeClause = ' AND ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) <= 10';
        $params[] = $timestamp;
    }

    $sql = "
        UPDATE records
        SET deleted_at = NOW()
        WHERE user_id = ? AND digit_number = ? AND deleted_at IS NULL {$timeClause}
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() > 0) {
        return ['status' => 'ok', 'message' => 'ลบข้อมูลจากรายการใช้งานเรียบร้อยแล้ว'];
    }

    return ['status' => 'error', 'message' => 'ไม่พบรายการข้อมูลที่ต้องการลบในระบบ'];
}

function cleanup_expired_records(PDO $pdo, array $request, array $config): array
{
    $secret = (string)($request['secret'] ?? '');
    $expected = (string)($config['cleanup_secret'] ?? '');

    if ($expected === '' || !hash_equals($expected, $secret)) {
        return ['status' => 'error', 'message' => 'ไม่มีสิทธิ์เรียกคำสั่งล้างข้อมูล'];
    }

    $days = max(1, (int)($config['active_history_days'] ?? 45));
    $cutoff = (new DateTimeImmutable('now'))->modify("-{$days} days")->format('Y-m-d H:i:s');
    $archive = !empty($config['archive_on_cleanup']);

    $pdo->beginTransaction();
    try {
        $archived = 0;

        if ($archive) {
            $insert = $pdo->prepare("
                INSERT IGNORE INTO records_archive
                    (record_id, user_id, username, digit_number, created_at, deleted_at, archived_at)
                SELECT
                    r.id, r.user_id, u.username, r.digit_number, r.created_at, r.deleted_at, NOW()
                FROM records r
                INNER JOIN users u ON u.id = r.user_id
                WHERE r.created_at < ? OR r.deleted_at IS NOT NULL
            ");
            $insert->execute([$cutoff]);
            $archived = $insert->rowCount();
        }

        $delete = $pdo->prepare('DELETE FROM records WHERE created_at < ? OR deleted_at IS NOT NULL');
        $delete->execute([$cutoff]);
        $deleted = $delete->rowCount();

        $pdo->commit();

        return [
            'status' => 'ok',
            'message' => 'ล้างข้อมูลเก่าจากรายการใช้งานเรียบร้อยแล้ว',
            'archived' => $archived,
            'deletedFromActive' => $deleted,
            'cutoff' => $cutoff,
        ];
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function require_user(PDO $pdo, array $request): array
{
    $token = trim((string)($request['token'] ?? ''));

    if ($token === '') {
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+(.+)/i', $authorization, $matches)) {
            $token = trim($matches[1]);
        }
    }

    if ($token === '') {
        throw new ApiError('Session หมดอายุ กรุณาเข้าสู่ระบบใหม่', 401);
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.name
        FROM user_sessions s
        INNER JOIN users u ON u.id = s.user_id
        WHERE s.token_hash = ? AND s.expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute([$tokenHash]);
    $user = $stmt->fetch();

    if (!$user) {
        throw new ApiError('Session หมดอายุ กรุณาเข้าสู่ระบบใหม่', 401);
    }

    $update = $pdo->prepare('UPDATE user_sessions SET last_seen_at = NOW() WHERE token_hash = ?');
    $update->execute([$tokenHash]);

    return $user;
}

function create_session(PDO $pdo, int $userId, int $ttlDays): string
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = (new DateTimeImmutable('now'))->modify('+' . max(1, $ttlDays) . ' days')->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare('INSERT INTO user_sessions (user_id, token_hash, expires_at, created_at, last_seen_at) VALUES (?, ?, ?, NOW(), NOW())');
    $stmt->execute([$userId, $tokenHash, $expiresAt]);

    return $token;
}

function cleanup_expired_sessions(PDO $pdo): void
{
    $pdo->exec('DELETE FROM user_sessions WHERE expires_at <= NOW()');
}

function normalize_username($value): string
{
    return strtolower(trim((string)$value));
}

function normalize_digit($value): ?string
{
    $digit = preg_replace('/\D+/', '', (string)$value);
    if (strlen($digit) === 9) {
        $digit = '0' . $digit;
    }

    return preg_match('/^\d{10}$/', $digit) ? $digit : null;
}

function normalize_timestamp($value): ?string
{
    $raw = trim((string)$value);
    if ($raw === '') {
        return null;
    }

    $time = strtotime($raw);
    if ($time === false) {
        return null;
    }

    return date('Y-m-d H:i:s', $time);
}
