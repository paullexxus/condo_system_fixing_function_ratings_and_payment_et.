<?php
// migrations/v007_fix_bookings_schema.php
require_once __DIR__ . '/../config/db.php';

echo "<h2>Bookings Schema Fix: Adding reference_number</h2>";

// 1. Add reference_number column if not exists
if (!column_exists('bookings', 'reference_number')) {
    $sql = "ALTER TABLE bookings ADD COLUMN reference_number VARCHAR(20) NULL AFTER booking_id";
    if ($conn->query($sql)) {
        echo "<p style='color:green;'>Successfully added reference_number column.</p>";
    } else {
        die("<p style='color:red;'>Error adding column: " . $conn->error . "</p>");
    }
} else {
    echo "<p style='color:blue;'>column reference_number already exists.</p>";
}

// 2. Populate existing records with unique reference numbers
$res = $conn->query("SELECT booking_id FROM bookings WHERE reference_number IS NULL OR reference_number = ''");
if ($res && $res->num_rows > 0) {
    echo "<p>Populating " . $res->num_rows . " existing records...</p>";
    while ($row = $res->fetch_assoc()) {
        $id = $row['booking_id'];
        $ref = 'BK-' . strtoupper(substr(md5($id . time()), 0, 8));
        $conn->query("UPDATE bookings SET reference_number = '$ref' WHERE booking_id = $id");
    }
    echo "<p style='color:green;'>Successfully populated existing records.</p>";
} else {
    echo "<p style='color:blue;'>No existing records to populate or all already have references.</p>";
}

// 3. Optional: Make it NOT NULL if desired (but maybe safe to keep NULL for now if we want to be cautious)
// $conn->query("ALTER TABLE bookings MODIFY reference_number VARCHAR(20) NOT NULL");

echo "<h3>Migration Complete!</h3>";
?>
