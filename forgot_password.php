<?php

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "verify") {

    $username = trim($data["username"] ?? "");
    $email = trim($data["email"] ?? "");

    if ($username === "" || $email === "") {
        echo json_encode(["success" => false, "message" => "Please enter username and email"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND email = ?");
    $stmt->bind_param("ss", $username, $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["success" => false, "message" => "Username and email do not match our records"]);
        exit;
    }

    $user = $result->fetch_assoc();

    echo json_encode(["success" => true, "userId" => $user["id"]]);

    $stmt->close();
    $conn->close();
    exit;
}

if ($action === "reset") {

    $userId = $data["userId"] ?? "";
    $newPassword = $data["newPassword"] ?? "";

    if ($userId === "" || $newPassword === "") {
        echo json_encode(["success" => false, "message" => "Missing required information"]);
        exit;
    }

    if (strlen($newPassword) < 8) {
        echo json_encode(["success" => false, "message" => "Password must be at least 8 characters"]);
        exit;
    }

    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hashedPassword, $userId);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Password reset successfully"]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not reset password"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);

?>