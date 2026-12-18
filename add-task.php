<?php
date_default_timezone_set('Asia/Kolkata');

header("Content-Type: application/json");
require "conn.php";
$conn->query("SET time_zone = '+05:00'");
$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "get") {

    $userId = $data["userId"] ?? "";

    if ($userId === "") {
        echo json_encode(["success" => false, "message" => "Missing user"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, task_name, status, category FROM tasks WHERE user_id = ? AND DATE(created_at) = CURDATE() ORDER BY id ASC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }

    echo json_encode(["success" => true, "tasks" => $tasks]);

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "add") {

    $userId = $data["userId"] ?? "";
    $taskName = trim($data["taskName"] ?? "");
    $category = trim($data["category"] ?? "Other");

    $allowedCategories = ["Work", "Study", "Personal", "Health", "Other"];
    if (!in_array($category, $allowedCategories)) {
        $category = "Other";
    }

    if ($userId === "" || $taskName === "") {
        echo json_encode(["success" => false, "message" => "Missing required fields"]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO tasks (user_id, task_name, status, category) VALUES (?, ?, 'Pending', ?)");
    $stmt->bind_param("iss", $userId, $taskName, $category);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "taskId" => $stmt->insert_id]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not add task"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "update") {

    $taskId = $data["taskId"] ?? "";
    $taskName = trim($data["taskName"] ?? "");
    $category = trim($data["category"] ?? "");

    if ($taskId === "" || $taskName === "") {
        echo json_encode(["success" => false, "message" => "Missing required fields"]);
        exit;
    }

    $allowedCategories = ["Work", "Study", "Personal", "Health", "Other"];

    if ($category !== "" && in_array($category, $allowedCategories)) {
        $stmt = $conn->prepare("UPDATE tasks SET task_name = ?, category = ? WHERE id = ?");
        $stmt->bind_param("ssi", $taskName, $category, $taskId);
    } else {
        $stmt = $conn->prepare("UPDATE tasks SET task_name = ? WHERE id = ?");
        $stmt->bind_param("si", $taskName, $taskId);
    }

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not update task"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "complete") {

    $taskId = $data["taskId"] ?? "";

    if ($taskId === "") {
        echo json_encode(["success" => false, "message" => "Missing task id"]);
        exit;
    }

    $stmt = $conn->prepare("UPDATE tasks SET status = 'Completed' WHERE id = ?");
    $stmt->bind_param("i", $taskId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not complete task"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "delete") {

    $taskId = $data["taskId"] ?? "";

    if ($taskId === "") {
        echo json_encode(["success" => false, "message" => "Missing task id"]);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
    $stmt->bind_param("i", $taskId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not delete task"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "deleteAll") {

    $userId = $data["userId"] ?? "";

    if ($userId === "") {
        echo json_encode(["success" => false, "message" => "Missing user"]);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM tasks WHERE user_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->bind_param("i", $userId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not delete tasks"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "getOverallProgress") {

    $userId = $data["userId"] ?? "";

    if ($userId === "") {
        echo json_encode(["success" => false, "message" => "Missing user"]);
        exit;
    }

    // group every task created in the last 30 days by the day it was created,
    // then work out what % of that day's tasks were completed -- this gives
    // a rolling "last 30 days" average rather than an all-time one.
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS day,
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS done
         FROM tasks
         WHERE user_id = ? AND created_at >= (CURDATE() - INTERVAL 30 DAY)
         GROUP BY DATE(created_at)"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $dayCount = 0;
    $pctSum = 0;

    while ($row = $result->fetch_assoc()) {
        $dayTotal = (int)$row["total"];
        $dayDone = (int)$row["done"];

        if ($dayTotal > 0) {
            $pctSum += ($dayDone / $dayTotal) * 100;
            $dayCount++;
        }
    }

    $overallPct = $dayCount > 0 ? round($pctSum / $dayCount) : 0;
    $stmt->close();

    // separately, how many distinct days has this user EVER used the task
    // manager on -- i.e. how long they've been using it, all-time.
    $totalStmt = $conn->prepare(
        "SELECT COUNT(DISTINCT DATE(created_at)) AS totalDays FROM tasks WHERE user_id = ?"
    );
    $totalStmt->bind_param("i", $userId);
    $totalStmt->execute();
    $totalRow = $totalStmt->get_result()->fetch_assoc();
    $totalDaysUsed = (int)($totalRow["totalDays"] ?? 0);
    $totalStmt->close();

    echo json_encode([
        "success" => true,
        "overallPct" => $overallPct,       // avg completion % over the last 30 days
        "daysTracked" => $dayCount,         // how many of those 30 days had tasks
        "totalDaysUsed" => $totalDaysUsed   // how many days, all-time, they've used Task Manager
    ]);

    $conn->close();
    exit;
}

if ($action === "getWeekStreak") {

    $userId = $data["userId"] ?? "";

    if ($userId === "") {
        echo json_encode(["success" => false, "message" => "Missing user"]);
        exit;
    }

    // a "streak day" = at least one task was completed that day. Since this
    // app resets the task list each day (no due dates, no carry-over), a
    // task's completed status + its creation date is enough to tell us that.
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS day,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS done
         FROM tasks
         WHERE user_id = ? AND created_at >= (CURDATE() - INTERVAL 6 DAY)
         GROUP BY DATE(created_at)"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $doneMap = [];
    while ($row = $result->fetch_assoc()) {
        $doneMap[$row["day"]] = ((int)$row["done"]) > 0;
    }
    $stmt->close();
    $conn->close();

    $week = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date("Y-m-d", strtotime("-$i day"));
        $week[] = [
            "date" => $d,
            "label" => date("D", strtotime($d)),
            "completed" => isset($doneMap[$d]) ? $doneMap[$d] : false,
            "isToday" => $i === 0
        ];
    }

    echo json_encode(["success" => true, "week" => $week]);
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);

?>