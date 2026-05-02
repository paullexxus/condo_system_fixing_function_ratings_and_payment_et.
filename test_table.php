<?php
require_once 'includes/functions.php';
try {
    $res = get_multiple_results("SHOW TABLES LIKE 'save_units'", []);
    if (empty($res)) {
        echo "Table save_units DOES NOT EXIST\n";
    } else {
        echo "Table save_units EXISTS\n";
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage();
}
?>
