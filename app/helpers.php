<?php
declare(strict_types=1);
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url, true, 303); exit; }
function flash(string $message): void { $_SESSION['flash'] = $message; }
function csrf(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function verify_csrf(): void {
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่');
    }
}
function post(string $name): string { return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : ''; }
function id_param(mixed $value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) throw new DomainException('หมายเลขรายการไม่ถูกต้อง');
    return $id;
}
function current_user(): ?array {
    return isset($_SESSION['user_id']) ? one('SELECT id, username, email, role FROM users WHERE id=?', [$_SESSION['user_id']]) : null;
}
function require_user(): array {
    $user = current_user();
    if (!$user) { flash('กรุณาเข้าสู่ระบบก่อน'); redirect('/?page=login'); }
    return $user;
}
function require_admin(): array {
    $user = require_user();
    if ($user['role'] !== 'admin') { http_response_code(403); exit('ไม่มีสิทธิ์เข้าถึง'); }
    return $user;
}
function cents(string $money): int {
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $money, $m)) throw new DomainException('ราคาไม่ถูกต้อง');
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
}
function decimal(int $value): string { return intdiv($value,100) . '.' . str_pad((string)($value%100),2,'0',STR_PAD_LEFT); }
function baht(mixed $value): string { return '฿' . number_format((float)$value, 2); }
function status_label(string $value): string {
    return ['Pending'=>'รอตรวจสอบ','Completed'=>'สำเร็จ','Cancelled'=>'ยกเลิก','Approved'=>'อนุมัติ','Rejected'=>'ไม่อนุมัติ','Available'=>'พร้อมขาย','Sold'=>'ขายแล้ว'][$value] ?? $value;
}
function badge(string $status): string { return '<span class="badge '.e(strtolower($status)).'">'.e(status_label($status)).'</span>'; }
function payment_ready(): bool {
    return match (config('payment_provider','stripe')) {
        'stripe' => stripe_ready(),
        'demo' => demo_payment_ready(),
        'manual' => manual_payment_ready(),
        default => false,
    };
}
function manual_payment_ready(): bool {
    return config('promptpay_id') !== '' && config('payee_name') !== '' &&
        preg_match('/^[a-zA-Z0-9_-]+\.(png|jpg|jpeg)$/', config('payment_qr')) &&
        is_file(dirname(__DIR__).'/storage/payment/'.config('payment_qr'));
}
function upload_image(string $field, string $folder): string {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new DomainException('กรุณาเลือกไฟล์รูปภาพ');
    if ($f['size'] > 5*1024*1024) throw new DomainException('รูปภาพต้องมีขนาดไม่เกิน 5 MB');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) throw new DomainException('รองรับ JPG, PNG และ WebP เท่านั้น');
    $info = getimagesize($f['tmp_name']);
    if (!$info || $info[0] > 6000 || $info[1] > 6000 || $info[0]*$info[1] > 16000000) throw new DomainException('ขนาดรูปภาพใหญ่เกินกำหนด');
    $image = @imagecreatefromstring(file_get_contents($f['tmp_name']));
    if (!$image) throw new DomainException('อ่านรูปภาพไม่ได้');
    $name = bin2hex(random_bytes(20)).'.png';
    $path = dirname(__DIR__).'/storage/'.$folder.'/'.$name;
    if (!imagepng($image, $path)) throw new RuntimeException('Cannot write image');
    imagedestroy($image);
    chmod($path, 0600);
    return $name;
}
function remove_upload(string $folder, string $name): void {
    if (preg_match('/^[a-f0-9]{40}\.png$/', $name)) @unlink(dirname(__DIR__).'/storage/'.$folder.'/'.$name);
}
function rate_limit(string $identity, int $limit): void {
    $bucket = hash('sha256',$identity);
    $r = one("INSERT INTO login_attempts(bucket) VALUES (?) ON CONFLICT(bucket) DO UPDATE SET attempts=CASE WHEN login_attempts.window_start < now()-interval '15 minutes' THEN 1 ELSE login_attempts.attempts+1 END, window_start=CASE WHEN login_attempts.window_start < now()-interval '15 minutes' THEN now() ELSE login_attempts.window_start END RETURNING attempts",[$bucket]);
    if ((int)$r['attempts'] > $limit) throw new DomainException('ลองหลายครั้งเกินไป กรุณารอ 15 นาที');
}
