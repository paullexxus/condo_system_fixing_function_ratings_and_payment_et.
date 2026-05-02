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
            // Now find the element with this ID in the content
            if (preg_match('/id="' . preg_quote($targetId, '/') . '"([^>]*)>/i', $content, $idMatch, PREG_OFFSET_CAPTURE)) {
                $pos = $idMatch[0][1];
                $nextChars = substr($content, $pos, 1000);
                if (strpos($nextChars, 'modal-dialog') === false) {
                    $errors[] = "File $path has data-bs-target=\"#$targetId\", but the element with id=\"$targetId\" does not contain 'modal-dialog'!";
                }
            } else {
                $errors[] = "File $path has data-bs-target=\"#$targetId\", but id=\"$targetId\" was NOT FOUND in the file!";
            }
        }
    }
}

if (empty($errors)) {
    echo "No issues found.";
} else {
    echo implode("\n", array_unique($errors));
}
?>
