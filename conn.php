<?php

$conn = new mysqli("localhost", "root", "", "dailydesk", 3307);

if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]));
}

?>