<?php

require_once __DIR__ . '/_bootstrap.php';

echo 'Checking caraphpace... ';

if (!extension_loaded('caraphpace')) {
    throw new TestFailedException('The extension caraphpace is not loaded');
}

echo "passed.\n";
