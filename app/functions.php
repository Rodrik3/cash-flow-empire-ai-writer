<?php
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419); exit('Session expired. Go back and try again.');
    }
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!current_user()) { header('Location: index.php?page=login'); exit; }
}
function require_admin(): void {
    require_login();
    if ((current_user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access denied.'); }
}
function flash(string $message, string $type='info'): void { $_SESSION['flash'] = ['message'=>$message,'type'=>$type]; }
function show_flash(): void {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="notice '.e($f['type']).'">'.e($f['message']).'</div>';
    }
}
function audit(PDO $pdo, ?int $userId, string $event, string $details=''): void {
    $s=$pdo->prepare('INSERT INTO audit_events(user_id,event_name,details) VALUES(?,?,?)');
    $s->execute([$userId,$event,mb_substr($details,0,500)]);
}
function layout_start(string $title, array $config): void {
    $user=current_user();
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?=e($title)?> | <?=e($config['app']['name'])?></title><link rel="stylesheet" href="assets/style.css"></head><body>
    <header class="top"><a class="brand" href="index.php">CASH FLOW <b>EMPIRE</b></a>
    <nav><?php if($user): ?><a href="index.php?page=dashboard">Dashboard</a><a href="index.php?page=credit">Credit Center</a><?php if(getenv('CFE_MONITOR_DEMO_ENABLED')==='1'): ?><a href="credit-monitor.php">Credit Monitoring</a><?php endif; ?><a href="index.php?page=funding">Funding</a><?php if($user['role']==='admin'): ?><a href="index.php?page=admin">Admin</a><?php endif; ?><a href="index.php?page=logout">Log out</a><?php else: ?><a href="index.php?page=login">Log in</a><a href="index.php?page=register">Create account</a><?php endif; ?></nav></header>
    <main class="container"><?php show_flash(); }
function layout_end(): void { ?></main><footer>Cash Flow Empire · Information and application tools, not a guarantee of credit repair, funding or loan approval.</footer></body></html><?php }
