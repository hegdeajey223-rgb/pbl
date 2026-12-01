<?php

header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Use POST to check eligibility."]);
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
    echo json_encode(["error" => "Sign in to check scholarship eligibility."]);
    exit;
}

require_once "eligibility_rules.php";

$result = validateScholarshipInput($_POST);
if ($result["errors"] !== []) {
    http_response_code(422);
    echo json_encode(["error" => implode(" ", $result["errors"])]);
    exit;
}

echo json_encode([
    "success" => true,
    "student" => $result["student"],
    "schemes" => $result["schemes"],
], JSON_UNESCAPED_UNICODE);
