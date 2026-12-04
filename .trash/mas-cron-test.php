<?php
file_put_contents(
    '/home/mastim/mas-cron-test-result.txt',
    'Cron PHP executed at ' . date('Y-m-d H:i:s') . PHP_EOL,
    FILE_APPEND
);