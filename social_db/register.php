<?php

require_once "includes/db.php";


function start_socially_session()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function require_login()
{
    start_socially_session();

    if (!isset($_SESSION['email'])) {
        header('Location: index.php');
        exit();
    }
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


function nav($active = "")
{
    $links = [
        "home" => ["Home", "home.php"],
        "discover" => ["Discover", "user_profile.php"],
        "friends" => ["Friends", "friends.php"],
        "messenger" => ["Messenger", "messenger.php"],
        "profile" => ["My Profile", "profile.php"]
    ];

    ob_start();
    ?>
    <header class="topbar">
        <div class="nav-inner">
            <a class="brand" href="home.php">Socially</a>

            <nav>
                <?php foreach ($links as $key => $link): ?>
                    <a
                        class="nav-link <?= $active === $key ? 'active' : '' ?>"
                        href="<?= e($link[1]) ?>"
                    >
                        <?= e($link[0]) ?>
                    </a>
                <?php endforeach; ?>

                <a class="nav-link" href="logout.php">Logout</a>
            </nav>
        </div>
    </header>
    <?php

    return ob_get_clean();
}

function table_columns($conn, $table)
{
    static $cache = [];

    if (isset($cache[$table])) {
        return $cache[$table];
    }

    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $columns[] = $row['Field'];
        }
    }

    $cache[$table] = $columns;

    return $columns;
}

function first_existing_column($columns, $names)
{
    foreach ($names as $name) {
        if (in_array($name, $columns, true)) {
            return $name;
        }
    }

    return null;
}

function table_has_column($columns, $name)
{
    return in_array($name, $columns, true);
}

function redirect_back($default)
{
    $location = $_SERVER['HTTP_REFERER'] ?? $default;
    header('Location: ' . $location);
    exit();
}

function get_friends($conn, $email)
{
    $friends = [];

    $sql = "
        SELECT
            CASE
                WHEN email_1 = ? THEN email_2
                ELSE email_1
            END AS friend_email
        FROM friends
        WHERE email_1 = ? OR email_2 = ?
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return $friends;
    }

    $stmt->bind_param('sss', $email, $email, $email);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $friends[] = $row['friend_email'];
    }

    $stmt->close();

    return $friends;
}

function are_friends($conn, $email1, $email2)
{
    $sql = "
        SELECT 1
        FROM friends
        WHERE (email_1 = ? AND email_2 = ?)
           OR (email_1 = ? AND email_2 = ?)
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ssss', $email1, $email2, $email2, $email1);
    $stmt->execute();

    $exists = $stmt->get_result()->num_rows > 0;

    $stmt->close();

    return $exists;
}

function friend_request_columns($conn)
{
    $columns = table_columns($conn, 'friend_request');

    return [
        'id' => first_existing_column($columns, ['id', 'frid', 'rid', 'request_id']),
        'from' => first_existing_column($columns, [
            'from_email', 'sender_email', 'requester_email', 'email_1', 'from'
        ]),
        'to' => first_existing_column($columns, [
            'to_email', 'receiver_email', 'recipient_email', 'email_2', 'to'
        ]),
        'status' => first_existing_column($columns, ['status', 'state'])
    ];
}

function get_pending_request($conn, $from, $to)
{
    $info = friend_request_columns($conn);

    if (!$info['from'] || !$info['to']) {
        return null;
    }

    $table = 'friend_request';
    $fromColumn = $info['from'];
    $toColumn = $info['to'];

    $sql = "
        SELECT *
        FROM `$table`
        WHERE `$fromColumn` = ?
          AND `$toColumn` = ?
    ";

    if ($info['status']) {
        $sql .= " AND `{$info['status']}` = 'pending'";
    }

    $sql .= " ORDER BY 1 DESC LIMIT 1";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ss', $from, $to);
    $stmt->execute();

    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $request ?: null;
}

function get_latest_friend_request($conn, $email1, $email2)
{
    $info = friend_request_columns($conn);

    if (!$info['from'] || !$info['to']) {
        return null;
    }

    $sql = "
        SELECT *
        FROM friend_request
        WHERE (`{$info['from']}` = ? AND `{$info['to']}` = ?)
           OR (`{$info['from']}` = ? AND `{$info['to']}` = ?)
    ";

    if ($info['status']) {
        $sql .= " AND `{$info['status']}` IN ('pending', 'accepted', 'declined')";
    }

    $sql .= " ORDER BY 1 DESC LIMIT 1";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ssss', $email1, $email2, $email2, $email1);
    $stmt->execute();

    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $request ?: null;
}

function create_friend_request($conn, $from, $to)
{
    $info = friend_request_columns($conn);

    if (!$info['from'] || !$info['to']) {
        return false;
    }

    $columns = [$info['from'], $info['to']];
    $values = ['?', '?'];
    $types = 'ss';
    $params = [$from, $to];

    if ($info['status']) {
        $columns[] = $info['status'];
        $values[] = "'pending'";
    }

    $columnSql = '`' . implode('`, `', $columns) . '`';
    $valueSql = implode(', ', $values);

    $sql = "INSERT INTO friend_request ($columnSql) VALUES ($valueSql)";
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param($types, ...$params);
    $success = $stmt->execute();
    $stmt->close();

    return $success;
}

function friend_request_id($request, $info)
{
    if (!$request || !$info['id']) {
        return 0;
    }

    return isset($request[$info['id']]) ? (int)$request[$info['id']] : 0;
}

function room_columns($conn)
{
    $columns = table_columns($conn, 'chatroom');

    return [
        'id' => first_existing_column($columns, ['id', 'crid', 'room_id', 'chatroom_id'])
    ];
}

function member_columns($conn)
{
    $columns = table_columns($conn, 'member');

    return [
        'room' => first_existing_column($columns, ['crid', 'room_id', 'chatroom_id', 'id_chatroom']),
        'email' => first_existing_column($columns, ['email', 'user_email', 'member_email'])
    ];
}

function message_columns($conn)
{
    $columns = table_columns($conn, 'message');

    return [
        'id' => first_existing_column($columns, ['id', 'mid', 'message_id']),
        'room' => first_existing_column($columns, ['crid', 'room_id', 'chatroom_id', 'id_chatroom']),
        'email' => first_existing_column($columns, ['email', 'sender_email', 'user_email']),
        'content' => first_existing_column($columns, ['content', 'body', 'message']),
        'date' => first_existing_column($columns, ['date', 'datemessage', 'date_message', 'created_at', 'timestamp'])
    ];
}

function get_user_rooms($conn, $email)
{
    $rooms = [];
    $roomInfo = room_columns($conn);
    $memberInfo = member_columns($conn);

    if (!$roomInfo['id'] || !$memberInfo['room'] || !$memberInfo['email']) {
        return $rooms;
    }

    $sql = "
        SELECT DISTINCT
            c.`{$roomInfo['id']}` AS room_id,
            m2.`{$memberInfo['email']}` AS other_email,
            u.first_name,
            u.last_name,
            u.username
        FROM chatroom c
        JOIN member m1
            ON m1.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
        JOIN member m2
            ON m2.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
           AND m2.`{$memberInfo['email']}` <> ?
        JOIN user u
            ON u.email = m2.`{$memberInfo['email']}`
        WHERE m1.`{$memberInfo['email']}` = ?
        ORDER BY c.`{$roomInfo['id']}` DESC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return $rooms;
    }

    $stmt->bind_param('ss', $email, $email);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $rooms[] = $row;
    }

    $stmt->close();

    return $rooms;
}

function find_room_between_users($conn, $email1, $email2)
{
    $roomInfo = room_columns($conn);
    $memberInfo = member_columns($conn);

    if (!$roomInfo['id'] || !$memberInfo['room'] || !$memberInfo['email']) {
        return 0;
    }

    $sql = "
        SELECT c.`{$roomInfo['id']}` AS room_id
        FROM chatroom c
        JOIN member m1
            ON m1.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
        JOIN member m2
            ON m2.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
        WHERE m1.`{$memberInfo['email']}` = ?
          AND m2.`{$memberInfo['email']}` = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param('ss', $email1, $email2);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int)$row['room_id'] : 0;
}

function create_room_for_users($conn, $email1, $email2)
{
    $roomInfo = room_columns($conn);
    $memberInfo = member_columns($conn);

    if (!$roomInfo['id'] || !$memberInfo['room'] || !$memberInfo['email']) {
        return 0;
    }

    $conn->begin_transaction();

    try {
        $sql = "INSERT INTO chatroom () VALUES ()";
        $stmt = $conn->prepare($sql);

        if (!$stmt || !$stmt->execute()) {
            throw new Exception('Could not create chatroom.');
        }

        $roomId = $stmt->insert_id;
        $stmt->close();

        $sql = "
            INSERT INTO member (`{$memberInfo['room']}`, `{$memberInfo['email']}`)
            VALUES (?, ?), (?, ?)
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception('Could not add chatroom members.');
        }

        $stmt->bind_param('isis', $roomId, $email1, $roomId, $email2);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        return $roomId;
    } catch (Exception $exception) {
        $conn->rollback();
        return 0;
    }
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $first_name = trim($_POST["first_name"] ?? "");
    $last_name = trim($_POST["last_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $dob = $_POST["dob"] ?? "";
    $gender = $_POST["gender"] ?? "";
    $password = $_POST["password"] ?? "";

    if ($first_name === "" || $last_name === "" || $email === "" || $username === "" || $dob === "" || $gender === "" || $password === "") {
        $message = "Please fill in all fields.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
    } else {
        $check = $conn->prepare("SELECT email FROM user WHERE email = ? OR username = ?");
        $check->bind_param("ss", $email, $username);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $message = "That email or username is already registered.";
            $message_type = "error";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $sql = "
                INSERT INTO user
                    (first_name, last_name, email, username, dob, gender, pass)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "sssssss",
                $first_name,
                $last_name,
                $email,
                $username,
                $dob,
                $gender,
                $hashed_password
            );

            if ($stmt->execute()) {
                $message = "Account created successfully. You can now log in.";
                $message_type = "success";
            } else {
                $message = "Could not create the account.";
                $message_type = "error";
            }

            $stmt->close();
        }

        $check->close();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Socially - Create Account</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="login-container register-container">
        <h1>Create Account</h1>
        <p class="subtitle">Join Socially today</p>

        <?php if ($message !== ""): ?>
            <p class="message <?= e($message_type) ?>">
                <?= e($message) ?>
            </p>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <label for="first_name">First Name</label>
            <input type="text" id="first_name" name="first_name" required>

            <label for="last_name">Last Name</label>
            <input type="text" id="last_name" name="last_name" required>

            <label for="email">Email</label>
            <input type="email" id="email" name="email" required>

            <label for="username">Username</label>
            <input type="text" id="username" name="username" required>

            <label for="dob">Date of Birth</label>
            <input type="date" id="dob" name="dob" required>

            <label for="gender">Gender</label>
            <select id="gender" name="gender" required>
                <option value="">Select your gender</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
                <option value="Other">Other</option>
                <option value="Prefer not to say">Prefer not to say</option>
            </select>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" minlength="6" required>

            <button type="submit">Create Account</button>
        </form>

        <p class="register-text">
            Already have an account?
            <a href="index.php">Login</a>
        </p>
    </div>
</body>
</html>
