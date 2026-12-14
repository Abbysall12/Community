<?php
declare(strict_types=1);

// Application database account (least privilege from database/privileges.sql).
// Run database/privileges.sql in phpMyAdmin/MySQL, or switch back to root if needed.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'community_resource_sharing';
const DB_USER = 'crs_app';
const DB_PASS = 'CrsApp!2026#Secure';

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
