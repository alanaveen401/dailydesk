<?php

$conn = new mysqli("sql112.infinityfree.com", "if0_43599850", "Naveen15042007", "if0_43599850_desk");

if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]));
}

?>