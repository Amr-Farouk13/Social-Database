<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

$my_email = $_SESSION["email"];
$sender_email = trim($_POST["sender_email"] ?? "");
$action = $_POST["action"] ?? "";

if ($sender_email === "" || $sender_email === $my_email) {
    header("Location: friends.php");
    exit();
}

if ($action !== "accept" && $action !== "decline") {
    header("Location: friends.php");
    exit();
}

$check = $conn->prepare("SELECT email_1, email_2 FROM friend_request WHERE email_1 = ? AND email_2 = ?");
$check->bind_param("ss", $sender_email, $my_email);
$check->execute();
$request_exists = $check->get_result()->num_rows === 1;
$check->close();

if (!$request_exists) {
    header("Location: friends.php");
    exit();
}

if ($action === "accept") {
    $insert_friend = $conn->prepare("INSERT IGNORE INTO friends (email_1, email_2) VALUES (?, ?)");
    $insert_friend->bind_param("ss", $sender_email, $my_email);
    $insert_friend->execute();
    $insert_friend->close();
}

$delete_request = $conn->prepare("DELETE FROM friend_request WHERE email_1 = ? AND email_2 = ?");
$delete_request->bind_param("ss", $sender_email, $my_email);
$delete_request->execute();
$delete_request->close();

header("Location: friends.php");
exit();