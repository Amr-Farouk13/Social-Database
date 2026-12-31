<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    exit();
}

$room_id = (int)($_GET["room_id"] ?? $_GET["room"] ?? 0);
$my_email = $_SESSION["email"];

if ($room_id <= 0) {
    exit();
}

$auth = $conn->prepare("SELECT 1 FROM `member` WHERE RID = ? AND email = ?");
$auth->bind_param("is", $room_id, $my_email);
$auth->execute();
if ($auth->get_result()->num_rows === 0) {
    $auth->close();
    exit();
}
$auth->close();

$stmt = $conn->prepare("
    SELECT m.MID, m.email, m.content, m.date, u.first_name, u.last_name
    FROM message m
    JOIN user u ON u.email = m.email
    WHERE m.RID = ?
    ORDER BY m.date ASC, m.MID ASC
");
$stmt->bind_param("i", $room_id);
$stmt->execute();
$res = $stmt->get_result();

while ($row = $res->fetch_assoc()) {
    $is_me = ($row['email'] === $my_email);
    $align = $is_me ? 'right' : 'left';
    $bg = $is_me ? '#007bff' : '#e9ecef';
    $color = $is_me ? '#ffffff' : '#000000';
    ?>
    <div style="text-align: <?= $align ?>; margin-bottom: 10px;">
        <div style="display: inline-block; max-width: 70%; padding: 8px 12px; border-radius: 8px; background: <?= $bg ?>; color: <?= $color ?>; text-align: left;">
            <div style="font-size: 0.8em; opacity: 0.8; margin-bottom: 2px;">
                <?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>
            </div>
            <div><?= nl2br(htmlspecialchars($row['content'])) ?></div>
            <div style="font-size: 0.7em; opacity: 0.7; text-align: right; margin-top: 4px;">
                <?= htmlspecialchars($row['date']) ?>
            </div>
        </div>
    </div>
    <?php
}
$stmt->close();