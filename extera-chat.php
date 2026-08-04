<?php

// ============================================================
// Extera — AI assistant backend.
// Talks to Gemini (free tier, Flash models) and gives it scoped,
// read-only access to the logged-in user's own DailyDesk data via
// function calling. Gemini decides when it needs to look something
// up; this file is the only thing that actually touches the database.
//
// IMPORTANT: $userId always comes from the original request made by
// the logged-in browser session, never from anything Gemini itself
// returns. The model can ask "what are this user's tasks" but it can
// never choose WHICH user — that's enforced here, not by the model.
// ============================================================

// catch any stray PHP notice/warning text so it can never leak in front
// of our json_encode() below and break the response the browser reads
ob_start();

header("Content-Type: application/json");
require "conn.php";
require "gemini-config.php";

$data = json_decode(file_get_contents("php://input"), true);
$userMessage = trim($data["message"] ?? "");
$userId = $data["userId"] ?? "";
$username = trim($data["username"] ?? "");
$history = $data["history"] ?? [];

if ($userMessage === "" || $userId === "") {
    ob_end_clean();
    echo json_encode(["success" => false, "message" => "Missing message or user"]);
    exit;
}

if (GEMINI_API_KEY === "PUT_YOUR_FREE_GEMINI_API_KEY_HERE") {
    ob_end_clean();
    echo json_encode([
        "success" => true,
        "reply" => "Extera isn't connected yet — add a free Gemini API key in gemini-config.php to turn me on."
    ]);
    exit;
}

if (!function_exists("curl_init")) {
    ob_end_clean();
    echo json_encode([
        "success" => false,
        "message" => "PHP's curl extension is not enabled on this server. Open php.ini, remove the semicolon in front of extension=curl, and restart Apache."
    ]);
    exit;
}

// ------------------------------------------------------------
// Data-access functions Gemini is allowed to call.
// All of them are read-only and always scoped to $userId.
// ------------------------------------------------------------

function exteraGetTasks($conn, $userId){

    $stmt = $conn->prepare("SELECT task_name, status FROM tasks WHERE user_id = ? AND DATE(created_at) = CURDATE() ORDER BY id ASC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }
    $stmt->close();

    return ["today_tasks" => $tasks, "count" => count($tasks)];
}

function exteraGetBooks($conn, $userId){

    $stmt = $conn->prepare("SELECT book_name, author_name, status FROM books WHERE user_id = ? ORDER BY id DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $books = [];
    while ($row = $result->fetch_assoc()) {
        $books[] = $row;
    }
    $stmt->close();

    return ["books" => $books, "count" => count($books)];
}

function exteraGetDiaryEntries($conn, $userId, $limit){

    $limit = (int)$limit;
    if ($limit <= 0) { $limit = 5; }
    if ($limit > 20) { $limit = 20; }

    $stmt = $conn->prepare("SELECT entry_date, mood, entry_text FROM diary WHERE user_id = ? ORDER BY entry_date DESC LIMIT ?");
    $stmt->bind_param("ii", $userId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $entries = [];
    while ($row = $result->fetch_assoc()) {
        $entries[] = $row;
    }
    $stmt->close();

    return ["entries" => $entries, "count" => count($entries)];
}

function exteraGetMoneySummary($conn, $userId){

    $balanceStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
    $balanceStmt->bind_param("i", $userId);
    $balanceStmt->execute();
    $balanceResult = $balanceStmt->get_result();
    $balance = 0;

    if ($balanceResult->num_rows > 0) {
        $balance = $balanceResult->fetch_assoc()["amount"];
    }
    $balanceStmt->close();

    $stmt = $conn->prepare("SELECT amount, category FROM transactions WHERE user_id = ? AND transaction_type = 'Expense' ORDER BY id DESC LIMIT 15");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $expenses = [];
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
    }
    $stmt->close();

    $savingsStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
    $savingsStmt->bind_param("i", $userId);
    $savingsStmt->execute();
    $savingsResult = $savingsStmt->get_result();
    $savings = 0;

    if ($savingsResult->num_rows > 0) {
        $savings = $savingsResult->fetch_assoc()["amount"];
    }
    $savingsStmt->close();

    return ["balance" => $balance, "recent_expenses" => $expenses, "savings" => $savings];
}

function exteraRunFunction($conn, $userId, $name, $args){

    if ($name === "get_tasks") {
        return exteraGetTasks($conn, $userId);
    }
    if ($name === "get_books") {
        return exteraGetBooks($conn, $userId);
    }
    if ($name === "get_diary_entries") {
        $limit = $args["limit"] ?? 5;
        return exteraGetDiaryEntries($conn, $userId, $limit);
    }
    if ($name === "get_money_summary") {
        return exteraGetMoneySummary($conn, $userId);
    }

    return ["error" => "Unknown function"];
}

// ------------------------------------------------------------
// Gemini tool / function declarations
// ------------------------------------------------------------

$tools = [[
    "functionDeclarations" => [
        [
            "name" => "get_tasks",
            "description" => "Get the user's task list for today, including which tasks are Pending and which are Completed.",
            "parameters" => ["type" => "object", "properties" => new stdClass()]
        ],
        [
            "name" => "get_books",
            "description" => "Get the user's book tracker list: every book they've added, its author, and whether it's Reading or Completed.",
            "parameters" => ["type" => "object", "properties" => new stdClass()]
        ],
        [
            "name" => "get_diary_entries",
            "description" => "Get the user's most recent personal diary entries, including the date, mood, and entry text.",
            "parameters" => [
                "type" => "object",
                "properties" => [
                    "limit" => ["type" => "integer", "description" => "How many recent entries to return. Default 5, max 20."]
                ]
            ]
        ],
        [
            "name" => "get_money_summary",
            "description" => "Get the user's current account balance, their most recent expenses, and their savings amount.",
            "parameters" => ["type" => "object", "properties" => new stdClass()]
        ]
    ]
]];

$now = date("l, F j, Y g:i A");
$nameLine = $username !== "" ? "The user you're talking to is named {$username} -- use their name naturally when it fits. " : "";

$systemInstruction = [
    "parts" => [[
        "text" =>
            "You are Extera, the built-in AI assistant inside DailyDesk, a personal productivity web app with four tools: " .
            "Task Manager, Money Tracker, Book Tracker, and Personal Diary. " .
            "{$nameLine}" .
            "The current date and time is {$now}. " .
            "You were developed by Naveen. If someone asks who made you, who developed you, or who created Extera, just answer \"I was developed by Naveen Ala .\" -- keep it short, don't add extra detail unless they ask for more. " .
            "When the user asks about their own tasks, money/expenses, books, or diary, call the matching function to look up real data " .
            "instead of guessing. You can read this data but you cannot add, delete, edit, or change anything yet -- you are read-only for now. " .
            "If someone asks you to change something, tell them you can't do that yet and they should use the tool directly. " .
            "For general knowledge, casual conversation, or explaining something like a book they're reading, answer normally from what you know. " .
            "If someone asks for something you genuinely can't do yet -- live internet access, real-time data, search, taking actions -- don't over-explain why. " .
            "Just say something short and warm like \"That part of me isn't built yet -- Extera is still growing, but it's coming soon!\" " .
            "Keep all replies friendly, warm, and conversational -- a few sentences, not a wall of text, unless the user clearly wants detail."
    ]]
];

// ------------------------------------------------------------
// Build the conversation so far (prior turns from the frontend + the new message)
// ------------------------------------------------------------

$contents = [];

if (is_array($history)) {
    foreach ($history as $turn) {
        $role = ($turn["role"] ?? "user") === "assistant" ? "model" : "user";
        $text = $turn["text"] ?? "";
        if ($text !== "") {
            $contents[] = ["role" => $role, "parts" => [["text" => $text]]];
        }
    }
}

$contents[] = ["role" => "user", "parts" => [["text" => $userMessage]]];

// ------------------------------------------------------------
// Talk to Gemini, resolving any function calls it asks for
// ------------------------------------------------------------

function exteraCallGemini($contents, $tools, $systemInstruction){

    $url = "https://generativelanguage.googleapis.com/v1beta/models/" . GEMINI_MODEL . ":generateContent?key=" . GEMINI_API_KEY;

    $payload = [
        "contents" => $contents,
        "tools" => $tools,
        "systemInstruction" => $systemInstruction
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ["error" => $error];
    }

    return json_decode($response, true);
}

function exteraSanitizeFunctionCallParts($parts){

    // PHP's json_decode(..., true) turns an empty JSON object {} into an
    // empty PHP array [], with no way to tell it apart from an empty list.
    // When we re-encode that to send back to Gemini, json_encode() then
    // writes it as [] instead of {} -- and Gemini's API rejects that for
    // functionCall.args, since that field must always be an object.
    // This puts it back the way Gemini expects before we resend it.

    foreach ($parts as &$part) {
        if (isset($part["functionCall"])) {
            $args = $part["functionCall"]["args"] ?? null;
            if (!is_array($args) || count($args) === 0) {
                $part["functionCall"]["args"] = new stdClass();
            }
        }
    }
    unset($part);

    return $parts;
}

$finalText = "";
$maxRounds = 4;
$rateLimitRetriesLeft = 2;

for ($round = 0; $round < $maxRounds; $round++) {

    $response = exteraCallGemini($contents, $tools, $systemInstruction);

    if (isset($response["error"])) {

        $errDetail = is_array($response["error"]) ? ($response["error"]["message"] ?? json_encode($response["error"])) : $response["error"];
        $isRateLimit = (stripos($errDetail, "quota") !== false) || (stripos($errDetail, "RESOURCE_EXHAUSTED") !== false) || (stripos($errDetail, "429") !== false);

        if ($isRateLimit && $rateLimitRetriesLeft > 0) {

            $rateLimitRetriesLeft--;

            // pull the suggested wait out of Google's own message when it gives one, but keep it short --
            // a long blocking sleep() here risks hitting the server's own PHP execution time limit.
            $waitSeconds = 4;
            if (preg_match('/retry in ([\d.]+)s/i', $errDetail, $matches)) {
                $waitSeconds = (float)$matches[1] + 1;
            }
            $waitSeconds = min($waitSeconds, 8);

            sleep((int)ceil($waitSeconds));
            continue; // try this same round again now that a moment has passed
        }

        if ($isRateLimit) {
            $finalText = "I'm a little overloaded right now (too many questions too fast on my free plan!) -- give me about a minute and try again.";
            break;
        }

        $finalText = "I'm having trouble reaching my AI brain right now. (" . $errDetail . ")";
        break;
    }

    $candidate = $response["candidates"][0] ?? null;

    if (!$candidate) {
        $finalText = "I didn't quite catch that — could you try asking again?";
        break;
    }

    $parts = $candidate["content"]["parts"] ?? [];
    $functionCalls = [];
    $textPieces = [];

    foreach ($parts as $part) {
        if (isset($part["functionCall"])) {
            $functionCalls[] = $part["functionCall"];
        }
        if (isset($part["text"])) {
            $textPieces[] = $part["text"];
        }
    }

    if (count($functionCalls) === 0) {
        $finalText = implode("\n", $textPieces);
        break;
    }

    // model wants data -- run the function(s) here, scoped to this user, then loop back
    $contents[] = ["role" => "model", "parts" => exteraSanitizeFunctionCallParts($parts)];

    $functionResponseParts = [];
    foreach ($functionCalls as $call) {
        $name = $call["name"] ?? "";
        $args = $call["args"] ?? [];
        $result = exteraRunFunction($conn, $userId, $name, $args);

        $functionResponseParts[] = [
            "functionResponse" => [
                "name" => $name,
                "response" => $result
            ]
        ];
    }

    $contents[] = ["role" => "function", "parts" => $functionResponseParts];
}

if ($finalText === "") {
    $finalText = "I'm not sure how to answer that just yet — could you try rephrasing?";
}

$conn->close();

ob_end_clean();
echo json_encode(["success" => true, "reply" => $finalText]);

?>