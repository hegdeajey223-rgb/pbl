<?php

session_set_cookie_params([
    "httponly" => true,
    "secure" => (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
    ),
    "samesite" => "Strict"
]);
session_start();

if (!isset($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

$adminPassword = getenv("ADMIN_PASSWORD");
if ($adminPassword === false || strlen($adminPassword) < 16) {
    http_response_code(503);
    exit("Admin access is disabled. Configure a strong ADMIN_PASSWORD to enable it.");
}

$loginError = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["admin_login"])) {
    $csrfToken = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["admin_csrf_token"], $csrfToken)) {
        http_response_code(403);
        exit("Your admin session expired. Reload and try again.");
    }

    $submittedPassword = (string) ($_POST["admin_password"] ?? "");
    if (hash_equals($adminPassword, $submittedPassword)) {
        session_regenerate_id(true);
        $_SESSION["admin_authenticated"] = true;
        $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
        header("Location: admin.php");
        exit;
    }
    $loginError = "The admin password is incorrect.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["admin_logout"])) {
    $csrfToken = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["admin_csrf_token"], $csrfToken)) {
        http_response_code(403);
        exit("Your admin session expired. Reload and try again.");
    }
    unset($_SESSION["admin_authenticated"]);
    session_regenerate_id(true);
    header("Location: admin.php");
    exit;
}

if (empty($_SESSION["admin_authenticated"])) {
    http_response_code(401);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Admin Sign In</title>
        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fb; font-family: Arial, sans-serif; }
            main { width: min(390px, calc(100% - 40px)); padding: 28px; border-radius: 12px; background: white; box-shadow: 0 4px 18px rgba(0,0,0,.12); }
            h1 { margin-top: 0; color: #350412; }
            label { display: block; margin: 16px 0 6px; font-weight: bold; }
            input, button { width: 100%; padding: 12px; border-radius: 6px; font-size: 15px; }
            input { border: 1px solid #bbb; }
            button { margin-top: 20px; border: 0; color: white; background: #1565c0; cursor: pointer; }
            p { color: #b00020; }
            a { display: inline-block; margin-top: 18px; color: #1565c0; }
        </style>
    </head>
    <body>
    <main>
        <h1>Admin Sign In</h1>
        <?php if ($loginError !== ""): ?>
            <p role="alert"><?= htmlspecialchars($loginError, ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["admin_csrf_token"], ENT_QUOTES, "UTF-8") ?>">
            <label for="admin_password">Admin password</label>
            <input id="admin_password" name="admin_password" type="password" autocomplete="current-password" required>
            <button type="submit" name="admin_login" value="1">Sign In</button>
        </form>
        <nav aria-label="Portal navigation">
            <a href="/" style="margin-right:12px;">Public Portal</a>
            <a href="/admin.php">Admin Portal</a>
        </nav>
    </main>
    </body>
    </html>
    <?php
    exit;
}

try {
    include "db.php";
    if ($databaseDriver === "sqlite") {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS students (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                age INTEGER NOT NULL,
                income INTEGER NOT NULL,
                category TEXT NOT NULL,
                education TEXT NOT NULL,
                state TEXT NOT NULL,
                eligibility_answers TEXT NOT NULL DEFAULT '{}',
                submitted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $columns = $conn->query("PRAGMA table_info(students)");
        $hasEligibilityAnswers = false;
        foreach ($columns as $column) {
            if ($column["name"] === "eligibility_answers") {
                $hasEligibilityAnswers = true;
                break;
            }
        }
        if (!$hasEligibilityAnswers) {
            $conn->exec("ALTER TABLE students ADD COLUMN eligibility_answers TEXT NOT NULL DEFAULT '{}'");
        }

        if (
            $_SERVER["REQUEST_METHOD"] === "POST"
            && isset($_POST["csrf_token"])
            && hash_equals($_SESSION["admin_csrf_token"], (string) $_POST["csrf_token"])
        ) {
            $studentIds = [];
            if (isset($_POST["delete_id"])) {
                $studentIds[] = (int) $_POST["delete_id"];
            } elseif (isset($_POST["clear_all"])) {
                $studentIds = $conn->query("SELECT id FROM students")->fetchAll(PDO::FETCH_COLUMN);
            }

            $conn->exec(
                "CREATE TABLE IF NOT EXISTS applications (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    student_id INTEGER NOT NULL,
                    scheme TEXT NOT NULL,
                    eligibility_answers TEXT NOT NULL,
                    documents TEXT NOT NULL,
                    application_status TEXT NOT NULL DEFAULT 'Submitted',
                    submitted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )"
            );

            foreach ($studentIds as $studentId) {
                $studentId = (int) $studentId;
                if ($studentId < 1) {
                    continue;
                }

                $applicationRows = $conn->prepare("SELECT documents FROM applications WHERE student_id = ?");
                $applicationRows->execute([$studentId]);
                foreach ($applicationRows->fetchAll() as $applicationRow) {
                    $documents = json_decode((string) $applicationRow["documents"], true);
                    if (is_array($documents)) {
                        foreach ($documents as $documentName) {
                            if (is_string($documentName) && preg_match('/\A[A-Za-z0-9.]+\z/', $documentName)) {
                                $documentPath = scholarshipStorageDirectory("uploads") . DIRECTORY_SEPARATOR . $documentName;
                                if (is_file($documentPath)) {
                                    unlink($documentPath);
                                }
                            }
                        }
                    }
                }

                $deleteApplications = $conn->prepare("DELETE FROM applications WHERE student_id = ?");
                $deleteApplications->execute([$studentId]);
                $deleteStudent = $conn->prepare("DELETE FROM students WHERE id = ?");
                $deleteStudent->execute([$studentId]);
            }

            header("Location: admin.php");
            exit;
        }

        $rows = $conn->query("SELECT * FROM students ORDER BY id DESC")->fetchAll();
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS applications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                student_id INTEGER NOT NULL,
                scheme TEXT NOT NULL,
                eligibility_answers TEXT NOT NULL,
                documents TEXT NOT NULL,
                application_status TEXT NOT NULL DEFAULT 'Submitted',
                submitted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $studentApplications = [];
        $applicationRows = $conn->query(
            "SELECT student_id, scheme, eligibility_answers, documents FROM applications ORDER BY id DESC"
        );
        foreach ($applicationRows as $applicationRow) {
            $studentApplications[(int) $applicationRow["student_id"]] = $applicationRow;
        }
    } else {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS students (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(300) NOT NULL,
                age TINYINT UNSIGNED NOT NULL,
                income BIGINT UNSIGNED NOT NULL,
                category VARCHAR(30) NOT NULL,
                education VARCHAR(30) NOT NULL,
                state VARCHAR(50) NOT NULL,
                eligibility_answers LONGTEXT NULL,
                submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        if (
            $_SERVER["REQUEST_METHOD"] === "POST"
            && isset($_POST["csrf_token"])
            && hash_equals($_SESSION["admin_csrf_token"], (string) $_POST["csrf_token"])
        ) {
            $studentIds = [];
            if (isset($_POST["delete_id"])) {
                $studentIds[] = (int) $_POST["delete_id"];
            } elseif (isset($_POST["clear_all"])) {
                $result = $conn->query("SELECT id FROM students");
                while ($row = $result->fetch_assoc()) {
                    $studentIds[] = (int) $row["id"];
                }
            }

            $conn->query(
                "CREATE TABLE IF NOT EXISTS applications (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    student_id BIGINT UNSIGNED NOT NULL,
                    scheme VARCHAR(150) NOT NULL,
                    eligibility_answers LONGTEXT NOT NULL,
                    documents LONGTEXT NOT NULL,
                    application_status VARCHAR(30) NOT NULL DEFAULT 'Submitted',
                    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX (student_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );

            foreach ($studentIds as $studentId) {
                $studentId = (int) $studentId;
                if ($studentId < 1) {
                    continue;
                }

                $safeId = $conn->real_escape_string((string) $studentId);
                $applicationRows = $conn->query("SELECT documents FROM applications WHERE student_id = " . $safeId);
                if ($applicationRows !== false) {
                    while ($applicationRow = $applicationRows->fetch_assoc()) {
                        $documents = json_decode((string) $applicationRow["documents"], true);
                        if (is_array($documents)) {
                            foreach ($documents as $documentName) {
                                if (is_string($documentName) && preg_match('/\A[A-Za-z0-9.]+\z/', $documentName)) {
                                    $documentPath = scholarshipStorageDirectory("uploads") . DIRECTORY_SEPARATOR . $documentName;
                                    if (is_file($documentPath)) {
                                        unlink($documentPath);
                                    }
                                }
                            }
                        }
                    }
                }

                $conn->query("DELETE FROM applications WHERE student_id = " . $safeId);
                $conn->query("DELETE FROM students WHERE id = " . $safeId);
            }

            header("Location: admin.php");
            exit;
        }

        $result = $conn->query("SELECT * FROM students ORDER BY id DESC");
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $conn->query(
            "CREATE TABLE IF NOT EXISTS applications (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                student_id BIGINT UNSIGNED NOT NULL,
                scheme VARCHAR(150) NOT NULL,
                eligibility_answers LONGTEXT NOT NULL,
                documents LONGTEXT NOT NULL,
                application_status VARCHAR(30) NOT NULL DEFAULT 'Submitted',
                submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $studentApplications = [];
        $applicationResult = $conn->query(
            "SELECT student_id, scheme, eligibility_answers, documents FROM applications ORDER BY id DESC"
        );
        if ($applicationResult !== false) {
            while ($applicationRow = $applicationResult->fetch_assoc()) {
                $studentApplications[(int) $applicationRow["student_id"]] = $applicationRow;
            }
        }
    }
} catch (Throwable $error) {
    error_log("Admin database error: " . $error->getMessage());
    http_response_code(503);
    ?>
    <!DOCTYPE html>
    <html>
    <head><title>Admin unavailable</title><meta name="viewport" content="width=device-width, initial-scale=1"></head>
    <body style="font-family:Arial;padding:30px">
        <h1>Admin is temporarily unavailable</h1>
        <p>Check the database server and database configuration.</p>
    </body>
    </html>
    <?php
    exit;
}

?>

<!DOCTYPE html>
<html>
<head>
    <title>Student Details</title>

    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial;
            background: #f4f7fb;
            margin: 0;
        }

        .admin-header {
            background: linear-gradient(135deg, #350412, #4b0da1);
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .admin-header h1 {
            margin: 0;
            font-size: 24px;
        }

        .portal-tabs {
            display: flex;
            gap: 10px;
        }

        .portal-tabs a {
            color: white;
            text-decoration: none;
            border: 1px solid rgba(255,255,255,.7);
            padding: 9px 14px;
            border-radius: 6px;
        }

        .portal-tabs a.active,
        .portal-tabs a:hover {
            background: white;
            color: #350412;
        }

        main {
            padding: 30px;
        }

        main h2 {
            text-align: center;
            color: #0d47a1;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            overflow-x: auto;
        }

        th, td {
            padding: 12px;
            border: 1px solid #ddd;
            text-align: center;
            white-space: nowrap;
        }

        th {
            background: #1565c0;
            color: white;
        }

        .table-wrap {
            overflow-x: auto;
        }

        .logout-form {
            text-align: right;
            margin: 0 0 16px;
        }

        .logout-form button {
            width: auto;
            padding: 10px 16px;
            background: #546e7a;
            color: white;
            border: 0;
            border-radius: 6px;
            cursor: pointer;
        }

        .delete-button {
            padding: 7px 10px;
            background: #b00020;
            color: white;
            border: 0;
            border-radius: 5px;
            cursor: pointer;
        }

        .clear-all-button {
            background: #b00020;
        }

        .admin-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .document-list {
            min-width: 220px;
            white-space: normal;
            text-align: left;
        }

        .document-list a {
            display: block;
            color: #0d47a1;
            margin: 4px 0;
        }

        @media (max-width: 700px) {
            .admin-header { align-items: flex-start; flex-direction: column; gap: 12px; }
            main { padding: 20px 12px; }
            .portal-tabs { width: 100%; }
            .portal-tabs a { flex: 1; text-align: center; }
        }
    </style>
</head>

<body>
<header class="admin-header">
    <h1>Admin Portal</h1>
    <nav class="portal-tabs" aria-label="Portal navigation">
        <a href="/">Scholarship Portal</a>
        <a class="active" href="/admin.php">Admin Portal</a>
    </nav>
</header>

<main>
<h2>Student Details</h2>

<form class="logout-form" method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["admin_csrf_token"], ENT_QUOTES, "UTF-8") ?>">
    <button type="submit" name="admin_logout" value="1">Sign Out</button>
</form>

<div class="admin-actions">
    <span><?= count($rows) ?> saved record<?= count($rows) === 1 ? "" : "s" ?></span>
    <?php if (count($rows) > 0): ?>
        <form method="post" onsubmit="return confirm('Clear all entered student details?');">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["admin_csrf_token"], ENT_QUOTES, "UTF-8") ?>">
            <button type="submit" name="clear_all" value="1" class="delete-button clear-all-button">Clear All Details</button>
        </form>
    <?php endif; ?>
</div>

<div class="table-wrap">
<table>

<tr>
    <th>ID</th>
    <th>Name</th>
    <th>Age</th>
    <th>Income</th>
    <th>Category</th>
    <th>Education</th>
    <th>State</th>
    <th>Eligibility Answers</th>
    <th>Uploaded Files</th>
    <th>Submitted At</th>
    <th>Action</th>
</tr>

<?php

foreach ($rows as $row) {

    echo "<tr>";

    echo "<td>" . htmlspecialchars($row["id"]) . "</td>";
    echo "<td>" . htmlspecialchars($row["name"]) . "</td>";
    echo "<td>" . htmlspecialchars($row["age"]) . "</td>";
    echo "<td>₹" . htmlspecialchars($row["income"]) . "</td>";
    echo "<td>" . htmlspecialchars($row["category"]) . "</td>";
    echo "<td>" . htmlspecialchars($row["education"]) . "</td>";
    echo "<td>" . htmlspecialchars($row["state"]) . "</td>";
    $answers = json_decode((string) ($row["eligibility_answers"] ?? "{}"), true);
    if (!is_array($answers) || $answers === []) {
        echo "<td>-</td>";
    } else {
        $answerParts = [];
        foreach ($answers as $answerKey => $answerValue) {
            $answerParts[] = htmlspecialchars((string) $answerKey) . ": " . htmlspecialchars((string) $answerValue);
        }
        echo "<td>" . implode("<br>", $answerParts) . "</td>";
    }
    echo "<td class=\"document-list\">";
    $application = $studentApplications[(int) $row["id"]] ?? null;
    if ($application === null) {
        echo "-";
    } else {
        $documents = json_decode((string) $application["documents"], true);
        if (!is_array($documents) || $documents === []) {
            echo "-";
        } else {
            $documentLabels = [
                "aadhaar" => "Aadhaar card",
                "incomeCertificate" => "Income certificate",
                "marksCard" => "Previous marks card",
                "collegeId" => "College ID",
                "bankPassbook" => "Bank passbook",
                "casteCertificate" => "Caste certificate",
                "swanathProof" => "Swanath proof",
            ];
            foreach ($documents as $field => $documentName) {
                if (!is_string($documentName) || !preg_match('/\A[A-Za-z0-9]+\.[A-Za-z0-9]+\z/', $documentName)) {
                    continue;
                }
                $label = $documentLabels[$field] ?? $field;
                echo "<a href=\"download_document.php?file=" . rawurlencode($documentName) . "\" target=\"_blank\">"
                    . htmlspecialchars($label) . "</a>";
            }
            $typedDocuments = $documents["_typed"] ?? [];
            if (is_array($typedDocuments)) {
                foreach ($typedDocuments as $field => $details) {
                    if (!is_string($details) || trim($details) === "") {
                        continue;
                    }
                    $label = $documentLabels[$field] ?? $field;
                    echo "<div><strong>" . htmlspecialchars($label, ENT_QUOTES, "UTF-8")
                        . " (typed):</strong> "
                        . nl2br(htmlspecialchars(trim($details), ENT_QUOTES, "UTF-8"), false)
                        . "</div>";
                }
            }
        }
    }
    echo "</td>";
    echo "<td>" . htmlspecialchars($row["submitted_at"]) . "</td>";
    echo "<td>";
    echo "<form method=\"post\" onsubmit=\"return confirm('Delete this student's entered details?');\">";
    echo "<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["admin_csrf_token"], ENT_QUOTES, "UTF-8") . "\">";
    echo "<input type=\"hidden\" name=\"delete_id\" value=\"" . htmlspecialchars((string) $row["id"], ENT_QUOTES, "UTF-8") . "\">";
    echo "<button type=\"submit\" class=\"delete-button\">Delete</button>";
    echo "</form>";
    echo "</td>";

    echo "</tr>";
}

?>

</table>
</div>
</main>

</body>
</html>