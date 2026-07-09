<?php
// check_feedback.php - Check existing feedback records
session_start();
require_once 'config/database.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'admin') {
    die("Access denied. Admin only.");
}

$pdo = getDBConnection();

echo "<h1>Feedback Records in Database</h1>";

// Get all feedback records
$sql = "SELECT f.id, f.feedback_type, f.user_id, f.created_at, f.is_anonymous,
        u.full_name, u.username
        FROM feedback f
        LEFT JOIN users u ON f.user_id = u.id
        ORDER BY f.id DESC
        LIMIT 20";

$stmt = $pdo->query($sql);
$feedbacks = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($feedbacks)) {
    echo "<p style='color:red'>No feedback records found in the database!</p>";
} else {
    echo "<table border='1' cellpadding='8' style='border-collapse: collapse;'>";
    echo "<tr style='background: #6E1A2F; color: white;'>
            <th>ID</th>
            <th>Type</th>
            <th>User</th>
            <th>Anonymous</th>
            <th>Created At</th>
            <th>Action</th>
          </tr>";
    
    foreach ($feedbacks as $fb) {
        echo "<tr>";
        echo "<td><strong>{$fb['id']}</strong></td>";
        echo "<td>{$fb['feedback_type']}</td>";
        echo "<td>" . htmlspecialchars($fb['full_name'] ?? $fb['username'] ?? 'Unknown') . "</td>";
        echo "<td>" . ($fb['is_anonymous'] ? 'Yes' : 'No') . "</td>";
        echo "<td>{$fb['created_at']}</td>";
        echo "<td><a href='view_feedback.php?id={$fb['id']}'>View</a></td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Also check if there's any feedback with ID 14 specifically
$check_sql = "SELECT * FROM feedback WHERE id = 14";
$check_stmt = $pdo->prepare($check_sql);
$check_stmt->execute();
$id14 = $check_stmt->fetch();

echo "<h2>Check for ID #14:</h2>";
if ($id14) {
    echo "<p style='color:green'>✓ Feedback ID #14 EXISTS in the database</p>";
    echo "<pre>";
    print_r($id14);
    echo "</pre>";
} else {
    echo "<p style='color:red'>✗ Feedback ID #14 does NOT exist in the database</p>";
}

echo "<p><a href='admin_feedback.php'>Back to Admin Feedback</a></p>";
?>