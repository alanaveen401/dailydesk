<?php

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$userId = $data["userId"] ?? "";

if ($userId === "") {
    echo json_encode(["success" => false, "message" => "Missing user"]);
    exit;
}

// ── Current balance ──
$balStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
$balStmt->bind_param("i", $userId);
$balStmt->execute();
$balResult = $balStmt->get_result();
$balance = $balResult->num_rows > 0 ? $balResult->fetch_assoc()["amount"] : 0;
$balStmt->close();

// ── Total savings ──
$savStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
$savStmt->bind_param("i", $userId);
$savStmt->execute();
$savResult = $savStmt->get_result();
$savings = $savResult->num_rows > 0 ? $savResult->fetch_assoc()["amount"] : 0;
$savStmt->close();

// ── Tasks: ALL-TIME totals for the stat card + progress bar ──
$taskStmt = $conn->prepare("SELECT status FROM tasks WHERE user_id = ?");
$taskStmt->bind_param("i", $userId);
$taskStmt->execute();
$taskResult = $taskStmt->get_result();
$taskTotal = 0;
$taskDone = 0;
while ($row = $taskResult->fetch_assoc()) {
    $taskTotal++;
    if ($row["status"] === "Completed") { $taskDone++; }
}
$taskStmt->close();

// ── Pending task names for TODAY ONLY ──
// (this is the actual fix: previously this had no date filter, so it kept
// showing undone tasks from every past day forever, piling up over time)
$pendStmt = $conn->prepare(
    "SELECT task_name FROM tasks
     WHERE user_id = ? AND DATE(created_at) = CURDATE() AND status = 'Pending'
     ORDER BY id ASC LIMIT 8"
);
$pendStmt->bind_param("i", $userId);
$pendStmt->execute();
$pendResult = $pendStmt->get_result();
$recentTasks = [];
while ($row = $pendResult->fetch_assoc()) {
    $recentTasks[] = $row["task_name"];
}
$pendStmt->close();

// ── Books: all-time totals ──
$bookStmt = $conn->prepare("SELECT status FROM books WHERE user_id = ?");
$bookStmt->bind_param("i", $userId);
$bookStmt->execute();
$bookResult = $bookStmt->get_result();
$bookTotal = 0;
$bookDone = 0;
while ($row = $bookResult->fetch_assoc()) {
    $bookTotal++;
    if ($row["status"] === "Completed") { $bookDone++; }
}
$bookStmt->close();

// ── Diary: total entries ──
$diaryStmt = $conn->prepare("SELECT COUNT(*) AS c FROM diary WHERE user_id = ?");
$diaryStmt->bind_param("i", $userId);
$diaryStmt->execute();
$diaryTotal = (int)$diaryStmt->get_result()->fetch_assoc()["c"];
$diaryStmt->close();

$conn->close();

echo json_encode([
    "success" => true,
    "balance" => $balance,
    "savings" => $savings,
    "tasks" => ["done" => $taskDone, "total" => $taskTotal],
    "recentTasks" => $recentTasks,
    "books" => ["done" => $bookDone, "total" => $bookTotal],
    "diary" => ["total" => $diaryTotal]
]);
?>