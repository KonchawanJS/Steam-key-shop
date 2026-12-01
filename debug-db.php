<?php
declare(strict_types=1);

require __DIR__ . '/app/db.php';

$pdo = null;

try {
    $pdo = db();
    echo "1. DATABASE OK\n";

    $pdo->beginTransaction();
    echo "2. BEGIN OK\n";

    $pdo->exec("SET LOCAL lock_timeout = '10s'");
    echo "3. SET LOCAL OK\n";

    $stmt = $pdo->query(
        'SELECT pg_advisory_xact_lock(78421361)'
    );
    $stmt->fetchColumn();

    echo "4. ADVISORY LOCK OK\n";

    // ทดสอบ UPDATE โดยไม่แก้ข้อมูลจริง
    $pdo->exec("
        UPDATE orders
        SET status = 'Cancelled'
        WHERE 1 = 0
    ");

    echo "5. UPDATE OK\n";

    // ทดลอง INSERT เกม
    // สุดท้ายจะ ROLLBACK จึงไม่บันทึกเกมนี้
    $stmt = $pdo->prepare("
        INSERT INTO games
            (title, description, price, cover_image)
        VALUES
            (?, ?, ?, ?)
        RETURNING id
    ");

    $stmt->execute([
        'DEBUG-ROLLBACK',
        'Temporary debug game',
        '1.00',
        null
    ]);

    $gameId = $stmt->fetchColumn();

    echo "6. GAME INSERT OK (id={$gameId})\n";

    // ทดลองเพิ่มคีย์
    $stmt = $pdo->prepare("
        INSERT INTO game_keys
            (game_id, key_code)
        VALUES
            (?, ?)
    ");

    $stmt->execute([
        $gameId,
        'DEBUG-KEY-' . strtoupper(bin2hex(random_bytes(6)))
    ]);

    echo "7. KEY INSERT OK\n";

    // ไม่เก็บข้อมูล debug
    $pdo->rollBack();

    echo "8. ROLLBACK OK\n";
    echo "ALL TESTS PASSED\n";

} catch (Throwable $e) {

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\n===== FAILED =====\n";
    echo "Class: " . get_class($e) . "\n";
    echo "Code: " . $e->getCode() . "\n";
    echo "Message: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}