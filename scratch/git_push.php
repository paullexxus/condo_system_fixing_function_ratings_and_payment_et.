<?php
echo "<pre>Config:\n" . shell_exec('git config --global --add safe.directory C:/wamp64/www/BookIT 2>&1') . "</pre>";
echo "<pre>Branch:\n" . shell_exec('git branch 2>&1') . "</pre>";
echo "<pre>Remote Remove:\n" . shell_exec('git remote remove origin 2>&1') . "</pre>";
echo "<pre>Remote Add:\n" . shell_exec('git remote add origin https://github.com/paullexxus/condo_system_fixing_function_ratings_and_payment.git 2>&1') . "</pre>";
echo "<pre>Add:\n" . shell_exec('git add . 2>&1') . "</pre>";
echo "<pre>Commit:\n" . shell_exec('git commit -m "Add AI Assistant, Quick Replies, and UI Improvements" 2>&1') . "</pre>";
echo "<pre>Push:\n" . shell_exec('git push -u origin HEAD 2>&1') . "</pre>";
?>
