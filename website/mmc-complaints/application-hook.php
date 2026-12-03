<?php
// Account applications from the Trading page (public_html/submit-application.php).
//
// Keeps a private copy of the uploaded documents in this folder (applications/<REF>/)
// and logs the application in the MMC CRM. Staff open the documents from the CRM,
// which fetches them through public_html/complaints-file.php.
//
// This file is self-contained on purpose: submit-application.php has its own
// mmc_mail() function, so it must not load complaints-lib.php.
declare(strict_types=1);

if (!function_exists('mmc_crm_record_application')) {

    function mmc_crm_app_config(): array
    {
        static $cfg = null;
        if ($cfg === null) {
            $cfg = require __DIR__ . '/config.php';
        }
        return $cfg;
    }

    function mmc_crm_app_dir(string $name): string
    {
        $dir = __DIR__ . '/' . $name;
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    function mmc_crm_app_log(string $message): void
    {
        @file_put_contents(mmc_crm_app_dir('logs') . '/complaints-' . date('Y-m') . '.log', '[' . date('c') . "] $message\n", FILE_APPEND | LOCK_EX);
    }

    /** A file name that is safe to store and to pass around in URLs. */
    function mmc_crm_app_safe_name(int $index, string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $base), '.-_');
        $base = substr($base !== '' ? $base : 'document', 0, 100);
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        return sprintf('%02d-%s', $index + 1, $base) . ($ext !== '' ? ".$ext" : '');
    }

    /**
     * Store the documents and send the application to the CRM.
     * $attachments: [['name' => ..., 'mime' => ..., 'path' => tmp file, 'size' => bytes], ...]
     * Never throws. If the CRM can't be reached, the application waits in queue/ for retry-queue.php.
     */
    function mmc_crm_record_application(string $ref, string $name, string $email, string $phone, string $type,
                                        string $exchange, string $message, array $attachments): void
    {
        try {
            if (!preg_match('/^APP-\d{8}-\d{6}-[0-9A-F]{4}$/', $ref)) {
                mmc_crm_app_log("Application $ref not logged: unexpected reference format");
                return;
            }
            $folder = mmc_crm_app_dir('applications') . '/' . $ref;
            if (!is_dir($folder)) {
                @mkdir($folder, 0700, true);
            }
            $documents = [];
            foreach (array_values($attachments) as $i => $a) {
                $original = (string) ($a['name'] ?? 'document');
                $stored = mmc_crm_app_safe_name($i, $original);
                $ok = isset($a['path']) && is_file((string) $a['path']) && @copy((string) $a['path'], "$folder/$stored");
                if ($ok) {
                    @chmod("$folder/$stored", 0600);
                } else {
                    mmc_crm_app_log("Application $ref: could not store $original");
                }
                $documents[] = [
                    'name'   => mb_substr($original, 0, 200),
                    'stored' => $ok ? $stored : '',
                    'size'   => (int) ($a['size'] ?? 0),
                    'mime'   => (string) ($a['mime'] ?? ''),
                ];
            }

            $payload = [
                'reference'     => $ref,
                'submitted_at'  => date('c'),
                'client_name'   => mb_substr(trim($name), 0, 150),
                'email_address' => trim($email),
                'phone_number'  => mb_substr(trim($phone), 0, 40),
                'account_type'  => mb_substr(trim($type), 0, 60),
                'exchange'      => mb_substr(trim($exchange), 0, 30),
                'message'       => mb_substr(trim($message), 0, 5000),
                'documents'     => $documents,
            ];
            @file_put_contents("$folder/application.json", json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            @chmod("$folder/application.json", 0600);

            $cfg = mmc_crm_app_config();
            $url = $cfg['render_applications_url']
                ?? preg_replace('~/api/complaints/?$~', '/api/applications/', (string) $cfg['render_api_url']);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'X-API-Key: ' . $cfg['render_api_key'],
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => 20,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = $body === false ? 'Connection failed: ' . curl_error($ch) : "HTTP $status: " . substr((string) $body, 0, 300);
            curl_close($ch);
            $json = is_string($body) ? json_decode($body, true) : null;
            if (($status === 200 || $status === 201) && is_array($json) && !empty($json['ok'])) {
                mmc_crm_app_log("Application $ref sent to the CRM (" . count($documents) . ' documents stored)');
                return;
            }
            if ($status === 400) {
                mmc_crm_app_log("The CRM rejected application $ref: $error");
                return;
            }
            // Same format as complaints-lib.php's queue, so retry-queue.php resends it.
            $item = ['payload' => $payload, 'attempts' => 1, 'last_error' => $error, 'queued_at' => date('c'), 'url' => $url];
            $file = mmc_crm_app_dir('queue') . "/$ref.json";
            file_put_contents($file, json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            @chmod($file, 0600);
            mmc_crm_app_log("Application $ref QUEUED: $error");
        } catch (Throwable $e) {
            mmc_crm_app_log("Application $ref logging error: " . $e->getMessage());
        }
    }
}
