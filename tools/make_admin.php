<?php
declare(strict_types=1);

/**
 * Print the SQL that creates the first administrator on a fresh database.
 *
 * Usage: php tools/make_admin.php "Full Name" "email@example.com" "a-strong-password"
 *
 * Paste the output into phpMyAdmin on the host (SQL tab). The password is hashed
 * with password_hash() here, so the plain text never reaches the database and this
 * script never connects to a remote server.
 */

if ($argc < 4) {
    fwrite(STDERR, "Usage: php tools/make_admin.php \"Full Name\" \"email@example.com\" \"password\"\n");
    exit(1);
}

[$self, $name, $email, $password] = $argv;

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "That does not look like an email address.\n");
    exit(1);
}
if (strlen($password) < 12) {
    fwrite(STDERR, "Use at least 12 characters — this becomes the site administrator.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'admin';

$quote = static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'";

echo "-- Create the first administrator on the staging database.\n";
echo "-- Run this once, in phpMyAdmin -> SQL. Then change the password in Settings.\n\n";
echo "INSERT INTO users (name, slug, email, password_hash, role)\n";
echo "SELECT {$quote($name)}, {$quote($slug)}, {$quote($email)}, {$quote($hash)}, 'admin'\n";
echo "FROM (SELECT 1) AS t\n";
echo "WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = {$quote($email)});\n\n";
echo "-- expect: 1 row inserted\n";
