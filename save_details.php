<?php

header("Content-Type: text/plain; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo "Use POST to save details.";
    exit;
}

session_set_cookie_params([
    "httponly" => true,
    "secure" => (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
    ),
    "samesite" => "Lax",
]);
session_start();

if (!isset($_SESSION["student_user"])) {
    http_response_code(401);
    echo "Sign in to save student details.";
    exit;
}

require_once "eligibility_rules.php";

$validation = validateScholarshipInput($_POST);
if ($validation["errors"] !== []) {
    http_response_code(422);
    echo implode(" ", $validation["errors"]);
    exit;
}

try {
    $student = $validation["student"];
    require_once __DIR__ . DIRECTORY_SEPARATOR . "storage.php";
    $sqliteDirectory = scholarshipStorageDirectory("data");
    $conn = new PDO(
        "sqlite:" . $sqliteDirectory . DIRECTORY_SEPARATOR . "scholarship_portal.sqlite",
        null,
        null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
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

    $answersJson = json_encode(
        array_diff_key($_POST, array_flip(["name", "age", "income", "category", "education", "state"])),
        JSON_UNESCAPED_UNICODE
    );
    if ($answersJson === false) {
        throw new RuntimeException("Unable to encode eligibility answers.");
    }

    $existing = $conn->prepare(
        "SELECT id FROM students
         WHERE name = ? AND age = ? AND income = ? AND category = ? AND education = ? AND state = ?
         ORDER BY id DESC LIMIT 1"
    );
    $existing->execute([
        $student["name"], $student["age"], $student["income"],
        $student["category"], $student["education"], $student["state"],
    ]);
    $existingId = $existing->fetchColumn();

    if ($existingId !== false) {
        $statement = $conn->prepare(
            "UPDATE students SET eligibility_answers = ?, submitted_at = CURRENT_TIMESTAMP WHERE id = ?"
        );
        $statement->execute([$answersJson, (int) $existingId]);
    } else {
        $statement = $conn->prepare(
            "INSERT INTO students (name, age, income, category, education, state, eligibility_answers)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $statement->execute([
            $student["name"], $student["age"], $student["income"],
            $student["category"], $student["education"], $student["state"], $answersJson,
        ]);
    }

    echo "Details saved successfully!";
} catch (Throwable $error) {
    error_log("Unable to save student details: " . $error->getMessage());
    http_response_code(500);
    echo "Error saving details.";
}