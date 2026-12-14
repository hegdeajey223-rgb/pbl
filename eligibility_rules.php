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

    if (
        in_array($student["education"], ["PUC", "Diploma"], true)
        && $student["age"] <= 25
        && $student["income"] <= 350000
    ) {
        $schemes[] = "National Means-cum-Merit Scholarship";
    }

    if (
        $student["category"] === "OBC"
        && in_array($student["education"], ["PUC", "Diploma", "Undergraduate", "Postgraduate"], true)
        && $student["income"] <= 250000
    ) {
        $schemes[] = "Post Matric Scholarship for OBC Students";
    }

    if (
        $student["category"] === "Minority"
        && in_array($student["education"], ["PUC", "Diploma", "Undergraduate", "Postgraduate"], true)
        && $student["income"] <= 200000
    ) {
        $schemes[] = "Post Matric Minority Scholarship";
    }

    if (
        $answers["gender"] === "Female"
        && $student["education"] === "Postgraduate"
        && $answers["other_scholarship"] === "no"
        && $student["income"] <= 600000
    ) {
        $schemes[] = "Indira Gandhi Scholarship for Single Girl Child";
    }

    if (
        in_array($student["education"], ["Undergraduate", "Postgraduate"], true)
        && $answers["regular_course"] === "yes"
        && $answers["top_twenty"] === "yes"
    ) {
        $schemes[] = "Inspire Scholarship";
    }

    if (
        in_array($student["state"], ["Other"], true)
        && in_array($student["education"], ["Undergraduate", "Postgraduate"], true)
        && $student["income"] <= 450000
    ) {
        $schemes[] = "Ishan Uday Special Scholarship";
    }

    if (
        in_array($student["education"], ["Diploma", "Undergraduate", "Postgraduate"], true)
        && $answers["regular_course"] === "yes"
        && $answers["other_scholarship"] === "no"
        && $student["income"] <= 450000
    ) {
        $schemes[] = "Prime Minister's Scholarship Scheme";
    }

    if (
        $answers["gender"] === "Female"
        && $student["education"] === "Undergraduate"
        && $answers["regular_course"] === "yes"
        && $student["income"] <= 600000
    ) {
        $schemes[] = "Kotak Kanya Scholarship";
    }

    if (
        $student["education"] === "Undergraduate"
        && $answers["regular_course"] === "yes"
        && $student["income"] <= 600000
    ) {
        $schemes[] = "Reliance Foundation Undergraduate Scholarship";
    }

    if (
        in_array($student["education"], ["PUC", "Diploma", "Undergraduate"], true)
        && $student["age"] >= 17
        && $student["income"] <= 400000
    ) {
        $schemes[] = "Tata Capital Pankh Scholarship";
    }

    if (
        $student["income"] <= 600000
        && in_array($student["education"], ["PUC", "Diploma", "Undergraduate", "Postgraduate"], true)
        && $answers["regular_course"] === "yes"
    ) {
        $schemes[] = "HDFC Bank Parivartan ECSS Scholarship";
    }

    if (
        in_array($student["category"], ["SC", "ST"], true)
        && in_array($student["education"], ["PUC", "Diploma", "Undergraduate", "Postgraduate"], true)
        && $answers["caste_certificate"] === "yes"
        && $student["income"] <= 250000
    ) {
        $schemes[] = "Dr. Ambedkar Post-Matric Scholarship";
    }

    if (
        $student["category"] === "SC"
        && $student["education"] === "Postgraduate"
        && $answers["caste_certificate"] === "yes"
        && $student["income"] <= 800000
    ) {
        $schemes[] = "Central Sector Scheme of Top Class Education for SC";
    }

    if (
        in_array($student["education"], ["PUC", "Diploma", "Undergraduate", "Postgraduate"], true)
        && $student["income"] <= 300000
    ) {
        $schemes[] = "Post-Matric Scholarship for Persons with Disabilities";
    }

    if (
        in_array($student["education"], ["Diploma", "Undergraduate", "Postgraduate"], true)
        && $answers["regular_course"] === "yes"
        && $answers["top_twenty"] === "yes"
        && $student["income"] <= 500000
    ) {
        $schemes[] = "ONGC Scholarship";
    }

    if (
        in_array($student["education"], ["PUC", "Diploma", "Undergraduate"], true)
        && $student["income"] <= 400000
        && $answers["regular_course"] === "yes"
    ) {
        $schemes[] = "LIC Golden Jubilee Scholarship";
    }

    if (
        $student["education"] === "Postgraduate"
        && $answers["top_twenty"] === "yes"
        && $student["income"] <= 600000
    ) {
        $schemes[] = "National Overseas Scholarship";
    }

    if (
        $student["education"] === "Postgraduate"
        && $answers["regular_course"] === "yes"
        && $answers["top_twenty"] === "yes"
    ) {
        $schemes[] = "UGC PG Scholarship for University Rank Holders";
    }

    if (
        $eligibleAicteCourse
        && $student["income"] <= 800000
    ) {
        $schemes[] = "AICTE Saksham Scholarship";
    }

    if (
        $student["education"] === "PUC"
        && $answers["top_twenty"] === "yes"
        && $answers["other_scholarship"] === "no"
        && $student["income"] <= 500000
    ) {
        $schemes[] = "CBSE Merit Scholarship Scheme";
    }

    return [
        "errors" => [],
        "student" => $student,
        "answers" => $answers,
        "schemes" => $schemes,
    ];
}
