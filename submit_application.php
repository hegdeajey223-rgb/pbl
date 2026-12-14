<?php

header("Content-Type: application/json; charset=utf-8");

session_set_cookie_params([
    "httponly" => true,
    "secure" => (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
    ),
    "samesite" => "Lax",
]);
session_start();

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, ["error" => "Use POST to submit an application."]);
}

if (!isset($_SESSION["student_user"])) {
    respond(401, ["error" => "Sign in to submit this application."]);
}

require_once "eligibility_rules.php";

$validation = validateScholarshipInput($_POST);
if ($validation["errors"] !== []) {
    respond(422, ["error" => implode(" ", $validation["errors"])]);
}

$schemeValue = $_POST["scheme"] ?? "";
$scheme = is_string($schemeValue) ? trim($schemeValue) : "";
if ($scheme === "" || !in_array($scheme, $validation["schemes"], true)) {
    respond(422, ["error" => "This scheme does not match the submitted eligibility details."]);
}
if (($_POST["privacy_consent"] ?? "") !== "accepted") {
    respond(422, ["error" => "Consent is required before storing your application and documents."]);
}
$validation["answers"]["privacy_consent"] = "accepted";

$documentFields = [
    "aadhaar" => "Aadhaar card",
    "incomeCertificate" => "Income certificate",
    "marksCard" => "Previous marks card",
    "collegeId" => "College ID or admission proof",
    "bankPassbook" => "Bank passbook",
];

if ($scheme === "SC / ST Student Scholarship") {
    $documentFields["casteCertificate"] = "SC/ST caste certificate";
}
if ($scheme === "AICTE Swanath Scholarship") {
    $documentFields["swanathProof"] = "Swanath circumstance proof";
}

$allowedTypes = [
    "application/pdf" => "pdf",
    "image/jpeg" => "jpg",
    "image/png" => "png",
];
$maxFileSize = 1024 * 1024;
$fileInfo = new finfo(FILEINFO_MIME_TYPE);
$validatedFiles = [];
$typedDocuments = [];

foreach ($documentFields as $field => $label) {
    $detailsValue = $_POST[$field . "Details"] ?? "";
    if (!is_string($detailsValue)) {
        respond(422, ["error" => "Enter valid details for " . $label . "."]);
    }
    $details = trim($detailsValue);
    $detailsLength = preg_match_all('/./us', $details);
    if ($detailsLength === false || $detailsLength > 500) {
        respond(422, ["error" => "Details for " . $label . " must be no more than 500 characters."]);
    }

    $file = $_FILES[$field] ?? null;
    if ($file !== null && !is_array($file)) {
        respond(422, ["error" => "The upload is invalid for " . $label . "."]);
    }
    $uploadError = is_array($file) ? ($file["error"] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if (!is_int($uploadError)) {
        respond(422, ["error" => "The upload is invalid for " . $label . "."]);
    }
    $hasUpload = $uploadError !== UPLOAD_ERR_NO_FILE;
    if (!$hasUpload && $details === "") {
        respond(422, ["error" => "Upload a file or enter details for " . $label . "."]);
    }
    if ($details !== "") {
        $typedDocuments[$field] = $details;
    }
    if (!$hasUpload) {
        continue;
    }

    if (
        $uploadError !== UPLOAD_ERR_OK
        || !isset($file["tmp_name"], $file["size"])
        || !is_string($file["tmp_name"])
        || !is_int($file["size"])
        || !is_uploaded_file($file["tmp_name"])
    ) {
        respond(422, ["error" => "The upload failed for " . $label . "."]);
    }
    if ($file["size"] < 1 || $file["size"] > $maxFileSize) {
        respond(422, ["error" => $label . " must be no larger than 1 MB."]);
    }

    $mime = $fileInfo->file($file["tmp_name"]);
    if (!isset($allowedTypes[$mime])) {
        respond(422, ["error" => $label . " must be a PDF, JPG, JPEG, or PNG file."]);
    }

    $validatedFiles[$field] = [
        "temporary_path" => $file["tmp_name"],
        "extension" => $allowedTypes[$mime],
        "label" => $label,
    ];
}

require_once __DIR__ . DIRECTORY_SEPARATOR . "storage.php";
try {
    $uploadDirectory = scholarshipStorageDirectory("uploads");
} catch (Throwable $error) {
    error_log("Unable to create the private application upload directory.");
    respond(500, ["error" => "The application service could not prepare secure document storage."]);
}

$movedFiles = [];
try {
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
                submitted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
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
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS application_references (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $highestExistingApplication = (int) $conn->query(
            "SELECT COALESCE(MAX(id), 0) FROM applications"
        )->fetchColumn();
        $highestReference = (int) $conn->query(
            "SELECT COALESCE(MAX(id), 0) FROM application_references"
        )->fetchColumn();
        if ($highestReference < $highestExistingApplication) {
            $seedReference = $conn->prepare("INSERT INTO application_references (id) VALUES (?)");
            $seedReference->execute([$highestExistingApplication]);
        }

        $conn->beginTransaction();
        $student = $validation["student"];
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
            $studentId = (int) $existingId;
        } else {
            $statement = $conn->prepare(
                "INSERT INTO students (name, age, income, category, education, state) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $statement->execute([
                $student["name"], $student["age"], $student["income"],
                $student["category"], $student["education"], $student["state"],
            ]);
            $studentId = (int) $conn->lastInsertId();
        }

        $storedDocuments = [];
        foreach ($validatedFiles as $field => $file) {
            $storedName = bin2hex(random_bytes(24)) . "." . $file["extension"];
            $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
            if (!move_uploaded_file($file["temporary_path"], $destination)) {
                throw new RuntimeException("Unable to store an uploaded application document.");
            }
            $movedFiles[] = $destination;
            $storedDocuments[$field] = $storedName;
        }
        if ($typedDocuments !== []) {
            $storedDocuments["_typed"] = $typedDocuments;
        }

        $answersJson = json_encode($validation["answers"], JSON_UNESCAPED_UNICODE);
        $documentsJson = json_encode($storedDocuments, JSON_UNESCAPED_UNICODE);
        if ($answersJson === false || $documentsJson === false) {
            throw new RuntimeException("Unable to encode application data.");
        }
        $referenceStatement = $conn->prepare(
            "INSERT INTO application_references DEFAULT VALUES"
        );
        $referenceStatement->execute();
        $applicationId = (int) $conn->lastInsertId();

        $statement = $conn->prepare(
            "INSERT INTO applications (id, student_id, scheme, eligibility_answers, documents) VALUES (?, ?, ?, ?, ?)"
        );
        $statement->execute([$applicationId, $studentId, $scheme, $answersJson, $documentsJson]);
        $conn->commit();

        respond(201, ["success" => true, "application_id" => $applicationId]);
} catch (RuntimeException $error) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    foreach ($movedFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    error_log($error->getMessage());
    respond(500, ["error" => "The application could not be completed. Please try again."]);
} catch (PDOException $error) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    foreach ($movedFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    error_log("Application SQLite error: " . $error->getMessage());
    respond(500, ["error" => "The application could not be saved. Please try again."]);
}

$movedFiles = [];
$conn = null;
$transactionStarted = false;
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require "db.php";

    $conn->query(
        "CREATE TABLE IF NOT EXISTS students (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(300) NOT NULL,
            age TINYINT UNSIGNED NOT NULL,
            income BIGINT UNSIGNED NOT NULL,
            category VARCHAR(30) NOT NULL,
            education VARCHAR(30) NOT NULL,
            state VARCHAR(50) NOT NULL,
            submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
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
    $conn->begin_transaction();
    $transactionStarted = true;

    $student = $validation["student"];
    $studentName = $student["name"];
    $studentAge = $student["age"];
    $studentIncome = $student["income"];
    $studentCategory = $student["category"];
    $studentEducation = $student["education"];
    $studentState = $student["state"];
    $existingStudent = $conn->prepare(
        "SELECT id FROM students
         WHERE name = ? AND age = ? AND income = ? AND category = ? AND education = ? AND state = ?
         ORDER BY id DESC LIMIT 1"
    );
    $existingStudent->bind_param(
        "siisss",
        $studentName,
        $studentAge,
        $studentIncome,
        $studentCategory,
        $studentEducation,
        $studentState
    );
    $existingStudent->execute();
    $existingResult = $existingStudent->get_result();
    $existingRow = $existingResult->fetch_assoc();
    $existingStudent->close();

    if ($existingRow !== null) {
        $studentId = (int) $existingRow["id"];
    } else {
        $studentStatement = $conn->prepare(
            "INSERT INTO students (name, age, income, category, education, state) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $studentStatement->bind_param(
            "siisss",
            $studentName,
            $studentAge,
            $studentIncome,
            $studentCategory,
            $studentEducation,
            $studentState
        );
        $studentStatement->execute();
        $studentId = $conn->insert_id;
        $studentStatement->close();
    }

    $storedDocuments = [];
    foreach ($validatedFiles as $field => $file) {
        $storedName = bin2hex(random_bytes(24)) . "." . $file["extension"];
        $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($file["temporary_path"], $destination)) {
            throw new RuntimeException("Unable to store an uploaded application document.");
        }
        $movedFiles[] = $destination;
        $storedDocuments[$field] = $storedName;
    }
    if ($typedDocuments !== []) {
        $storedDocuments["_typed"] = $typedDocuments;
    }

    $answersJson = json_encode($validation["answers"], JSON_UNESCAPED_UNICODE);
    $documentsJson = json_encode($storedDocuments, JSON_UNESCAPED_UNICODE);
    if ($answersJson === false || $documentsJson === false) {
        throw new RuntimeException("Unable to encode application data.");
    }

    $applicationStatement = $conn->prepare(
        "INSERT INTO applications (student_id, scheme, eligibility_answers, documents) VALUES (?, ?, ?, ?)"
    );
    $applicationStatement->bind_param("isss", $studentId, $scheme, $answersJson, $documentsJson);
    $applicationStatement->execute();
    $applicationId = $conn->insert_id;
    $applicationStatement->close();

    $conn->commit();
    $transactionStarted = false;
    $conn->close();

    respond(201, [
        "success" => true,
        "application_id" => $applicationId,
    ]);
} catch (mysqli_sql_exception $error) {
    if ($conn instanceof mysqli) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        $conn->close();
    }
    foreach ($movedFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    error_log("Application database error: " . $error->getMessage());
    respond(500, ["error" => "The application could not be saved. Check the database configuration and try again."]);
} catch (RuntimeException $error) {
    if ($conn instanceof mysqli) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        $conn->close();
    }
    foreach ($movedFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    error_log($error->getMessage());
    respond(500, ["error" => "The application could not be completed. Please try again."]);
}
