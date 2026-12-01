<?php

session_set_cookie_params([
    "httponly" => true,
    "secure" => (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
    ),
    "samesite" => "Strict",
]);
session_start();

if (empty($_SESSION["admin_authenticated"])) {
    http_response_code(403);
    exit("Administrator sign-in is required.");
}

$fileName = $_GET["file"] ?? "";
if (!is_string($fileName) || !preg_match('/\A[A-Za-z0-9]+\.[A-Za-z0-9]+\z/', $fileName)) {
    http_response_code(400);
    exit("Invalid document name.");
}

include __DIR__ . DIRECTORY_SEPARATOR . "db.php";

$documentFound = false;
if ($databaseDriver === "sqlite") {
    $statement = $conn->prepare("SELECT documents FROM applications");
    $statement->execute();
    foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $documentsJson) {
        $documents = json_decode((string) $documentsJson, true);
        if (is_array($documents) && in_array($fileName, $documents, true)) {
            $documentFound = true;
            break;
        }
    }
} else {
    $safeFileName = $conn->real_escape_string($fileName);
    $result = $conn->query("SELECT documents FROM applications");
    if ($result !== false) {
        while ($row = $result->fetch_assoc()) {
            $documents = json_decode((string) $row["documents"], true);
            if (is_array($documents) && in_array($fileName, $documents, true)) {
                $documentFound = true;
                break;
            }
        }
    }
}

$filePath = scholarshipStorageDirectory("uploads") . DIRECTORY_SEPARATOR . $fileName;
if (!$documentFound || !is_file($filePath)) {
    http_response_code(404);
    exit("Document not found.");
}

$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
$mimeTypes = [
    "pdf" => "application/pdf",
    "jpg" => "image/jpeg",
    "jpeg" => "image/jpeg",
    "png" => "image/png",
];

header("Content-Type: " . ($mimeTypes[$extension] ?? "application/octet-stream"));
header("Content-Disposition: inline; filename=\"" . $fileName . "\"");
header("Content-Length: " . filesize($filePath));
header("X-Content-Type-Options: nosniff");
readfile($filePath);
