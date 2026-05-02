<?php
$dir = new RecursiveDirectoryIterator(__DIR__);
$iterator = new RecursiveIteratorIterator($dir);
$regex = new RegexIterator($iterator, '/^.+\.(php|html)$/i', RecursiveRegexIterator::GET_MATCH);

$errors = [];

foreach ($regex as $file) {
    $path = $file[0];
    $content = file_get_contents($path);
    
    // Find all data-bs-target="#id"
    preg_match_all('/data-bs-toggle="modal"[^>]*data-bs-target="#([^"]+)"/', $content, $matches);
    if (!empty($matches[1])) {
        foreach ($matches[1] as $targetId) {
            // Find the target modal in the same file
            // It might be in another file (included), but usually it's in the same file or a common include.
            if (preg_match('/id="' . preg_quote($targetId, '/') . '"/i', $content)) {
                // The element exists in this file. Let's extract its inner content.
                // We just need to check if there is a 'modal-dialog' near it.
                // A naive check: does the file contain 'modal-dialog'?
                if (!preg_match('/modal-dialog/i', $content)) {
                    $errors[] = "File $path has target #$targetId but no modal-dialog anywhere in the file!";
                }
            } else {
                // target not in this file, check if it's in the whole codebase
            }
        }
    }
    
    // Find all <div class="modal..." that don't have modal-dialog inside
    preg_match_all('/<div[^>]*class="[^"]*modal\b[^"]*"[^>]*>/i', $content, $modal_divs, PREG_OFFSET_CAPTURE);
    foreach ($modal_divs[0] as $match) {
        $div_tag = $match[0];
        $pos = $match[1];
        // Look at the next 500 characters
        $next_chars = substr($content, $pos, 500);
        if (strpos($next_chars, 'modal-dialog') === false) {
            // check if it's really a bootstrap modal
            if (strpos($div_tag, 'modal-overlay') !== false || strpos($div_tag, 'modal-box') !== false) {
                continue; // Tailwind custom modals
            }
            $errors[] = "File $path has a .modal without .modal-dialog near it:\n" . substr($div_tag, 0, 100);
        }
    }
}

if (empty($errors)) {
    echo "No issues found.";
} else {
    echo implode("\n", array_unique($errors));
}
?>
