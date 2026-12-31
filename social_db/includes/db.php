<?php
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "social_db";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if (!function_exists('start_socially_session')) {
    function start_socially_session()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
}

if (!function_exists('require_login')) {
    function require_login()
    {
        start_socially_session();
        if (!isset($_SESSION['email'])) {
            header('Location: index.php');
            exit();
        }
    }
}

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('nav')) {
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
                        <a class="nav-link <?= $active === $key ? 'active' : '' ?>" href="<?= e($link[1]) ?>">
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
}

if (!function_exists('table_columns')) {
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
}

if (!function_exists('first_existing_column')) {
    function first_existing_column($columns, $names)
    {
        foreach ($names as $name) {
            if (in_array($name, $columns, true)) {
                return $name;
            }
        }
        return null;
    }
}

if (!function_exists('redirect_back')) {
    function redirect_back($default)
    {
        $location = $_SERVER['HTTP_REFERER'] ?? $default;
        header('Location: ' . $location);
        exit();
    }
}

if (!function_exists('get_friends')) {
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
}

if (!function_exists('are_friends')) {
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
}

if (!function_exists('friend_request_columns')) {
    function friend_request_columns($conn)
    {
        $columns = table_columns($conn, 'friend_request');
        return [
            'id' => first_existing_column($columns, ['id', 'frid', 'rid', 'request_id']),
            'from' => first_existing_column($columns, ['email_1', 'from_email', 'sender_email', 'requester_email', 'from']),
            'to' => first_existing_column($columns, ['email_2', 'to_email', 'receiver_email', 'recipient_email', 'to']),
            'status' => first_existing_column($columns, ['status', 'state'])
        ];
    }
}

if (!function_exists('get_pending_request')) {
    function get_pending_request($conn, $from, $to)
    {
        $info = friend_request_columns($conn);
        if (!$info['from'] || !$info['to']) {
            return null;
        }
        $table = 'friend_request';
        $fromCol = $info['from'];
        $toCol = $info['to'];
        $sql = "SELECT * FROM `$table` WHERE `$fromCol` = ? AND `$toCol` = ?";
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
}

if (!function_exists('create_friend_request')) {
    function create_friend_request($conn, $from, $to)
    {
        $info = friend_request_columns($conn);
        if (!$info['from'] || !$info['to']) {
            return false;
        }
        $columns = [$info['from'], $info['to']];
        $values = ['?', '?'];
        $params = [$from, $to];
        $types = 'ss';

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
}

if (!function_exists('room_columns')) {
    function room_columns($conn)
    {
        $columns = table_columns($conn, 'chatroom');
        return [
            'id' => first_existing_column($columns, ['RID', 'rid', 'id', 'crid', 'room_id', 'chatroom_id'])
        ];
    }
}

if (!function_exists('member_table_name')) {
    function member_table_name($conn)
    {
        static $tableName = null;
        if ($tableName !== null) {
            return $tableName;
        }
        if (!empty(table_columns($conn, 'member'))) {
            $tableName = 'member';
        } else {
            $tableName = 'memberr';
        }
        return $tableName;
    }
}

if (!function_exists('member_columns')) {
    function member_columns($conn)
    {
        $table = member_table_name($conn);
        $columns = table_columns($conn, $table);
        return [
            'room' => first_existing_column($columns, ['RID', 'rid', 'crid', 'room_id', 'chatroom_id', 'id_chatroom']),
            'email' => first_existing_column($columns, ['email', 'user_email', 'member_email'])
        ];
    }
}

if (!function_exists('message_columns')) {
    function message_columns($conn)
    {
        $columns = table_columns($conn, 'message');
        return [
            'id' => first_existing_column($columns, ['MID', 'mid', 'id', 'message_id']),
            'room' => first_existing_column($columns, ['RID', 'rid', 'crid', 'room_id', 'id_chatroom']),
            'email' => first_existing_column($columns, ['email', 'sender_email', 'user_email']),
            'content' => first_existing_column($columns, ['content', 'body', 'message']),
            'date' => first_existing_column($columns, ['date', 'datemessage', 'date_message', 'created_at', 'timestamp'])
        ];
    }
}

if (!function_exists('get_user_rooms')) {
    function get_user_rooms($conn, $email)
    {
        $rooms = [];
        $roomInfo = room_columns($conn);
        $memberInfo = member_columns($conn);
        $tableMember = member_table_name($conn);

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
            JOIN `$tableMember` m1
                ON m1.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
            JOIN `$tableMember` m2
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
}

if (!function_exists('find_room_between_users')) {
    function find_room_between_users($conn, $email1, $email2)
    {
        $roomInfo = room_columns($conn);
        $memberInfo = member_columns($conn);
        $tableMember = member_table_name($conn);

        if (!$roomInfo['id'] || !$memberInfo['room'] || !$memberInfo['email']) {
            return 0;
        }

        $sql = "
            SELECT c.`{$roomInfo['id']}` AS room_id
            FROM chatroom c
            JOIN `$tableMember` m1
                ON m1.`{$memberInfo['room']}` = c.`{$roomInfo['id']}`
            JOIN `$tableMember` m2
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
}

if (!function_exists('create_room_for_users')) {
    function create_room_for_users($conn, $email1, $email2)
    {
        $roomInfo = room_columns($conn);
        $memberInfo = member_columns($conn);
        $tableMember = member_table_name($conn);

        if (!$roomInfo['id'] || !$memberInfo['room'] || !$memberInfo['email']) {
            return 0;
        }

        $conn->begin_transaction();
        try {
            $sql = "INSERT INTO chatroom () VALUES ()";
            $stmt = $conn->prepare($sql);
            if (!$stmt || !$stmt->execute()) {
                throw new Exception();
            }
            $roomId = $conn->insert_id;
            $stmt->close();

            $sql = "INSERT INTO `$tableMember` (`{$memberInfo['room']}`, `{$memberInfo['email']}`) VALUES (?, ?), (?, ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception();
            }
            $stmt->bind_param('isis', $roomId, $email1, $roomId, $email2);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            return $roomId;
        } catch (Exception $e) {
            $conn->rollback();
            return 0;
        }
    }
}