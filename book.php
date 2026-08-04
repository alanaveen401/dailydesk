<?php

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "get") {

    $userId = $data["userId"] ?? "";

    if ($userId === "") {
        echo json_encode(["success" => false, "message" => "Missing user"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, book_name, author_name, status FROM books WHERE user_id = ? ORDER BY id ASC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $books = [];
    while ($row = $result->fetch_assoc()) {
        $books[] = $row;
    }

    echo json_encode(["success" => true, "books" => $books]);

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "add") {

    $userId = $data["userId"] ?? "";
    $bookName = trim($data["bookName"] ?? "");
    $authorName = trim($data["authorName"] ?? "");
    $status = $data["status"] ?? "Reading";

    if ($userId === "" || $bookName === "" || $authorName === "") {
        echo json_encode(["success" => false, "message" => "Please fill all fields"]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO books (user_id, book_name, author_name, status) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $userId, $bookName, $authorName, $status);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "bookId" => $stmt->insert_id]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not add book"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "complete") {

    $bookId = $data["bookId"] ?? "";

    if ($bookId === "") {
        echo json_encode(["success" => false, "message" => "Missing book id"]);
        exit;
    }

    $stmt = $conn->prepare("UPDATE books SET status = 'Completed' WHERE id = ?");
    $stmt->bind_param("i", $bookId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not update book status"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "delete") {

    $bookId = $data["bookId"] ?? "";

    if ($bookId === "") {
        echo json_encode(["success" => false, "message" => "Missing book id"]);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM books WHERE id = ?");
    $stmt->bind_param("i", $bookId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not delete book"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);

?>