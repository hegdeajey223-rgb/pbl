<?php

session_set_cookie_params([
    "httponly" => true,
    "secure" => (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
    ),
    "samesite" => "Lax",
]);
session_start();

header("Content-Type: application/json; charset=utf-8");

require_once "db.php";

if (!isset($_SESSION["auth_csrf_token"])) {
    $_SESSION["auth_csrf_token"] = bin2hex(random_bytes(32));
}

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($databaseDriver === "sqlite") {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS student_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $findUser = function (string $email) use ($conn) {
            $statement = $conn->prepare(
                "SELECT id, name, email, password_hash FROM student_users WHERE email = ? LIMIT 1"
            );
            $statement->execute([$email]);
            return $statement->fetch();
        };
    } else {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS student_users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(300) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $findUser = function (string $email) use ($conn) {
            $safeEmail = $conn->real_escape_string($email);
            $row = $conn->query(
                "SELECT id, name, email, password_hash FROM student_users WHERE email = '$safeEmail' LIMIT 1"
            );
            return $row ? $row->fetch_assoc() : false;
        };
    }

    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        respond(200, [
            "signedIn" => isset($_SESSION["student_user"]),
            "user" => $_SESSION["student_user"] ?? null,
            "csrfToken" => $_SESSION["auth_csrf_token"],
        ]);
    }

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        respond(405, ["error" => "Use POST for account actions."]);
    }

    $csrfToken = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["auth_csrf_token"], $csrfToken)) {
        respond(403, ["error" => "Your sign-in session expired. Refresh and try again."]);
    }

    $action = trim((string) ($_POST["action"] ?? ""));
    if ($action === "logout") {
        unset($_SESSION["student_user"]);
        session_regenerate_id(true);
        respond(200, ["signedIn" => false, "csrfToken" => $_SESSION["auth_csrf_token"]]);
    }

    if (!in_array($action, ["login", "register"], true)) {
        respond(422, ["error" => "Choose sign in or create an account."]);
    }

    $email = strtolower(trim((string) ($_POST["email"] ?? "")));
    $password = (string) ($_POST["password"] ?? "");
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(422, ["error" => "Enter a valid email address."]);
    }
    if (strlen($password) < 6) {
        respond(422, ["error" => "Password must be at least 6 characters."]);
    }

    if ($action === "register") {
        $name = trim((string) ($_POST["name"] ?? ""));
        if (strlen($name) < 2 || strlen($name) > 300) {
            respond(422, ["error" => "Enter your full name."]);
        }
        if ($findUser($email) !== false) {
            respond(409, ["error" => "An account already exists for this email. Sign in instead."]);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($databaseDriver === "sqlite") {
            $statement = $conn->prepare(
                "INSERT INTO student_users (name, email, password_hash) VALUES (?, ?, ?)"
            );
            $statement->execute([$name, $email, $passwordHash]);
            $userId = (int) $conn->lastInsertId();
        } else {
            $safeName = $conn->real_escape_string($name);
            $safeEmail = $conn->real_escape_string($email);
            $safeHash = $conn->real_escape_string($passwordHash);
            $conn->query(
                "INSERT INTO student_users (name, email, password_hash) VALUES ('$safeName', '$safeEmail', '$safeHash')"
            );
            $userId = (int) $conn->insert_id;
        }
    } else {
        $account = $findUser($email);
        if (!$account || !password_verify($password, (string) $account["password_hash"])) {
            respond(401, ["error" => "Email or password is incorrect."]);
        }
        $userId = (int) $account["id"];
        $name = (string) $account["name"];
    }

    session_regenerate_id(true);
    $_SESSION["student_user"] = [
        "id" => $userId,
        "name" => $name,
        "email" => $email,
    ];

    respond(200, [
        "signedIn" => true,
        "user" => $_SESSION["student_user"],
        "csrfToken" => $_SESSION["auth_csrf_token"],
    ]);
} catch (Throwable $error) {
    error_log("Authentication error: " . $error->getMessage());
    respond(500, ["error" => "Unable to process account details."]);
}
