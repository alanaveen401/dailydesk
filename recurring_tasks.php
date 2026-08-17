<?php
header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

$allowedCategories = ["Work", "Study", "Personal", "Health", "Other"];

if ($action === "get") {
    $userId = $data["userId"] ?? "";
    $stmt = $conn->prepare("SELECT id, task_name, category FROM recurring_tasks WHERE user_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $tasks = [];
    while ($row = $result->fetch_assoc()) { $tasks[] = $row; }
    echo json_encode(["success" => true, "tasks" => $tasks]);
    $stmt->close(); $conn->close(); exit;
}

if ($action === "add") {
    $userId = $data["userId"] ?? "";
    $taskName = trim($data["taskName"] ?? "");
    $category = trim($data["category"] ?? "Other");

    if (!in_array($category, $allowedCategories)) {
        $category = "Other";
    }

    if ($userId === "" || $taskName === "") { echo json_encode(["success" => false, "message" => "Invalid data"]); exit; }
    $stmt = $conn->prepare("INSERT INTO recurring_tasks (user_id, task_name, category) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $userId, $taskName, $category);
    if ($stmt->execute()) { echo json_encode(["success" => true, "taskId" => $stmt->insert_id]); }
    else { echo json_encode(["success" => false, "message" => "Could not add"]); }
    $stmt->close(); $conn->close(); exit;
}

if ($action === "delete") {
    $taskId = $data["taskId"] ?? "";
    $stmt = $conn->prepare("DELETE FROM recurring_tasks WHERE id = ?");
    $stmt->bind_param("i", $taskId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close(); $conn->close(); exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);
?>