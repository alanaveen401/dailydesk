<?php
// Never print PHP warnings/notices into the response -- they corrupt the JSON.
ini_set("display_errors", "0");
error_reporting(E_ALL);
ob_start(); // swallow any stray output (BOM, whitespace, warnings from conn.php)

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

// Always answer with clean JSON, whatever happens.
function respond($payload) {
    if (ob_get_length() !== false) { ob_clean(); }
    echo json_encode($payload);
    exit;
}

// Make mysqli throw exceptions so failures can be caught and reported as JSON
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Set to false once everything works, to hide technical details from visitors
$DEBUG = true;

try {
    require __DIR__ . "/conn.php";   // must define $conn (mysqli)

    if (!isset($conn) || !($conn instanceof mysqli)) {
        respond(["success" => false, "message" => "conn.php did not create a \$conn mysqli object"]);
    }
    $conn->set_charset("utf8mb4");

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) { $data = []; }
    $action = $data["action"] ?? "";

    $allowedStatuses = ["Reading", "Completed"];

    if ($action === "get") {
        $userId = (int)($data["userId"] ?? 0);
        if ($userId <= 0) { respond(["success" => false, "message" => "Missing user"]); }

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

        // reading_goal is a newer column -- fall back to a default if it is missing
        $readingGoal = 12;
        try {
            $goalStmt = $conn->prepare("SELECT reading_goal FROM users WHERE id = ?");
            $goalStmt->bind_param("i", $userId);
            $goalStmt->execute();
            $goalResult = $goalStmt->get_result();
            if ($goalResult && $goalResult->num_rows > 0) {
                $goalRow = $goalResult->fetch_assoc();
                if (isset($goalRow["reading_goal"])) { $readingGoal = (int)$goalRow["reading_goal"]; }
            }
            $goalStmt->close();
        } catch (mysqli_sql_exception $e) {
            // column missing -- keep default
        }

        respond(["success" => true, "books" => $books, "readingGoal" => $readingGoal]);
    }

    if ($action === "add") {
        $userId = (int)($data["userId"] ?? 0);
        $bookName = trim($data["bookName"] ?? "");
        $authorName = trim($data["authorName"] ?? "");
        $status = trim($data["status"] ?? "Reading");
        if (!in_array($status, $allowedStatuses)) { $status = "Reading"; }

        if ($userId <= 0 || $bookName === "") {
            respond(["success" => false, "message" => "Please fill all required fields"]);
        }

        $progress = $status === "Completed" ? 100 : 0;
        $startDate = date("Y-m-d");
        $completionDate = $status === "Completed" ? date("Y-m-d") : null;

        $stmt = $conn->prepare(
            "INSERT INTO books (user_id, book_name, author_name, status, progress_percent, start_date, completion_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("isssiss", $userId, $bookName, $authorName, $status, $progress, $startDate, $completionDate);
        $stmt->execute();
        $newId = $stmt->insert_id;
        $stmt->close();
        respond(["success" => true, "bookId" => $newId]);
    }

    if ($action === "complete") {
        $bookId = (int)($data["bookId"] ?? 0);
        if ($bookId <= 0) { respond(["success" => false, "message" => "Missing book"]); }

        $stmt = $conn->prepare("UPDATE books SET status = 'Completed', completion_date = CURDATE(), progress_percent = 100 WHERE id = ?");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        $stmt->close();
        respond(["success" => true]);
    }

    if ($action === "toggleFavorite") {
        $bookId = (int)($data["bookId"] ?? 0);
        if ($bookId <= 0) { respond(["success" => false, "message" => "Missing book"]); }

        $stmt = $conn->prepare("UPDATE books SET is_favorite = IF(is_favorite = 1, 0, 1) WHERE id = ?");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        $stmt->close();

        $getStmt = $conn->prepare("SELECT is_favorite FROM books WHERE id = ?");
        $getStmt->bind_param("i", $bookId);
        $getStmt->execute();
        $row = $getStmt->get_result()->fetch_assoc();
        $getStmt->close();

        respond(["success" => true, "isFavorite" => $row ? (bool)$row["is_favorite"] : false]);
    }

    if ($action === "update") {
        $bookId = (int)($data["bookId"] ?? 0);
        $bookName = trim($data["bookName"] ?? "");
        $authorName = trim($data["authorName"] ?? "");
        $status = trim($data["status"] ?? "Reading");
        $rating = (int)($data["rating"] ?? 0);
        $isFavorite = !empty($data["isFavorite"]) ? 1 : 0;
        $startDate = trim($data["startDate"] ?? "") ?: null;
        $completionDate = trim($data["completionDate"] ?? "") ?: null;
        $progress = (int)($data["progressPercent"] ?? 0);
        $notes = trim($data["notes"] ?? "");

        if ($bookId <= 0 || $bookName === "") {
            respond(["success" => false, "message" => "Book name is required"]);
        }
        if (!in_array($status, $allowedStatuses)) { $status = "Reading"; }
        $rating = max(0, min(5, $rating));
        $progress = max(0, min(100, $progress));

        // a Completed book with no completion date defaults to today so it counts toward the goal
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
        $stmt->execute();
        $stmt->close();
        respond(["success" => true]);
    }

    if ($action === "delete") {
        $bookId = (int)($data["bookId"] ?? 0);
        if ($bookId <= 0) { respond(["success" => false, "message" => "Missing book"]); }

        $stmt = $conn->prepare("DELETE FROM books WHERE id = ?");
        $stmt->bind_param("i", $bookId);
        $stmt->execute();
        $stmt->close();
        respond(["success" => true]);
    }

    if ($action === "setGoal") {
        $userId = (int)($data["userId"] ?? 0);
        $goal = (int)($data["goal"] ?? 0);

        if ($userId <= 0 || $goal <= 0 || $goal > 999) {
            respond(["success" => false, "message" => "Please enter a valid goal (1-999)"]);
        }

        $stmt = $conn->prepare("UPDATE users SET reading_goal = ? WHERE id = ?");
        $stmt->bind_param("ii", $goal, $userId);
        $stmt->execute();
        $stmt->close();
        respond(["success" => true]);
    }

    respond(["success" => false, "message" => "Invalid request"]);

} catch (Throwable $e) {
    respond([
        "success" => false,
        "message" => $DEBUG ? ("Server error: " . $e->getMessage()) : "Server error. Please try again."
    ]);
}