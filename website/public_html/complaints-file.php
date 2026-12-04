<?php
// Hands an account-application document to the MMC CRM (on Render).
// The documents live in the private folder mmc-complaints/applications/<REF>/,
// outside public_html. Only the CRM can ask for them, using the same API key
// the website uses to send cases to the CRM.
//
// POST JSON {"reference": "APP-…", "file": "01-id-copy.pdf"}  with header X-API-Key
// POST JSON {"reference": "APP-…", "action": "delete"}         removes the stored documents
declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function file_reply(int $status, string $error): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

$private = dirname(__DIR__) . '/mmc-complaints';
if (!is_file("$private/config.php")) {
    file_reply(500, 'not configured');
}
$cfg = require "$private/config.php";

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    file_reply(405, 'method not allowed');
}
$key = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
$expected = (string) ($cfg['render_api_key'] ?? '');
if ($expected === '' || strncmp($expected, 'PASTE-', 6) === 0 || !hash_equals($expected, $key)) {
    file_reply(401, 'unauthorised');
}

$data = json_decode((string) file_get_contents('php://input'), true);
$ref = is_array($data) ? (string) ($data['reference'] ?? '') : '';

// {"reference": "APP-…", "action": "delete"} removes the application's stored documents
// (used when an administrator deletes the application in the CRM).
if (is_array($data) && ($data['action'] ?? '') === 'delete') {
    if (!preg_match('/^APP-\d{8}-\d{6}-[0-9A-F]{4}$/', $ref)) {
        file_reply(400, 'invalid request');
    }
    $root = realpath("$private/applications");
    $folder = $root ? realpath("$root/$ref") : false;
    if ($folder !== false && is_dir($folder) && strpos($folder, $root . DIRECTORY_SEPARATOR) === 0) {
        foreach (scandir($folder) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_file("$folder/$entry")) {
                @unlink("$folder/$entry");
            }
        }
        @rmdir($folder);
        if (is_dir($folder)) {
            file_reply(500, 'could not delete');
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true]);
    exit;
}
$file = is_array($data) ? (string) ($data['file'] ?? '') : '';
if (!preg_match('/^APP-\d{8}-\d{6}-[0-9A-F]{4}$/', $ref) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,150}$/', $file)
    || $file === 'application.json') {
    file_reply(400, 'invalid request');
}

$root = realpath("$private/applications");
$path = $root ? realpath("$root/$ref/$file") : false;
if ($path === false || !is_file($path) || strpos($path, $root . DIRECTORY_SEPARATOR . $ref . DIRECTORY_SEPARATOR) !== 0) {
    file_reply(404, 'not found');
}

header('Content-Type: application/octet-stream');
header('Content-Length: ' . filesize($path));
readfile($path);
