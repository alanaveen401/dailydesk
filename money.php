<?php

header("Content-Type: application/json");
require "conn.php";

$data = json_decode(file_get_contents("php://input"), true);
$action = $data["action"] ?? "";

if ($action === "get") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }

    $balanceStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
    $balanceStmt->bind_param("i", $userId);
    $balanceStmt->execute();
    $balanceResult = $balanceStmt->get_result();
    $balance = $balanceResult->num_rows > 0 ? $balanceResult->fetch_assoc()["amount"] : 0;
    $balanceStmt->close();

    // ── Only THIS MONTH's expenses -- used for the visible list, the
    // category donut chart, AND the "This Month" total below. One query,
    // one source of truth, so these three things can never drift apart. ──
    $stmt = $conn->prepare(
        "SELECT id, amount, category, expense_name FROM transactions
         WHERE user_id = ? AND transaction_type = 'Expense'
         AND MONTH(transaction_date) = MONTH(CURDATE())
         AND YEAR(transaction_date) = YEAR(CURDATE())
         ORDER BY id ASC"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $expenses = [];
    $totalExpensesThisMonth = 0;
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
        $totalExpensesThisMonth += (float)$row["amount"];
    }
    $stmt->close();

    $savingsStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
    $savingsStmt->bind_param("i", $userId);
    $savingsStmt->execute();
    $savingsResult = $savingsStmt->get_result();
    $savings = $savingsResult->num_rows > 0 ? $savingsResult->fetch_assoc()["amount"] : 0;
    $savingsStmt->close();

    $conn->close();

    echo json_encode([
        "success" => true,
        "balance" => $balance,
        "expenses" => $expenses,
        "savings" => $savings,
        "totalExpensesThisMonth" => $totalExpensesThisMonth
    ]);
    exit;
}

if ($action === "addBalance") {
    $userId = $data["userId"] ?? "";
    $amount = $data["amount"] ?? 0;
    if ($userId === "" || $amount <= 0) { echo json_encode(["success" => false, "message" => "Invalid amount"]); exit; }

    $stmt = $conn->prepare("INSERT INTO balances (user_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)");
    $stmt->bind_param("id", $userId, $amount);
    if ($stmt->execute()) {
        $getStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
        $getStmt->bind_param("i", $userId);
        $getStmt->execute();
        $newBalance = $getStmt->get_result()->fetch_assoc()["amount"];
        $getStmt->close();
        echo json_encode(["success" => true, "newBalance" => $newBalance]);
    } else { echo json_encode(["success" => false, "message" => "Could not add balance"]); }
    $stmt->close(); $conn->close(); exit;
}

if ($action === "addExpense") {
    $userId = $data["userId"] ?? "";
    $amount = $data["amount"] ?? 0;
    $category = trim($data["category"] ?? "");
    $expenseName = trim($data["expenseName"] ?? "");

    // keep the category to a known, icon-mapped set -- anything unexpected
    // (tampered request, old client, etc.) safely falls back to "Others"
    $allowedCategories = ["Food", "Travel", "Study", "Bills", "Shopping", "Health", "Entertainment", "Others"];
    if (!in_array($category, $allowedCategories)) {
        $category = "Others";
    }

    if ($userId === "" || $amount <= 0 || $expenseName === "") { echo json_encode(["success" => false, "message" => "Invalid expense details"]); exit; }

    $checkStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
    $checkStmt->bind_param("i", $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $currentBalance = $checkResult->num_rows > 0 ? $checkResult->fetch_assoc()["amount"] : 0;
    $checkStmt->close();

    if ($currentBalance <= 0) { echo json_encode(["success" => false, "message" => "Zero Balance"]); exit; }
    if ($amount > $currentBalance) { echo json_encode(["success" => false, "message" => "Insufficient balance"]); exit; }

    $updateStmt = $conn->prepare("UPDATE balances SET amount = amount - ? WHERE user_id = ?");
    $updateStmt->bind_param("di", $amount, $userId);
    $updateStmt->execute();
    $updateStmt->close();

    $stmt = $conn->prepare("INSERT INTO transactions (user_id, amount, category, expense_name, transaction_type) VALUES (?, ?, ?, ?, 'Expense')");
    $stmt->bind_param("idss", $userId, $amount, $category, $expenseName);
    if ($stmt->execute()) {
        $getStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
        $getStmt->bind_param("i", $userId);
        $getStmt->execute();
        $newBalance = $getStmt->get_result()->fetch_assoc()["amount"];
        $getStmt->close();
        echo json_encode(["success" => true, "transactionId" => $stmt->insert_id, "newBalance" => $newBalance]);
    } else { echo json_encode(["success" => false, "message" => "Could not add expense"]); }
    $stmt->close(); $conn->close(); exit;
}

if ($action === "deleteExpenses") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }

    // scoped to THIS MONTH only -- this button clears the current visible
    // list, it must never touch past months sitting in History
    $stmt = $conn->prepare(
        "DELETE FROM transactions WHERE user_id = ? AND transaction_type = 'Expense'
         AND MONTH(transaction_date) = MONTH(CURDATE())
         AND YEAR(transaction_date) = YEAR(CURDATE())"
    );
    $stmt->bind_param("i", $userId);
    echo json_encode(["success" => $stmt->execute()]);
    $stmt->close(); $conn->close(); exit;
}

if ($action === "addSavings") {
    $userId = $data["userId"] ?? "";
    $amount = $data["amount"] ?? 0;

    if ($userId === "" || $amount == 0) {
        echo json_encode(["success" => false, "message" => "Invalid savings amount"]);
        exit;
    }

    $checkStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
    $checkStmt->bind_param("i", $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $currentSavings = $checkResult->num_rows > 0 ? $checkResult->fetch_assoc()["amount"] : 0;
    $checkStmt->close();

    // a negative $amount means the user is withdrawing -- make sure they
    // actually have that much saved up first.
    if ($amount < 0 && abs($amount) > $currentSavings) {
        echo json_encode(["success" => false, "message" => "Insufficient savings to withdraw"]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO savings (user_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)");
    $stmt->bind_param("id", $userId, $amount);
    if ($stmt->execute()) {
        $getStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
        $getStmt->bind_param("i", $userId);
        $getStmt->execute();
        $newSavings = $getStmt->get_result()->fetch_assoc()["amount"];
        $getStmt->close();
        echo json_encode(["success" => true, "newSavings" => $newSavings]);
    } else {
        echo json_encode(["success" => false, "message" => "Could not update savings"]);
    }
    $stmt->close(); $conn->close(); exit;
}

if ($action === "getMonthlyHistory") {
    $userId = $data["userId"] ?? "";
    if ($userId === "") { echo json_encode(["success" => false, "message" => "Missing user"]); exit; }

    $stmt = $conn->prepare(
        "SELECT YEAR(transaction_date) AS yr, MONTH(transaction_date) AS mo,
                SUM(amount) AS total, COUNT(*) AS cnt
         FROM transactions
         WHERE user_id = ? AND transaction_type = 'Expense'
         GROUP BY YEAR(transaction_date), MONTH(transaction_date)
         ORDER BY yr DESC, mo DESC"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $history = [];
    while ($row = $result->fetch_assoc()) { $history[] = $row; }
    $stmt->close();
    $conn->close();

    echo json_encode(["success" => true, "history" => $history]);
    exit;
}

echo json_encode(["success" => false, "message" => "Invalid request"]);
?>