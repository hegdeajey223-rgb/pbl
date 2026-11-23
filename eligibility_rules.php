<?php

function validateScholarshipInput(array $input): array
{
    $errors = [];
    $nameValue = $input["name"] ?? "";
    $ageInput = $input["age"] ?? "";
    $incomeInput = $input["income"] ?? "";
    $name = is_string($nameValue) ? trim($nameValue) : "";
    $ageValue = is_scalar($ageInput) ? (string) $ageInput : "";
    $incomeValue = is_scalar($incomeInput) ? (string) $incomeInput : "";

    if ($name === "" || strlen($name) > 300 || !preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s.'-]*$/u", $name)) {
        $errors[] = "Enter a valid student name.";
    }

    if (!preg_match("/^\\d{1,3}$/", $ageValue) || (int) $ageValue < 1 || (int) $ageValue > 120) {
        $errors[] = "Enter an age between 1 and 120.";
    }

    if (!preg_match("/^\\d{1,12}$/", $incomeValue)) {
        $errors[] = "Enter annual family income as a non-negative whole number in rupees.";
    }

    $allowed = [
        "category" => ["General", "OBC", "SC", "ST", "Minority"],
        "education" => ["PUC", "Diploma", "Undergraduate", "Postgraduate"],
        "state" => ["Karnataka", "Kerala", "Tamil Nadu", "Maharashtra", "Other"],
        "gender" => ["Female", "Male", "Other"],
        "course_entry" => ["first_year", "second_year_lateral", "other"],
        "technical_course" => ["yes", "no"],
        "aicte_approved" => ["yes", "no"],
        "regular_course" => ["yes", "no"],
        "top_twenty" => ["yes", "no"],
        "other_scholarship" => ["yes", "no"],
        "pragati_family_limit" => ["yes", "no"],
        "swanath_basis" => ["none", "orphan", "covid", "martyrdom"],
        "caste_certificate" => ["yes", "no"],
    ];

    $answers = [];
    foreach ($allowed as $field => $values) {
        $inputValue = $input[$field] ?? "";
        $value = is_scalar($inputValue) ? (string) $inputValue : "";
        if (!in_array($value, $values, true)) {
            $errors[] = "Select a valid value for " . str_replace("_", " ", $field) . ".";
        }
        $answers[$field] = $value;
    }

    if ($errors !== []) {
        return ["errors" => $errors];
    }

    $student = [
        "name" => $name,
        "age" => (int) $ageValue,
        "income" => (int) $incomeValue,
        "category" => (string) $input["category"],
        "education" => (string) $input["education"],
        "state" => (string) $input["state"],
    ];

    $schemes = [];
    if (
        $student["education"] === "Undergraduate"
        && $answers["course_entry"] === "first_year"
        && $answers["regular_course"] === "yes"
        && $answers["top_twenty"] === "yes"
        && $answers["other_scholarship"] === "no"
        && $student["income"] <= 450000
    ) {
        $schemes[] = "PM-USP Central Sector Scholarship";
    }

    $eligibleAicteCourse = $answers["technical_course"] === "yes"
        && $answers["aicte_approved"] === "yes"
        && in_array($answers["course_entry"], ["first_year", "second_year_lateral"], true);

    if (
        $answers["gender"] === "Female"
        && $eligibleAicteCourse
        && $answers["pragati_family_limit"] === "yes"
        && $student["income"] <= 800000
    ) {
        $schemes[] = "AICTE Pragati Scholarship";
    }

    if (
        $answers["swanath_basis"] !== "none"
        && $eligibleAicteCourse
        && $student["income"] <= 800000
    ) {
        $schemes[] = "AICTE Swanath Scholarship";
    }

    if (
        in_array($student["category"], ["SC", "ST"], true)
        && $answers["caste_certificate"] === "yes"
        && $student["income"] <= 250000
    ) {
        $schemes[] = "SC / ST Student Scholarship";
    }

    return [
        "errors" => [],
        "student" => $student,
        "answers" => $answers,
        "schemes" => $schemes,
    ];
}
