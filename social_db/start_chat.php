<?php
require_once "includes/db.php";
require_login();

$my_email = $_SESSION["email"];
$friend_email = trim($_POST["friend_email"] ?? $_POST["user_email"] ?? "");

if ($friend_email === "" || $friend_email === $my_email) {
    header("Location: friends.php");
    exit();
}

$room_id = find_room_between_users($conn, $my_email, $friend_email);

if (!$room_id) {
    $room_id = create_room_for_users($conn, $my_email, $friend_email);
}

if ($room_id > 0) {
    header("Location: messenger.php?room=" . urlencode($room_id));
} else {
    header("Location: messenger.php");
}
exit();