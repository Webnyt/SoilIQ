<?php
header('Content-Type: text/plain');
echo "MAMP PHP works!\n";
echo "Document root: " . __DIR__ . "\n";
echo "index.html exists: " . (file_exists(__DIR__ . '/index.html') ? 'yes' : 'no') . "\n";
echo "css/variables.css exists: " . (file_exists(__DIR__ . '/css/variables.css') ? 'yes' : 'no') . "\n";
