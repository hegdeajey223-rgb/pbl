<?php

function scholarshipStorageDirectory(string $area): string
{
    $localDirectories = [
        "data" => "private_data",
        "uploads" => "private_uploads",
    ];
    if (!isset($localDirectories[$area])) {
        throw new InvalidArgumentException("Invalid application storage area.");
    }

    $storageRoot = getenv("APP_STORAGE_DIR");
    if ($storageRoot !== false && trim($storageRoot) !== "") {
        $directory = rtrim($storageRoot, "/\\") . DIRECTORY_SEPARATOR . $area;
    } else {
        $directory = __DIR__ . DIRECTORY_SEPARATOR . $localDirectories[$area];
    }

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException("Unable to prepare private application storage.");
    }

    return $directory;
}
