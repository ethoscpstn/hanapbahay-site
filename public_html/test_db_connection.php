<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Database Connection Test</h1>";

include 'mysql_connect.php';

if ($conn->connect_error) {
    echo "<p style='color: red;'>❌ Connection failed: " . $conn->connect_error . "</p>";
} else {
    echo "<p style='color: green;'>✅ Database connection successful!</p>";
    echo "<p>Connected to database: <strong>" . $database . "</strong></p>";
    echo "<p>Using username: <strong>" . $username . "</strong></p>";
    echo "<p>Server: <strong>" . $servername . "</strong></p>";
    echo "<p>Environment: <strong>" . ($isLocal ? 'Local (XAMPP)' : 'Production') . "</strong></p>";

    // Test query: Show tables
    echo "<h2>Database Tables:</h2>";
    $result = $conn->query("SHOW TABLES");
    if ($result) {
        echo "<ul>";
        while ($row = $result->fetch_array()) {
            echo "<li>" . $row[0] . "</li>";
        }
        echo "</ul>";

        // Count records in key tables
        echo "<h2>Table Record Counts:</h2>";
        $tables = ['tbadmin', 'tblistings', 'rental_requests'];
        echo "<ul>";
        foreach ($tables as $table) {
            $count = $conn->query("SELECT COUNT(*) as cnt FROM $table")->fetch_assoc()['cnt'];
            echo "<li><strong>$table:</strong> $count records</li>";
        }
        echo "</ul>";
    }
}

$conn->close();
?>
