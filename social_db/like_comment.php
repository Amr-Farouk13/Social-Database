<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

$email = $_SESSION["email"];
$cid = isset($_POST["cid"]) ? (int)$_POST["cid"] : 0;

if ($cid > 0) {
    $check = $conn->prepare("SELECT 1 FROM `like_comment` WHERE cid = ? AND email = ?");
    $check->bind_param("is", $cid, $email);
    $check->execute();
    $liked = $check->get_result()->num_rows > 0;
    $check->close();

    if ($liked) {
        $del = $conn->prepare("DELETE FROM `like_comment` WHERE cid = ? AND email = ?");
        $del->bind_param("is", $cid, $email);
        $del->execute();
        $del->close();
    } else {
        $ins = $conn->prepare("INSERT INTO `like_comment` (cid, email) VALUES (?, ?)");
        $ins->bind_param("is", $cid, $email);
        $ins->execute();
        $ins->close();
    }
}

$redirect = $_SERVER['HTTP_REFERER'] ?? 'home.php';
header("Location: " . $redirect);
exit();