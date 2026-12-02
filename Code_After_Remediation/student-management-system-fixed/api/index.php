<?php
/* API authorization and input-handling remediation for the reported findings. */
ini_set('display_errors', '0');
error_reporting(E_ALL);
require __DIR__ . '/db.php';
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true, 'samesite' => 'Lax',
]);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function out($data, int $code = 200): never { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): never { out(['error' => $msg], $code); }
function body(): array { $d = json_decode(file_get_contents('php://input'), true); return is_array($d) ? $d : []; }

// Never authorize a client-stored role or self-declared bearer JWT.
function me(): ?array {
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user) || !in_array($user['role'] ?? '', ['student', 'admin'], true)
        || !is_string($user['id'] ?? null) || $user['id'] === '') return null;
    return ['role' => $user['role'], 'id' => $user['id']];
}
function isAdmin(): bool { return (me()['role'] ?? '') === 'admin'; }
function requireLogin(): void { if (!me()) fail('Please log in first.', 401); }
function requireAdmin(): void { requireLogin(); if (!isAdmin()) fail('Admin access required.', 403); }
function requireSelfOrAdmin(string $studentId): void {
    requireLogin();
    $user = me();
    if ($user['role'] !== 'admin' && ($user['role'] !== 'student' || $user['id'] !== $studentId))
        fail('Access denied.', 403);
}
function logActivity(string $text): void { db()->query("INSERT INTO activity (`text`) VALUES ('" . db()->real_escape_string($text) . "')"); }
function ago(int $m): string { if ($m<1) return 'Just now'; if ($m<60) return "$m min ago"; if ($m<1440) return intdiv($m,60).' hours ago'; if ($m<2880) return 'Yesterday'; return intdiv($m,1440).' days ago'; }

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$pos = strpos($uri, 'index.php');
$path = $pos !== false ? substr($uri, $pos + 9) : '';
$parts = array_values(array_filter(explode('/', $path), 'strlen'));
$method = $_SERVER['REQUEST_METHOD'];

/* ================= AUTH ================= */
function authRoutes(string $method, array $p): void {
    $action = $p[1] ?? '';

    if ($method === 'GET' && $action === 'me') { requireLogin(); out(me()); }

    if ($method === 'POST' && $action === 'student' && ($p[2] ?? '') === 'login') {
        $d = body();
        $ident = trim((string)($d['identifier'] ?? ''));
        $pass  = (string)($d['password'] ?? '');
        $s = rows('SELECT * FROM students WHERE id=? OR email=? LIMIT 1', 'ss', [$ident, $ident])[0] ?? null;
        if (!$s || !password_verify($pass, $s['password_hash']) || $s['status'] !== 'Active')
            fail('Invalid credentials.', 401);
        session_regenerate_id(true);
        $_SESSION['user'] = ['role' => 'student', 'id' => $s['id']];
        unset($s['password_hash']);
        out($s);
    }

    if ($method === 'POST' && $action === 'admin' && ($p[2] ?? '') === 'login') {
        $d = body();
        $u = trim((string)($d['username'] ?? '')); $pass = (string)($d['password'] ?? '');
        $a = rows('SELECT * FROM admins WHERE username=? LIMIT 1', 's', [$u])[0] ?? null;
        if (!$a || !password_verify($pass, $a['password_hash'])) fail('Invalid credentials.', 401);
        session_regenerate_id(true);
        $_SESSION['user'] = ['role' => 'admin', 'id' => 'admin'];
        out(['id' => 'admin', 'username' => $a['username']]);
    }

    if ($method === 'POST' && $action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $params['path'],
                'domain' => $params['domain'], 'secure' => $params['secure'],
                'httponly' => $params['httponly'], 'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        out(['success' => true]);
    }
    fail('Not found', 404);
}

/* ================= STUDENTS ================= */
// Return the original profile fields without leaking password hashes.
// Older project SQL dumps do not have a `photo` column, while a database
// initialized by api/setup.php does. Support both existing schemas so that
// the student dashboard/profile continue to work without a destructive import.
const STUDENT_COLUMNS = 'id,name,email,phone,address,department,level,enrolled,status';
function studentSelectColumns(): string {
    static $hasPhoto = null;
    if ($hasPhoto === null) {
        $result = db()->query("SHOW COLUMNS FROM students LIKE 'photo'");
        $hasPhoto = $result->num_rows > 0;
        $result->free();
    }
    return STUDENT_COLUMNS . ($hasPhoto ? ',photo' : ',NULL AS photo');
}
function getStudentRow(string $id): ?array {
    return rows('SELECT '.studentSelectColumns().' FROM students WHERE id=?', 's', [$id])[0] ?? null;
}
const GRADE_SQL = 'SELECT g.id, g.student_id AS studentId, c.name AS subject, c.code, c.credits, c.semester, g.grade
                   FROM grades g JOIN courses c ON c.code = g.course_code';

function studentRoutes(string $method, ?string $id, ?string $sub): void {
    if ($id === null) {
        requireAdmin();
        if ($method === 'GET') {
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q === '') out(rows('SELECT '.studentSelectColumns().' FROM students'));
            $like = '%'.$q.'%';
            out(rows('SELECT '.studentSelectColumns().' FROM students WHERE name LIKE ? OR email LIKE ?', 'ss', [$like, $like]));
        }
        if ($method === 'POST') {
            $d = body();
            $newId = trim($d['id'] ?? '') ?: ('STU' . rand(100, 999));
            $pw = (string)($d['password'] ?? '');
            if (strlen($pw) < 10) fail('Initial password must be at least 10 characters.');
            run('INSERT INTO students (id,name,email,phone,address,department,level,enrolled,status,password_hash) VALUES (?,?,?,?,?,?,?,?,?,?)',
                'ssssssssss', [$newId, $d['name'] ?? '', $d['email'] ?? '', $d['phone'] ?? '', $d['address'] ?? '',
                    $d['department'] ?? '', $d['level'] ?? '', (string)($d['enrolled'] ?? date('Y')), $d['status'] ?? 'Active', password_hash($pw, PASSWORD_DEFAULT)]);
            logActivity("New student $newId added");
            out(getStudentRow($newId), 201);
        }
        fail('Method not allowed', 405);
    }

    if ($sub === 'grades') {
        requireSelfOrAdmin($id);
        out(rows(GRADE_SQL . ' WHERE g.student_id=? ORDER BY c.semester, c.code', 's', [$id]));
    }

    requireSelfOrAdmin($id);
    if ($method === 'GET') { $row = getStudentRow($id); if (!$row) fail('Not found', 404); out($row); }

    if ($method === 'PUT') {
        $d = body();
        $cols = isAdmin() ? ['name','email','phone','address','department','level','enrolled','status'] : ['name','email','phone','address'];
        $sets = []; $vals = [];
        foreach ($cols as $c) if (array_key_exists($c, $d)) { $sets[] = "$c=?"; $vals[] = (string)$d[$c]; }
        if (isAdmin() && isset($d['password']) && $d['password'] !== '') {
            if (strlen((string)$d['password']) < 10) fail('Password must be at least 10 characters.');
            $sets[] = 'password_hash=?'; $vals[] = password_hash((string)$d['password'], PASSWORD_DEFAULT);
        }
        if (!$sets) fail('Nothing to update.');
        $vals[] = $id;
        run('UPDATE students SET ' . implode(',', $sets) . ' WHERE id=?', str_repeat('s', count($vals)), $vals);
        logActivity("Student $id updated");
        out(getStudentRow($id));
    }
    if ($method === 'DELETE') {
        requireAdmin();
        run('DELETE FROM students WHERE id=?', 's', [$id]);
        logActivity("Student $id deleted");
        out(['deleted' => $id]);
    }
    fail('Method not allowed', 405);
}

/* ================= GRADES ================= */
function resolveCourseCode(array $d): string {
    $code = trim($d['code'] ?? '');
    if ($code === '' && !empty($d['subject'])) $code = rows('SELECT code FROM courses WHERE name=?', 's', [$d['subject']])[0]['code'] ?? '';
    return $code;
}
function getGradeRow(int $id): ?array { return rows(GRADE_SQL . ' WHERE g.id=?', 'i', [$id])[0] ?? null; }

function gradeRoutes(string $method, ?string $id): void {
    requireAdmin();
    if ($id === null) {
        if ($method === 'GET') out(rows(GRADE_SQL . ' ORDER BY g.student_id, c.code'));
        if ($method === 'POST') {
            $d = body();
            $sid = $d['studentId'] ?? $d['student_id'] ?? ''; $code = resolveCourseCode($d);
            if ($sid === '' || $code === '') fail('Student and course are required.');
            if (!is_numeric($d['grade'] ?? null) || $d['grade'] < 0 || $d['grade'] > 100)
                fail('Grade must be between 0 and 100.');
            run('INSERT INTO grades (student_id, course_code, grade) VALUES (?,?,?)', 'ssd', [$sid, $code, (float)($d['grade'] ?? 0)]);
            out(getGradeRow(db()->insert_id), 201);
        }
        fail('Method not allowed', 405);
    }
    $gid = (int)$id;
    if ($method === 'PUT') {
        $d = body(); $sets = []; $types=''; $vals=[];
        if (isset($d['grade'])) {
            if (!is_numeric($d['grade']) || $d['grade'] < 0 || $d['grade'] > 100)
                fail('Grade must be between 0 and 100.');
            $sets[]='grade=?'; $types.='d'; $vals[]=(float)$d['grade'];
        }
        $code = resolveCourseCode($d); if ($code!=='') { $sets[]='course_code=?'; $types.='s'; $vals[]=$code; }
        if (!$sets) fail('Nothing to update.');
        $types.='i'; $vals[]=$gid;
        run('UPDATE grades SET '.implode(',', $sets).' WHERE id=?', $types, $vals);
        out(getGradeRow($gid));
    }
    if ($method === 'DELETE') { run('DELETE FROM grades WHERE id=?', 'i', [$gid]); out(['deleted'=>$gid]); }
    fail('Method not allowed', 405);
}

/* ================= ROUTER ================= */
try {
    $resource = $parts[0] ?? ''; $id = $parts[1] ?? null; $sub = $parts[2] ?? null;
    switch ($resource) {
        case 'auth': authRoutes($method, $parts); break;
        case 'students': studentRoutes($method, $id, $sub); break;
        case 'grades': gradeRoutes($method, $id); break;
        case 'courses': requireLogin(); out(rows('SELECT code AS id, code, name, credits, instructor, semester FROM courses ORDER BY code'));
        case 'schedule': requireLogin(); out(rows("SELECT id, `day`, `time`, course, room FROM schedule ORDER BY FIELD(`day`,'Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday'), `time`"));
        case 'announcements':
            requireLogin();
            if ($method === 'POST') {
                requireAdmin();
                $d = body();
                run('INSERT INTO announcements (tag,`date`,title,body) VALUES (?,CURDATE(),?,?)', 'sss', [$d['tag'] ?? 'General', $d['title'] ?? '', $d['body'] ?? '']);
                logActivity('Announcement posted');
                out(['success' => true], 201);
            }
            out(rows("SELECT id, tag, DATE_FORMAT(`date`,'%b %e, %Y') AS `date`, title, body FROM announcements ORDER BY `date` DESC, id DESC"));
        case 'activity': requireAdmin(); $l = rows('SELECT id,`text`,TIMESTAMPDIFF(MINUTE,created_at,NOW()) AS mins FROM activity ORDER BY created_at DESC, id DESC LIMIT 10'); out(array_map(fn($r)=>['id'=>$r['id'],'text'=>$r['text'],'time'=>ago((int)$r['mins'])], $l));
        default: fail('Not found', 404);
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    fail('Internal server error.', 500);
}
