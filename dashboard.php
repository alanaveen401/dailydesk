<?php
header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$userId = $data["userId"] ?? "";

if($userId === ""){
    echo json_encode(["success" => false, "message" => "Missing user"]);
    exit;
}

// Balance
$balStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
$balStmt->bind_param("i", $userId);
$balStmt->execute();
$balResult = $balStmt->get_result();
$balance = $balResult->num_rows > 0 ? $balResult->fetch_assoc()["amount"] : 0;
$balStmt->close();

// Tasks
$taskStmt = $conn->prepare("SELECT COUNT(*) as total, SUM(status='Completed') as done FROM tasks WHERE user_id = ?");
$taskStmt->bind_param("i", $userId);
$taskStmt->execute();
$taskRow = $taskStmt->get_result()->fetch_assoc();
$taskStmt->close();

// Books
$bookStmt = $conn->prepare("SELECT COUNT(*) as total, SUM(status='Completed') as done FROM books WHERE user_id = ?");
$bookStmt->bind_param("i", $userId);
$bookStmt->execute();
$bookRow = $bookStmt->get_result()->fetch_assoc();
$bookStmt->close();

// Diary
$diaryStmt = $conn->prepare("SELECT COUNT(*) as total FROM diary WHERE user_id = ?");
$diaryStmt->bind_param("i", $userId);
$diaryStmt->execute();
$diaryRow = $diaryStmt->get_result()->fetch_assoc();
$diaryStmt->close();

// Recent tasks (last 5 pending)
$recentStmt = $conn->prepare("SELECT task_name FROM tasks WHERE user_id = ? AND status = 'Pending' ORDER BY id DESC LIMIT 5");
$recentStmt->bind_param("i", $userId);
$recentStmt->execute();
$recentResult = $recentStmt->get_result();
$recentTasks = [];
while($row = $recentResult->fetch_assoc()) $recentTasks[] = $row["task_name"];
$recentStmt->close();

// Savings
$savStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
$savStmt->bind_param("i", $userId);
$savStmt->execute();
$savResult = $savStmt->get_result();
$savings = $savResult->num_rows > 0 ? $savResult->fetch_assoc()["amount"] : 0;
$savStmt->close();

$conn->close();

echo json_encode([
    "success" => true,
    "balance" => $balance,
    "savings" => $savings,
    "tasks" => ["total" => (int)$taskRow["total"], "done" => (int)$taskRow["done"]],
    "books" => ["total" => (int)$bookRow["total"], "done" => (int)$bookRow["done"]],
    "diary" => ["total" => (int)$diaryRow["total"]],
    "recentTasks" => $recentTasks
]);
?>