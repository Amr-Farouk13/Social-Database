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

require_login();

$current_email = $_SESSION["email"];
$error = "";
$success = "";

function load_current_user($conn, $email)
{
    $sql = "
        SELECT first_name, last_name, email, username, dob, gender, pass
        FROM user
        WHERE email = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $user;
}

$user = load_current_user($conn, $current_email);

if (!$user) {
    header("Location: logout.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "profile";

    if ($action === "password") {
        $current_password = $_POST["current_password"] ?? "";
        $new_password = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if ($current_password === "" || $new_password === "" || $confirm_password === "") {
            $error = "Please fill in all password fields.";
        } elseif (!password_verify($current_password, $user["pass"])) {
            $error = "Your current password is incorrect.";
        } elseif (strlen($new_password) < 6) {
            $error = "The new password must be at least 6 characters.";
        } elseif ($new_password !== $confirm_password) {
            $error = "The new passwords do not match.";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare(
                "UPDATE user SET pass = ? WHERE email = ?"
            );
            $stmt->bind_param("ss", $hashed_password, $current_email);

            if ($stmt->execute()) {
                $success = "Password changed successfully.";
                $user["pass"] = $hashed_password;
            } else {
                $error = "Could not change your password.";
            }

            $stmt->close();
        }
    } else {
        $first_name = trim($_POST["first_name"] ?? "");
        $last_name = trim($_POST["last_name"] ?? "");
        $new_email = trim($_POST["email"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $dob = $_POST["dob"] ?? "";
        $gender = trim($_POST["gender"] ?? "");

        if ($first_name === "" || $last_name === "" || $new_email === "" || $username === "" || $dob === "" || $gender === "") {
            $error = "Please fill in all profile fields.";
        } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            $check = $conn->prepare(
                "SELECT email FROM user WHERE (email = ? OR username = ?) AND email <> ?"
            );
            $check->bind_param("sss", $new_email, $username, $current_email);
            $check->execute();

            $duplicate = $check->get_result()->num_rows > 0;
            $check->close();

            if ($duplicate) {
                $error = "That email or username is already in use.";
            } else {
                $stmt = $conn->prepare(
                    "UPDATE user
                     SET first_name = ?, last_name = ?, email = ?,
                         username = ?, dob = ?, gender = ?
                     WHERE email = ?"
                );

                $stmt->bind_param(
                    "sssssss",
                    $first_name,
                    $last_name,
                    $new_email,
                    $username,
                    $dob,
                    $gender,
                    $current_email
                );

                if ($stmt->execute()) {
                    $_SESSION["email"] = $new_email;
                    $_SESSION["username"] = $username;
                    $_SESSION["first_name"] = $first_name;
                    $_SESSION["last_name"] = $last_name;

                    $current_email = $new_email;
                    $success = "Profile updated successfully.";
                    $user = load_current_user($conn, $current_email);
                } else {
                    $error = "Could not update your profile.";
                }

                $stmt->close();
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Socially - Edit Profile</title>
    <link rel="stylesheet" href="css/home.css">
</head>
<body>
<?= nav('profile') ?>

<main class="page narrow">
    <a class="back-link" href="profile.php">← Back to Profile</a>

    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success) ?></div>
    <?php endif; ?>

    <section class="form-card">
        <p class="eyebrow">ACCOUNT SETTINGS</p>
        <h1>Edit Profile</h1>
        <p class="muted">
            Update your first name, last name, birth date, email, or gender.
        </p>

        <form method="POST" action="edit_profile.php" class="profile-form">
            <input type="hidden" name="action" value="profile">

            <div class="form-row">
                <div>
                    <label for="first_name">First Name</label>
                    <input
                        id="first_name"
                        name="first_name"
                        value="<?= e($user["first_name"]) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="last_name">Last Name</label>
                    <input
                        id="last_name"
                        name="last_name"
                        value="<?= e($user["last_name"]) ?>"
                        required
                    >
                </div>
            </div>

            <div class="form-row">
                <div>
                    <label for="email">Email</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="<?= e($user["email"]) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="username">Username</label>
                    <input
                        id="username"
                        name="username"
                        value="<?= e($user["username"]) ?>"
                        required
                    >
                </div>
            </div>

            <div class="form-row">
                <div>
                    <label for="dob">Birth Date</label>
                    <input
                        id="dob"
                        name="dob"
                        type="date"
                        value="<?= e($user["dob"]) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender" required>
                        <option value="">Select gender</option>
                        <option value="Male" <?= $user["gender"] === "Male" ? "selected" : "" ?>>Male</option>
                        <option value="Female" <?= $user["gender"] === "Female" ? "selected" : "" ?>>Female</option>
                        <option value="Other" <?= $user["gender"] === "Other" ? "selected" : "" ?>>Other</option>
                        <option value="Prefer not to say" <?= $user["gender"] === "Prefer not to say" ? "selected" : "" ?>>Prefer not to say</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <a class="secondary-button" href="profile.php">Cancel</a>
                <button class="primary-button" type="submit">Save Changes</button>
            </div>
        </form>
    </section>

    <section class="form-card password-card">
        <p class="eyebrow">SECURITY SETTINGS</p>
        <h2>Change Password</h2>
        <p class="muted">
            Change your password without leaving the Edit Profile page.
        </p>

        <form method="POST" action="edit_profile.php" class="profile-form">
            <input type="hidden" name="action" value="password">

            <label for="current_password">Current Password</label>
            <input id="current_password" name="current_password" type="password" required>

            <label for="new_password">New Password</label>
            <input id="new_password" name="new_password" type="password" minlength="6" required>

            <label for="confirm_password">Confirm New Password</label>
            <input id="confirm_password" name="confirm_password" type="password" minlength="6" required>

            <div class="form-actions">
                <button class="primary-button" type="submit">Change Password</button>
            </div>
        </form>
    </section>
</main>
</body>
</html>
