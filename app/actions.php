<?php
declare(strict_types=1);
verify_csrf();
$action=post('action');
$back='/?page=home';
try {
    switch ($action) {
    case 'register':
        $back='/?page=register';
        rate_limit('register:'.($_SERVER['REMOTE_ADDR']??''),10);
        $name=post('username'); $email=strtolower(post('email')); $password=$_POST['password']??'';
        if (!preg_match('/^[A-Za-z0-9_]{3,40}$/',$name)) throw new DomainException('ชื่อผู้ใช้ต้องเป็น A–Z, 0–9 หรือ _ จำนวน 3–40 ตัว');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new DomainException('อีเมลไม่ถูกต้อง');
        if (!is_string($password) || strlen($password)<12 || strlen($password)>72) throw new DomainException('รหัสผ่านต้องยาว 12–72 ไบต์');
        try {
            $u=one('INSERT INTO users(username,email,password_hash) VALUES (?,?,?) RETURNING id',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            if ($e->getCode()==='23505') throw new DomainException('ชื่อผู้ใช้หรืออีเมลนี้ถูกใช้งานแล้ว');
            throw $e;
        }
        session_regenerate_id(true); $_SESSION['user_id']=(int)$u['id']; unset($_SESSION['csrf']);
        flash('สมัครสมาชิกสำเร็จ'); redirect('/');
    case 'login':
        $back='/?page=login'; $email=strtolower(post('email'));
        rate_limit('login-ip:'.($_SERVER['REMOTE_ADDR']??''),40);
        rate_limit('login-email:'.$email,10);
        $u=one('SELECT * FROM users WHERE lower(email)=?',[$email]);
        $pw=is_string($_POST['password']??null)?$_POST['password']:'';
        // A fixed valid dummy hash keeps a missing-user check computationally expensive.
        $hash=$u['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $valid=password_verify($pw,$hash);
        if (!$u || !$valid) throw new DomainException('อีเมลหรือรหัสผ่านไม่ถูกต้อง');
        if (password_needs_rehash($hash,PASSWORD_DEFAULT)) query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$u['id']]);
        session_regenerate_id(true); $_SESSION['user_id']=(int)$u['id']; unset($_SESSION['csrf']);
        redirect('/');
    case 'logout':
        $_SESSION=[];
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>config('app_env','production')==='production','httponly'=>true,'samesite'=>'Lax']);
        session_destroy(); redirect('/');
    case 'cart_add':
        $id=id_param(post('game_id')); $back='/?page=game&id='.$id;
        if (!one('SELECT id FROM games WHERE id=? AND is_active=TRUE',[$id])) throw new DomainException('ไม่พบเกม');
        $qty=(int)($_SESSION['cart'][$id]??0)+1;
        if ($qty>10 || $qty>available_stock($id)) throw new DomainException('จำนวนคีย์พร้อมขายไม่เพียงพอ');
        if (!isset($_SESSION['cart'][$id]) && count($_SESSION['cart']??[])>=30) throw new DomainException('ตะกร้าจำกัด 30 เกม');
        $_SESSION['cart'][$id]=$qty; unset($_SESSION['checkout_token']);
        flash('เพิ่มเกมในตะกร้าแล้ว'); redirect('/?page=cart');
    case 'cart_update':
        $back='/?page=cart'; $id=id_param(post('game_id'));
        $qty=filter_var(post('quantity'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10]]);
        if ($qty===false) throw new DomainException('จำนวนต้องเป็น 0–10');
        if (isset($_SESSION['cart'][$id])) {
            if ($qty===0) unset($_SESSION['cart'][$id]); else $_SESSION['cart'][$id]=$qty;
        }
        unset($_SESSION['checkout_token']); redirect($back);
    case 'checkout':
        $u=require_user(); $back='/?page=cart';
        if (!payment_ready()) throw new DomainException('ร้านยังไม่ได้ตั้งค่าการรับชำระเงิน กรุณาติดต่อแอดมิน');
        $token=post('checkout_token');
        if (!hash_equals($_SESSION['checkout_token']??'', $token) || $token==='') throw new DomainException('ตะกร้ามีการเปลี่ยนแปลง กรุณาลองใหม่');
        $id=create_order((int)$u['id'],$_SESSION['cart']??[],$token);
        unset($_SESSION['cart']); // Keep token to make a duplicated POST idempotent.
        if (config('payment_provider','stripe')==='stripe') {
            $back='/?page=order&id='.$id;
            prepare_gateway_checkout($id,(int)$u['id']);
            try {
                $g=reconcile_gateway($id);
                if ($g['status']==='Open' && stripe_checkout_url((string)$g['checkout_url'])) redirect($g['checkout_url']);
            } catch (GatewayUnavailable $e) { flash('กำลังเชื่อมต่อการชำระเงิน กรุณาลองเปิดหน้าชำระเงินอีกครั้ง'); }
        }
        redirect('/?page=order&id='.$id);
    case 'demo_pay':
        $u=require_user(); $id=id_param(post('order_id')); $back='/?page=order&id='.$id;
        if (!demo_payment_ready()) throw new DomainException('โหมดชำระเงินจำลองไม่ได้เปิดใช้งาน');
        rate_limit('demo-pay:'.$u['id'],40);
        complete_demo_payment($id,(int)$u['id']);
        flash('จำลองชำระเงินสำเร็จ คีย์ถูกส่งเข้าคลังของคุณแล้ว');
        redirect($back);
    case 'gateway_start':
        $u=require_user(); $id=id_param(post('order_id')); $back='/?page=order&id='.$id;
        if (config('payment_provider','stripe')!=='stripe') throw new DomainException('ช่องทางนี้ไม่เปิดใช้งาน');
        prepare_gateway_checkout($id,(int)$u['id']);
        rate_limit('gateway:'.$u['id'],80);
        $g=reconcile_gateway($id);
        if ($g['status']==='Open' && stripe_checkout_url((string)$g['checkout_url'])) redirect($g['checkout_url']);
        flash($g['status']==='Paid'?'ได้รับเงินแล้ว คีย์อยู่ในคลังของคุณ':'ตรวจสอบสถานะการชำระเงินแล้ว'); redirect($back);
    case 'gateway_refresh':
        $u=require_user(); $id=id_param(post('order_id')); $back='/?page=order&id='.$id;
        if (!one('SELECT id FROM orders WHERE id=? AND user_id=?',[$id,$u['id']])) throw new DomainException('ไม่พบออเดอร์');
        rate_limit('gateway:'.$u['id'],80);
        reconcile_gateway($id); redirect($back);
    case 'gateway_admin_refresh':
        require_admin(); $id=id_param(post('order_id')); $back='/?page=admin_payments';
        reconcile_gateway($id); flash('ตรวจสอบข้อมูลกับ Stripe แล้ว'); redirect($back);
    case 'payment_upload':
        $u=require_user(); $id=id_param(post('order_id')); $back='/?page=order&id='.$id;
        if (config('payment_provider','stripe')!=='manual') throw new DomainException('กรุณาชำระผ่านหน้าชำระเงินอัตโนมัติ');
        // Check ownership before processing any bytes.
        if (!one('SELECT id FROM orders WHERE id=? AND user_id=?',[$id,$u['id']])) throw new DomainException('ไม่พบออเดอร์');
        $name=upload_image('slip','slips');
        try { submit_payment($id,(int)$u['id'],$name); } catch (Throwable $e) { remove_upload('slips',$name); throw $e; }
        flash('ได้รับสลิปแล้ว กรุณารอแอดมินตรวจสอบ'); redirect($back);
    case 'cancel':
        $u=require_user(); $id=id_param(post('order_id')); $back='/?page=order&id='.$id;
        cancel_order($id,(int)$u['id']); flash('ยกเลิกออเดอร์แล้ว'); redirect($back);
    case 'review':
        $u=require_user(); $id=id_param(post('game_id')); $back='/?page=game&id='.$id;
        save_review((int)$u['id'],$id,(int)post('rating'),post('comment'));
        flash('บันทึกรีวิวแล้ว'); redirect($back);
    case 'game_save':
        require_admin(); $back='/?page=admin_games';
        $id=post('id')!==''?id_param(post('id')):null;
        $title=post('title'); $desc=post('description'); $price=post('price');
        if ($title==='' || mb_strlen($title)>160 || mb_strlen($desc)>20000) throw new DomainException('กรุณาระบุชื่อไม่เกิน 160 ตัว และรายละเอียดไม่เกิน 20,000 ตัว');
        $amount=cents($price); if ($amount<=0 || $amount>999999999) throw new DomainException('ราคาต้องอยู่ระหว่าง 0.01–9,999,999.99 บาท');
        $cover=null;
        if (isset($_FILES['cover']) && $_FILES['cover']['error']!==UPLOAD_ERR_NO_FILE) $cover=upload_image('cover','covers');
        try {
            inventory_transaction(function () use ($id,$title,$desc,$amount,$cover): void {
                if ($id) {
                    if (!one('SELECT id FROM games WHERE id=?',[$id])) throw new DomainException('ไม่พบเกม');
                    query('UPDATE games SET title=?,description=?,price=?,cover_image=COALESCE(?,cover_image),is_active=TRUE WHERE id=?',[$title,$desc,decimal($amount),$cover,$id]);
                } else query('INSERT INTO games(title,description,price,cover_image) VALUES (?,?,?,?)',[$title,$desc,decimal($amount),$cover]);
            });
        } catch (Throwable $e) { if ($cover) remove_upload('covers',$cover); throw $e; }
        flash('บันทึกเกมแล้ว'); redirect($back);
    case 'game_delete':
        require_admin(); $back='/?page=admin_games'; $id=id_param(post('id'));
        inventory_transaction(function () use ($id): void { query('UPDATE games SET is_active=FALSE WHERE id=?',[$id]); });
        flash('นำเกมออกจากหน้าร้านแล้ว ประวัติการซื้อยังคงอยู่'); redirect($back);
    case 'keys_import':
        require_admin(); $back='/?page=admin_keys'; $id=id_param(post('game_id'));
        $keys=array_values(array_unique(array_filter(array_map('trim',preg_split('/\R/',post('keys'))))));
        if (!$keys || count($keys)>500) throw new DomainException('ใส่คีย์ 1–500 รายการ ครั้งละหนึ่งคีย์ต่อบรรทัด');
        foreach ($keys as $k) if (!preg_match('/^[A-Za-z0-9-]{5,255}$/',$k)) throw new DomainException('รูปแบบคีย์ไม่ถูกต้อง รองรับตัวอักษร ตัวเลข และขีดกลาง');
        inventory_transaction(function () use ($id,$keys): void {
            if (!one('SELECT id FROM games WHERE id=?',[$id])) throw new DomainException('ไม่พบเกม');
            foreach ($keys as $k) query('INSERT INTO game_keys(game_id,key_code) VALUES (?,?)',[$id,strtoupper($k)]);
        });
        flash('นำเข้าคีย์ '.count($keys).' รายการแล้ว'); redirect($back);
    case 'payment_review':
        $admin=require_admin(); $back='/?page=admin_payments';
        if (!in_array(post('decision'),['approve','reject'],true)) throw new DomainException('คำสั่งไม่ถูกต้อง');
        review_payment(id_param(post('payment_id')),(int)$admin['id'],post('decision')==='approve',post('note'));
        flash('บันทึกผลตรวจสอบแล้ว'); redirect($back);
    case 'user_role':
        $admin=require_admin(); $back='/?page=admin_users';
        $id=id_param(post('user_id')); $role=post('role');
        if (!in_array($role,['user','admin'],true)) throw new DomainException('สิทธิ์ไม่ถูกต้อง');
        if ($id===(int)$admin['id']) throw new DomainException('ไม่สามารถเปลี่ยนสิทธิ์ของตนเองได้');
        inventory_transaction(function () use ($id,$role,$admin): void {
            $actor=one('SELECT role FROM users WHERE id=?',[$admin['id']]);
            if (!$actor || $actor['role']!=='admin') throw new DomainException('สิทธิ์ผู้ดูแลของคุณมีการเปลี่ยนแปลง');
            $target=one('SELECT role FROM users WHERE id=?',[$id]);
            if (!$target) throw new DomainException('ไม่พบผู้ใช้');
            if ($target['role']==='admin' && $role==='user') {
                $n=one("SELECT count(*) AS n FROM users WHERE role='admin'");
                if ((int)$n['n']<=1) throw new DomainException('ต้องมีผู้ดูแลระบบอย่างน้อยหนึ่งคน');
            }
            query('UPDATE users SET role=? WHERE id=?',[$role,$id]);
        });
        flash('เปลี่ยนสิทธิ์ผู้ใช้แล้ว'); redirect($back);
    default: throw new DomainException('คำสั่งไม่ถูกต้อง');
    }
} catch (GatewayUnavailable $e) { flash('ยังตรวจสอบกับผู้ให้บริการไม่ได้ ระบบเก็บการจองไว้ กรุณาลองใหม่ภายหลัง'); redirect($back); }
catch (GatewayMismatch $e) { flash('ข้อมูลชำระเงินต้องได้รับการตรวจสอบ กรุณาติดต่อร้านพร้อมหมายเลขออเดอร์'); redirect($back); }
catch (DomainException $e) { flash($e->getMessage()); redirect($back); }
catch (PDOException $e) {
    if ($e->getCode()==='23505') { flash('พบข้อมูลซ้ำ ระบบไม่ได้บันทึกรายการนี้'); redirect($back); }
    throw $e;
}
