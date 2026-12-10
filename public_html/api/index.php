<?php
declare(strict_types=1);

/*
 * Dakrish Solutions - PHP API for cPanel shared hosting.
 * Port of server/index.ts (Express). Same URLs, same JSON, so the React
 * frontend works unchanged.
 */

const ADMIN_COOKIE = 'dakrish_admin';
const RATE_WINDOW_SECONDS = 600;
const RATE_MAX = 5;

$configFile = __DIR__ . '/../../dakrish-config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Server config file is missing.']);
    exit;
}
$cfg = require $configFile;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_out(int $code, $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean($value, int $max = 5000): string
{
    return mb_substr(trim((string)($value ?? '')), 0, $max);
}

function body_json(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 65536);
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : [];
}

function db(): PDO
{
    global $cfg;
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost') . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function iso(?string $value): ?string
{
    if (!$value) return null;
    return (new DateTime($value, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.000\Z');
}

function slugify(string $value): string
{
    $v = strtolower(trim($value));
    $v = preg_replace('/[^a-z0-9]+/', '-', $v);
    return substr(trim((string)$v, '-'), 0, 150);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function rate_limited(): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $db = db();
    $db->prepare('DELETE FROM submission_log WHERE created_at < (NOW() - INTERVAL ' . RATE_WINDOW_SECONDS . ' SECOND)')->execute();
    $db->prepare('INSERT INTO submission_log (ip) VALUES (?)')->execute([$ip]);
    $stmt = $db->prepare('SELECT COUNT(*) FROM submission_log WHERE ip = ?');
    $stmt->execute([$ip]);
    return (int)$stmt->fetchColumn() > RATE_MAX;
}

function admin_signature(): string
{
    global $cfg;
    $password = (string)($cfg['admin_password'] ?? '');
    if ($password === '') return '';
    $secret = (string)(($cfg['jwt_secret'] ?? '') ?: $password);
    return hash_hmac('sha256', 'dakrish-admin:' . $password, $secret);
}

function is_admin(): bool
{
    $actual = (string)($_COOKIE[ADMIN_COOKIE] ?? '');
    $expected = admin_signature();
    return $expected !== '' && hash_equals($expected, $actual);
}

function require_admin(): void
{
    if (!is_admin()) json_out(401, ['error' => 'Admin sign-in required.']);
}

function job_from_row(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'slug' => $row['slug'],
        'title' => $row['title'],
        'location' => $row['location'],
        'employmentType' => $row['employment_type'],
        'summary' => $row['summary'],
        'description' => $row['description'],
        'requirements' => $row['requirements'],
        'isActive' => (bool)$row['is_active'],
        'createdAt' => iso($row['created_at']),
        'updatedAt' => iso($row['updated_at']),
    ];
}

function application_from_row(array $row): array
{
    $answers = [];
    if (!empty($row['answers_json'])) {
        $decoded = json_decode($row['answers_json'], true);
        if (is_array($decoded)) $answers = $decoded;
    }
    return [
        'id' => (int)$row['id'],
        'jobId' => $row['job_id'] !== null ? (int)$row['job_id'] : null,
        'jobTitle' => $row['job_title'],
        'fullName' => $row['full_name'],
        'email' => $row['email'],
        'phone' => $row['phone'],
        'linkedinUrl' => $row['linkedin_url'],
        'resumeUrl' => $row['resume_url'],
        'resumeName' => $row['resume_name'],
        'coverNote' => $row['cover_note'],
        'answers' => (object)$answers,
        'status' => $row['status'],
        'createdAt' => iso($row['created_at']),
    ];
}

function header_safe(string $v): string
{
    return trim(str_replace(["\r", "\n"], ' ', $v));
}

/** Sends mail with optional single attachment using PHP mail(). */
function send_mail(string $to, string $subject, string $text, string $replyTo = '', ?array $attachment = null): bool
{
    global $cfg;
    $from = header_safe((string)($cfg['mail_from'] ?? 'contact@dakrishsolutions.com'));
    $subjectEnc = '=?UTF-8?B?' . base64_encode(header_safe($subject)) . '?=';
    $headers = ['From: Dakrish Solutions <' . $from . '>', 'MIME-Version: 1.0'];
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . header_safe($replyTo);
    }

    if ($attachment) {
        $boundary = 'dk_' . bin2hex(random_bytes(12));
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $attachment['filename']);
        $body = "--$boundary\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text)) . "\r\n"
            . "--$boundary\r\n"
            . 'Content-Type: ' . $attachment['type'] . '; name="' . $name . "\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; filename="' . $name . "\"\r\n\r\n"
            . chunk_split(base64_encode($attachment['content'])) . "\r\n"
            . "--$boundary--";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text));
    }
    return mail($to, $subjectEnc, $body, implode("\r\n", $headers), '-f' . $from);
}

// ---------------------------------------------------------------- routing
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/api#', '', $path);
$path = '/' . trim($path, '/');
$seg = explode('/', trim($path, '/'));

try {
    // GET /health
    if ($path === '/health' && $method === 'GET') {
        json_out(200, ['status' => 'ok']);
    }

    // ---- admin auth
    if ($path === '/admin/login' && $method === 'POST') {
        $password = (string)($cfg['admin_password'] ?? '');
        $provided = clean(body_json()['password'] ?? '', 300);
        if ($password === '' || !hash_equals($password, $provided)) {
            json_out(401, ['error' => 'Incorrect password.']);
        }
        setcookie(ADMIN_COOKIE, admin_signature(), [
            'expires' => time() + 28800,
            'path' => '/',
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        json_out(200, ['ok' => true]);
    }

    if ($path === '/admin/logout' && $method === 'POST') {
        setcookie(ADMIN_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        json_out(200, ['ok' => true]);
    }

    if ($path === '/admin/session' && $method === 'GET') {
        json_out(200, ['authenticated' => is_admin()]);
    }

    // ---- public jobs
    if ($path === '/jobs' && $method === 'GET') {
        $rows = db()->query('SELECT * FROM jobs WHERE is_active = 1 ORDER BY updated_at DESC')->fetchAll();
        json_out(200, array_map('job_from_row', $rows));
    }

    if (count($seg) === 2 && $seg[0] === 'jobs' && $method === 'GET') {
        $stmt = db()->prepare('SELECT * FROM jobs WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$seg[1]]);
        $row = $stmt->fetch();
        if (!$row) json_out(404, ['error' => 'Job not found.']);
        json_out(200, job_from_row($row));
    }

    // ---- applications (multipart with resume)
    if ($path === '/applications' && $method === 'POST') {
        if (rate_limited()) json_out(429, ['error' => 'Too many submissions. Please try again later.']);

        $isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') === 0;
        $body = $isMultipart ? $_POST : body_json();

        $file = null;
        if ($isMultipart && isset($_FILES['resume']) && $_FILES['resume']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['resume'];
            if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 5 * 1024 * 1024) {
                json_out(400, ['error' => 'Resume file must be 5 MB or smaller.']);
            }
            if ($f['error'] !== UPLOAD_ERR_OK) json_out(400, ['error' => 'Could not read the application.']);
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $allowedMime = [
                'application/pdf' => ['pdf'],
                'application/msword' => ['doc'],
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
                'application/zip' => ['docx'], // some servers detect docx as zip
                'application/octet-stream' => ['doc'],
            ];
            if (!isset($allowedMime[$mime]) || !in_array($ext, $allowedMime[$mime], true)) {
                json_out(400, ['error' => 'Please upload a PDF, DOC, or DOCX resume.']);
            }
            $sendMime = $ext === 'pdf' ? 'application/pdf' : ($ext === 'doc' ? 'application/msword' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $file = ['tmp' => $f['tmp_name'], 'filename' => mb_substr($f['name'], 0, 255), 'type' => $sendMime, 'ext' => $ext];
        }

        $fullName = clean($body['fullName'] ?? '', 160);
        $email = clean($body['email'] ?? '', 320);
        $phone = clean($body['phone'] ?? '', 60);
        $linkedinUrl = clean(($body['linkedinUrl'] ?? '') ?: ($body['linkedin'] ?? ''), 500);
        $resumeUrl = clean($body['resumeUrl'] ?? '', 500);
        $resumeName = clean($file['filename'] ?? ($body['resumeName'] ?? ''), 255);
        $coverNote = clean($body['coverNote'] ?? '', 5000);
        $slug = clean($body['jobSlug'] ?? '', 160);

        $answers = [];
        $rawAnswers = $body['answers'] ?? [];
        if (is_string($rawAnswers)) {
            $decoded = json_decode($rawAnswers, true);
            $answers = is_array($decoded) ? $decoded : [];
        } elseif (is_array($rawAnswers)) {
            $answers = $rawAnswers;
        }

        if ($fullName === '' || $email === '' || $slug === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_out(400, ['error' => 'Name, valid email, and role are required.']);
        }

        $db = db();
        $stmt = $db->prepare('SELECT id, title FROM jobs WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $job = $stmt->fetch();
        if (!$job) json_out(404, ['error' => 'That role is no longer available.']);

        $answersJson = mb_substr(json_encode((object)$answers, JSON_UNESCAPED_UNICODE) ?: '{}', 0, 60000);
        $insert = $db->prepare('INSERT INTO job_applications (job_id, job_title, full_name, email, phone, linkedin_url, resume_url, resume_name, cover_note, answers_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$job['id'], $job['title'], $fullName, $email, $phone ?: null, $linkedinUrl ?: null, $resumeUrl ?: null, $resumeName ?: null, $coverNote ?: null, $answersJson]);
        $applicationId = (int)$db->lastInsertId();

        $attachment = null;
        if ($file) {
            $content = file_get_contents($file['tmp']);
            $attachment = ['filename' => $file['filename'], 'content' => $content, 'type' => $file['type']];
            // Keep a private copy outside public_html (id-prefixed) as a backup.
            try {
                $dir = $cfg['resume_dir'] ?? (dirname(__DIR__, 2) . '/dakrish-resumes');
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                file_put_contents($dir . '/' . $applicationId . '.' . $file['ext'], $content);
            } catch (Throwable $e) {
                error_log('Resume backup failed: ' . $e->getMessage());
            }
        }

        $text = implode("\n", [
            'Role: ' . $job['title'],
            'Name: ' . $fullName,
            'Email: ' . $email,
            'Phone: ' . ($phone ?: '-'),
            'LinkedIn: ' . ($linkedinUrl ?: '-'),
            'Resume: ' . ($resumeUrl ?: ($resumeName ?: '-')),
            '',
            $coverNote,
            '',
            'Application details:',
            json_encode((object)$answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        ]);
        // The application is already saved; a mail failure must not fail the applicant's request.
        $sent = send_mail($cfg['contact_to'] ?? 'contact@dakrishsolutions.com', 'New application: ' . $job['title'] . ' - ' . $fullName, $text, $email, $attachment);
        if (!$sent) error_log('Application email failed for application #' . $applicationId);

        json_out(201, ['ok' => true]);
    }

    // ---- contact form
    if ($path === '/contact' && $method === 'POST') {
        if (rate_limited()) json_out(429, ['error' => 'Too many submissions. Please try again later.']);
        $b = body_json();
        $name = clean($b['name'] ?? '', 200);
        $email = clean($b['email'] ?? '', 320);
        $phone = clean($b['phone'] ?? '', 60);
        $company = clean($b['company'] ?? '', 200);
        $message = clean($b['message'] ?? '', 10000);
        if ($name === '' || $email === '' || $message === '') json_out(400, ['error' => 'Name, email and message are required.']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(400, ['error' => 'Please provide a valid email address.']);
        $label = clean(($b['type'] ?? '') ?: ($b['service'] ?? ''), 200) ?: 'General enquiry';
        $ok = send_mail(
            $cfg['contact_to'] ?? 'contact@dakrishsolutions.com',
            'Website enquiry: ' . $label . ' - ' . $name . ($company !== '' ? " ($company)" : ''),
            implode("\n", ['Name: ' . $name, 'Email: ' . $email, 'Phone: ' . ($phone ?: '-'), 'Company: ' . ($company ?: '-'), 'Service / Type: ' . $label, '', 'Message:', $message]),
            $email
        );
        if (!$ok) json_out(500, ['error' => 'Could not send your enquiry right now. Please try again shortly.']);
        json_out(200, ['ok' => true]);
    }

    // ---- admin: jobs
    if ($path === '/admin/jobs' && $method === 'GET') {
        require_admin();
        $rows = db()->query('SELECT * FROM jobs ORDER BY updated_at DESC')->fetchAll();
        json_out(200, array_map('job_from_row', $rows));
    }

    if ($path === '/admin/jobs' && $method === 'POST') {
        require_admin();
        $b = body_json();
        $title = clean($b['title'] ?? '', 180);
        $slug = slugify(clean($b['slug'] ?? '', 160) ?: $title);
        $location = clean($b['location'] ?? '', 180);
        $type = clean($b['employmentType'] ?? '', 100) ?: 'Full-time';
        $summary = clean($b['summary'] ?? '', 500);
        $description = clean($b['description'] ?? '', 10000);
        $requirements = clean($b['requirements'] ?? '', 10000);
        if ($title === '' || $slug === '' || $location === '' || $summary === '' || $description === '') {
            json_out(400, ['error' => 'Title, location, summary, and description are required.']);
        }
        try {
            $stmt = db()->prepare('INSERT INTO jobs (slug, title, location, employment_type, summary, description, requirements) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$slug, $title, $location, $type, $summary, $description, $requirements]);
            json_out(201, ['id' => (int)db()->lastInsertId()]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) json_out(409, ['error' => 'A job with this slug already exists.']);
            throw $e;
        }
    }

    if (count($seg) === 3 && $seg[0] === 'admin' && $seg[1] === 'jobs' && $method === 'PUT') {
        require_admin();
        $id = (int)$seg[2];
        $b = body_json();
        $title = clean($b['title'] ?? '', 180);
        $slug = slugify(clean($b['slug'] ?? '', 160) ?: $title);
        $location = clean($b['location'] ?? '', 180);
        $type = clean($b['employmentType'] ?? '', 100) ?: 'Full-time';
        $summary = clean($b['summary'] ?? '', 500);
        $description = clean($b['description'] ?? '', 10000);
        $requirements = clean($b['requirements'] ?? '', 10000);
        $isActive = !empty($b['isActive']) ? 1 : 0;
        if ($id < 1 || $title === '' || $slug === '' || $location === '' || $summary === '' || $description === '') {
            json_out(400, ['error' => 'Title, location, summary, and description are required.']);
        }
        try {
            $stmt = db()->prepare('UPDATE jobs SET slug = ?, title = ?, location = ?, employment_type = ?, summary = ?, description = ?, requirements = ?, is_active = ? WHERE id = ?');
            $stmt->execute([$slug, $title, $location, $type, $summary, $description, $requirements, $isActive, $id]);
            json_out(200, ['ok' => true]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) json_out(409, ['error' => 'A job with this slug already exists.']);
            throw $e;
        }
    }

    if (count($seg) === 3 && $seg[0] === 'admin' && $seg[1] === 'jobs' && $method === 'DELETE') {
        require_admin();
        $stmt = db()->prepare('UPDATE jobs SET is_active = 0 WHERE id = ?');
        $stmt->execute([(int)$seg[2]]);
        json_out(200, ['ok' => true]);
    }

    // ---- admin: applications
    if ($path === '/admin/applications' && $method === 'GET') {
        require_admin();
        $rows = db()->query('SELECT * FROM job_applications ORDER BY created_at DESC')->fetchAll();
        json_out(200, array_map('application_from_row', $rows));
    }

    if (count($seg) === 3 && $seg[0] === 'admin' && $seg[1] === 'applications' && $method === 'PATCH') {
        require_admin();
        $status = body_json()['status'] ?? '';
        if (!in_array($status, ['new', 'reviewing', 'shortlisted', 'rejected', 'hired'], true)) $status = 'new';
        $stmt = db()->prepare('UPDATE job_applications SET status = ? WHERE id = ?');
        $stmt->execute([$status, (int)$seg[2]]);
        json_out(200, ['ok' => true]);
    }

    json_out(404, ['error' => 'Not found.']);
} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());
    json_out(500, ['error' => 'Something went wrong. Please try again.']);
}
