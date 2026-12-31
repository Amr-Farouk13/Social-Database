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

$me = $_SESSION["email"];
$room_id = (int)($_GET["room"] ?? $_GET["room_id"] ?? 0);
$rooms = [];

$sql = "
    SELECT
        c.RID AS room_id,
        other.email AS other_email,
        u.first_name,
        u.last_name,
        u.username
    FROM chatroom c
    JOIN member mine
        ON mine.RID = c.RID
       AND mine.email = ?
    JOIN member other
        ON other.RID = c.RID
       AND other.email <> ?
    JOIN user u
        ON u.email = other.email
    ORDER BY c.RID DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $me, $me);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $rooms[] = $row;
}

$stmt->close();

$active = null;

foreach ($rooms as $room) {
    if ((int)$room["room_id"] === $room_id) {
        $active = $room;
        break;
    }
}

if ($active === null && !empty($rooms)) {
    $active = $rooms[0];
    $room_id = (int)$active["room_id"];
}

$messages = [];

if ($active) {
    $message_sql = "
        SELECT MID, email, content, date
        FROM message
        WHERE RID = ?
        ORDER BY date ASC, MID ASC
    ";

    $message_stmt = $conn->prepare($message_sql);
    $message_stmt->bind_param("i", $room_id);
    $message_stmt->execute();
    $message_result = $message_stmt->get_result();

    while ($message = $message_result->fetch_assoc()) {
        $messages[] = $message;
    }

    $message_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Socially - Messenger</title>
    <link rel="stylesheet" href="css/home.css">
    <style>
        .page {
            max-width: 1100px;
            margin: 20px auto;
            padding: 0 15px;
            box-sizing: border-box;
        }

        .messenger-layout {
            display: grid;
            grid-template-columns: 320px 1fr;
            height: calc(100vh - 130px);
            min-height: 520px;
            background: #ffffff;
            border: 1px solid #e4e6eb;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }

        .rooms-sidebar {
            background: #f8f9fa;
            border-right: 1px solid #e4e6eb;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            height: 100%;
        }

        .rooms-sidebar-header {
            padding: 16px 20px;
            border-bottom: 1px solid #e4e6eb;
            font-size: 1.2rem;
            font-weight: 700;
            color: #050505;
            background: #ffffff;
            flex-shrink: 0;
        }

        .room-item {
            display: block;
            padding: 14px 18px;
            text-decoration: none;
            color: #050505;
            border-bottom: 1px solid #f0f2f5;
            transition: background 0.15s ease;
        }

        .room-item:hover {
            background: #eef1f5;
        }

        .room-item.active {
            background: #e7f3ff;
            border-left: 4px solid #1877f2;
        }

        .room-item strong {
            display: block;
            font-size: 0.95rem;
        }

        .room-item .meta {
            font-size: 0.8rem;
            color: #65676b;
        }

        .chat-area {
            display: flex;
            flex-direction: column;
            background: #ffffff;
            height: 100%;
            min-height: 0;
            position: relative;
        }

        .chat-area-header {
            padding: 14px 20px;
            border-bottom: 1px solid #e4e6eb;
            background: #ffffff;
            flex-shrink: 0;
        }

        .chat-area-header strong {
            font-size: 1.05rem;
            color: #050505;
            display: block;
        }

        .chat-area-header .meta {
            font-size: 0.8rem;
            color: #65676b;
        }

        .messages-box {
            flex: 1 1 0%;
            padding: 18px 20px;
            overflow-y: scroll !important;
            min-height: 0;
            display: flex;
            flex-direction: column;
            gap: 12px;
            background: #f0f2f5;
        }

        .bubble {
            max-width: 68%;
            padding: 10px 14px;
            border-radius: 14px;
            font-size: 0.95rem;
            line-height: 1.4;
            word-wrap: break-word;
            display: flex;
            flex-direction: column;
        }

        .bubble.mine {
            align-self: flex-end;
            background: #1877f2;
            color: #ffffff;
            border-bottom-right-radius: 3px;
        }

        .bubble.theirs {
            align-self: flex-start;
            background: #ffffff;
            color: #050505;
            border-bottom-left-radius: 3px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.06);
        }

        .message-time {
            font-size: 0.7rem;
            margin-top: 4px;
            opacity: 0.75;
            align-self: flex-end;
        }

        .chat-form-wrap {
            padding: 12px 18px;
            border-top: 1px solid #e4e6eb;
            background: #ffffff;
            display: flex;
            gap: 10px;
            flex-shrink: 0;
            align-items: center;
        }

        .chat-form-wrap input {
            flex: 1;
            padding: 10px 16px;
            border: 1px solid #ced0d4;
            border-radius: 20px;
            font-size: 0.95rem;
            outline: none;
            background: #f0f2f5;
        }

        .chat-form-wrap input:focus {
            background: #ffffff;
            border-color: #1877f2;
        }

        .chat-form-wrap button {
            background: #1877f2;
            color: #ffffff;
            border: none;
            padding: 10px 22px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
        }

        .chat-form-wrap button:hover {
            background: #166fe5;
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="nav-inner">
        <a class="brand" href="home.php">Socially</a>

        <nav>
            <a class="nav-link" href="home.php">Home</a>
            <a class="nav-link" href="user_profile.php">Discover</a>
            <a class="nav-link" href="friends.php">Friends</a>
            <a class="nav-link active" href="messenger.php">Messenger</a>
            <a class="nav-link" href="profile.php">My Profile</a>
            <a class="nav-link" href="logout.php">Logout</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="messenger-layout">
        <aside class="rooms-sidebar">
            <div class="rooms-sidebar-header">Conversations</div>

            <?php if (empty($rooms)): ?>
                <p style="padding: 20px; color: #65676b; font-size: 0.9rem;">
                    You don't have any conversations yet.
                </p>
            <?php else: ?>
                <?php foreach ($rooms as $room): ?>
                    <a
                        class="room-item <?= (int)$room["room_id"] === $room_id ? "active" : "" ?>"
                        href="messenger.php?room=<?= (int)$room["room_id"] ?>"
                    >
                        <strong>
                            <?= e($room["first_name"] . " " . $room["last_name"]) ?>
                        </strong>

                        <span class="meta">
                            @<?= e($room["username"]) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </aside>

        <section class="chat-area">
            <?php if (!$active): ?>
                <div style="flex: 1; display: flex; align-items: center; justify-content: center; color: #65676b;">
                    Open a friend's profile and press Message to start a chat.
                </div>
            <?php else: ?>
                <div class="chat-area-header">
                    <strong>
                        <?= e($active["first_name"] . " " . $active["last_name"]) ?>
                    </strong>

                    <div class="meta">
                        @<?= e($active["username"]) ?>
                    </div>
                </div>

                <div class="messages-box" id="messages">
                    <?php foreach ($messages as $message): ?>
                        <div class="bubble <?= $message["email"] === $me ? "mine" : "theirs" ?>">
                            <?= nl2br(e($message["content"])) ?>

                            <span class="message-time">
                                <?= e($message["date"]) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <form class="chat-form-wrap" method="POST" action="send_message.php">
                    <input
                        type="hidden"
                        name="room_id"
                        value="<?= (int)$room_id ?>"
                    >

                    <input
                        name="body"
                        maxlength="500"
                        placeholder="Write a message..."
                        required
                        autocomplete="off"
                    >

                    <button type="submit">
                        Send
                    </button>
                </form>

                <script>
                    const msgContainer = document.getElementById("messages");
                    if (msgContainer) {
                        msgContainer.scrollTop = msgContainer.scrollHeight;
                    }

                    let lastHtml = msgContainer ? msgContainer.innerHTML.trim() : "";

                    setInterval(function () {
                        fetch("fetch_messages.php?room=<?= (int)$room_id ?>")
                            .then(function (response) {
                                return response.text();
                            })
                            .then(function (html) {
                                if (!msgContainer) return;
                                const trimmed = html.trim();
                                
                                if (trimmed !== "" && trimmed !== lastHtml) {
                                    const wasNearBottom = (msgContainer.scrollHeight - msgContainer.clientHeight <= msgContainer.scrollTop + 80);
                                    msgContainer.innerHTML = trimmed;
                                    lastHtml = trimmed;

                                    if (wasNearBottom) {
                                        msgContainer.scrollTop = msgContainer.scrollHeight;
                                    }
                                }
                            })
                            .catch(function () {});
                    }, 5000);
                </script>
            <?php endif; ?>
        </section>
    </div>
</main>

</body>
</html>