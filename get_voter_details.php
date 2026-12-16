<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

require 'db_connection.php';

$conn = getDbConnection();

$voter_id = $_GET['regn_num'] ?? null;
if (!$voter_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing voter ID']);
    exit;
}

if (!preg_match('/^\d+$/', $voter_id)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid voter ID']);
    exit;
}

// Fetch all voter columns from persons4
pg_prepare($conn, "get_voter", "SELECT * FROM persons4 WHERE regn_num = $1");
$result = pg_execute($conn, "get_voter", [$voter_id]);

if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => 'Database query failed']);
    exit;
}

$data = pg_fetch_assoc($result);
if (!$data) {
    http_response_code(404);
    echo json_encode(['error' => 'Voter not found']);
    exit;
}

// Trim string values (prevents trailing spaces on CHAR columns like party)
foreach ($data as $key => $value) {
    if (is_string($value)) {
        $data[$key] = trim($value);
    }
}

// Fetch general election participation history
pg_prepare($conn, "get_history", "
    SELECT general_election_year, general_election_method
    FROM voter_election_history
    WHERE regn_num = $1
    ORDER BY general_election_year DESC
");
$historyResult = pg_execute($conn, "get_history", [$voter_id]);

$historyItems = [];
if ($historyResult) {
    while ($row = pg_fetch_assoc($historyResult)) {
        $year = trim($row['general_election_year'] ?? '');
        $method = trim($row['general_election_method'] ?? '');
        $historyItems[] = "$year ($method)";
    }
}

$data['general_election_history'] = implode(', ', $historyItems);

echo json_encode($data);