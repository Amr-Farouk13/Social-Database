<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

$pid = (int)($_POST["pid"] ?? 0);
$parent_id = $_POST["parent_id"] ?? "";
$body = trim($_POST["body"] ?? "");
$email = $_SESSION["email"];

if ($pid <= 0 || $body === "") {
    header("Location: home.php");
    exit();
}

if ($parent_id === "") {
    $parent_id = null;
} else {
    $parent_id = (int)$parent_id;

    $parent_check = $conn->prepare(
        "SELECT cid
         FROM comment
         WHERE cid = ? AND pid = ?"
    );

    $parent_check->bind_param("ii", $parent_id, $pid);
    $parent_check->execute();
    $parent_exists = $parent_check->get_result()->num_rows === 1;
    $parent_check->close();

    if (!$parent_exists) {
        header("Location: post.php?pid=" . $pid);
        exit();
    }
}

$sql = "
    INSERT INTO comment
        (content, pid, rcomment, email, datecomment)
    VALUES
        (?, ?, ?, ?, NOW())
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param(
        "siis",
        $body,
        $pid,
        $parent_id,
        $email
    );

    $stmt->execute();
    $stmt->close();
}

header("Location: post.php?pid=" . $pid);
exit();
?>
