<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/db.php";

if (!isset($_SESSION["email"])) {
    header("Location: index.php");
    exit();
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$email = $_SESSION["email"];
$pid = (int)($_GET["pid"] ?? 0);

if ($pid <= 0) {
    header("Location: home.php");
    exit();
}

$sql = "
    SELECT
        p.pid,
        p.content,
        p.date,
        p.email,
        u.first_name,
        u.last_name,
        u.username,
        (SELECT COUNT(*)
         FROM like_post lp
         WHERE lp.pid = p.pid) AS likes,
        EXISTS(
            SELECT 1
            FROM like_post lp2
            WHERE lp2.pid = p.pid
              AND lp2.email = ?
        ) AS liked
    FROM post p
    JOIN user u ON u.email = p.email
    WHERE p.pid = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $email, $pid);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$post) {
    header("Location: home.php");
    exit();
}

function show_comments($conn, $pid, $parent_id, $viewer_email, $level = 0)
{
    $sql = "
        SELECT
            c.cid,
            c.content,
            c.datecomment,
            c.rcomment,
            c.email,
            u.first_name,
            u.last_name,
            u.username,
            (SELECT COUNT(*)
             FROM like_comment lc
             WHERE lc.cid = c.cid) AS likes,
            EXISTS(
                SELECT 1
                FROM like_comment lc2
                WHERE lc2.cid = c.cid
                  AND lc2.email = ?
            ) AS liked
        FROM comment c
        JOIN user u ON u.email = c.email
        WHERE c.pid = ?
    ";

    if ($parent_id === null) {
        $sql .= " AND c.rcomment IS NULL";
    } else {
        $sql .= " AND c.rcomment = ?";
    }

    $sql .= " ORDER BY c.datecomment ASC, c.cid ASC";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return;
    }

    if ($parent_id === null) {
        $stmt->bind_param("si", $viewer_email, $pid);
    } else {
        $stmt->bind_param("sii", $viewer_email, $pid, $parent_id);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    while ($comment = $result->fetch_assoc()) {
        ?>
        <div class="comment" style="margin-left: <?= min($level * 25, 250) ?>px;">
            <div>
                <strong>
                    <?= e($comment["first_name"] . " " . $comment["last_name"]) ?>
                </strong>

                <span class="meta">
                    @<?= e($comment["username"]) ?>
                    · <?= e($comment["datecomment"]) ?>
                </span>
            </div>

            <div class="comment-body">
                <?= nl2br(e($comment["content"])) ?>
            </div>

            <div class="comment-actions">
                <form action="like_comment.php" method="POST">
                    <input type="hidden" name="cid" value="<?= (int)$comment["cid"] ?>">
                    <input type="hidden" name="pid" value="<?= (int)$pid ?>">

                    <button class="post-button small" type="submit">
                        <?= $comment["liked"] ? "Unlike" : "Like" ?>
                        · <?= (int)$comment["likes"] ?>
                    </button>
                </form>
            </div>

            <form action="add_comment.php" method="POST" class="reply-form">
                <input type="hidden" name="pid" value="<?= (int)$pid ?>">
                <input type="hidden" name="parent_id" value="<?= (int)$comment["cid"] ?>">

                <textarea
                    name="body"
                    maxlength="50"
                    placeholder="Reply..."
                    required
                ></textarea>

                <button class="secondary-button small" type="submit">
                    Reply
                </button>
            </form>

            <?php
            show_comments(
                $conn,
                $pid,
                (int)$comment["cid"],
                $viewer_email,
                $level + 1
            );
            ?>
        </div>
        <?php
    }

    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Socially - Post</title>
    <link rel="stylesheet" href="css/home.css">
</head>
<body>

<header class="topbar">
    <div class="nav-inner">
        <a class="brand" href="home.php">Socially</a>

        <nav>
            <a class="nav-link" href="home.php">Home</a>
            <a class="nav-link" href="user_profile.php">Discover</a>
            <a class="nav-link" href="friends.php">Friends</a>
            <a class="nav-link" href="messenger.php">Messenger</a>
            <a class="nav-link" href="profile.php">My Profile</a>
            <a class="nav-link" href="logout.php">Logout</a>
        </nav>
    </div>
</header>

<main class="page narrow">
    <a class="back-link" href="home.php">← Back to Home</a>

    <article class="post-card">
        <div class="post-header">
            <div>
                <h2>
                    <?= e($post["first_name"] . " " . $post["last_name"]) ?>
                </h2>

                <span class="meta">
                    @<?= e($post["username"]) ?> · <?= e($post["date"]) ?>
                </span>
            </div>
        </div>

        <p class="post-content">
            <?= nl2br(e($post["content"])) ?>
        </p>

        <div class="post-actions">
            <form action="like_post.php" method="POST">
                <input type="hidden" name="pid" value="<?= (int)$pid ?>">

                <button class="post-button" type="submit">
                    <?= $post["liked"] ? "Unlike" : "Like" ?>
                    · <?= (int)$post["likes"] ?>
                </button>
            </form>
        </div>

        <hr>

        <h3>Comments</h3>

        <form action="add_comment.php" method="POST">
            <input type="hidden" name="pid" value="<?= (int)$pid ?>">

            <textarea
                name="body"
                maxlength="50"
                placeholder="Write a comment..."
                required
            ></textarea>

            <button class="primary-button" type="submit">
                Comment
            </button>
        </form>

        <div class="comments-list">
            <?php show_comments($conn, $pid, null, $email); ?>
        </div>
    </article>
</main>

</body>
</html>
