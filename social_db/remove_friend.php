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
$friend_email = trim($_POST["friend_email"] ?? "");

if ($friend_email !== "" && $friend_email !== $my_email) {
    $stmt = $conn->prepare("DELETE FROM friends WHERE (email_1 = ? AND email_2 = ?) OR (email_1 = ? AND email_2 = ?)");
    $stmt->bind_param("ssss", $my_email, $friend_email, $friend_email, $my_email);
    $stmt->execute();
    $stmt->close();
}

header("Location: friends.php");
exit();