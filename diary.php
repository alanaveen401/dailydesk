<?php

// XAMPP's default PHP timezone is often UTC/system-default, not IST --
// force it explicitly so entry dates/times always match real Indian time
date_default_timezone_set('Asia/Kolkata');

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "get") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }

    $stmt = $conn->prepare(
        "SELECT entry_date, mood, entry_text, entry_time, tags FROM diary
         WHERE user_id = ? ORDER BY entry_date DESC"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $entries = [];
    while ($row = $result->fetch_assoc()) { $entries[] = $row; }
    $stmt->close();
    $conn->close();

    echo json_encode(["success" => true, "entries" => $entries]);
    exit;
}

if ($action === "add") {
    $userId = $data["userId"] ?? "";
    $mood = trim($data["mood"] ?? "");
    $entryText = trim($data["entryText"] ?? "");
    $tags = trim($data["tags"] ?? "");

    if ($userId === "" || $entryText === "") {
        echo json_encode(["success" => false, "message" => "Please write something before saving."]);
        exit;
    }

    $today = date("Y-m-d");
    $now = date("h:i A");

    // one entry per day, matching the unique constraint on the table
    $checkStmt = $conn->prepare("SELECT id FROM diary WHERE user_id = ? AND entry_date = ?");
    $checkStmt->bind_param("is", $userId, $today);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    if ($checkResult->num_rows > 0) {
        echo json_encode(["success" => false, "message" => "You've already written today's entry."]);
        $checkStmt->close();
        $conn->close();
        exit;
    }
    $checkStmt->close();

    $stmt = $conn->prepare(
        "INSERT INTO diary (user_id, entry_date, mood, entry_text, entry_time, tags)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("isssss", $userId, $today, $mood, $entryText, $now, $tags);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "entryDate" => $today, "entryTime" => $now]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not save diary entry."]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);
?>