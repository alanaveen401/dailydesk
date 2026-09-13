<?php

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

$allowedStatuses = ["To Read", "Reading", "Completed"];

if ($action === "get") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }

    $stmt = $conn->prepare(
        "SELECT id, book_name, author_name, status, is_favorite, rating,
                start_date, completion_date, progress_percent, notes, created_at
         FROM books WHERE user_id = ? ORDER BY id DESC"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $books = [];
    while ($row = $result->fetch_assoc()) { $books[] = $row; }
    $stmt->close();

    // reading_goal is a newer column -- don't let a missing ALTER TABLE
    // crash the whole book list, just fall back to a default.
    $readingGoal = 12;
    $goalStmt = $conn->prepare("SELECT reading_goal FROM users WHERE id = ?");
    if ($goalStmt) {
        $goalStmt->bind_param("i", $userId);
        $goalStmt->execute();
        $goalResult = $goalStmt->get_result();
        if ($goalResult && $goalResult->num_rows > 0) {
            $goalRow = $goalResult->fetch_assoc();
            if (isset($goalRow["reading_goal"])) {
                $readingGoal = (int)$goalRow["reading_goal"];
            }
        }
        $goalStmt->close();
    }

    $conn->close();

    echo json_encode(["success" => true, "books" => $books, "readingGoal" => $readingGoal]);
    exit;
}

if ($action === "add") {
    $userId = $data["userId"] ?? "";
    $bookName = trim($data["bookName"] ?? "");
    $authorName = trim($data["authorName"] ?? "");
    $status = trim($data["status"] ?? "To Read");

    if (!in_array($status, $allowedStatuses)) {
        $status = "To Read";
    }

    if ($userId === "" || $bookName === "") {
        echo json_encode(["success" => false, "message" => "Please fill all required fields"]);
        exit;
    }

    $progress = $status === "Completed" ? 100 : 0;
    $startDate = $status !== "To Read" ? date("Y-m-d") : null;
    $completionDate = $status === "Completed" ? date("Y-m-d") : null;

    $stmt = $conn->prepare(
        "INSERT INTO books (user_id, book_name, author_name, status, progress_percent, start_date, completion_date)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("isssiss", $userId, $bookName, $authorName, $status, $progress, $startDate, $completionDate);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "bookId" => $stmt->insert_id]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not add book: " . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "startReading") {
    $bookId = $data["bookId"] ?? "";
    if ($bookId === "") { echo json_encode(["success" => false, "message" => "Missing book"]); exit; }

    // only set start_date if it isn't already set, so re-triggering this
    // (or an edit later) doesn't overwrite a date the user chose themselves
    $stmt = $conn->prepare("UPDATE books SET status = 'Reading', start_date = COALESCE(start_date, CURDATE()) WHERE id = ?");
    $stmt->bind_param("i", $bookId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "complete") {
    $bookId = $data["bookId"] ?? "";
    if ($bookId === "") { echo json_encode(["success" => false, "message" => "Missing book"]); exit; }

    $stmt = $conn->prepare("UPDATE books SET status = 'Completed', completion_date = CURDATE(), progress_percent = 100 WHERE id = ?");
    $stmt->bind_param("i", $bookId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "toggleFavorite") {
    $bookId = $data["bookId"] ?? "";
    if ($bookId === "") { echo json_encode(["success" => false, "message" => "Missing book"]); exit; }

    $stmt = $conn->prepare("UPDATE books SET is_favorite = NOT is_favorite WHERE id = ?");
    $stmt->bind_param("i", $bookId);
    if ($stmt->execute()) {
        $getStmt = $conn->prepare("SELECT is_favorite FROM books WHERE id = ?");
        $getStmt->bind_param("i", $bookId);
        $getStmt->execute();
        $isFav = (bool)$getStmt->get_result()->fetch_assoc()["is_favorite"];
        $getStmt->close();
        echo json_encode(["success" => true, "isFavorite" => $isFav]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not update favorite"]);
    }
    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "update") {
    $bookId = $data["bookId"] ?? "";
    $bookName = trim($data["bookName"] ?? "");
    $authorName = trim($data["authorName"] ?? "");
    $status = trim($data["status"] ?? "To Read");
    $rating = (int)($data["rating"] ?? 0);
    $isFavorite = !empty($data["isFavorite"]) ? 1 : 0;
    $startDate = trim($data["startDate"] ?? "") ?: null;
    $completionDate = trim($data["completionDate"] ?? "") ?: null;
    $progress = (int)($data["progressPercent"] ?? 0);
    $notes = trim($data["notes"] ?? "");

    if ($bookId === "" || $bookName === "") {
        echo json_encode(["success" => false, "message" => "Book name is required"]);
        exit;
    }
    if (!in_array($status, $allowedStatuses)) { $status = "To Read"; }
    if ($rating < 0) $rating = 0;
    if ($rating > 5) $rating = 5;
    if ($progress < 0) $progress = 0;
    if ($progress > 100) $progress = 100;

    // if the book is being marked Completed but no completion date was
    // explicitly chosen, default it to today rather than leaving it NULL --
    // otherwise a "Completed" book silently never counts toward the yearly goal
    if ($status === "Completed" && $completionDate === null) {
        $completionDate = date("Y-m-d");
    }

    $stmt = $conn->prepare(
        "UPDATE books SET book_name = ?, author_name = ?, status = ?, rating = ?,
            is_favorite = ?, start_date = ?, completion_date = ?, progress_percent = ?, notes = ?
         WHERE id = ?"
    );
    $stmt->bind_param(
        "sssiissisi",
        $bookName, $authorName, $status, $rating,
        $isFavorite, $startDate, $completionDate, $progress, $notes, $bookId
    );

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not update book"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "delete") {
    $bookId = $data["bookId"] ?? "";
    if ($bookId === "") { echo json_encode(["success" => false, "message" => "Missing book"]); exit; }

    $stmt = $conn->prepare("DELETE FROM books WHERE id = ?");
    $stmt->bind_param("i", $bookId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "setGoal") {
    $userId = $data["userId"] ?? "";
    $goal = (int)($data["goal"] ?? 0);

    if ($userId === "" || $goal <= 0 || $goal > 999) {
        echo json_encode(["success" => false, "message" => "Please enter a valid goal (1-999)"]);
        exit;
    }

    $stmt = $conn->prepare("UPDATE users SET reading_goal = ? WHERE id = ?");
    $stmt->bind_param("ii", $goal, $userId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close();
    $conn->close();
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);
?>