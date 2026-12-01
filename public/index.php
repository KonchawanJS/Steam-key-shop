<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD']==='POST') { require dirname(__DIR__).'/app/actions.php'; exit; }
if ($_SERVER['REQUEST_METHOD']!=='GET' && $_SERVER['REQUEST_METHOD']!=='HEAD') { http_response_code(405); header('Allow: GET, HEAD, POST'); exit; }
$page=is_string($_GET['page']??null)?$_GET['page']:'home';
try {
    switch ($page) {
        case 'home': render_home(); break;
        case 'login': render_auth(false); break;
        case 'register': render_auth(true); break;
        case 'game': render_game(); break;
        case 'cart': render_cart(); break;
        case 'library': render_library(); break;
        case 'order': render_order(); break;
        case 'media': require dirname(__DIR__).'/app/media.php'; break;
        case 'admin': case 'admin_games': case 'admin_keys': case 'admin_payments': case 'admin_users':
            require dirname(__DIR__).'/app/admin.php'; render_admin($page); break;
        default: http_response_code(404); head('ไม่พบหน้า'); empty_state('ไม่พบหน้าที่ต้องการ'); foot();
    }
} catch (DomainException $e) { http_response_code(400); head('คำขอไม่ถูกต้อง'); echo '<div class="notice">'.e($e->getMessage()).'</div>'; foot(); }
