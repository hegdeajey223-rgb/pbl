<?php

header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Use POST to check eligibility."]);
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
