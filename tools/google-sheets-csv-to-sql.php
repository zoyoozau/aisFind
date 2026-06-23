<?php

declare(strict_types=1);

$options = getopt('', ['users:', 'data:', 'out:']);

if (empty($options['users']) || empty($options['data']) || empty($options['out'])) {
    fwrite(STDERR, "Usage: php tools/google-sheets-csv-to-sql.php --users=Users.csv --data=Data.csv --out=import-from-google.sql\n");
    exit(1);
}

$usersPath = (string)$options['users'];
$dataPath = (string)$options['data'];
$outPath = (string)$options['out'];

$users = read_csv_assoc($usersPath);
$records = read_csv_assoc($dataPath);

$knownUsers = [];
$sql = [];
$sql[] = '-- Generated from Google Sheet CSV exports.';
$sql[] = '-- Import database/schema.sql before running this file.';
$sql[] = 'START TRANSACTION;';

foreach ($users as $row) {
    $username = normalize_username($row['username'] ?? '');
    $password = trim((string)($row['password'] ?? ''));
    $name = trim((string)($row['name'] ?? ''));
    $createdAt = normalize_datetime($row['createdAt'] ?? '') ?? date('Y-m-d H:i:s');

    if ($username === '' || $password === '' || $name === '') {
        continue;
    }

    $knownUsers[$username] = true;
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $sql[] = sprintf(
        "INSERT INTO users (username, password_hash, name, created_at) VALUES (%s, %s, %s, %s) " .
        "ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), name = VALUES(name);",
        sql_quote($username),
        sql_quote($hash),
        sql_quote($name),
        sql_quote($createdAt)
    );
}

foreach ($records as $row) {
    $username = normalize_username($row['username'] ?? '');
    $digit = normalize_digit($row['digitNumber'] ?? '');
    $timestamp = normalize_datetime($row['timestamp'] ?? '') ?? date('Y-m-d H:i:s');

    if ($username === '' || $digit === null) {
        continue;
    }

    if (!isset($knownUsers[$username])) {
        $sql[] = '-- Skipped record for missing user: ' . $username . ' / ' . $digit;
        continue;
    }

    $sql[] = sprintf(
        "INSERT INTO records (user_id, digit_number, created_at) " .
        "SELECT id, %s, %s FROM users WHERE username = %s LIMIT 1;",
        sql_quote($digit),
        sql_quote($timestamp),
        sql_quote($username)
    );
}

$sql[] = 'COMMIT;';
$sql[] = '';

file_put_contents($outPath, implode(PHP_EOL, $sql));
echo "Created {$outPath}\n";

function read_csv_assoc(string $path): array
{
    if (!is_file($path)) {
        fwrite(STDERR, "File not found: {$path}\n");
        exit(1);
    }

    $handle = fopen($path, 'rb');
    if (!$handle) {
        fwrite(STDERR, "Cannot open file: {$path}\n");
        exit(1);
    }

    $headers = fgetcsv($handle, 0, ',', '"', '');
    if (!$headers) {
        fclose($handle);
        return [];
    }

    $headers = array_map(static function ($header): string {
        return trim((string)$header);
    }, $headers);
    $rows = [];

    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        $item = [];
        foreach ($headers as $index => $header) {
            $item[$header] = $row[$index] ?? '';
        }
        $rows[] = $item;
    }

    fclose($handle);
    return $rows;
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

function normalize_datetime($value): ?string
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

function sql_quote(string $value): string
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $value) . "'";
}
