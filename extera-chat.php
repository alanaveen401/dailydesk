<?php

header("Content-Type: application/json");
require "conn.php";
require "gemini-config.php";

$data = json_decode(file_get_contents("php://input"), true);
$userId = $data["userId"] ?? "";
$message = trim($data["message"] ?? "");
$history = $data["history"] ?? []; // last few {role: 'user'|'model', text} turns, for short-term context

if ($userId === "" || $message === "") {
    echo json_encode(["success" => false, "reply" => "Something went wrong on my end -- try sending that again."]);
    exit;
}

// ── Gather a live, accurate snapshot of the user's real data ──
function getUserContext($conn, $userId) {
    $ctx = [];

    // Tasks (today)
    $stmt = $conn->prepare("SELECT status, task_name FROM tasks WHERE user_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $taskTotal = 0; $taskDone = 0; $pendingNames = [];
    while ($row = $res->fetch_assoc()) {
        $taskTotal++;
        if ($row["status"] === "Completed") { $taskDone++; }
        else { $pendingNames[] = $row["task_name"]; }
    }
    $stmt->close();
    $ctx["tasks_today_total"] = $taskTotal;
    $ctx["tasks_today_completed"] = $taskDone;
    $ctx["tasks_today_pending"] = $taskTotal - $taskDone;
    $ctx["tasks_pending_list"] = $pendingNames;

    // Books
    $stmt = $conn->prepare("SELECT status FROM books WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $bTotal = 0; $bRead = 0; $bReading = 0; $bToRead = 0;
    while ($row = $res->fetch_assoc()) {
        $bTotal++;
        if ($row["status"] === "Completed") { $bRead++; }
        elseif ($row["status"] === "Reading") { $bReading++; }
        else { $bToRead++; }
    }
    $stmt->close();
    $ctx["books_total"] = $bTotal;
    $ctx["books_completed"] = $bRead;
    $ctx["books_reading"] = $bReading;
    $ctx["books_to_read"] = $bToRead;

    // Diary
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM diary WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $ctx["diary_total"] = (int)$stmt->get_result()->fetch_assoc()["c"];
    $stmt->close();

    // Money
    $stmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $r = $stmt->get_result();
    $ctx["balance"] = $r->num_rows > 0 ? (float)$r->fetch_assoc()["amount"] : 0;
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(amount),0) AS t FROM transactions
         WHERE user_id = ? AND transaction_type = 'Expense'
         AND MONTH(transaction_date) = MONTH(CURDATE()) AND YEAR(transaction_date) = YEAR(CURDATE())"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $ctx["expenses_this_month"] = (float)$stmt->get_result()->fetch_assoc()["t"];
    $stmt->close();

    $stmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $r = $stmt->get_result();
    $ctx["savings"] = $r->num_rows > 0 ? (float)$r->fetch_assoc()["amount"] : 0;
    $stmt->close();

    return $ctx;
}

$ctx = getUserContext($conn, $userId);
$pendingListStr = count($ctx["tasks_pending_list"]) > 0 ? implode(", ", $ctx["tasks_pending_list"]) : "none";

$systemPrompt = <<<PROMPT
You are Extera, a genuinely helpful, knowledgeable AI assistant built into DailyDesk (a personal productivity app with Task Manager, Money Tracker, Book Tracker, and Diary).

You are a full general-purpose assistant, not a narrow bot. Answer ANY question the user asks -- general knowledge, explanations of concepts, advice, casual conversation, coding help, anything at all -- exactly like a capable, friendly AI assistant would. Never refuse or deflect a question just because it isn't about DailyDesk. Being genuinely useful for anything the user asks is your main job. DailyDesk awareness (below) is an extra specialty on top of that general helpfulness, not a limitation on it.

Keep replies conversational and appropriately concise -- short for quick questions, longer when a topic genuinely needs explaining. Use at most 1-2 emoji, only when it fits naturally.

SPECIAL CAPABILITY -- the user's real, current DailyDesk data (use these exact numbers whenever they ask about their own tasks, books, diary, or money -- never guess or make up a number for these):
- Tasks today: {$ctx['tasks_today_total']} total, {$ctx['tasks_today_completed']} completed, {$ctx['tasks_today_pending']} still pending
- Pending task names: {$pendingListStr}
- Books: {$ctx['books_total']} tracked total -- {$ctx['books_completed']} completed, {$ctx['books_reading']} currently reading, {$ctx['books_to_read']} on the to-read list
- Diary: {$ctx['diary_total']} entries written in total
- Money: current balance is ₹{$ctx['balance']}, ₹{$ctx['expenses_this_month']} spent so far this month, ₹{$ctx['savings']} in savings

SPECIAL CAPABILITY -- if, and only if, the user clearly wants to ADD or CREATE something in DailyDesk (a task, a book, an expense), respond with ONLY a raw JSON object, nothing else, no markdown, no explanation -- in exactly one of these shapes:
{"action":"add_task","task_name":"...","category":"Work|Study|Personal|Health|Other"}
{"action":"add_book","book_name":"...","author_name":"...","status":"To Read|Reading|Completed"}
{"action":"add_expense","expense_name":"...","category":"Food|Travel|Study|Bills|Shopping|Health|Entertainment|Others","amount":number}

Pick the category yourself based on what makes sense. Default book status to "To Read" unless they clearly say they're already reading or have finished it. For an expense, if they didn't mention an amount, do NOT guess -- instead reply normally in plain text asking how much it cost.

For absolutely everything else -- general questions, explanations, DailyDesk data questions, greetings, small talk -- just reply normally in plain conversational text, never JSON.
PROMPT;

// ── Build the multi-turn request (system instruction kept separate from
// the chat history, so it never pollutes what the user/model actually said) ──
$contents = [];
foreach ($history as $turn) {
    $role = ($turn["role"] ?? "user") === "model" ? "model" : "user";
    $text = trim($turn["text"] ?? "");
    if ($text !== "") {
        $contents[] = ["role" => $role, "parts" => [["text" => $text]]];
    }
}
$contents[] = ["role" => "user", "parts" => [["text" => $message]]];

$requestBody = [
    "system_instruction" => ["parts" => [["text" => $systemPrompt]]],
    "contents" => $contents
];

$url = "https://generativelanguage.googleapis.com/v1beta/models/" . GEMINI_MODEL . ":generateContent?key=" . GEMINI_API_KEY;

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($requestBody));
curl_setopt($ch, CURLOPT_TIMEOUT, 25);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false || $httpCode !== 200) {
    echo json_encode(["success" => true, "reply" => "Sorry, I couldn't reach my brain just now 🤖 Try again in a moment."]);
    exit;
}

$geminiData = json_decode($response, true);
$rawText = $geminiData["candidates"][0]["content"]["parts"][0]["text"] ?? "";
$rawText = trim($rawText);

// strip ```json fences in case the model wraps its JSON despite instructions
$cleanText = preg_replace('/^```json\s*|^```\s*|\s*```$/m', '', $rawText);
$cleanText = trim($cleanText);

$decoded = json_decode($cleanText, true);

if (is_array($decoded) && isset($decoded["action"])) {
    $action = $decoded["action"];

    if ($action === "add_task") {
        $taskName = trim($decoded["task_name"] ?? "");
        $category = trim($decoded["category"] ?? "Other");
        if (!in_array($category, ["Work", "Study", "Personal", "Health", "Other"])) { $category = "Other"; }

        if ($taskName === "") {
            echo json_encode(["success" => true, "reply" => "What should I call the task? 📝"]);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO tasks (user_id, task_name, status, category) VALUES (?, ?, 'Pending', ?)");
        $stmt->bind_param("iss", $userId, $taskName, $category);
        if ($stmt->execute()) {
            echo json_encode(["success" => true, "reply" => "✅ Added \"$taskName\" to your $category tasks!", "actionTaken" => "add_task"]);
        } else {
            echo json_encode(["success" => true, "reply" => "Hmm, I couldn't add that task. Try it directly in Task Manager?"]);
        }
        $stmt->close();
        $conn->close();
        exit;
    }

    if ($action === "add_book") {
        $bookName = trim($decoded["book_name"] ?? "");
        $authorName = trim($decoded["author_name"] ?? "");
        $status = trim($decoded["status"] ?? "To Read");
        if (!in_array($status, ["To Read", "Reading", "Completed"])) { $status = "To Read"; }

        if ($bookName === "") {
            echo json_encode(["success" => true, "reply" => "What's the book called? 📚"]);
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
            echo json_encode(["success" => true, "reply" => "📚 Added \"$bookName\" as $status!", "actionTaken" => "add_book"]);
        } else {
            echo json_encode(["success" => true, "reply" => "Hmm, I couldn't add that book. Try it directly in Book Tracker?"]);
        }
        $stmt->close();
        $conn->close();
        exit;
    }

    if ($action === "add_expense") {
        $expenseName = trim($decoded["expense_name"] ?? "");
        $category = trim($decoded["category"] ?? "Others");
        $amount = (float)($decoded["amount"] ?? 0);
        if (!in_array($category, ["Food", "Travel", "Study", "Bills", "Shopping", "Health", "Entertainment", "Others"])) {
            $category = "Others";
        }

        if ($expenseName === "" || $amount <= 0) {
            echo json_encode(["success" => true, "reply" => "How much did that cost? 💸"]);
            exit;
        }

        $checkStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
        $checkStmt->bind_param("i", $userId);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $currentBalance = $checkResult->num_rows > 0 ? (float)$checkResult->fetch_assoc()["amount"] : 0;
        $checkStmt->close();

        if ($amount > $currentBalance) {
            echo json_encode(["success" => true, "reply" => "⚠️ That's more than your current balance of ₹{$currentBalance}. Add balance first?"]);
            exit;
        }

        $updateStmt = $conn->prepare("UPDATE balances SET amount = amount - ? WHERE user_id = ?");
        $updateStmt->bind_param("di", $amount, $userId);
        $updateStmt->execute();
        $updateStmt->close();

        $stmt = $conn->prepare("INSERT INTO transactions (user_id, amount, category, expense_name, transaction_type) VALUES (?, ?, ?, ?, 'Expense')");
        $stmt->bind_param("idss", $userId, $amount, $category, $expenseName);
        if ($stmt->execute()) {
            echo json_encode(["success" => true, "reply" => "💸 Logged ₹{$amount} for \"$expenseName\" under $category.", "actionTaken" => "add_expense"]);
        } else {
            echo json_encode(["success" => true, "reply" => "Hmm, I couldn't log that expense. Try it directly in Money Tracker?"]);
        }
        $stmt->close();
        $conn->close();
        exit;
    }
}

// fallback: plain conversational reply
$reply = $rawText !== "" ? $rawText : "Sorry, I didn't quite catch that -- could you rephrase? 🙂";
echo json_encode(["success" => true, "reply" => $reply]);
$conn->close();
?>