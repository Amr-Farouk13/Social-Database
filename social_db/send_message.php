<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

$room_id = (int)($_POST["room_id"] ?? 0);
$body = trim($_POST["body"] ?? "");
$email = $_SESSION["email"];

if ($room_id <= 0 || $body === "") {
    header("Location: messenger.php");
    exit();
}

$check = $conn->prepare(
    "SELECT 1
     FROM member
     WHERE RID = ? AND email = ?"
);

$check->bind_param("is", $room_id, $email);
$check->execute();
$is_member = $check->get_result()->num_rows === 1;
$check->close();

if (!$is_member) {
    header("Location: messenger.php");
    exit();
}

$stmt = $conn->prepare(
    "INSERT INTO message (email, content, RID)
     VALUES (?, ?, ?)"
);

if ($stmt) {
    $stmt->bind_param("ssi", $email, $body, $room_id);
    $stmt->execute();
    $stmt->close();
}

header("Location: messenger.php?room=" . $room_id);
exit();
?>
