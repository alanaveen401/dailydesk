<?php

header("Content-Type: application/json");
date_default_timezone_set("Asia/Kolkata");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "get") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }
    $stmt = $conn->prepare("SELECT id, entry_date, mood, entry_text, entry_time FROM diary WHERE user_id = ? ORDER BY entry_date DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $entries = [];
    while ($row = $result->fetch_assoc()) { $entries[] = $row; }
    echo json_encode(["success" => true, "entries" => $entries]);
    $stmt->close(); $conn->close(); exit;
}

if ($action === "add") {
    $userId = $data["userId"] ?? "";
    $mood = trim($data["mood"] ?? "");
    $entryText = trim($data["entryText"] ?? "");
    $entryDate = date("Y-m-d");
    $entryTime = date("H:i");
    if ($userId === "" || $entryText === "") { echo json_encode(["success" => false, "message" => "Please write something"]); exit; }

    $check = $conn->prepare("SELECT id FROM diary WHERE user_id = ? AND entry_date = ?");
    $check->bind_param("is", $userId, $entryDate);
    $check->execute(); $check->store_result();
    if ($check->num_rows > 0) { echo json_encode(["success" => false, "message" => "You already wrote today's diary."]); $check->close(); $conn->close(); exit; }
    $check->close();

    $stmt = $conn->prepare("INSERT INTO diary (user_id, entry_date, mood, entry_text, entry_time) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $userId, $entryDate, $mood, $entryText, $entryTime);
    if ($stmt->execute()) {
        echo json_encode(["success" => true, "entryId" => $stmt->insert_id, "entryDate" => $entryDate, "entryTime" => $entryTime]);
    } else { echo json_encode(["success" => false, "message" => "Could not save diary entry"]); }
    $stmt->close(); $conn->close(); exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);
?>