<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

$me = $_SESSION["email"];
$friend = trim($_POST["friend_email"] ?? "");

if ($friend !== "" && $friend !== $me) {
    $check_friend = $conn->prepare("SELECT 1 FROM friends WHERE (email_1 = ? AND email_2 = ?) OR (email_1 = ? AND email_2 = ?) LIMIT 1");
    $check_friend->bind_param("ssss", $me, $friend, $friend, $me);
    $check_friend->execute();
    $is_friend = $check_friend->get_result()->num_rows > 0;
    $check_friend->close();

    if (!$is_friend) {
        $check_req = $conn->prepare("SELECT 1 FROM friend_request WHERE (email_1 = ? AND email_2 = ?) OR (email_1 = ? AND email_2 = ?) LIMIT 1");
        $check_req->bind_param("ssss", $me, $friend, $friend, $me);
        $check_req->execute();
        $has_req = $check_req->get_result()->num_rows > 0;
        $check_req->close();

        if (!$has_req) {
            $insert = $conn->prepare("INSERT INTO friend_request (email_1, email_2) VALUES (?, ?)");
            $insert->bind_param("ss", $me, $friend);
            $insert->execute();
            $insert->close();
        }
    }
}

$redirect = $_SERVER['HTTP_REFERER'] ?? 'friends.php';
header("Location: " . $redirect);
exit();